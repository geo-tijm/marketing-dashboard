<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // De eerste reactie onder een post (meestal de link), klaar om te kopiëren
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->text('eerste_reactie')->nullable()->after('tekst');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('eerste_reactie');
        });
    }
};
