@extends('layouts.app')
@section('title', 'Terminer mon inscription — '.config('app.name'))
@section('robots', 'noindex, nofollow')
@section('meta_description', 'Indiquez votre téléphone et acceptez les conditions pour terminer la création de votre compte.')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages.css') }}?v={{ filemtime(public_path('css/pages.css')) }}">
@endpush

@section('content')
    <div class="pg">
        <div class="pg-auth">
            @include('pages.auth._brand')

            <div class="pg-auth-form">
                <p class="pg-eyebrow">Dernière étape</p>
                <h1 class="pg-title">Terminer mon inscription</h1>
                <p class="pg-subtitle">Vous êtes connecté avec Google ({{ $user->email }}). Il ne manque que votre téléphone, utile pour la livraison et le suivi de vos commandes.</p>

                <form action="{{ route('account.complete.store') }}" method="POST" class="pg-form" style="margin-top: 2rem;">
                    @csrf

                    <div class="pg-field">
                        <label class="pg-label" for="name">Nom complet</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="120" autocomplete="name" class="pg-input @error('name') is-invalid @enderror">
                        @error('name')<span class="pg-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="pg-field">
                        <label class="pg-label" for="phone">Téléphone</label>
                        <input id="phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" required autofocus maxlength="25" autocomplete="tel" placeholder="+225 07 00 00 00 00" class="pg-input @error('phone') is-invalid @enderror">
                        @error('phone')<span class="pg-error">{{ $message }}</span>@enderror
                    </div>

                    <label class="pg-checkbox">
                        <input type="checkbox" name="terms" value="1" required @checked(old('terms'))>
                        <span>J'accepte les <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener">conditions générales de vente</a> et la <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">politique de confidentialité</a> de {{ config('app.name') }}.</span>
                    </label>
                    @error('terms')<span class="pg-error">{{ $message }}</span>@enderror

                    <button type="submit" class="pg-btn pg-btn-block">
                        <span>Créer mon compte</span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                    </button>
                </form>

                <form action="{{ route('logout') }}" method="POST" class="pg-auth-switch">
                    @csrf
                    Ce n'est pas vous ? <button type="submit" class="pg-link" style="background: none; border: 0; padding: 0; font: inherit; cursor: pointer;">Se déconnecter</button>
                </form>
            </div>
        </div>
    </div>
@endsection
