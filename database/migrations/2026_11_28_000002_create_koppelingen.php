<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Koppelingen met LinkedIn en Meta. De sleutel staat versleuteld in de database.
        Schema::create('koppelingen', function (Blueprint $table) {
            $table->id();
            $table->string('dienst', 30)->unique();     // linkedin of meta
            $table->string('naam')->nullable();         // naam van het profiel of de Facebookpagina
            $table->string('urn')->nullable();          // urn:li:person:... of het id van de Facebookpagina
            $table->text('token');
            $table->string('scopes')->nullable();
            $table->json('extra')->nullable();          // bijvoorbeeld het Instagram-account bij een Facebookpagina
            $table->timestamp('verloopt_op')->nullable();
            $table->timestamps();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->boolean('automatisch')->default(false);   // plaatst het dashboard hem zelf op het geplande moment?
            $table->string('linkedin_urn')->nullable();       // urn:li:share:... of urn:li:ugcPost:...
            $table->text('fout')->nullable();                 // waarom plaatsen niet lukte
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['automatisch', 'linkedin_urn', 'fout']);
        });
        Schema::dropIfExists('koppelingen');
    }
};
