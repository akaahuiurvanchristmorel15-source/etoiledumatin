<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Date d'acceptation des CGV : un compte créé avec Google doit terminer son inscription (téléphone + CGV).
     * Les comptes déjà inscrits par le formulaire (qui exigeait les CGV) sont considérés comme les ayant acceptées.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('terms_accepted_at')->nullable()->after('email_verified_at');
        });

        DB::table('users')
            ->whereNull('google_id')
            ->whereNotNull('phone')
            ->update(['terms_accepted_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('terms_accepted_at');
        });
    }
};
