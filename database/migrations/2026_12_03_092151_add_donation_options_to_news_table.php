<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Option « Soutenir la conférence » : dons libres dans une fourchette (FCFA).
     */
    public function up(): void
    {
        Schema::table('news', function (Blueprint $table) {
            $table->boolean('donations_enabled')->default(false)->after('meeting_url');
            $table->unsignedInteger('donation_min')->nullable()->after('donations_enabled');
            $table->unsignedInteger('donation_max')->nullable()->after('donation_min');
        });
    }

    public function down(): void
    {
        Schema::table('news', function (Blueprint $table) {
            $table->dropColumn(['donations_enabled', 'donation_min', 'donation_max']);
        });
    }
};
