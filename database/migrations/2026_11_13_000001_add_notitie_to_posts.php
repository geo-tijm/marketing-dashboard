<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Wat je moet nakijken voordat je post (feiten die Claude niet zeker weet)
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->text('notitie')->nullable()->after('tekst');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('notitie');
        });
    }
};
