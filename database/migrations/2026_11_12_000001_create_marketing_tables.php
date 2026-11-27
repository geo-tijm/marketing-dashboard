<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wat je hebt gedaan, één regel per ding. Komt van Claude
        // (Claude-gesprekken en git) of uit "Snel toevoegen".
        Schema::create('werk_items', function (Blueprint $table) {
            $table->id();
            $table->date('datum');
            $table->string('project')->nullable();
            $table->string('titel');
            $table->text('samenvatting')->nullable();
            $table->string('bron', 20);              // claude, git, handmatig
            $table->string('bron_ref')->nullable()->unique(); // voorkomt dubbelen bij opnieuw draaien
            $table->boolean('verwerkt')->default(false);      // handmatige regels: al door Claude opgepakt?
            $table->timestamps();
            $table->index('datum');
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('werk_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ref')->nullable()->unique(); // sleutel van Claude, voorkomt dubbele posts
            $table->string('kanaal', 20)->default('linkedin');
            $table->string('haak')->nullable();      // korte interne titel
            $table->text('tekst');
            $table->string('status', 20)->default('concept'); // concept, goedgekeurd, gepost, afgewezen
            $table->timestamp('gepost_op')->nullable();
            $table->string('extern_url')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->string('pad');
            $table->string('soort', 20)->default('afbeelding'); // afbeelding, video
            $table->unsignedSmallInteger('volgorde')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('werk_items');
    }
};
