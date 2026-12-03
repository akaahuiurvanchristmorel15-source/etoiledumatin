@extends('layouts.admin')
@section('title', 'Paramètres · Nom et logo')

@php
    $assets = [
        'mark' => [
            'label' => 'Symbole',
            'where' => 'En-tête et menu du site, pied de page, administration, pages de connexion, factures PDF.',
            'help' => 'PNG transparent conseillé, carré · 64 à 4 000 px · 2 Mo max. JPG et WebP acceptés (les factures gardent alors le symbole d\'origine).',
            'accept' => 'image/png,image/jpeg,image/webp',
        ],
        'logo' => [
            'label' => 'Logo complet',
            'where' => 'Aperçu affiché quand une page du site est partagée (WhatsApp, Facebook…), fiche Google, actualités sans image.',
            'help' => 'PNG, JPG ou WebP · au moins 200 × 100 px · 4 Mo max.',
            'accept' => 'image/png,image/jpeg,image/webp',
        ],
        'favicon' => [
            'label' => 'Icône d\'onglet',
            'where' => 'Petite image à côté du titre, dans l\'onglet du navigateur et les favoris.',
            'help' => 'PNG carré · 32 à 1 024 px (512 × 512 conseillé) · 512 Ko max.',
            'accept' => 'image/png',
        ],
    ];
@endphp

@section('content')
    @include('admin.settings._tabs')

    <form action="{{ route('admin.settings.branding.update') }}" method="POST" enctype="multipart/form-data" class="card">
        @csrf
        @method('PUT')

        <div class="card-header">
            <div>
                <h2 class="card-title">Nom et logo du site</h2>
                <p class="card-subtitle">Ils remplacent l'existant partout où il apparaît, dès l'enregistrement. Seuls les fichiers choisis sont modifiés.</p>
            </div>
        </div>

        <div class="card-body">
            <div class="field" style="margin-bottom: 1.25rem; padding-bottom: 1.25rem; border-bottom: 1px solid var(--line, #DEDCD5);">
                <label class="label" for="site_name">Nom du site</label>
                <p class="help" style="margin-top: 0;">Titres des onglets, en-tête et pied de page, e-mails envoyés aux clients et à l'équipe, factures et PDF.</p>
                <input type="text" id="site_name" name="site_name" value="{{ old('site_name', \App\Models\Setting::get('branding.site_name')) }}" maxlength="40" placeholder="{{ \App\Models\Setting::DEFAULT_SITE_NAME }}" class="input @error('site_name') is-invalid @enderror" style="width: 100%; max-width: 420px;">
                <p class="help">40 caractères au plus. Laissez vide pour garder « {{ \App\Models\Setting::DEFAULT_SITE_NAME }} ».</p>
                @error('site_name')<p class="error">{{ $message }}</p>@enderror
            </div>

            @foreach($assets as $name => $asset)
                @php $isCustom = \App\Models\Setting::hasCustomBrand($name); @endphp
                <div style="display: flex; flex-wrap: wrap; gap: 1rem 1.25rem; align-items: flex-start; {{ $loop->first ? '' : 'margin-top: 1.25rem; padding-top: 1.25rem; border-top: 1px solid var(--line, #DEDCD5);' }}">
                    <div style="flex: 0 0 96px; width: 96px; height: 96px; border: 1px solid var(--line, #DEDCD5); border-radius: 10px; display: grid; place-items: center; background: #fff; overflow: hidden;">
                        <img src="{{ \App\Models\Setting::brandUrl($name) }}" alt="{{ $asset['label'] }} actuel" style="max-width: 76px; max-height: 76px; object-fit: contain;">
                    </div>
                    <div style="flex: 1 1 260px; min-width: 0;">
                        <label class="label" for="brand_{{ $name }}">
                            {{ $asset['label'] }}
                            <span class="badge {{ $isCustom ? 'badge-accent' : '' }}" style="margin-left: .35rem;">{{ $isCustom ? 'Personnalisé' : 'D\'origine' }}</span>
                        </label>
                        <p class="help" style="margin-top: 0;">{{ $asset['where'] }}</p>
                        @if($name !== 'favicon' && \App\Models\Setting::brandInvertsInDark($name))
                            <p class="help" style="margin-top: 0;">Logo foncé : il est éclairci automatiquement quand le site est en mode nuit.</p>
                        @endif
                        <input type="file" id="brand_{{ $name }}" name="{{ $name }}" accept="{{ $asset['accept'] }}" class="input @error($name) is-invalid @enderror" style="width: 100%; max-width: 100%;">
                        <p class="help">{{ $asset['help'] }}</p>
                        @error($name)<p class="error">{{ $message }}</p>@enderror

                        @if($isCustom)
                            <label class="check" style="margin-top: .5rem;">
                                <input type="checkbox" name="reset[]" value="{{ $name }}">
                                <span><span class="check-title">Revenir au {{ mb_strtolower($asset['label']) }} d'origine</span></span>
                            </label>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card-footer">
            <button type="submit" class="btn btn-primary">Enregistrer le logo</button>
        </div>
    </form>
@endsection
