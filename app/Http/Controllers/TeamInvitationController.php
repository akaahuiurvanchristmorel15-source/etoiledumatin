<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;

class TeamInvitationController extends Controller
{
    /**
     * Lien de l'e-mail d'invitation (signé, valable 7 jours) : ouvre le formulaire « nouveau mot de passe ».
     * Le jeton de réinitialisation n'est créé qu'au clic : il reste court (30 min) alors que l'invitation dure une semaine.
     */
    public function __invoke(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);

        // Le formulaire de nouveau mot de passe est réservé aux visiteurs déconnectés
        if (Auth::check()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('password.reset', [
            'token' => Password::createToken($user),
            'email' => $user->email,
        ]);
    }
}
