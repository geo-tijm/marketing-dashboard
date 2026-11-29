<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Cijfers per geplaatste post en per kanaal: de laatste meting. Instagram en Facebook komen
    // vanzelf uit de Meta API; LinkedIn vul je zelf in (of Claude), tot de API van LinkedIn er is.
    public function up(): void
    {
        Schema::create('resultaten', function (Blueprint $table) {
            $table->id();
            $table->string('kanaal', 20);                           // linkedin, instagram, facebook
            $table->foreignId('post_id')->nullable()->constrained()->cascadeOnDelete();            // LinkedIn
            $table->foreignId('meta_post_id')->nullable()->constrained('meta_posts')->cascadeOnDelete(); // Instagram en Facebook
            $table->unsignedInteger('weergaven')->nullable();
            $table->unsignedInteger('bereik')->nullable();
            $table->unsignedInteger('likes')->nullable();
            $table->unsignedInteger('opmerkingen')->nullable();
            $table->unsignedInteger('gedeeld')->nullable();
            $table->unsignedInteger('bewaard')->nullable();
            $table->string('bron', 20)->default('api');              // api of handmatig
            $table->timestamp('gemeten_op')->nullable();
            $table->timestamps();
            $table->unique(['kanaal', 'post_id']);
            $table->unique(['kanaal', 'meta_post_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resultaten');
    }
};
