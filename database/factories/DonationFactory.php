<?php

namespace Database\Factories;

use App\Models\Donation;
use App\Models\News;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Donation>
 */
class DonationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'news_id' => News::factory(),
            'news_title' => fn (array $attributes) => News::find($attributes['news_id'])?->title ?? 'Conférence',
            'donor_name' => fake()->name(),
            'donor_email' => fake()->safeEmail(),
            'amount' => 5000,
            'currency' => 'XOF',
            'reference' => 'DON_'.Str::upper(Str::random(12)),
            'status' => 'pending',
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'paid',
            'payment_method' => 'mobile_money',
            'paid_at' => now(),
        ]);
    }
}
