<?php

namespace Tests\Feature;

use App\Enums\NewsType;
use App\Models\Donation;
use App\Models\News;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NewsConferenceOptionsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->manager = User::where('role', 'manager')->firstOrFail();
    }

    public function test_an_online_conference_shares_its_google_meet_link(): void
    {
        $this->actingAs($this->manager)
            ->post(route('admin.news.store'), $this->conferencePayload([
                'is_online' => '1',
                'meeting_url' => 'https://meet.google.com/abc-defg-hij',
            ]))
            ->assertSessionHasNoErrors();

        $article = News::where('title', 'Conférence en ligne')->firstOrFail();
        $this->assertSame('https://meet.google.com/abc-defg-hij', $article->meeting_url);

        $this->get(route('news.show', $article->slug))
            ->assertOk()
            ->assertSee('Rejoindre la conférence')
            ->assertSee('href="https://meet.google.com/abc-defg-hij"', false)
            ->assertSee('OnlineEventAttendanceMode', false);
    }

    public function test_the_meeting_link_must_be_a_google_meet_link(): void
    {
        foreach (['', 'https://evil.example/meet.google.com/abc', 'http://meet.google.com/abc-defg-hij', 'javascript:alert(1)'] as $link) {
            $this->actingAs($this->manager)
                ->post(route('admin.news.store'), $this->conferencePayload(['is_online' => '1', 'meeting_url' => $link]))
                ->assertSessionHasErrors('meeting_url');
        }

        $this->assertDatabaseMissing('news', ['title' => 'Conférence en ligne']);
    }

    public function test_conference_options_are_dropped_for_other_types(): void
    {
        $this->actingAs($this->manager)
            ->post(route('admin.news.store'), $this->conferencePayload([
                'type' => NewsType::Event->value,
                'is_online' => '1',
                'meeting_url' => 'https://evil.example',
                'donations_enabled' => '1',
            ]))
            ->assertSessionHasNoErrors();

        $article = News::where('title', 'Conférence en ligne')->firstOrFail();
        $this->assertNull($article->meeting_url);
        $this->assertFalse($article->donations_enabled);
    }

    public function test_the_meeting_link_disappears_once_the_conference_is_over(): void
    {
        $article = News::factory()->create([
            'type' => NewsType::Conference,
            'event_date' => now()->subDay(),
            'meeting_url' => 'https://meet.google.com/abc-defg-hij',
        ]);

        $this->get(route('news.show', $article->slug))
            ->assertOk()
            ->assertSee('Cette conférence en ligne est terminée.')
            ->assertDontSee('meet.google.com/abc-defg-hij', false);
    }

    public function test_donation_range_is_required_and_consistent(): void
    {
        $this->actingAs($this->manager)
            ->post(route('admin.news.store'), $this->conferencePayload([
                'donations_enabled' => '1',
                'donation_min' => '10000',
                'donation_max' => '1000',
            ]))
            ->assertSessionHasErrors('donation_max');
    }

    public function test_a_visitor_supports_the_conference_with_a_donation_in_the_range(): void
    {
        $article = $this->conferenceAcceptingDonations();

        $this->get(route('news.show', $article->slug))
            ->assertOk()
            ->assertSee('Soutenir la conférence')
            ->assertSee('5 500 F');

        // Mode simulation (pas de vraie clé Paystack) : le donateur revient directement, le don est validé
        $response = $this->post(route('news.donate', $article->slug), ['amount' => 2500, 'donor_name' => 'Awa', 'donor_email' => 'awa@test.ci']);
        $donation = Donation::firstOrFail();
        $response->assertRedirect(route('donations.callback', ['reference' => $donation->reference]));

        $this->get(route('donations.callback', ['reference' => $donation->reference]))
            ->assertRedirect(route('news.show', $article->slug).'#soutenir')
            ->assertSessionHas('success', 'Merci pour votre soutien de 2 500 FCFA !');

        $this->assertTrue($donation->fresh()->isPaid());
        $this->assertSame('Conférence en ligne', $donation->news_title);
    }

    public function test_donations_outside_the_range_are_refused(): void
    {
        $article = $this->conferenceAcceptingDonations();

        foreach ([500, 20000, 'beaucoup'] as $amount) {
            $this->post(route('news.donate', $article->slug), ['amount' => $amount, 'donor_email' => 'awa@test.ci'])
                ->assertSessionHasErrorsIn('donation', 'amount');
        }

        $this->assertDatabaseCount('donations', 0);
    }

    public function test_donations_are_refused_when_the_option_is_off(): void
    {
        $article = News::factory()->create(['type' => NewsType::Conference]);

        $this->post(route('news.donate', $article->slug), ['amount' => 2000, 'donor_email' => 'awa@test.ci'])->assertNotFound();
    }

    public function test_a_real_donation_is_only_validated_when_paystack_confirms_the_full_amount(): void
    {
        config(['paystack.secret_key' => 'sk_test_0123456789abcdef']);
        $donation = Donation::factory()->for($this->conferenceAcceptingDonations())->create(['amount' => 5000]);

        Http::fake(['*/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'amount' => 1000 * 100, 'currency' => 'XOF', 'channel' => 'mobile_money']])]);

        $this->get(route('donations.callback', ['reference' => $donation->reference]))->assertSessionHas('error');
        $this->assertFalse($donation->fresh()->isPaid());
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment_amount_mismatch']);
    }

    public function test_the_signed_webhook_validates_a_donation(): void
    {
        config(['paystack.secret_key' => 'sk_test_0123456789abcdef']);
        $donation = Donation::factory()->for($this->conferenceAcceptingDonations())->create(['amount' => 5000]);

        $payload = json_encode(['event' => 'charge.success', 'data' => ['reference' => $donation->reference, 'amount' => 5000 * 100, 'currency' => 'XOF', 'channel' => 'card']]);

        $this->call('POST', route('paystack.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, 'sk_test_0123456789abcdef'),
        ], $payload)->assertOk();

        $this->assertTrue($donation->fresh()->isPaid());
        $this->assertSame('card', $donation->fresh()->payment_method);
    }

    private function conferenceAcceptingDonations(): News
    {
        return News::factory()->create([
            'title' => 'Conférence en ligne',
            'type' => NewsType::Conference,
            'donations_enabled' => true,
            'donation_min' => 1000,
            'donation_max' => 10000,
        ]);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function conferencePayload(array $overrides = []): array
    {
        return [
            'title' => 'Conférence en ligne',
            'type' => NewsType::Conference->value,
            'excerpt' => 'Une conférence ouverte à tous.',
            'content' => 'Présentation de la conférence.',
            'event_date' => now()->addWeek()->format('Y-m-d\TH:i'),
            'is_published' => '1',
            ...$overrides,
        ];
    }
}
