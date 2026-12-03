{{-- Icône d'onglet : celle envoyée dans Paramètres › Logo, sinon l'originale (avec ses versions .ico et iPhone) --}}
@if(\App\Models\Setting::hasCustomBrand('favicon'))
    <link rel="icon" type="image/png" href="{{ \App\Models\Setting::brandUrl('favicon') }}">
    <link rel="apple-touch-icon" href="{{ \App\Models\Setting::brandUrl('favicon') }}">
@else
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/brand/favicon.png') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=2">
@endif
