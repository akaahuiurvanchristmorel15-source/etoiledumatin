<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProfileIsComplete
{
    /**
     * Pages accessibles avant d'avoir terminé l'inscription : la page à remplir, les textes à accepter,
     * la déconnexion, la confirmation d'e-mail et les appels techniques (webhook, SEO).
     */
    private const ALLOWED_ROUTES = [
        'account.complete',
        'account.complete.store',
        'legal.*',
        'logout',
        'verification.*',
        'auth.google*',
        'paystack.webhook',
        'seo.*',
    ];

    /**
     * Un client créé avec Google doit d'abord donner son téléphone et accepter les CGV.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->needsToCompleteProfile() || $request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Terminez votre inscription pour continuer.');
        }

        // La page demandée est retrouvée une fois l'inscription terminée
        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('account.complete');
    }
}
