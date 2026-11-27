<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // De sleutel van de authenticator-app, versleuteld met APP_KEY (zie de cast in User).
            $table->text('totp_geheim')->nullable();
            // De laatste tijdstap waarvan een code is gebruikt: dezelfde code werkt geen tweede keer.
            $table->unsignedBigInteger('totp_laatste_stap')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['totp_geheim', 'totp_laatste_stap']);
        });
    }
};
