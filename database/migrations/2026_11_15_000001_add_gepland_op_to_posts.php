<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Wanneer een post op LinkedIn ingepland staat (in UTC opgeslagen)
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->timestamp('gepland_op')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('gepland_op');
        });
    }
};
