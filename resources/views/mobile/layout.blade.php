<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Inventario')</title>
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/crud-entities.css') }}">
    <link rel="stylesheet" href="{{ asset('css/toast.css') }}">
    <link rel="stylesheet" href="{{ asset('css/facturas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/equipos.css') }}">
    <link rel="stylesheet" href="{{ asset('css/herramientas-materiales-shared.css') }}">
    @yield('styles')
    <link rel="stylesheet" href="{{ asset('css/mobile-qr.css') }}?v=20261024-3">
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body class="mobile-qr">
    <header class="topbar mobile-header">
        <div class="topbar-brand"><img src="{{ asset('storage/logo/logoTop.png') }}" class="app-logo" alt="Logo de la empresa"></div>
        <div class="mobile-header-actions">
            @if(request()->routeIs('mobile.vinculacionQr'))
                <a class="topbar-shortcut" href="{{ route('mobile.qr') }}"><span class="topbar-shortcut-icon">🏠</span> Inicio</a>
            @endif
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="logout-btn" type="submit">Cerrar sesión</button></form>
        </div>
    </header>
    <main class="mobile-content">@yield('content')</main>
    <script src="{{ asset('js/toast.js') }}"></script>
    @stack('scripts')
</body>
</html>
