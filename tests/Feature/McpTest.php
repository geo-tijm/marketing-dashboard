<?php

namespace Tests\Feature;

use App\Models\Koppeling;
use App\Models\MetaPost;
use App\Models\Post;
use App\Models\User;
use App\Models\WerkItem;
use App\Support\Instellingen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class McpTest extends TestCase
{
    use RefreshDatabase;

    private const SLEUTEL = 'ssssssssssssssssssssssssssssssssssssssss';

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketing.api_token' => self::SLEUTEL, 'marketing.linkedin.client_id' => 'id', 'marketing.linkedin.client_secret' => 'geheim', 'marketing.linkedin.versie' => '202609']);
    }

    private function mcp(string $methode, array $params = [], int $id = 1): TestResponse
    {
        return $this->withToken(self::SLEUTEL)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $methode, 'params' => (object) $params]);
    }

    /** Roept een tool aan en geeft [isError, uitkomst]. */
    private function tool(string $naam, array $arg = []): array
    {
        $res = $this->mcp('tools/call', ['name' => $naam, 'arguments' => (object) $arg])->assertOk()->json('result');

        return [$res['isError'], json_decode($res['content'][0]['text'], true)];
    }

    public function test_zonder_sleutel_geen_toegang(): void
    {
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])->assertUnauthorized();
    }

    public function test_initialize_lijst_en_meldingen(): void
    {
        $this->mcp('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']])
            ->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-06-18')
            ->assertJsonPath('result.serverInfo.name', 'marketingdashboard')
            ->assertJsonPath('result.capabilities.tools.listChanged', false);

        $this->mcp('initialize', ['protocolVersion' => '1999-01-01'])->assertJsonPath('result.protocolVersion', '2025-11-25');

        $this->withToken(self::SLEUTEL)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $this->mcp('ping')->assertJsonPath('result', []);

        $tools = collect($this->mcp('tools/list')->json('result.tools'));
        $this->assertContains('linkedin_plaatsen', $tools->pluck('name'));
        $this->assertTrue($tools->firstWhere('name', 'linkedin_plaatsen')['annotations']['destructiveHint']);
        $this->assertTrue($tools->firstWhere('name', 'over_mij')['annotations']['readOnlyHint']);
        foreach ($tools as $t) {
            $this->assertSame('object', $t['inputSchema']['type'], $t['name']);
            $this->assertArrayNotHasKey('doe', $t);
        }

        $this->mcp('bestaat/niet')->assertJsonPath('error.code', -32601);
        $this->mcp('tools/call', ['name' => 'bestaat_niet'])->assertJsonPath('error.code', -32602);
        $this->withToken(self::SLEUTEL)->get('/api/mcp')->assertStatus(405);
    }

    public function test_over_mij_logboek_en_concept(): void
    {
        User::factory()->create(['name' => 'Sam Voorbeeld']);
        Instellingen::zet(['schrijfregels' => 'Korte zinnen.']);

        [$fout, $uit] = $this->tool('over_mij');
        $this->assertFalse($fout);
        $this->assertSame('Korte zinnen.', $uit['schrijfregels']);

        [$fout] = $this->tool('werk_toevoegen', ['titel' => 'Nieuwe website live', 'samenvatting' => 'Na drie weken.']);
        $this->assertFalse($fout);
        $this->assertSame('claude', WerkItem::first()->bron);
        [, $werk] = $this->tool('werk_lezen', ['dagen' => 7]);
        $this->assertSame('Nieuwe website live', $werk['werk'][0]['titel']);

        [$fout, $uit] = $this->tool('post_maken', ['tekst' => 'Mijn nieuwe site staat online.', 'haak' => 'Site live']);
        $this->assertFalse($fout);
        $post = Post::find($uit['id']);
        $this->assertSame('concept', $post->status);

        [$fout] = $this->tool('post_bijwerken', ['id' => $post->id, 'tekst' => 'Aangepast.', 'status' => 'goedgekeurd']);
        $this->assertFalse($fout);
        $this->assertSame('Aangepast.', $post->fresh()->tekst);

        [$fout, $uit] = $this->tool('post_lezen', ['id' => $post->id]);
        $this->assertSame('goedgekeurd', $uit['status']);
        $this->assertStringEndsWith('/posts/'.$post->id, $uit['dashboard']);

        // Fouten komen netjes terug als isError, niet als crash
        [$fout, $uit] = $this->tool('post_maken', []);
        $this->assertTrue($fout);
        $this->assertArrayHasKey('tekst', $uit['velden']);
        [$fout, $uit] = $this->tool('post_lezen', ['id' => 999]);
        $this->assertTrue($fout);
    }

    public function test_beeld_als_base64(): void
    {
        Storage::fake('local');
        $post = Post::create(['tekst' => 'Met foto', 'status' => 'concept']);
        $beeld = \Illuminate\Http\UploadedFile::fake()->image('a.png', 20, 20);
        $png = base64_encode(file_get_contents($beeld->getRealPath()));

        [$fout] = $this->tool('post_beeld_toevoegen', ['id' => $post->id, 'bestandsnaam' => 'slide-1.png', 'base64' => 'data:image/png;base64,'.$png]);
        $this->assertFalse($fout);
        $this->assertSame('afbeelding', $post->media()->first()->soort);
        Storage::disk('local')->assertExists($post->media()->first()->pad);

        [$fout, $uit] = $this->tool('post_beeld_toevoegen', ['id' => $post->id, 'bestandsnaam' => 'kwaad.php', 'base64' => base64_encode('<?php echo 1;')]);
        $this->assertTrue($fout);
        [$fout, $uit] = $this->tool('post_beeld_toevoegen', ['id' => $post->id, 'bestandsnaam' => 'x.png', 'base64' => '%%%']);
        $this->assertTrue($fout);
        $this->assertSame('Dit is geen geldige base64.', $uit['fout']);
        $this->assertSame(1, $post->media()->count());
    }

    public function test_linkedin_plaatsen_via_claude(): void
    {
        $post = Post::create(['tekst' => 'Klaar', 'status' => 'goedgekeurd']);
        [$fout, $uit] = $this->tool('linkedin_plaatsen', ['id' => $post->id]);
        $this->assertTrue($fout);
        $this->assertStringContainsString('niet gekoppeld', $uit['fout']);

        Koppeling::create(['dienst' => 'linkedin', 'naam' => 'Sam', 'urn' => 'urn:li:person:a', 'token' => 't', 'verloopt_op' => now()->addDays(30)]);
        Http::fake(fn (HttpRequest $r) => str_ends_with($r->url(), '/rest/posts')
            ? Http::response('', 201, ['x-restli-id' => 'urn:li:share:9'])
            : Http::response([], 201));

        [$fout, $uit] = $this->tool('koppelingen');
        $this->assertTrue($uit['linkedin']['kan_plaatsen']);

        [$fout, $uit] = $this->tool('linkedin_plaatsen', ['id' => $post->id]);
        $this->assertFalse($fout);
        $this->assertSame('gepost', $uit['status']);
        $this->assertSame('urn:li:share:9', $post->fresh()->linkedin_urn);
    }

    public function test_meta_wachtrij_en_nu_plaatsen(): void
    {
        [$fout, $uit] = $this->tool('meta_post_maken', [
            'onderwerp' => 'Taart', 'tekst' => 'Vers gebakken.', 'soort' => 'afbeelding', 'gepland_op' => now('Europe/Amsterdam')->addDay()->format('Y-m-d H:i'),
        ]);
        $this->assertFalse($fout);
        $id = $uit['id'];
        $this->assertSame('wachtrij', MetaPost::find($id)->status);

        [$fout] = $this->tool('meta_post_bijwerken', ['id' => $id, 'status' => 'overgeslagen']);
        $this->assertFalse($fout);
        [$fout, $uit] = $this->tool('meta_nu_plaatsen', ['id' => $id]);
        $this->assertTrue($fout);
        $this->assertStringContainsString('niet (meer) in de wachtrij', $uit['fout']);

        [, $lijst] = $this->tool('meta_wachtrij');
        $this->assertSame('overgeslagen', $lijst['posts'][0]['status']);
    }
}
