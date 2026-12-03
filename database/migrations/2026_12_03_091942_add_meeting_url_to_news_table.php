<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lien Google Meet d'une conférence en ligne (option du type « Conférence »).
     */
    public function up(): void
    {
        Schema::table('news', function (Blueprint $table) {
            $table->string('meeting_url', 255)->nullable()->after('location');
        });
    }

    public function down(): void
    {
        Schema::table('news', function (Blueprint $table) {
            $table->dropColumn('meeting_url');
        });
    }
};
