<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EersteReactieTest extends TestCase
{
    use RefreshDatabase;

    public function test_eerste_reactie_via_api_en_dashboard(): void
    {
        config(['marketing.api_token' => 'api-sleutel-die-lang-genoeg-is-1234567890']);
        $id = $this->withToken('api-sleutel-die-lang-genoeg-is-1234567890')
            ->postJson('/api/posts', ['tekst' => 'Post', 'eerste_reactie' => 'Link: https://example.com'])->assertOk()->json('id');
        $this->assertSame('Link: https://example.com', Post::find($id)->eerste_reactie);

        $this->withToken('api-sleutel-die-lang-genoeg-is-1234567890')
            ->patchJson("/api/posts/{$id}", ['eerste_reactie' => 'Anders'])->assertOk();
        $this->withToken('api-sleutel-die-lang-genoeg-is-1234567890')
            ->getJson('/api/posts/recent')->assertJsonFragment(['eerste_reactie' => 'Anders']);

        $gebruiker = User::factory()->create();
        $this->actingAs($gebruiker)->get("/posts/{$id}")->assertOk()->assertSee('Kopieer reactie')->assertSee('Anders');
        $this->actingAs($gebruiker)->patch("/posts/{$id}", ['tekst' => 'Post', 'eerste_reactie' => 'Nieuw'])->assertRedirect();
        $this->assertSame('Nieuw', Post::find($id)->eerste_reactie);
    }
}
