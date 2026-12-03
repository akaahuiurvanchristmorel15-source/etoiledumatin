<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected const CACHE_KEY = 'app_settings';

    protected $fillable = [
        'key',
        'value',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * Toutes les valeurs enregistrées, mises en cache.
     *
     * @return array<string, string|null>
     */
    public static function allValues(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => self::query()->pluck('value', 'key')->all());
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return self::allValues()[$key] ?? $default;
    }

    /**
     * Contenu modifiable du site (config/site.php), ou sa valeur par défaut tant qu'il n'a pas été saisi.
     */
    public static function content(string $name): string
    {
        return (string) (self::allValues()['content.'.$name] ?? config('site.content.'.$name.'.default', ''));
    }

    /**
     * Fichiers d'identité visuelle d'origine, remplaçables dans Paramètres › Logo :
     * le symbole (en-têtes, menus, factures), le logo complet (partages sur les réseaux) et l'icône d'onglet.
     */
    /**
     * Nom affiché tant qu'aucun autre n'est saisi dans Paramètres › Nom et logo (indépendant d'APP_NAME).
     */
    public const DEFAULT_SITE_NAME = 'NSOROMMA';

    public const BRAND_DEFAULTS = [
        'mark' => 'images/brand/nsoromma-mark.png',
        'logo' => 'images/brand/nsoromma-logo.png',
        'favicon' => 'images/brand/favicon.png',
    ];

    /**
     * Chemin public (relatif à public/) du fichier de marque : celui envoyé par l'équipe, ou l'original.
     */
    public static function brandAsset(string $name): string
    {
        return self::get('branding.'.$name) ?: self::BRAND_DEFAULTS[$name];
    }

    public static function brandUrl(string $name): string
    {
        return asset(self::brandAsset($name));
    }

    public static function hasCustomBrand(string $name): bool
    {
        return filled(self::get('branding.'.$name));
    }

    /**
     * Logo foncé (le symbole et le logo d'origine sont noirs) : éclairci en mode nuit pour rester visible.
     * Pour un fichier envoyé, la teinte est mesurée à l'envoi (Paramètres › Nom et logo).
     */
    public static function brandInvertsInDark(string $name): bool
    {
        if (! self::hasCustomBrand($name)) {
            return in_array($name, ['mark', 'logo'], true);
        }

        return self::get('branding.'.$name.'.dark') === '1';
    }

    /**
     * Classe à poser sur l'image du logo : css/theme-dark.css l'éclaircit en mode nuit.
     */
    public static function brandDarkClass(string $name): string
    {
        return self::brandInvertsInDark($name) ? 'brand-invert-dark' : '';
    }

    public static function put(string $key, ?string $value): void
    {
        self::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
