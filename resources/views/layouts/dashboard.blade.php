<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>@yield('title', 'Inventario')</title>
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/crud-entities.css') }}">
    <link rel="stylesheet" href="{{ asset('css/toast.css') }}">
    <link rel="stylesheet" href="{{ asset('css/facturas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/equipos.css') }}">
<link rel="stylesheet" href="{{ asset('css/herramientas-materiales-shared.css') }}">
    <link rel="stylesheet" href="{{ asset('css/role-access.css') }}">
    @yield('styles')
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body class="{{ request()->boolean('window') ? 'window-embedded' : 'window-shell' }}" data-user-level="{{ auth()->user()?->nivel ?? 0 }}">

@if (request()->has('window'))
    <div class="embedded-page">
        @yield('content')
    </div>
@else
    <div class="app">
        <header class="topbar">
            <div class="topbar-left">
                <div class="topbar-brand">
                    <img src="{{ asset('storage/logo/logoTop.png') }}" class="app-logo" alt="Logo">
                </div>
            </div>

            <div class="topbar-right">
                <!-- FILA 1 -->
                <div class="topbar-row topbar-row-top">
                    <nav class="app-nav" aria-label="Navegación principal">
                        @if(auth()->user()?->nivel === 1)
                            <a class="app-nav-link" href="{{ route('equipos.index') }}">Equipos</a>
                            <a class="app-nav-link" href="{{ route('envios.index') }}">Remitos</a>
                            <a class="app-nav-link" href="{{ route('pedidos-sucursal.index') }}">Pedidos</a>
                        @else
                        <div class="app-menu">
                            <button type="button" class="app-menu-toggle" data-menu="general">
                                General <span class="app-menu-arrow">▾</span>
                            </button>
                            <div class="app-menu-panel" id="menu-general">
                                <div class="app-submenu">
                                    <button type="button" class="app-submenu-toggle">
                                        Gestión Equipos <span class="app-submenu-arrow">▸</span>
                                    </button>
                                    <div class="app-submenu-panel">
                                        <a href="{{ route('tipos.index') }}">Tipos</a>
                                        <a href="{{ route('marcas.index') }}">Marcas</a>
                                        <a href="{{ route('modelos.index') }}">Modelos</a>
                                        <a href="{{ route('atributosTiposEquipos.index') }}">Atributos de Tipos de Equipos</a>
                                        <a href="{{ route('lugares.equiposSector.index') }}">Gestión de Equipos por Sector</a>
                                        <a href="{{ route('equipos.index') }}">Equipos</a>
                                        <a href="{{ route('equipos.vinculacionQr') }}">Vinculación QR</a>
                                    </div>
                                </div>
                                <div class="app-submenu">
                                    <button type="button" class="app-submenu-toggle">
                                        Gestión Herramientas <span class="app-submenu-arrow">▸</span>
                                    </button>
                                    <div class="app-submenu-panel">
                                        <a href="{{ route('herramientas.familias.index') }}">Familias</a>
                                        <a href="{{ route('herramientas.marcas.index') }}">Marcas</a>
                                        <a href="{{ route('herramientas.modelos.index') }}">Modelos</a>
                                        <a href="{{ route('herramientas.index') }}">Herramientas</a>
                                    </div>
                                </div>
                                <div class="app-submenu">
                                    <button type="button" class="app-submenu-toggle">
                                        Gestión Materiales <span class="app-submenu-arrow">▸</span>
                                    </button>
                                    <div class="app-submenu-panel">
                                        <a href="{{ route('materiales.familias.index') }}">Familias</a>
                                        <a href="{{ route('materiales.tipificaciones.index') }}">Tipificación familias</a>
                                        <a href="{{ route('materiales.marcas.index') }}">Marcas</a>
                                        <a href="{{ route('materiales.modelos.index') }}">Modelos</a>
                                        <a href="{{ route('materiales.index') }}">Materiales</a>
                                    </div>
                                </div>
                                <a href="{{ route('historial.index') }}">Historial</a>
                            </div>
                        </div>

                        <div class="app-menu">
                            <button type="button" class="app-menu-toggle" data-menu="lugares">
                                Lugares <span class="app-menu-arrow">▾</span>
                            </button>
                            <div class="app-menu-panel" id="menu-lugares">
                                <a href="{{ route('ubicaciones.index') }}">Ubicaciones</a>
                                <a href="{{ route('sectores.index') }}">Sectores</a>
                                <a href="{{ route('puestos.index') }}">Puestos</a>
                                <a href="{{ route('lugares.equiposSector.index') }}">Gestión de Equipos por Sector</a>
                            </div>
                        </div>

                        <div class="app-menu">
                            <button type="button" class="app-menu-toggle" data-menu="operaciones">
                                Operaciones <span class="app-menu-arrow">▾</span>
                            </button>
                            <div class="app-menu-panel" id="menu-operaciones">
                                <a href="{{ route('incidencias.index') }}">Incidencias</a>
                                <a href="{{ route('partesTrabajo.index') }}">Partes de trabajo</a>
                                <a href="{{ route('personasTecnicos.index') }}">Técnicos</a>
                            </div>
                        </div>

                        <div class="app-menu">
                            <button type="button" class="app-menu-toggle" data-menu="comercial">
                                Comercial <span class="app-menu-arrow">▾</span>
                            </button>
                            <div class="app-menu-panel" id="menu-comercial">
                                <a href="{{ route('proveedores.index') }}">Proveedores</a>
                                <a href="{{ route('contactos.general') }}">Contactos</a>
                                @if(auth()->user()?->nivel === 3)
                                    <a href="{{ route('facturas.index') }}">Facturas</a>
                                @endif
                            </div>
                        </div>

                        @if(auth()->user()?->nivel === 3)
                            <a class="app-nav-link" href="{{ route('envios.index') }}">Remitos</a>
                            <a class="app-nav-link" href="{{ route('pedidos-sucursal.index') }}">Pedidos</a>
                            <a class="app-nav-link" href="{{ route('usuarios.index') }}">Usuarios</a>
                            @if((auth()->user()?->tipo_usuario ?? 'persona') === 'persona')
                                <a class="app-nav-link" href="{{ route('planillas.index') }}">Planillas</a>
                                <a class="app-nav-link" href="{{ route('qr-planchas.index') }}">Generar planchas QR</a>
                            @endif
                        @endif
                        @if(auth()->user()?->nivel === 2)
                            <a class="app-nav-link" href="{{ route('envios.index', ['vista' => 'recibidos']) }}">Remitos</a>
                            <a class="app-nav-link" href="{{ route('pedidos-sucursal.index') }}">Pedidos</a>
                        @endif
                        @endif
                    </nav>

                    @auth
                        <div class="topbar-actions">
                            <div class="dolar-ticker" id="dolarTicker" title="Cotización dólar oficial">
                                <span class="dolar-ticker-title">USD Oficial</span>
                                <span>Compra: $<strong id="dolarTickerCompra">—</strong></span>
                                <span>Venta: $<strong id="dolarTickerVenta">—</strong></span>
                                <span class="dolar-ticker-updated" id="dolarTickerUpdated">Actualizado: —</span>
                            </div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="logout-btn">Cerrar sesión</button>
                            </form>
                        </div>
                    @endauth
                </div>

                <!-- FILA 2 -->
                <div class="topbar-row topbar-row-bottom">
                    <nav class="topbar-shortcuts">
                        @if(auth()->user()?->nivel === 1)
                            <a href="{{ route('equipos.index') }}" class="topbar-shortcut">Equipos</a>
                            <a href="{{ route('envios.index') }}" class="topbar-shortcut">Remitos</a>
                        @else
                        <a href="{{ route('dashboard') }}" class="topbar-shortcut" data-home-link="true">
                            <span class="topbar-shortcut-icon">🏠</span>
                            Inicio
                        </a>
                        <a href="{{ route('equipos.index') }}" class="topbar-shortcut">
                            <span class="topbar-shortcut-icon">💻</span>
                            Equipos
                        </a>
                        <a href="{{ route('equipos.vinculacionQr') }}" class="topbar-shortcut">
                            <span class="topbar-shortcut-icon">📷</span>
                            Vinculación QR
                        </a>
                        @if(auth()->user()?->nivel === 3)
                            <a href="{{ route('facturas.index') }}" class="topbar-shortcut">
                                <span class="topbar-shortcut-icon">🧾</span>
                                Facturas
                            </a>
                            @if((auth()->user()?->tipo_usuario ?? 'persona') === 'persona')
                                <a href="{{ route('planillas.index') }}" class="topbar-shortcut">
                                    <span class="topbar-shortcut-icon">📋</span>
                                    Planillas
                                </a>
                                <a href="{{ route('qr-planchas.index') }}" class="topbar-shortcut">
                                    <span class="topbar-shortcut-icon">🔳</span>
                                    Planchas QR
                                </a>
                            @endif
                        @endif
                        <a href="{{ route('herramientas.index') }}" class="topbar-shortcut">
                            <span class="topbar-shortcut-icon">🧰</span>
                            Herramientas
                        </a>
                        <a href="{{ route('materiales.index') }}" class="topbar-shortcut">
                            <span class="topbar-shortcut-icon">📦</span>
                            Materiales
                        </a>
                        <a href="{{ route('proveedores.index') }}" class="topbar-shortcut">
                            <span class="topbar-shortcut-icon">🏢</span>
                            Proveedores
                        </a>
                        <a href="{{ route('incidencias.index') }}" class="topbar-shortcut">
                            <span class="topbar-shortcut-icon">🚨</span>
                            Incidencias
                        </a>
                        <a href="{{ route('ubicaciones.index') }}" class="topbar-shortcut">
                            <span class="topbar-shortcut-icon">📍</span>
                            Ubicaciones
                        </a>
                        @if(auth()->user()?->nivel === 2)
                            <a href="{{ route('contactos.general') }}" class="topbar-shortcut">Contactos</a>
                        @endif
                        <a href="{{ auth()->user()?->nivel === 2 ? route('envios.index', ['vista' => 'recibidos']) : route('envios.index') }}" class="topbar-shortcut">Remitos</a>
                        @endif
                    </nav>
                </div>
            </div>
        </header>

        <div class="main">
            <section class="content desktop-shell">
                <div
                    class="desktop-area"
                    id="desktopArea"
                    data-current-path="{{ request()->getPathInfo() }}"
                    data-current-title="@yield('title', 'Inventario')"
                    data-is-home="{{ request()->routeIs('dashboard') ? 'true' : 'false' }}"
                >
                    @yield('content')
                </div>
                <div class="taskbar" id="taskbar">
                    <div class="taskbar-windows" id="taskbarWindows"></div>
                </div>
            </section>
        </div>
    </div>
@endif

<script>
    window.__pendingToasts = window.__pendingToasts || [];
    @if(session('success'))
        window.__pendingToasts.push({ message: @json(session('success')), type: 'success' });
    @endif
    @if(session('error'))
        window.__pendingToasts.push({ message: @json(session('error')), type: 'error' });
    @endif
    @if(session('warning'))
        window.__pendingToasts.push({ message: @json(session('warning')), type: 'warning' });
    @endif
    @if($errors->any())
        window.__pendingToasts.push({
            message: @json($errors->first()),
            type: 'error'
        });
    @endif
</script>
@if(auth()->user()?->nivel === 3 && request()->routeIs('equipos.*', 'marcas.*', 'tipos.*', 'modelos.*', 'ubicaciones.*', 'sectores.*', 'lugares.equiposSector.*', 'facturas.*'))
    @include('partials.modales-entidades')
@endif

@if(session('equiposPorCrear'))
<div id="datos-equipos"
     data-equipos='@json(session("equiposPorCrear"))'
     data-factura='{{ session("idFactura") ?? 0 }}'
     data-proveedor='{{ session("idProveedor") ?? 0 }}'>
</div>
@endif



<script src="{{ asset('js/dashboard.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/toast.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/crud-common.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/input-limits.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/modal-keyboard.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/toolbar-accesskeys.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/dolar-cotizacion.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/equipos.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/facturas.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/marcas.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/tipos.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/modelos.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/herramientas-materiales-common.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/herramientas-materiales-main-factory.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/herramientas-materiales-catalogos-factory.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/herramientas-main.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/materiales-main.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/herramientas-catalogos-main.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/materiales-catalogos-main.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/atributos-tipos-equipos.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/proveedores.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/contactos.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/ubicaciones.js') }}?v={{ time() }}"></script>
<script src="{{ asset('js/sectores.js') }}?v={{ time() }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        (window.__pendingToasts || []).forEach(function(toast) {
            var mensaje = toast.message || 'Ocurrió un error';
            if (/already been taken/i.test(mensaje)) {
                mensaje = 'Ya existe un registro con esos datos.';
            }
            if (typeof mostrarToast === 'function') {
                mostrarToast(mensaje, toast.type || 'info');
            }
        });
        window.__pendingToasts = [];
    });
</script>
@stack('scripts')

</body>
</html>
