<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\BlockVisitorsDuringMaintenance;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Rules\NoEmbeddedCode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SettingsController extends Controller
{
    public function profile(Request $request): View
    {
        return view('admin.settings.profile', ['user' => $request->user()]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:25'],
        ]);

        $user->update($validated);

        AuditLog::log($user->id, 'profile_updated');

        return back()->with('success', 'Vos informations ont été enregistrées.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $request->user()->update(['password' => $validated['password']]);

        AuditLog::log($request->user()->id, 'password_changed');

        return back()->with('success', 'Votre mot de passe a été modifié.');
    }

    public function shipping(): View
    {
        Gate::authorize('manage-store');

        return view('admin.settings.shipping', ['zones' => config('shipping.zones')]);
    }

    public function updateShipping(Request $request): RedirectResponse
    {
        Gate::authorize('manage-store');

        $zoneKeys = array_keys(config('shipping.zones'));

        $rules = [];
        foreach ($zoneKeys as $zone) {
            $rules["zones.{$zone}.price"] = ['required', 'integer', 'min:0', 'max:1000000'];
            $rules["zones.{$zone}.delay"] = ['required', 'string', 'max:60'];
        }

        $validated = $request->validate($rules, [], ['zones.*.price' => 'tarif', 'zones.*.delay' => 'délai']);

        foreach ($zoneKeys as $zone) {
            Setting::put("shipping.{$zone}.price", (string) $validated['zones'][$zone]['price']);
            Setting::put("shipping.{$zone}.delay", $validated['zones'][$zone]['delay']);
        }

        AuditLog::log($request->user()->id, 'shipping_settings_updated');

        return back()->with('success', 'Les frais de livraison ont été mis à jour.');
    }

    public function content(): View
    {
        Gate::authorize('manage-store');

        return view('admin.settings.content', [
            'fields' => collect(config('site.content'))->groupBy('group', preserveKeys: true),
        ]);
    }

    public function updateContent(Request $request): RedirectResponse
    {
        Gate::authorize('manage-store');

        $fields = config('site.content');

        $validated = $request->validate(
            collect($fields)->map(fn (array $field) => $field['rules'])->all(),
            [],
            collect($fields)->map(fn (array $field) => mb_strtolower($field['label']))->all()
        );

        foreach (array_keys($fields) as $name) {
            Setting::put('content.'.$name, trim((string) ($validated[$name] ?? '')));
        }

        AuditLog::log($request->user()->id, 'site_content_updated');

        return back()->with('success', 'Les contenus du site ont été mis à jour.');
    }

    /**
     * Identité du site : nom, symbole, logo complet et icône d'onglet.
     */
    public function branding(): View
    {
        Gate::authorize('manage-store');

        return view('admin.settings.branding');
    }

    /**
     * Remplace (ou rétablit) les fichiers de marque ; l'ancien fichier envoyé est supprimé.
     */
    public function updateBranding(Request $request): RedirectResponse
    {
        Gate::authorize('manage-store');

        $image = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'extensions:png,jpg,jpeg,webp', new NoEmbeddedCode];

        $request->merge(['site_name' => trim(strip_tags((string) $request->input('site_name')))]);

        $request->validate([
            'site_name' => ['nullable', 'string', 'min:2', 'max:40', 'regex:/^[^<>{}]+$/u'],
            'mark' => [...$image, 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=4000,max_height=4000'],
            'logo' => [...$image, 'max:4096', 'dimensions:min_width=200,min_height=100,max_width=6000,max_height=6000'],
            'favicon' => ['nullable', 'image', 'mimes:png', 'extensions:png', 'max:512', 'dimensions:ratio=1,min_width=32,max_width=1024', new NoEmbeddedCode],
            'reset' => ['array'],
            'reset.*' => [Rule::in(array_keys(Setting::BRAND_DEFAULTS))],
        ], [
            'favicon.dimensions' => 'L\'icône d\'onglet doit être carrée, entre 32 et 1 024 pixels de côté.',
        ], [
            'site_name' => 'nom du site',
            'mark' => 'symbole',
            'logo' => 'logo complet',
            'favicon' => 'icône d\'onglet',
        ]);

        $changed = [];

        // Vide : le nom d'origine est rétabli
        $siteName = $request->input('site_name') ?: null;

        if ($siteName !== Setting::get('branding.site_name')) {
            Setting::put('branding.site_name', $siteName);
            $changed[] = 'site_name';

            $name = $siteName ?? Setting::DEFAULT_SITE_NAME;
            config(['app.name' => $name, 'mail.from.name' => $name]);
        }

        foreach (array_keys(Setting::BRAND_DEFAULTS) as $name) {
            $file = $request->file($name);
            $reset = in_array($name, $request->input('reset', []), true);

            if (! $file && ! $reset) {
                continue;
            }

            $previous = Setting::get('branding.'.$name);

            Setting::put('branding.'.$name, $file ? 'storage/'.$file->store('branding', 'public') : null);
            Setting::put('branding.'.$name.'.dark', $file && $this->isMostlyDark((string) $file->getRealPath()) ? '1' : null);

            if ($previous) {
                Storage::disk('public')->delete(Str::after($previous, 'storage/'));
            }

            $changed[] = $name;
        }

        if ($changed === []) {
            return back()->with('info', 'Aucune modification : le nom et le logo du site sont inchangés.');
        }

        AuditLog::log($request->user()->id, 'branding_updated', ['assets' => $changed]);

        return back()->with('success', 'Le nom et le logo du site ont été mis à jour.');
    }

    /**
     * Logo foncé ? Moyenne de luminosité des pixels visibles (la transparence est ignorée), sur un échantillon de la taille de l'image.
     * Un logo foncé est éclairci en mode nuit ; sans l'extension GD, on le laisse tel quel.
     */
    private function isMostlyDark(string $path): bool
    {
        if (! function_exists('imagecreatefromstring') || ! ($image = @imagecreatefromstring((string) file_get_contents($path)))) {
            return false;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $step = max(1, (int) floor(min($width, $height) / 48));
        $total = 0.0;
        $count = 0;

        for ($x = 0; $x < $width; $x += $step) {
            for ($y = 0; $y < $height; $y += $step) {
                $color = imagecolorsforindex($image, imagecolorat($image, $x, $y));

                // Pixels presque transparents : le fond du site apparaîtra à travers
                if ($color['alpha'] > 100) {
                    continue;
                }

                $total += (0.2126 * $color['red'] + 0.7152 * $color['green'] + 0.0722 * $color['blue']) / 255;
                $count++;
            }
        }

        imagedestroy($image);

        return $count > 0 && $total / $count < 0.4;
    }

    public function maintenance(): View
    {
        Gate::authorize('manage-store');

        return view('admin.settings.maintenance', [
            'isActive' => BlockVisitorsDuringMaintenance::isActive(),
            'maintenanceMessage' => Setting::get('maintenance.message'),
        ]);
    }

    /**
     * Active ou désactive le mode maintenance : seuls l'équipe et la connexion d'administration restent accessibles.
     */
    public function updateMaintenance(Request $request): RedirectResponse
    {
        Gate::authorize('manage-store');

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $isEnabled = (bool) $validated['enabled'];

        Setting::put('maintenance.enabled', $isEnabled ? '1' : '0');
        Setting::put('maintenance.message', trim((string) ($validated['message'] ?? '')));

        AuditLog::log($request->user()->id, $isEnabled ? 'maintenance_enabled' : 'maintenance_disabled');

        return back()->with('success', $isEnabled
            ? 'Mode maintenance activé : les visiteurs voient la page « Le site sera bientôt disponible ».'
            : 'Mode maintenance désactivé : le site est de nouveau ouvert à tous.');
    }
}
