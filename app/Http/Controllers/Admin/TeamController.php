<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Notifications\TeamInvitation;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class TeamController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.team', [
            'members' => User::where('role', '!=', 'customer')->whereHas('roleModel')->with('roleModel')->orderBy('name')->get(),
            'roles' => $this->assignableRoles(),
        ]);
    }

    /**
     * Ajoute un membre : crée son compte, ou donne accès à l'administration au compte lecteur qui utilise déjà cette adresse.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $validated = $request->validateWithBag('createMember', [
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:150'],
            'role' => ['required', Rule::in($this->assignableRoles()->pluck('slug'))],
            'password' => ['nullable', 'string', 'max:255', Password::defaults()],
            'send_invite' => ['boolean'],
        ], [], ['name' => 'nom', 'email' => 'e-mail', 'role' => 'rôle', 'password' => 'mot de passe provisoire']);

        // Comparaison sans tenir compte des majuscules : « Awa@Mail.com » et « awa@mail.com » sont le même compte
        $existing = User::whereRaw('lower(email) = ?', [$validated['email']])->first();

        if ($existing?->isStaff()) {
            throw ValidationException::withMessages(['email' => "{$existing->name} fait déjà partie de l'équipe : changez son rôle dans la liste."])->errorBag('createMember');
        }

        $sendInvite = $request->boolean('send_invite');

        if ($existing) {
            $existing->forceFill(['role' => $validated['role'], 'email_verified_at' => $existing->email_verified_at ?? now()])->save();

            AuditLog::log($request->user()->id, 'team_member_promoted', ['user_id' => $existing->id, 'role' => $existing->role]);

            $message = "Le compte existant de {$existing->name} a rejoint l'équipe ({$existing->roleLabel()}). Il se connecte avec son mot de passe habituel.";

            return $this->withInvitationResult($sendInvite ? $this->sendInvitation($existing, $request->user(), withPasswordLink: false) : null, $existing, $message);
        }

        // Avec une invitation, le membre choisit lui-même son mot de passe : le provisoire devient facultatif
        $missing = array_filter([
            'name' => blank($validated['name'] ?? null) ? 'Indiquez le nom du nouveau membre.' : null,
            'password' => blank($validated['password'] ?? null) && ! $sendInvite ? 'Choisissez ou générez un mot de passe provisoire, ou cochez « Envoyer un e-mail d\'invitation ».' : null,
        ]);

        if ($missing) {
            throw ValidationException::withMessages($missing)->errorBag('createMember');
        }

        $member = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'] ?? Str::password(40),
        ]);
        $member->forceFill(['role' => $validated['role'], 'email_verified_at' => now()])->save();

        AuditLog::log($request->user()->id, 'team_member_created', ['user_id' => $member->id, 'role' => $member->role]);

        $message = filled($validated['password'] ?? null)
            ? "{$member->name} a rejoint l'équipe ({$member->roleLabel()}). Connexion sur la page administration avec son e-mail et le mot de passe provisoire."
            : "{$member->name} a rejoint l'équipe ({$member->roleLabel()}).";

        return $this->withInvitationResult($sendInvite ? $this->sendInvitation($member, $request->user(), withPasswordLink: true) : null, $member, $message);
    }

    /**
     * Renvoie l'invitation d'un membre, avec un nouveau lien « choisir mon mot de passe » valable 7 jours.
     */
    public function resendInvitation(Request $request, User $member): RedirectResponse
    {
        $this->ensureMemberCanBeManaged($request, $member);

        return $this->withInvitationResult($this->sendInvitation($member, $request->user(), withPasswordLink: true), $member);
    }

    public function update(Request $request, User $member): RedirectResponse
    {
        $this->ensureMemberCanBeManaged($request, $member);

        $validated = $request->validate([
            'role' => ['required', Rule::in($this->assignableRoles()->pluck('slug'))],
        ]);

        $member->forceFill(['role' => $validated['role']])->save();

        AuditLog::log($request->user()->id, 'team_member_role_updated', ['user_id' => $member->id, 'role' => $member->role]);

        return back()->with('success', "{$member->name} est maintenant « {$member->refresh()->roleLabel()} ».");
    }

    public function destroy(Request $request, User $member): RedirectResponse
    {
        $this->ensureMemberCanBeManaged($request, $member);

        // Le compte est conservé (historique des commandes) mais perd l'accès au back-office.
        $member->forceFill(['role' => 'customer'])->save();

        AuditLog::log($request->user()->id, 'team_member_revoked', ['user_id' => $member->id]);

        return back()->with('success', "{$member->name} n'a plus accès à l'administration.");
    }

    /**
     * Rôles attribuables depuis l'équipe (le super administrateur ne l'est pas).
     *
     * @return Collection<int, Role>
     */
    protected function assignableRoles(): Collection
    {
        return Role::assignable()->orderBy('name')->get();
    }

    /**
     * Envoie l'e-mail d'invitation ; une messagerie mal configurée ne doit pas faire échouer l'ajout du membre.
     */
    protected function sendInvitation(User $member, User $inviter, bool $withPasswordLink): bool
    {
        $setPasswordUrl = $withPasswordLink
            ? URL::temporarySignedRoute('team.invitation', now()->addDays(TeamInvitation::VALID_DAYS), ['user' => $member->id])
            : null;

        try {
            $member->notify(new TeamInvitation($inviter->name, $member->roleLabel(), $setPasswordUrl));
        } catch (\Throwable $exception) {
            Log::warning('Invitation équipe non envoyée', ['user_id' => $member->id, 'error' => $exception->getMessage()]);

            return false;
        }

        AuditLog::log($inviter->id, 'team_invitation_sent', ['user_id' => $member->id]);

        return true;
    }

    /**
     * Message de retour selon le résultat de l'envoi (null : aucune invitation demandée).
     */
    protected function withInvitationResult(?bool $sent, User $member, ?string $message = null): RedirectResponse
    {
        $response = back();

        if ($sent === true) {
            return $response->with('success', trim(($message ?? '').' Une invitation a été envoyée à '.$member->email.'.'));
        }

        if ($sent === false) {
            $response = $response->with('error', 'L\'e-mail d\'invitation n\'a pas pu être envoyé à '.$member->email.' : vérifiez la configuration de la messagerie, puis cliquez sur « Renvoyer l\'invitation ».');
        }

        return $message ? $response->with('success', $message) : $response;
    }

    protected function ensureMemberCanBeManaged(Request $request, User $member): void
    {
        abort_if($member->is($request->user()), 403, 'Vous ne pouvez pas modifier votre propre rôle.');
        abort_if($member->isSuperAdmin(), 403, 'Le super administrateur ne peut pas être modifié.');
        abort_unless($member->isStaff(), 404);
    }
}
