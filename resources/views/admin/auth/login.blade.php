<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Connexion à l'administration — {{ config('app.name') }}</title>

    <x-favicon />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/shell.css') }}?v={{ filemtime(public_path('css/shell.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
</head>
<body class="admin-auth">
    <x-toasts />

    <main class="admin-auth-layout">
        <aside class="admin-auth-brand" aria-hidden="true">
            <img src="{{ \App\Models\Setting::brandUrl('mark') }}" alt="" class="admin-auth-mark" width="160" height="160">
            <div>
                <p class="admin-auth-quote">« Enfant des cieux, étoiles »</p>
                <p class="admin-auth-caption">{{ config('app.name') }} — Espace d'administration</p>
            </div>
        </aside>

        <section class="admin-auth-panel">
            <a href="{{ route('home') }}" class="admin-auth-back">
                <x-admin.icon name="arrow-left" />
                <span>Retour à la boutique</span>
            </a>

            <div class="admin-auth-form">
                <p class="admin-auth-eyebrow">Administration</p>
                <h1 class="page-title">Connexion</h1>
                <p class="page-subtitle">Réservé à l'équipe {{ config('app.name') }} : gestion du catalogue, des commandes et des paramètres.</p>

                @if($errors->any())
                    <div class="alert alert-error" role="alert" style="margin-top: 1.5rem;">
                        <x-admin.icon name="alert" />
                        <span>{{ $errors->first() }}</span>
                    </div>
                @elseif(session('info'))
                    <div class="alert alert-success" role="status" style="margin-top: 1.5rem;">
                        <span>{{ session('info') }}</span>
                    </div>
                @endif

                <form action="{{ route('login') }}" method="POST" class="stack" style="margin-top: 2rem; gap: 1.4rem;">
                    @csrf

                    <div class="field">
                        <label class="label" for="email">Adresse e-mail</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="input @error('email') is-invalid @enderror">
                    </div>

                    <div class="field">
                        <label class="label" for="password">Mot de passe</label>
                        <div class="admin-auth-password">
                            <input id="password" type="password" name="password" required autocomplete="current-password" class="input @error('password') is-invalid @enderror">
                            <button type="button" class="admin-auth-toggle" data-toggle-password aria-label="Afficher le mot de passe" aria-pressed="false">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>

                    <label class="admin-auth-remember">
                        <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                        <span>Rester connecté sur cet appareil</span>
                    </label>

                    <button type="submit" class="btn btn-primary btn-block" style="min-height: 46px;">Se connecter</button>
                </form>

                {{-- Même connexion Google que les clients : un membre de l'équipe passe ensuite par le code reçu par e-mail --}}
                @if(\App\Http\Controllers\GoogleAuthController::isEnabled())
                    <div class="admin-auth-divider" role="separator"><span>ou</span></div>
                    <a href="{{ route('auth.google') }}" class="btn btn-secondary btn-block" style="min-height: 46px; gap: .6rem;">
                        <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true">
                            <path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/>
                            <path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/>
                            <path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/>
                            <path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/>
                        </svg>
                        <span>Continuer avec Google</span>
                    </a>
                @endif

                <p class="admin-auth-help">Mot de passe oublié ? <a href="{{ route('password.request') }}" class="link">Réinitialisez-le par e-mail</a>.</p>
            </div>
        </section>
    </main>

    <script nonce="{{ Vite::cspNonce() }}">
        document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
            button.addEventListener('click', function () {
                var input = document.getElementById('password');
                var visible = input.type === 'text';
                input.type = visible ? 'password' : 'text';
                button.setAttribute('aria-pressed', visible ? 'false' : 'true');
                button.setAttribute('aria-label', visible ? 'Afficher le mot de passe' : 'Masquer le mot de passe');
            });
        });
    </script>
</body>
</html>
