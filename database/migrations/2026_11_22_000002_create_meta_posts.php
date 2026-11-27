<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Instagram en Facebook: los van de LinkedIn-posts. Claude
    // houdt de wachtrij vol, het dashboard plaatst zelf op het geplande moment.
    public function up(): void
    {
        Schema::create('meta_posts', function (Blueprint $table) {
            $table->id();
            $table->string('ref')->nullable()->unique();
            $table->string('onderwerp');
            $table->text('tekst');
            $table->string('soort', 20)->default('afbeelding'); // afbeelding, carrousel, reel
            $table->boolean('instagram')->default(true);
            $table->boolean('facebook')->default(true);
            $table->timestamp('gepland_op')->nullable()->index();
            $table->string('status', 20)->default('wachtrij'); // wachtrij, bezig, geplaatst, overgeslagen, mislukt
            $table->string('ig_id')->nullable();
            $table->string('ig_url')->nullable();
            $table->string('fb_id')->nullable();
            $table->string('fb_url')->nullable();
            $table->text('fout')->nullable();
            $table->timestamp('geplaatst_op')->nullable();
            $table->timestamps();
        });

        Schema::create('meta_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meta_post_id')->constrained('meta_posts')->cascadeOnDelete();
            $table->string('pad');
            $table->string('soort', 20); // afbeelding, video
            $table->string('sleutel', 40)->unique(); // voor de openbare link die Meta ophaalt
            $table->unsignedInteger('volgorde')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_media');
        Schema::dropIfExists('meta_posts');
    }
};
