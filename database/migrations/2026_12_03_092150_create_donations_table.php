<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dons faits pour soutenir une conférence, payés par Paystack.
     * Le titre de l'actualité est recopié : le don reste lisible si l'actualité est supprimée.
     */
    public function up(): void
    {
        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('news_id')->nullable()->constrained('news')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('news_title');
            $table->string('donor_name', 120)->nullable();
            $table->string('donor_email', 150);
            $table->unsignedInteger('amount');
            $table->string('currency', 3)->default('XOF');
            $table->string('reference', 100)->unique();
            $table->string('status', 20)->default('pending');
            $table->string('payment_method', 100)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['news_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donations');
    }
};
