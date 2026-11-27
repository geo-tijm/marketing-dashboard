<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Een idee voor een post dat nog niet geschreven kan of moet worden:
        // wacht tot iets af is, moet nog uitgezocht worden, of krijgt later een vervolg.
        Schema::create('ideeen', function (Blueprint $table) {
            $table->id();
            $table->string('ref')->nullable()->unique();
            $table->string('titel');
            $table->text('haak')->nullable();          // waarom dit interessant is voor LinkedIn
            $table->string('soort')->default('verhaal'); // verhaal, onderzoek, aankondiging, terugkoppeling, update
            $table->string('status')->default('wacht'); // wacht, klaar, uitgewerkt, vervallen
            $table->text('wacht_op')->nullable();      // wat er eerst moet gebeuren
            $table->date('opvolgen_op')->nullable();   // wanneer terugkoppelen of opnieuw kijken
            $table->text('notitie')->nullable();
            $table->foreignId('werk_item_id')->nullable()->constrained('werk_items')->nullOnDelete();
            $table->foreignId('post_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->timestamps();
        });

        // Foto's en video's die je zelf bij een werkregel zet (Snel toevoegen)
        Schema::create('bijlagen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('werk_item_id')->constrained('werk_items')->cascadeOnDelete();
            $table->string('pad');
            $table->string('soort')->default('afbeelding');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bijlagen');
        Schema::dropIfExists('ideeen');
    }
};
