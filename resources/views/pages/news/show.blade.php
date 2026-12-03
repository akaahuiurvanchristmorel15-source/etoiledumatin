@extends('layouts.app')
@section('title', $article->title.' — Actualités '.config('app.name'))
@section('meta_description', Str::limit(strip_tags($article->excerpt), 160))
@section('canonical', route('news.show', $article->slug))
@section('og_type', 'article')
@section('og_image', $article->coverUrl())
@section('twitter_card', 'summary_large_image')

@push('structured-data')
    @php
        $structuredData = array_filter([
            '@context' => 'https://schema.org',
            '@type' => $article->event_date ? 'Event' : 'NewsArticle',
            ($article->event_date ? 'name' : 'headline') => $article->title,
            'description' => $article->excerpt,
            'image' => $article->coverUrl(),
            'url' => route('news.show', $article->slug),
            'datePublished' => $article->event_date ? null : $article->published_at->toAtomString(),
            'startDate' => $article->event_date?->toAtomString(),
            'eventAttendanceMode' => $article->event_date ? match (true) {
                $article->isOnline() && filled($article->location) => 'https://schema.org/MixedEventAttendanceMode',
                $article->isOnline() => 'https://schema.org/OnlineEventAttendanceMode',
                default => 'https://schema.org/OfflineEventAttendanceMode',
            } : null,
            'location' => $article->event_date ? (array_values(array_filter([
                $article->location ? ['@type' => 'Place', 'name' => $article->location, 'address' => $article->location] : null,
                $article->isOnline() ? ['@type' => 'VirtualLocation', 'url' => route('news.show', $article->slug)] : null,
            ])) ?: null) : null,
            'organizer' => $article->event_date ? ['@type' => 'Organization', 'name' => config('app.name'), 'url' => route('home')] : null,
            'publisher' => $article->event_date ? null : ['@type' => 'Organization', 'name' => config('app.name')],
        ]);
    @endphp
    <script type="application/ld+json">{!! json_encode($structuredData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endpush

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/news.css') }}?v={{ filemtime(public_path('css/news.css')) }}">
@endpush

@section('content')
    <div class="news">
        <article class="news-article">
            <a href="{{ route('news.index') }}" class="news-back">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
                Toutes les actualités
            </a>

            <header>
                <a href="{{ route('news.index', ['type' => $article->type->value]) }}" class="news-badge">{{ $article->type->label() }}</a>
                <h1 class="news-title">{{ $article->title }}</h1>
                <div class="news-article-meta">
                    <time datetime="{{ $article->published_at->toAtomString() }}">Publié le {{ $article->published_at->locale('fr')->translatedFormat('j F Y') }}</time>
                </div>
                <p class="news-article-lead">{{ $article->excerpt }}</p>
            </header>

            @if($article->cover_image)
                <figure class="news-article-cover">
                    <img src="{{ asset($article->cover_image) }}" alt="{{ $article->title }}">
                </figure>
            @endif

            @if($article->event_date || $article->location || $article->isOnline())
                <dl class="news-event-box">
                    @if($article->event_date)
                        <div>
                            <dt>Date</dt>
                            <dd><time datetime="{{ $article->event_date->toAtomString() }}">{{ Str::ucfirst($article->event_date->locale('fr')->translatedFormat('l j F Y')) }} à {{ $article->event_date->format('H\hi') }}</time></dd>
                        </div>
                    @endif
                    @if($article->location)
                        <div>
                            <dt>Lieu</dt>
                            <dd>{{ $article->location }}</dd>
                        </div>
                    @endif
                    @if($article->isOnline())
                        <div>
                            <dt>En ligne</dt>
                            <dd>Sur Google Meet</dd>
                        </div>
                    @endif
                </dl>
            @endif

            @if($article->isOnline())
                <div class="news-meeting">
                    @if($article->canStillBeJoined())
                        <p class="news-meeting-text">Cette conférence se déroule en ligne. Rejoignez-la depuis votre ordinateur ou votre téléphone, avec l'application Google Meet ou votre navigateur.</p>
                        <a href="{{ $article->meeting_url }}" class="news-meeting-cta" target="_blank" rel="noopener noreferrer">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="14" height="12" rx="2"/><polyline points="22 8 16 12 22 16 22 8"/></svg>
                            Rejoindre la conférence
                        </a>
                    @else
                        <p class="news-meeting-text">Cette conférence en ligne est terminée.</p>
                    @endif
                </div>
            @endif

            @if($article->acceptsDonations())
                @php
                    $suggestions = collect([$article->donation_min, (int) (round(($article->donation_min + $article->donation_max) / 2 / 500) * 500), $article->donation_max])
                        ->filter(fn (int $amount) => $amount >= $article->donation_min && $amount <= $article->donation_max)
                        ->unique()
                        ->values();
                    $donationErrors = $errors->getBag('donation');
                @endphp
                <section id="soutenir" class="news-donate" aria-labelledby="news-donate-title"
                         x-data="{ amount: @js((int) old('amount', $suggestions[1] ?? $article->donation_min)) }">
                    <h2 id="news-donate-title" class="news-donate-title">Soutenir la conférence</h2>
                    <p class="news-donate-text">Participez à l'organisation de cette conférence par un don de {{ number_format($article->donation_min, 0, ',', ' ') }} à {{ number_format($article->donation_max, 0, ',', ' ') }} FCFA, payé en toute sécurité par Mobile Money ou carte bancaire.</p>

                    @if($donationErrors->any())
                        <div class="news-donate-error" role="alert">{{ $donationErrors->first() }}</div>
                    @endif

                    <form action="{{ route('news.donate', $article->slug) }}" method="POST" class="news-donate-form" data-live-skip>
                        @csrf
                        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="pg-honeypot" aria-hidden="true">

                        <div class="news-donate-amounts" role="group" aria-label="Montants suggérés">
                            @foreach($suggestions as $suggestion)
                                <button type="button" class="news-donate-chip" :class="{ 'is-active': amount === {{ $suggestion }} }" x-on:click="amount = {{ $suggestion }}">{{ number_format($suggestion, 0, ',', ' ') }} F</button>
                            @endforeach
                        </div>

                        <label class="news-donate-field">
                            <span>Montant (FCFA)</span>
                            <input type="number" name="amount" x-model.number="amount" min="{{ $article->donation_min }}" max="{{ $article->donation_max }}" step="100" required inputmode="numeric">
                        </label>
                        <label class="news-donate-field">
                            <span>Votre nom <small>(facultatif)</small></span>
                            <input type="text" name="donor_name" value="{{ old('donor_name', auth()->user()?->name) }}" maxlength="120" autocomplete="name">
                        </label>
                        <label class="news-donate-field">
                            <span>Votre e-mail</span>
                            <input type="email" name="donor_email" value="{{ old('donor_email', auth()->user()?->email) }}" required maxlength="150" autocomplete="email">
                        </label>

                        <button type="submit" class="news-donate-submit">
                            Faire un don de <span x-text="new Intl.NumberFormat('fr-FR').format(amount || 0)">{{ number_format($suggestions[1] ?? $article->donation_min, 0, ',', ' ') }}</span> FCFA
                        </button>
                    </form>
                </section>
            @endif

            <div class="news-article-content">
                @foreach(preg_split('/\R{2,}/', trim($article->content)) as $paragraph)
                    <p>{!! nl2br(e($paragraph)) !!}</p>
                @endforeach
            </div>

            @if($article->book?->is_active)
                <a href="{{ route('catalog.show', $article->book->slug) }}" class="news-book">
                    <img src="{{ $article->book->cover_image ? asset($article->book->cover_image) : asset('images/books/fallback-book.jpg') }}" alt="" loading="lazy">
                    <span>
                        <span class="news-book-label">Le livre</span>
                        <span class="news-book-title">{{ $article->book->title }}</span>
                        <span class="news-book-author">{{ $article->book->author }}</span>
                    </span>
                    <span class="news-book-cta">Voir le livre</span>
                </a>
            @endif
        </article>

        @if($related->isNotEmpty())
            <section class="news-related" aria-labelledby="news-related-title">
                <h2 id="news-related-title" class="news-related-title">À lire aussi</h2>
                <ul class="news-grid">
                    @foreach($related as $item)
                        <li>@include('pages.news._card', ['item' => $item])</li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
