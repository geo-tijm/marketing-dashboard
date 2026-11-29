<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\WerkItem;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;

/**
 * MCP-server (Model Context Protocol, "Streamable HTTP") voor Claude. Claude Code of Claude Desktop
 * praat hiermee met het dashboard: lezen wie je bent en hoe je schrijft, posts klaarzetten,
 * beelden toevoegen en plaatsen op LinkedIn, Instagram en Facebook.
 *
 * Eén adres: POST /api/mcp met de API-sleutel als bearer. Elk bericht krijgt direct een JSON-antwoord;
 * er is geen sessie en geen stroom (SSE). De tools gebruiken de bestaande API van het dashboard,
 * zodat de controles daar ook hier gelden.
 */
class McpController extends Controller
{
    private const VERSIES = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    private const MAX_BESTAND = 20 * 1024 * 1024; // na het decoderen van base64

    public function verwerk(Request $request)
    {
        $bericht = $request->json()->all();
        if ($bericht === [] && trim((string) $request->getContent()) === '') {
            return $this->fout(null, -32700, 'Leeg bericht');
        }

        // Oudere clients kunnen meerdere berichten tegelijk sturen
        if (array_is_list($bericht)) {
            $antwoorden = array_values(array_filter(array_map(fn ($b) => $this->een(is_array($b) ? $b : []), $bericht)));

            return $antwoorden ? response()->json($antwoorden) : response()->noContent(202);
        }

        $antwoord = $this->een($bericht);

        return $antwoord === null ? response()->noContent(202) : response()->json($antwoord);
    }

    /** Alleen POST: deze server stuurt niets uit zichzelf. */
    public function geenStroom()
    {
        return response('', 405, ['Allow' => 'POST']);
    }

    private function een(array $b): ?array
    {
        $id = $b['id'] ?? null;
        $methode = (string) ($b['method'] ?? '');
        $param = is_array($b['params'] ?? null) ? $b['params'] : [];

        // Meldingen (zonder id) en antwoorden van de client: niets terug
        if (! array_key_exists('id', $b)) {
            return null;
        }

        return match ($methode) {
            'initialize' => $this->ok($id, [
                'protocolVersion' => in_array($param['protocolVersion'] ?? null, self::VERSIES, true) ? $param['protocolVersion'] : self::VERSIES[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'marketingdashboard', 'title' => config('app.name'), 'version' => '1.0.0'],
                'instructions' => $this->instructies(),
            ]),
            'ping' => $this->ok($id, (object) []),
            'tools/list' => $this->ok($id, ['tools' => array_map(fn ($t) => array_diff_key($t, ['doe' => 1]), $this->tools())]),
            'tools/call' => $this->roep($id, (string) ($param['name'] ?? ''), is_array($param['arguments'] ?? null) ? $param['arguments'] : []),
            default => $this->foutArray($id, -32601, 'Onbekende methode: '.$methode),
        };
    }

    private function roep(mixed $id, string $naam, array $arg): array
    {
        $tool = collect($this->tools())->firstWhere('name', $naam);
        if (! $tool) {
            return $this->foutArray($id, -32602, 'Onbekende tool: '.$naam);
        }

        try {
            [$gelukt, $uitkomst] = ($tool['doe'])($arg);
        } catch (\Throwable $e) {
            [$gelukt, $uitkomst] = [false, ['fout' => $e->getMessage()]];
        }

        return $this->ok($id, [
            'content' => [['type' => 'text', 'text' => json_encode($uitkomst, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]],
            'isError' => ! $gelukt,
        ]);
    }

    private function instructies(): string
    {
        return <<<'TXT'
        Dit is het marketingdashboard van de gebruiker. Werkwijze:
        - Lees eerst over_mij: wie de gebruiker is, voor wie hij of zij schrijft en de schrijfregels. Houd je daaraan.
        - Een nieuwe post zet je klaar als concept (post_maken). De gebruiker leest hem in het dashboard en keurt goed.
        - Plaats nooit op LinkedIn, Instagram of Facebook (linkedin_plaatsen, meta_nu_plaatsen, of een moment in de Meta-wachtrij)
          zonder dat de gebruiker in dit gesprek duidelijk ja heeft gezegd tegen precies die post.
        - Tijden zonder tijdzone gelden als Nederlandse tijd (Europe/Amsterdam).
        - Beelden stuur je als base64. Voor bestanden groter dan 20 MB gebruik je de REST-API (/api/posts/{id}/media).
        TXT;
    }

    /** @return array<int, array{name: string, description: string, inputSchema: array, annotations: array, doe: \Closure}> */
    private function tools(): array
    {
        $tekst = fn (string $uitleg, ?int $max = null) => array_filter(['type' => 'string', 'description' => $uitleg, 'maxLength' => $max]);
        $getal = fn (string $uitleg) => ['type' => 'integer', 'description' => $uitleg];
        $leesbaar = ['readOnlyHint' => true, 'destructiveHint' => false, 'openWorldHint' => false];
        $schrijft = ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false];
        $openbaar = ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => true];
        $schema = fn (array $velden, array $verplicht = []) => array_filter([
            'type' => 'object', 'properties' => (object) $velden, 'required' => $verplicht ?: null,
        ]);

        return [
            [
                'name' => 'over_mij',
                'description' => 'Wie de gebruiker is, voor wie hij schrijft, de schrijfregels en een voorbeeldpost. Lees dit voordat je een post schrijft.',
                'inputSchema' => $schema([]),
                'annotations' => $leesbaar + ['title' => 'Over mij en schrijfregels'],
                'doe' => fn () => $this->api('GET', '/instellingen'),
            ],
            [
                'name' => 'koppelingen',
                'description' => 'Of LinkedIn en Meta (Instagram en Facebook) gekoppeld zijn, en hoe lang de LinkedIn-koppeling nog geldig is.',
                'inputSchema' => $schema([]),
                'annotations' => $leesbaar + ['title' => 'Koppelingen'],
                'doe' => function () {
                    [$ok1, $li] = $this->api('GET', '/linkedin/status');
                    [$ok2, $meta] = $this->api('GET', '/meta/status');

                    return [$ok1 && $ok2, ['linkedin' => $li, 'meta' => $meta]];
                },
            ],
            [
                'name' => 'werk_lezen',
                'description' => 'Wat de gebruiker de afgelopen dagen deed (logboek). Goede bron voor posts.',
                'inputSchema' => $schema(['dagen' => $getal('Hoeveel dagen terug (standaard 14, hoogstens 90)')]),
                'annotations' => $leesbaar + ['title' => 'Logboek lezen'],
                'doe' => fn (array $a) => [true, ['werk' => WerkItem::where('datum', '>=', now()->subDays(min(90, max(1, (int) ($a['dagen'] ?? 14))))->startOfDay())
                    ->orderByDesc('datum')->limit(200)->get(['id', 'datum', 'project', 'titel', 'samenvatting', 'bron'])]],
            ],
            [
                'name' => 'werk_toevoegen',
                'description' => 'Iets wat de gebruiker gedaan heeft in het logboek zetten.',
                'inputSchema' => $schema([
                    'titel' => $tekst('Korte omschrijving', 255),
                    'samenvatting' => $tekst('Wat er gebeurde, met details die een post interessant maken', 5000),
                    'project' => $tekst('Project of klant (optioneel)', 120),
                    'datum' => $tekst('Datum, jjjj-mm-dd (standaard vandaag)'),
                ], ['titel']),
                'annotations' => $schrijft + ['title' => 'Logboek aanvullen'],
                'doe' => fn (array $a) => $this->api('POST', '/werk', ['items' => [[
                    'titel' => $a['titel'] ?? null, 'samenvatting' => $a['samenvatting'] ?? null, 'project' => $a['project'] ?? null,
                    'datum' => $a['datum'] ?? now('Europe/Amsterdam')->toDateString(), 'bron' => 'claude',
                ]]]),
            ],
            [
                'name' => 'ideeen_lezen',
                'description' => 'Open ideeën voor posts, met waar ze op wachten en wanneer je erop terugkomt.',
                'inputSchema' => $schema([]),
                'annotations' => $leesbaar + ['title' => 'Ideeën lezen'],
                'doe' => fn () => $this->api('GET', '/ideeen'),
            ],
            [
                'name' => 'idee_opslaan',
                'description' => 'Een idee voor een post bewaren, of een bestaand idee bijwerken (met id).',
                'inputSchema' => $schema([
                    'id' => $getal('Id van een bestaand idee om bij te werken (weglaten voor een nieuw idee)'),
                    'titel' => $tekst('Waar de post over gaat', 255),
                    'haak' => $tekst('Mogelijke eerste zin', 2000),
                    'wacht_op' => $tekst('Waar het idee nog op wacht', 2000),
                    'opvolgen_op' => $tekst('Wanneer erop terugkomen, jjjj-mm-dd'),
                    'notitie' => $tekst('Notitie', 2000),
                    'status' => ['type' => 'string', 'enum' => \App\Models\Idee::STATUSSEN],
                ]),
                'annotations' => $schrijft + ['title' => 'Idee bewaren'],
                'doe' => function (array $a) {
                    $velden = array_intersect_key($a, array_flip(['titel', 'haak', 'wacht_op', 'opvolgen_op', 'notitie', 'status']));

                    return empty($a['id']) ? $this->api('POST', '/ideeen', $velden) : $this->api('PATCH', '/ideeen/'.(int) $a['id'], $velden);
                },
            ],
            [
                'name' => 'posts_lezen',
                'description' => 'LinkedIn-posts van de laatste 60 dagen, met status. Kijk hier eerst, zodat je niet twee keer over hetzelfde schrijft.',
                'inputSchema' => $schema([]),
                'annotations' => $leesbaar + ['title' => 'Posts lezen'],
                'doe' => fn () => $this->api('GET', '/posts/recent'),
            ],
            [
                'name' => 'post_lezen',
                'description' => 'Eén LinkedIn-post met tekst, eerste reactie, beelden, status en een eventuele fout.',
                'inputSchema' => $schema(['id' => $getal('Id van de post')], ['id']),
                'annotations' => $leesbaar + ['title' => 'Post lezen'],
                'doe' => function (array $a) {
                    $post = Post::with('media')->find((int) ($a['id'] ?? 0));

                    return $post ? [true, $post->only(['id', 'haak', 'tekst', 'eerste_reactie', 'notitie', 'status', 'gepland_op', 'automatisch', 'gepost_op', 'extern_url', 'fout'])
                        + ['beelden' => $post->media->map->only(['id', 'soort', 'volgorde'])->all(), 'dashboard' => url('/posts/'.$post->id)]]
                        : [false, ['fout' => 'Geen post met dat id.']];
                },
            ],
            [
                'name' => 'post_maken',
                'description' => 'Een LinkedIn-post als concept klaarzetten in het dashboard. Plaatst niets.',
                'inputSchema' => $schema([
                    'tekst' => $tekst('De tekst van de post', 3000),
                    'haak' => $tekst('Korte titel voor in het dashboard', 255),
                    'eerste_reactie' => $tekst('Eerste reactie onder de post, bijvoorbeeld met de link', 3000),
                    'notitie' => $tekst('Wat de gebruiker nog moet nakijken', 2000),
                    'werk_item_id' => $getal('Id uit het logboek waar de post over gaat (optioneel)'),
                    'idee_id' => $getal('Id van het idee dat hiermee is uitgewerkt (optioneel)'),
                ], ['tekst']),
                'annotations' => $schrijft + ['title' => 'Post klaarzetten'],
                'doe' => fn (array $a) => $this->api('POST', '/posts', array_intersect_key($a, array_flip(['tekst', 'haak', 'eerste_reactie', 'notitie', 'werk_item_id', 'idee_id']))),
            ],
            [
                'name' => 'post_bijwerken',
                'description' => 'Tekst, titel, eerste reactie, notitie of status van een LinkedIn-post aanpassen.',
                'inputSchema' => $schema([
                    'id' => $getal('Id van de post'),
                    'tekst' => $tekst('Nieuwe tekst', 3000),
                    'haak' => $tekst('Nieuwe titel', 255),
                    'eerste_reactie' => $tekst('Nieuwe eerste reactie', 3000),
                    'notitie' => $tekst('Nieuwe notitie', 2000),
                    'status' => ['type' => 'string', 'enum' => ['concept', 'goedgekeurd', 'afgewezen']],
                ], ['id']),
                'annotations' => $schrijft + ['title' => 'Post aanpassen'],
                'doe' => fn (array $a) => $this->api('PATCH', '/posts/'.(int) ($a['id'] ?? 0), array_intersect_key($a, array_flip(['tekst', 'haak', 'eerste_reactie', 'notitie', 'status']))),
            ],
            [
                'name' => 'post_beeld_toevoegen',
                'description' => 'Een foto (png, jpg, webp), video (mp4) of PDF (carrousel) bij een LinkedIn-post zetten. Meerdere foto\'s worden één post met meerdere foto\'s.',
                'inputSchema' => $schema([
                    'id' => $getal('Id van de post'),
                    'bestandsnaam' => $tekst('Naam met extensie, bijvoorbeeld slide-1.png'),
                    'base64' => $tekst('Inhoud van het bestand, base64'),
                    'volgorde' => $getal('Plek in de rij (0 = eerste)'),
                ], ['id', 'bestandsnaam', 'base64']),
                'annotations' => $schrijft + ['title' => 'Beeld toevoegen'],
                'doe' => fn (array $a) => $this->upload('/posts/'.(int) ($a['id'] ?? 0).'/media', $a, ['volgorde' => $a['volgorde'] ?? null]),
            ],
            [
                'name' => 'post_beelden_wissen',
                'description' => 'Alle beelden van een LinkedIn-post weghalen.',
                'inputSchema' => $schema(['id' => $getal('Id van de post')], ['id']),
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false, 'title' => 'Beelden weghalen'],
                'doe' => fn (array $a) => $this->api('DELETE', '/posts/'.(int) ($a['id'] ?? 0).'/media'),
            ],
            [
                'name' => 'linkedin_plaatsen',
                'description' => 'Een post op LinkedIn zetten: meteen, of op "moment" (dan plaatst het dashboard hem zelf). Alleen na een duidelijk ja van de gebruiker voor precies deze post.',
                'inputSchema' => $schema([
                    'id' => $getal('Id van de post'),
                    'moment' => $tekst('Later plaatsen: jjjj-mm-dd uu:mm (Nederlandse tijd). Weglaten = meteen.'),
                ], ['id']),
                'annotations' => $openbaar + ['title' => 'Plaatsen op LinkedIn'],
                'doe' => fn (array $a) => $this->api('POST', '/posts/'.(int) ($a['id'] ?? 0).'/linkedin', array_filter(['moment' => $a['moment'] ?? null])),
            ],
            [
                'name' => 'resultaten',
                'description' => 'Wat de geplaatste posts deden: weergaven, likes, opmerkingen, gedeeld en bewaard, per kanaal. Gebruik dit om te zien welke onderwerpen goed werken.',
                'inputSchema' => $schema(['periode' => ['type' => 'string', 'enum' => ['30', '90', 'alles'], 'description' => 'Dagen terug (standaard 90)']]),
                'annotations' => $leesbaar + ['title' => 'Resultaten lezen'],
                'doe' => fn (array $a) => $this->api('GET', '/resultaten'.(isset($a['periode']) ? '?periode='.urlencode((string) $a['periode']) : '')),
            ],
            [
                'name' => 'linkedin_cijfers',
                'description' => 'Cijfers van een geposte LinkedIn-post bewaren, zoals de gebruiker ze uit de statistieken op LinkedIn doorgeeft.',
                'inputSchema' => $schema([
                    'id' => $getal('Id van de post'),
                    'weergaven' => $getal('Weergaven'),
                    'likes' => $getal('Reacties (likes)'),
                    'opmerkingen' => $getal('Opmerkingen'),
                    'gedeeld' => $getal('Reposts'),
                ], ['id']),
                'annotations' => $schrijft + ['title' => 'LinkedIn-cijfers bewaren'],
                'doe' => fn (array $a) => $this->api('POST', '/posts/'.(int) ($a['id'] ?? 0).'/resultaat', array_intersect_key($a, array_flip(['weergaven', 'likes', 'opmerkingen', 'gedeeld']))),
            ],
            [
                'name' => 'meta_wachtrij',
                'description' => 'De wachtrij voor Instagram en Facebook van de laatste 90 dagen.',
                'inputSchema' => $schema([]),
                'annotations' => $leesbaar + ['title' => 'Wachtrij Instagram en Facebook'],
                'doe' => fn () => $this->api('GET', '/meta-posts'),
            ],
            [
                'name' => 'meta_post_maken',
                'description' => 'Een post voor Instagram en/of Facebook in de wachtrij zetten. Op het geplande moment plaatst het dashboard hem vanzelf, dus kies het moment pas na een ja van de gebruiker. Voeg daarna de beelden toe met meta_beeld_toevoegen.',
                'inputSchema' => $schema([
                    'onderwerp' => $tekst('Korte titel voor in het dashboard', 255),
                    'tekst' => $tekst('Bijschrift', 2200),
                    'soort' => ['type' => 'string', 'enum' => ['afbeelding', 'carrousel', 'reel'], 'description' => 'Eén foto, meerdere foto\'s, of een video'],
                    'gepland_op' => $tekst('Wanneer plaatsen: jjjj-mm-dd uu:mm (Nederlandse tijd)'),
                    'instagram' => ['type' => 'boolean', 'description' => 'Op Instagram (standaard ja)'],
                    'facebook' => ['type' => 'boolean', 'description' => 'Op Facebook (standaard ja)'],
                ], ['onderwerp', 'tekst', 'soort', 'gepland_op']),
                'annotations' => $openbaar + ['title' => 'In de wachtrij voor Instagram en Facebook'],
                'doe' => fn (array $a) => $this->api('POST', '/meta-posts', array_intersect_key($a, array_flip(['onderwerp', 'tekst', 'soort', 'gepland_op', 'instagram', 'facebook']))),
            ],
            [
                'name' => 'meta_beeld_toevoegen',
                'description' => 'Een foto (png of jpg) of video (mp4) bij een post in de wachtrij voor Instagram en Facebook zetten.',
                'inputSchema' => $schema([
                    'id' => $getal('Id van de post in de wachtrij'),
                    'bestandsnaam' => $tekst('Naam met extensie, bijvoorbeeld foto.jpg'),
                    'base64' => $tekst('Inhoud van het bestand, base64'),
                ], ['id', 'bestandsnaam', 'base64']),
                'annotations' => $schrijft + ['title' => 'Beeld voor Instagram en Facebook'],
                'doe' => fn (array $a) => $this->upload('/meta-posts/'.(int) ($a['id'] ?? 0).'/media', $a),
            ],
            [
                'name' => 'meta_post_bijwerken',
                'description' => 'Bijschrift of moment van een post in de wachtrij aanpassen, of hem overslaan (status overgeslagen).',
                'inputSchema' => $schema([
                    'id' => $getal('Id van de post in de wachtrij'),
                    'tekst' => $tekst('Nieuw bijschrift', 2200),
                    'gepland_op' => $tekst('Nieuw moment: jjjj-mm-dd uu:mm (Nederlandse tijd)'),
                    'status' => ['type' => 'string', 'enum' => ['wachtrij', 'overgeslagen']],
                ], ['id']),
                'annotations' => $schrijft + ['title' => 'Wachtrij aanpassen'],
                'doe' => fn (array $a) => $this->api('PATCH', '/meta-posts/'.(int) ($a['id'] ?? 0), array_intersect_key($a, array_flip(['tekst', 'gepland_op', 'status']))),
            ],
            [
                'name' => 'meta_nu_plaatsen',
                'description' => 'Een post uit de wachtrij nu op Instagram en/of Facebook zetten. Alleen na een duidelijk ja van de gebruiker voor precies deze post.',
                'inputSchema' => $schema(['id' => $getal('Id van de post in de wachtrij')], ['id']),
                'annotations' => $openbaar + ['title' => 'Nu plaatsen op Instagram en Facebook'],
                'doe' => fn (array $a) => $this->api('POST', '/meta-posts/'.(int) ($a['id'] ?? 0).'/nu'),
            ],
        ];
    }

    // ── hulp ───────────────────────────────────────────────────────────────────

    /**
     * Een aanroep op de eigen API, binnen dit verzoek. Zo gelden dezelfde controles als voor de REST-API.
     *
     * @return array{0: bool, 1: mixed}
     */
    private function api(string $methode, string $pad, array $data = [], array $bestanden = []): array
    {
        $server = ['HTTP_AUTHORIZATION' => 'Bearer '.config('marketing.api_token'), 'HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => request()->ip()];
        if ($methode === 'GET' || $bestanden) {
            $sub = Request::create('/api'.$pad, $methode, $data, [], $bestanden, $server);
        } else {
            $sub = Request::create('/api'.$pad, $methode, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], json_encode($data));
        }

        $origineel = app('request');
        try {
            $antwoord = app(Kernel::class)->handle($sub);
        } finally {
            app()->instance('request', $origineel);
            Facade::clearResolvedInstance('request');
        }

        $inhoud = $antwoord instanceof JsonResponse ? $antwoord->getData(true) : json_decode((string) $antwoord->getContent(), true);
        if ($antwoord->getStatusCode() === 422 && isset($inhoud['errors'])) {
            $inhoud = ['fout' => 'Niet goed ingevuld', 'velden' => $inhoud['errors']];
        } elseif ($antwoord->getStatusCode() === 404) {
            $inhoud = ['fout' => 'Niet gevonden'];
        }

        return [$antwoord->isSuccessful(), $inhoud ?? ['status' => $antwoord->getStatusCode()]];
    }

    /** Base64 uit Claude naar een tijdelijk bestand, en dat als upload naar de API. */
    private function upload(string $pad, array $a, array $velden = []): array
    {
        $naam = basename((string) ($a['bestandsnaam'] ?? ''));
        $ext = strtolower(pathinfo($naam, PATHINFO_EXTENSION));
        if ($ext === '') {
            return [false, ['fout' => 'Geef een bestandsnaam met extensie, bijvoorbeeld foto.jpg']];
        }
        $b64 = (string) ($a['base64'] ?? '');
        $b64 = Str::after($b64, ';base64,'); // ook een data-URL is goed
        if (strlen($b64) > self::MAX_BESTAND * 4 / 3 + 8) {
            return [false, ['fout' => 'Het bestand is groter dan 20 MB. Gebruik de REST-API: POST /api'.$pad]];
        }
        $inhoud = base64_decode($b64, true);
        if ($inhoud === false || $inhoud === '') {
            return [false, ['fout' => 'Dit is geen geldige base64.']];
        }

        $tijdelijk = tempnam(sys_get_temp_dir(), 'mcp');
        file_put_contents($tijdelijk, $inhoud);
        try {
            return $this->api('POST', $pad, array_filter($velden, fn ($v) => $v !== null), [
                'bestand' => new UploadedFile($tijdelijk, $naam, null, null, true),
            ]);
        } finally {
            @unlink($tijdelijk);
        }
    }

    private function ok(mixed $id, mixed $resultaat): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultaat];
    }

    private function foutArray(mixed $id, int $code, string $melding): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $melding]];
    }

    private function fout(mixed $id, int $code, string $melding)
    {
        return response()->json($this->foutArray($id, $code, $melding), 400);
    }
}
