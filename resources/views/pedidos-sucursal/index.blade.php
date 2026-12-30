@extends('layouts.dashboard')

@section('title', 'Pedidos de sucursales')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/envios-usuarios.css') }}">
@endsection

@section('content')
<div class="page-container pagina-envios">
    <header class="envios-header">
        <div>
            <h1>{{ auth()->user()->esSucursal() ? 'Mis pedidos' : 'Pedidos de sucursales' }}</h1>
            <p>{{ auth()->user()->esSucursal() ? 'Consultá el estado de tus solicitudes al Centro de Distribución.' : 'Bandeja de solicitudes enviadas al Centro de Distribución.' }}</p>
        </div>
        @if(auth()->user()->esSucursal())
            <a class="btn btn-primario" href="{{ route('pedidos-sucursal.create') }}">Nuevo pedido</a>
        @endif
    </header>

    @if(session('success') || session('error'))
        <div class="envio-pendiente @if(session('error')) envio-error @endif" role="{{ session('error') ? 'alert' : 'status' }}">
            {{ session('success') ?? session('error') }}
        </div>
    @endif

    <section class="envios-card envios-recientes">
        @if($pedidos->isEmpty())
            <div class="envios-empty">
                <h2>No hay pedidos</h2>
                <p>{{ auth()->user()->esSucursal() ? 'Cuando envíes una solicitud, aparecerá acá.' : 'Todavía no hay solicitudes de sucursales.' }}</p>
            </div>
        @else
            <div class="envios-tabla-wrap">
                <table class="tabla-equipos envios-tabla">
                    <thead>
                        <tr>
                            <th>Pedido</th>
                            @unless(auth()->user()->esSucursal())<th>Sucursal</th><th>Solicitó</th>@endunless
                            <th>Fecha</th>
                            <th>Ítems</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($pedidos as $pedido)
                        <tr>
                            <td><strong>{{ $pedido->numero }}</strong></td>
                            @unless(auth()->user()->esSucursal())
                                <td>{{ \App\Models\User::SUCURSALES[$pedido->sucursal_codigo] ?? $pedido->sucursal_codigo }}</td>
                                <td>{{ $pedido->solicitadoPor?->name }}</td>
                            @endunless
                            <td>{{ $pedido->created_at?->format('d/m/Y H:i') }}</td>
                            <td>{{ $pedido->detalles_count }}</td>
                            <td>{{ $pedido->estado }}</td>
                            <td><a class="btn btn-secundario role-two-allowed" href="{{ route('pedidos-sucursal.show', $pedido) }}">Ver pedido</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $pedidos->links() }}
        @endif
    </section>
</div>
@endsection
