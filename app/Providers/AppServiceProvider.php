<?php

namespace App\Providers;

use App\Contracts\PaymentGatewayInterface;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use App\Services\Payment\PaystackPaymentGateway;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Nombre maximum de requêtes par seconde acceptées depuis une même adresse IP.
     */
    public const MAX_REQUESTS_PER_SECOND = 100;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            PaymentGatewayInterface::class,
            PaystackPaymentGateway::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Hébergements mutualisés (MySQL/MariaDB anciens) : index limités à 1000 octets, soit 191 caractères en utf8mb4
        Schema::defaultStringLength(191);

        $this->defineAdminAbilities();
        $this->applyShippingSettings();
        $this->applySiteName();
        $this->configureSecurity();

        View::composer('layouts.admin', function ($view): void {
            $view->with([
                'pendingReviewsCount' => Gate::allows('manage-reviews') ? Review::where('is_approved', false)->count() : 0,
                'outOfStockCount' => Gate::allows('manage-stock') ? Book::where('is_physical_available', true)->where('stock_physical', '<=', 0)->count() : 0,
            ]);
        });
    }

    /**
     * Droits du back-office : une autorisation par permission (config/permissions.php),
     * accordée selon le rôle du membre (Paramètres › Rôles et permissions). Le super administrateur a tous les droits.
     */
    protected function defineAdminAbilities(): void
    {
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);

        foreach (array_keys(config('permissions')) as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }
    }

    /**
     * Politique de mot de passe, limites de tentatives et e-mails de sécurité en français.
     */
    protected function configureSecurity(): void
    {
        // Liens, redirections et URL signées en HTTPS, même si le serveur reçoit la requête en clair derrière Cloudflare
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        // En production : 10 caractères, majuscules et minuscules, chiffres, et refus des mots de passe ayant fuité
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->mixedCase()->numbers()->uncompromised()
            : Password::min(8)->letters()->numbers());

        // Plafond appliqué à toutes les pages, par adresse IP : un robot ne peut pas saturer le site à lui seul.
        // Le webhook Paystack en est exempté pour ne jamais perdre une confirmation de paiement.
        RateLimiter::for('global', fn (Request $request) => $request->is('paystack/webhook')
            ? Limit::none()
            : Limit::perSecond(self::MAX_REQUESTS_PER_SECOND)->by($request->ip())->response(function (Request $request, array $headers) {
                AuditLog::logThrottled((string) $request->ip(), 900, null, 'rate_limited', ['path' => '/'.ltrim($request->path(), '/'), 'limit' => 'global']);

                return response('Trop de requêtes : veuillez patienter quelques secondes avant de réessayer.', 429, $headers);
            }));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by($request->ip()));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(3)->by($request->ip()));
        RateLimiter::for('reviews', fn (Request $request) => Limit::perMinutes(10, 3)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Retour de paiement : chaque appel interroge l'API Paystack
        RateLimiter::for('payment-callback', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        // Panier : assez large pour un achat normal, bloque les robots qui le remplissent en boucle
        RateLimiter::for('cart', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        // Fichiers (aperçu PDF, liens et téléchargements filigranés) : coûteux à produire et à aspirer en masse
        RateLimiter::for('downloads', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));

        // Écoute audio : le lecteur envoie plusieurs requêtes partielles par piste
        RateLimiter::for('audio-stream', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->id ?: $request->ip()));

        // Back-office : synthèse vocale facturée par OpenAI, invitations envoyées par e-mail, export lourd, mot de passe
        RateLimiter::for('speech-synthesis', fn (Request $request) => Limit::perHour(30)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('team-invites', fn (Request $request) => Limit::perHour(20)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(5)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(5)->by($request->user()?->id ?: $request->ip()));

        VerifyEmail::toMailUsing(fn (object $notifiable, string $url) => (new MailMessage)
            ->subject('Confirmez votre adresse e-mail — '.config('app.name'))
            ->greeting('Bienvenue sur '.config('app.name'))
            ->line('Merci pour votre inscription. Confirmez votre adresse e-mail pour sécuriser votre compte.')
            ->action('Confirmer mon adresse', $url)
            ->line('Ce lien expire dans 60 minutes. Si vous n\'êtes pas à l\'origine de cette inscription, ignorez ce message.'));

        ResetPassword::toMailUsing(fn (object $notifiable, string $token) => (new MailMessage)
            ->subject('Réinitialisation de votre mot de passe — '.config('app.name'))
            ->greeting('Bonjour')
            ->line('Vous avez demandé à réinitialiser le mot de passe de votre compte '.config('app.name').'.')
            ->action('Choisir un nouveau mot de passe', route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]))
            ->line('Ce lien expire dans '.config('auth.passwords.users.expire').' minutes et ne sert qu\'une fois. Si vous n\'avez rien demandé, aucune action n\'est nécessaire.'));
    }

    /**
     * Remplace les tarifs et délais de livraison par ceux saisis dans les paramètres.
     */
    /**
     * Nom du site saisi dans Paramètres › Logo : titres des pages, en-têtes, e-mails (expéditeur compris) et PDF.
     */
    protected function applySiteName(): void
    {
        try {
            $siteName = Setting::get('branding.site_name');
        } catch (QueryException) {
            $siteName = null;
        }

        $siteName = filled($siteName) ? $siteName : Setting::DEFAULT_SITE_NAME;

        config(['app.name' => $siteName, 'mail.from.name' => $siteName]);
    }

    protected function applyShippingSettings(): void
    {
        try {
            $settings = Setting::allValues();
        } catch (QueryException) {
            return;
        }

        foreach (array_keys(config('shipping.zones', [])) as $zone) {
            if (isset($settings["shipping.{$zone}.price"])) {
                config(["shipping.zones.{$zone}.price" => (int) $settings["shipping.{$zone}.price"]]);
            }

            if (isset($settings["shipping.{$zone}.delay"])) {
                config(["shipping.zones.{$zone}.delay" => $settings["shipping.{$zone}.delay"]]);
            }
        }
    }
}
