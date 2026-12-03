<?php

namespace App\Http\Controllers;

use App\Contracts\PaymentGatewayInterface;
use App\Models\AuditLog;
use App\Models\Donation;
use App\Models\News;
use App\Services\DonationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DonationController extends Controller
{
    /**
     * « Soutenir la conférence » : le don est enregistré en attente puis réglé sur Paystack.
     */
    public function store(Request $request, string $slug, PaymentGatewayInterface $paymentGateway): RedirectResponse
    {
        $news = News::published()->where('slug', $slug)->firstOrFail();

        abort_unless($news->acceptsDonations(), 404);

        $request->merge(['donor_name' => trim(strip_tags((string) $request->input('donor_name'))) ?: null]);

        $validated = $request->validateWithBag('donation', [
            'website' => ['prohibited'],
            'amount' => ['required', 'integer', 'min:'.$news->donation_min, 'max:'.$news->donation_max],
            'donor_name' => ['nullable', 'string', 'min:2', 'max:120'],
            'donor_email' => ['required', 'email:rfc', 'max:150'],
        ], [
            'amount.min' => 'Le don doit être compris entre '.$this->money($news->donation_min).' et '.$this->money($news->donation_max).'.',
            'amount.max' => 'Le don doit être compris entre '.$this->money($news->donation_min).' et '.$this->money($news->donation_max).'.',
        ], [
            'amount' => 'montant',
            'donor_name' => 'nom',
            'donor_email' => 'e-mail',
        ]);

        $donation = Donation::create([
            'news_id' => $news->id,
            'user_id' => $request->user()?->id,
            'news_title' => $news->title,
            'donor_name' => $validated['donor_name'] ?? null,
            'donor_email' => $validated['donor_email'],
            'amount' => (int) $validated['amount'],
            'currency' => 'XOF',
            'reference' => DonationService::REFERENCE_PREFIX.Str::upper(Str::random(16)),
        ]);

        try {
            $payment = $paymentGateway->initializeDonation($donation, route('donations.callback'));
        } catch (\Throwable $exception) {
            Log::error('Initialisation du don impossible', ['donation_id' => $donation->id, 'message' => $exception->getMessage()]);
            $donation->update(['status' => 'failed']);

            return back()->withInput()->with('error', 'Le service de paiement est momentanément indisponible. Réessayez dans quelques instants.');
        }

        return redirect()->away($payment['authorization_url']);
    }

    /**
     * Retour de Paystack : le don n'est validé qu'après vérification du montant et de la devise auprès de Paystack.
     */
    public function callback(Request $request, PaymentGatewayInterface $paymentGateway, DonationService $donations): RedirectResponse
    {
        $reference = $this->queryText($request, 'reference', 100) ?: $this->queryText($request, 'trxref', 100);
        $donation = $reference ? Donation::where('reference', $reference)->first() : null;

        abort_unless($donation, 404);

        $backToNews = $donation->news ? route('news.show', $donation->news->slug).'#soutenir' : route('news.index');

        if (! $donation->isPaid()) {
            if ($paymentGateway->isSimulationEnabled()) {
                $donations->complete($donation, 'paystack_sandbox');
            } else {
                $verification = $paymentGateway->verifyTransaction($reference);

                if ($verification['success'] && $verification['amount'] >= $donation->amount) {
                    $donations->complete($donation, $verification['raw_data']['channel'] ?? 'paystack');
                } elseif ($verification['success']) {
                    AuditLog::log($donation->user_id, 'payment_amount_mismatch', [
                        'donation_reference' => $donation->reference,
                        'expected' => $donation->amount,
                        'received' => $verification['amount'],
                    ]);
                }
            }
        }

        if (! $donation->fresh()->isPaid()) {
            return redirect()->to($backToNews)->with('error', 'Le don n\'a pas pu être confirmé. Aucun montant n\'a été validé : vous pouvez réessayer.');
        }

        return redirect()->to($backToNews)->with('success', 'Merci pour votre soutien de '.$this->money($donation->amount).' !');
    }

    private function money(?int $amount): string
    {
        return number_format((int) $amount, 0, ',', ' ').' FCFA';
    }
}
