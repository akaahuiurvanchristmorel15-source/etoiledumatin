<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompleteProfileController extends Controller
{
    /**
     * « Terminer mon inscription » : demandé une seule fois à un client créé avec Google.
     */
    public function show(Request $request): View|RedirectResponse
    {
        if (! $request->user()->needsToCompleteProfile()) {
            return redirect()->intended(route('library.index'));
        }

        return view('pages.auth.complete-profile', ['user' => $request->user()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->merge(['name' => trim(strip_tags((string) $request->input('name')))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 ().-]{8,20}$/'],
            'terms' => ['accepted'],
        ], [
            'phone.regex' => 'Saisissez un numéro de téléphone valide (8 à 20 chiffres).',
            'terms.accepted' => 'Vous devez accepter les conditions générales de vente pour créer votre compte.',
        ], [
            'name' => 'nom',
            'phone' => 'téléphone',
        ]);

        $user->forceFill([
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'terms_accepted_at' => now(),
        ])->save();

        AuditLog::log($user->id, 'profile_completed');

        return redirect()->intended(route('library.index'))->with('success', 'Votre compte est prêt. Bienvenue !');
    }
}
