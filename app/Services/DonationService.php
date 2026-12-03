<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Donation;
use Illuminate\Support\Facades\DB;

class DonationService
{
    /**
     * Préfixe des références Paystack des dons : le webhook les distingue ainsi des commandes.
     */
    public const REFERENCE_PREFIX = 'DON_';

    /**
     * Enregistre le don comme payé, une seule fois même si le retour du donateur et le webhook arrivent ensemble.
     */
    public function complete(Donation $donation, string $paymentMethod): void
    {
        DB::transaction(function () use ($donation, $paymentMethod) {
            $locked = Donation::whereKey($donation->id)->lockForUpdate()->firstOrFail();

            if ($locked->isPaid()) {
                return;
            }

            $locked->update([
                'status' => 'paid',
                'payment_method' => $paymentMethod,
                'paid_at' => now(),
            ]);

            AuditLog::log($locked->user_id, 'donation_paid', [
                'donation_id' => $locked->id,
                'news_title' => $locked->news_title,
                'amount' => $locked->amount,
                'reference' => $locked->reference,
            ]);
        });

        $donation->refresh();
    }
}
