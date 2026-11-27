<?php

namespace App\Support;

use App\Models\Koppeling;
use App\Models\Post;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Plaatsen op je eigen LinkedIn-profiel via de Posts API.
 *
 * Koppelen gaat met OAuth (product "Share on LinkedIn", recht w_member_social). LinkedIn geeft een
 * sleutel die 60 dagen geldig is en geen verversing; daarna koppel je opnieuw. Een bedrijfspagina
 * vraagt het recht w_organization_social, en dat krijg je pas na goedkeuring van de Community
 * Management API (zie de README).
 */
class LinkedIn
{
    public const SCOPES = 'openid profile w_member_social';

    private const AUTH = 'https://www.linkedin.com/oauth/v2';

    private const API = 'https://api.linkedin.com';

    public static function ingesteld(): bool
    {
        return (bool) (config('marketing.linkedin.client_id') && config('marketing.linkedin.client_secret'));
    }

    public static function koppeling(): ?Koppeling
    {
        return Koppeling::where('dienst', 'linkedin')->first();
    }

    /** Gekoppeld en de sleutel is nog geldig: het dashboard kan zelf plaatsen. */
    public static function klaar(): bool
    {
        $k = self::koppeling();

        return $k !== null && ! $k->verlopen();
    }

    public static function terugUrl(): string
    {
        return url('/linkedin/terug');
    }

    public static function autorisatieUrl(string $state): string
    {
        return self::AUTH.'/authorization?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('marketing.linkedin.client_id'),
            'redirect_uri' => self::terugUrl(),
            'state' => $state,
            'scope' => self::SCOPES,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** De code uit de terugkoppeling inwisselen voor een sleutel, en het profiel erbij ophalen. */
    public static function koppel(string $code): Koppeling
    {
        $antwoord = Http::asForm()->post(self::AUTH.'/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::terugUrl(),
            'client_id' => config('marketing.linkedin.client_id'),
            'client_secret' => config('marketing.linkedin.client_secret'),
        ]);
        self::controleer($antwoord, 'sleutel ophalen');
        $token = (string) $antwoord->json('access_token');

        $profiel = Http::withToken($token)->get(self::API.'/v2/userinfo');
        self::controleer($profiel, 'profiel ophalen');
        $sub = (string) $profiel->json('sub');
        if ($sub === '') {
            throw new RuntimeException('LinkedIn gaf geen profiel terug.');
        }

        return Koppeling::updateOrCreate(['dienst' => 'linkedin'], [
            'naam' => $profiel->json('name'),
            'urn' => 'urn:li:person:'.$sub,
            'token' => $token,
            'scopes' => $antwoord->json('scope'),
            'verloopt_op' => now()->addSeconds((int) ($antwoord->json('expires_in') ?: 60 * 86400)),
        ]);
    }

    public static function versie(): string
    {
        return (string) (config('marketing.linkedin.versie') ?: now()->subMonthsNoOverflow(2)->format('Ym'));
    }

    private static function api(Koppeling $k): PendingRequest
    {
        return Http::withToken($k->token)
            ->withHeaders(['LinkedIn-Version' => self::versie(), 'X-Restli-Protocol-Version' => '2.0.0'])
            ->acceptJson()
            ->timeout(60);
    }

    // ── Plaatsen ───────────────────────────────────────────────────────────────

    /**
     * Plaatst de post met zijn beelden en zet daarna de eerste reactie eronder.
     * Geeft de urn van de post. Lukt de reactie niet, dan staat de post er wel; de fout komt in $post->fout.
     */
    public static function plaats(Post $post): string
    {
        $k = self::koppeling() ?? throw new RuntimeException('LinkedIn is niet gekoppeld.');
        if ($k->verlopen()) {
            throw new RuntimeException('De koppeling met LinkedIn is verlopen. Koppel opnieuw bij Instellingen.');
        }
        $tekst = trim((string) $post->tekst);
        if ($tekst === '') {
            throw new RuntimeException('De post heeft geen tekst.');
        }
        if (mb_strlen($tekst) > 3000) {
            throw new RuntimeException('De tekst is langer dan de 3000 tekens die LinkedIn toestaat.');
        }

        $body = [
            'author' => $k->urn,
            'commentary' => self::tekst($tekst),
            'visibility' => 'PUBLIC',
            'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ];
        if ($inhoud = self::inhoud($k, $post)) {
            $body['content'] = $inhoud;
        }

        $antwoord = self::api($k)->post(self::API.'/rest/posts', $body);
        self::controleer($antwoord, 'post plaatsen');
        $urn = (string) ($antwoord->header('x-restli-id') ?: $antwoord->json('id'));
        if ($urn === '') {
            throw new RuntimeException('LinkedIn gaf geen id van de post terug.');
        }

        return $urn;
    }

    public static function reageer(string $postUrn, string $tekst): void
    {
        $k = self::koppeling() ?? throw new RuntimeException('LinkedIn is niet gekoppeld.');
        $antwoord = self::api($k)->post(self::API.'/rest/socialActions/'.rawurlencode($postUrn).'/comments', [
            'actor' => $k->urn,
            'object' => $postUrn,
            'message' => ['text' => trim($tekst)],
        ]);
        self::controleer($antwoord, 'eerste reactie plaatsen');
    }

    public static function link(string $postUrn): string
    {
        return 'https://www.linkedin.com/feed/update/'.$postUrn.'/';
    }

    /** Beelden bij de post: een PDF wordt een document (carrousel), anders video, of één of meer foto's. */
    private static function inhoud(Koppeling $k, Post $post): ?array
    {
        $media = $post->media()->get();
        $titel = mb_substr((string) ($post->haak ?: 'Document'), 0, 200);

        if ($pdf = $media->firstWhere('soort', 'document')) {
            return ['media' => ['id' => self::upload($k, 'documents', $pdf->pad), 'title' => $titel]];
        }
        if ($video = $media->firstWhere('soort', 'video')) {
            return ['media' => ['id' => self::uploadVideo($k, $video->pad), 'title' => $titel]];
        }
        $fotos = $media->where('soort', 'afbeelding')->take(20)->values();
        if ($fotos->count() === 1) {
            return ['media' => ['id' => self::upload($k, 'images', $fotos[0]->pad)]];
        }
        if ($fotos->count() > 1) {
            return ['multiImage' => ['images' => $fotos->map(fn ($f) => ['id' => self::upload($k, 'images', $f->pad)])->all()]];
        }

        return null;
    }

    /** Foto of PDF: uploadplek aanvragen, bestand erheen sturen. Geeft de urn. */
    private static function upload(Koppeling $k, string $soort, string $pad): string
    {
        $antwoord = self::api($k)->post(self::API."/rest/{$soort}?action=initializeUpload", [
            'initializeUploadRequest' => ['owner' => $k->urn],
        ]);
        self::controleer($antwoord, 'upload voorbereiden');
        $url = (string) $antwoord->json('value.uploadUrl');
        $urn = (string) $antwoord->json($soort === 'images' ? 'value.image' : 'value.document');

        $put = Http::withToken($k->token)->timeout(300)
            ->withBody(Storage::disk('local')->get($pad), 'application/octet-stream')->put($url);
        self::controleer($put, 'bestand uploaden');

        if ($soort === 'documents') {
            self::wachtOp($k, 'documents', $urn);
        }

        return $urn;
    }

    /** Video's gaan in stukken van 4 MB; LinkedIn geeft per stuk een ETag die terug moet bij het afronden. */
    private static function uploadVideo(Koppeling $k, string $pad): string
    {
        $grootte = Storage::disk('local')->size($pad);
        $antwoord = self::api($k)->post(self::API.'/rest/videos?action=initializeUpload', [
            'initializeUploadRequest' => [
                'owner' => $k->urn,
                'fileSizeBytes' => $grootte,
                'uploadCaptions' => false,
                'uploadThumbnail' => false,
            ],
        ]);
        self::controleer($antwoord, 'video-upload voorbereiden');
        $urn = (string) $antwoord->json('value.video');

        $etags = [];
        $bestand = Storage::disk('local')->readStream($pad);
        try {
            foreach ((array) $antwoord->json('value.uploadInstructions') as $stuk) {
                fseek($bestand, (int) $stuk['firstByte']);
                $data = fread($bestand, (int) $stuk['lastByte'] - (int) $stuk['firstByte'] + 1);
                $put = Http::withToken($k->token)->timeout(300)
                    ->withBody($data, 'application/octet-stream')->put($stuk['uploadUrl']);
                self::controleer($put, 'video uploaden');
                $etags[] = trim((string) $put->header('ETag'), '"');
            }
        } finally {
            fclose($bestand);
        }

        $af = self::api($k)->post(self::API.'/rest/videos?action=finalizeUpload', [
            'finalizeUploadRequest' => [
                'video' => $urn,
                'uploadToken' => (string) $antwoord->json('value.uploadToken'),
                'uploadedPartIds' => $etags,
            ],
        ]);
        self::controleer($af, 'video-upload afronden');
        self::wachtOp($k, 'videos', $urn);

        return $urn;
    }

    /** Video's en PDF's worden eerst verwerkt. Wacht hoogstens een minuut tot ze klaar zijn. */
    private static function wachtOp(Koppeling $k, string $soort, string $urn): void
    {
        for ($i = 0; $i < 20; $i++) {
            $status = self::api($k)->get(self::API."/rest/{$soort}/".rawurlencode($urn))->json('status');
            if ($status === 'AVAILABLE') {
                return;
            }
            if ($status === 'PROCESSING_FAILED') {
                throw new RuntimeException('LinkedIn kon het bestand niet verwerken.');
            }
            Sleep::for(3)->seconds();
        }
    }

    /**
     * LinkedIn leest de tekst als "little text": tekens als ( ) [ ] * _ hebben daar een betekenis
     * en moeten een \ ervoor krijgen, anders valt de post weg of verdwijnt er tekst. Een #woord
     * wordt een echte hashtag.
     */
    public static function tekst(string $tekst): string
    {
        return preg_replace_callback(
            '/(?<=^|[\s(])#([\p{L}\p{N}_]+)|[\\\\|{}@\[\]()<>#*_~]/u',
            function ($m) {
                if (isset($m[1]) && $m[1] !== '') {
                    return '{hashtag|\#|'.str_replace('_', '\_', $m[1]).'}';
                }

                return '\\'.$m[0];
            },
            $tekst,
        );
    }

    private static function controleer(Response $antwoord, string $wat): void
    {
        if ($antwoord->successful()) {
            return;
        }
        $melding = $antwoord->json('message') ?: $antwoord->json('error_description') ?: mb_substr($antwoord->body(), 0, 300);
        if ($antwoord->status() === 401) {
            $melding = 'LinkedIn accepteert de sleutel niet meer. Koppel opnieuw bij Instellingen.';
        }

        throw new RuntimeException("LinkedIn ({$wat}, {$antwoord->status()}): {$melding}");
    }
}
