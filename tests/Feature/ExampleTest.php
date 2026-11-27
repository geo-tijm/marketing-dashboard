<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_zonder_inloggen_naar_het_inlogscherm(): void
    {
        $this->get('/')->assertRedirect('/inloggen');
    }

    public function test_cron_zonder_ingestelde_sleutel_geeft_niets(): void
    {
        config(['marketing.cron_sleutel_hash' => null]);
        $this->get('/cron/meta/'.str_repeat('a', 32))->assertNotFound();
    }
}
