<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Naam, huisstijl en schrijfregels: wat per gebruiker verschilt, staat hier en niet in de code.
    public function up(): void
    {
        Schema::create('instellingen', function (Blueprint $table) {
            $table->string('sleutel')->primary();
            $table->text('waarde')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instellingen');
    }
};
