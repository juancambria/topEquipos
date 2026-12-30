@extends('layouts.dashboard')

@section('title', 'Pedido ' . $pedido->numero)

@section('styles')
<link rel="stylesheet" href="{{ asset('css/envios-usuarios.css') }}">
@endsection

@section('content')
<div class="page-container pagina-envios">
    <header class="envios-header">
        <div>
            <h1>Pedido {{ $pedido->numero }}</h1>
            <p>
                @unless(auth()->user()->esSucursal())
                    {{ \App\Models\User::SUCURSALES[$pedido->sucursal_codigo] ?? $pedido->sucursal_codigo }} ·
                @endunless
                Solicitado por {{ $pedido->solicitadoPor?->name }} · {{ $pedido->created_at?->format('d/m/Y H:i') }}
            </p>
        </div>
        <a class="btn btn-secundario role-two-allowed" href="{{ route('pedidos-sucursal.index') }}">Volver a pedidos</a>
    </header>

    @if(session('success') || session('error'))
        <div class="envio-pendiente @if(session('error')) envio-error @endif" role="{{ session('error') ? 'alert' : 'status' }}">
            {{ session('success') ?? session('error') }}
        </div>
    @endif

    <section class="envios-card">
        <div class="envios-card-heading">
            <div><h2>Estado: {{ $pedido->estado }}</h2></div>
            @if($pedido->revisadoPor)
                <small>Revisado por {{ $pedido->revisadoPor->name }} el {{ $pedido->revisado_at?->format('d/m/Y H:i') }}</small>
            @endif
        </div>
        @if($pedido->observacion)<p><strong>Observaciones:</strong> {{ $pedido->observacion }}</p>@endif
        @if($pedido->respuesta_centro)<p><strong>Respuesta del Centro:</strong> {{ $pedido->respuesta_centro }}</p>@endif

        @if(!auth()->user()->esSucursal() && auth()->user()->nivel !== 2 && $pedido->estado === \App\Models\PedidoSucursal::ESTADO_PENDIENTE)
            <form method="POST" action="{{ route('pedidos-sucursal.resolver', $pedido) }}" id="resolverPedidoForm">
                @csrf
                <div class="envios-tabla-wrap">
                    <table class="tabla-equipos envios-tabla">
                        <thead><tr><th>Envío</th><th>Tipo</th><th>Sector</th><th>Descripción</th><th>Cantidad</th><th>Motivo del pedido</th><th>Razón</th><th>Aprobar cantidad</th><th>Respuesta por ítem</th></tr></thead>
                        <tbody>
                        @foreach($pedido->detalles as $detalle)
                            <tr>
                                <td>{{ ucfirst(str_replace('_', ' ', $detalle->envio_tipo ?? 'sin_especificar')) }}</td>
                                <td>{{ $detalle->tipo_solicitado }}</td>
                                <td>{{ $detalle->para_utilizar_en }}</td>
                                <td>{{ $detalle->descripcion_solicitada ?? $detalle->tipo_solicitado }}</td>
                                <td>{{ $detalle->cantidad_solicitada }}</td>
                                <td>{{ $detalle->motivo_pedido }}</td>
                                <td>{{ $detalle->razon ?? 'Sin especificar' }}</td>
                                <td>
                                    <input type="number" min="0" max="{{ $detalle->cantidad_solicitada }}" step="0.0001"
                                        name="cantidades[{{ $detalle->id }}]" value="{{ old('cantidades.' . $detalle->id, $detalle->cantidad_solicitada) }}">
                                </td>
                                <td><input type="text" maxlength="1000" name="respuestas[{{ $detalle->id }}]" value="{{ old('respuestas.' . $detalle->id) }}"></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <label class="envio-field envio-field-wide">
                    <span>Respuesta general</span>
                    <textarea name="respuesta_centro" maxlength="2000" rows="2">{{ old('respuesta_centro') }}</textarea>
                </label>
                <div class="envios-form-actions">
                    <button class="btn btn-primario" name="decision" value="aprobar" type="submit">Aprobar cantidades</button>
                    <button class="btn btn-secundario" name="decision" value="rechazar" type="submit"
                        onclick="return confirm('¿Rechazar el pedido completo?');">Rechazar pedido</button>
                </div>
            </form>
        @else
            <div class="envios-tabla-wrap">
                <table class="tabla-equipos envios-tabla">
                    <thead><tr><th>Envío</th><th>Tipo</th><th>Sector</th><th>Descripción</th><th>Cantidad solicitada</th><th>Motivo del pedido</th><th>Razón</th><th>Aprobada</th><th>Despachada</th><th>Respuesta</th></tr></thead>
                    <tbody>
                    @foreach($pedido->detalles as $detalle)
                        <tr>
                            <td>{{ ucfirst(str_replace('_', ' ', $detalle->envio_tipo ?? 'sin_especificar')) }}</td>
                            <td>{{ $detalle->tipo_solicitado }}</td>
                            <td>{{ $detalle->para_utilizar_en }}</td>
                            <td>{{ $detalle->descripcion_solicitada ?? $detalle->tipo_solicitado }}</td>
                            <td>{{ $detalle->cantidad_solicitada }}</td>
                            <td>{{ $detalle->motivo_pedido }}</td>
                            <td>{{ $detalle->razon ?? 'Sin especificar' }}</td>
                            <td>{{ $detalle->cantidad_aprobada ?? 'Pendiente' }}</td>
                            <td>{{ $detalle->cantidad_despachada }}</td>
                            <td>{{ $detalle->respuesta_centro }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if(!auth()->user()->esSucursal() && auth()->user()->nivel !== 2 && in_array($pedido->estado, [
        \App\Models\PedidoSucursal::ESTADO_APROBADO,
        \App\Models\PedidoSucursal::ESTADO_APROBADO_PARCIAL,
        \App\Models\PedidoSucursal::ESTADO_DESPACHO_PARCIAL,
    ], true))
        <section class="envios-card">
            <h2>Preparar despacho</h2>
            <p>El remito se generará con las cantidades efectivamente preparadas y quedará vinculado a este pedido.</p>
            <form method="POST" action="{{ route('pedidos-sucursal.despachar', $pedido) }}">
                @csrf
                <button class="btn btn-primario" type="submit">Crear remito de salida</button>
            </form>
        </section>
    @endif

    @if($pedido->envios->isNotEmpty())
        <section class="envios-card">
            <h2>Remitos asociados</h2>
            <ul>
                @foreach($pedido->envios as $envio)
                    <li>{{ $envio->numero }} · {{ $envio->estado }} ·
                        <a class="role-two-allowed" href="{{ route('envios.remito', $envio) }}" target="_blank" rel="noopener noreferrer">Ver remito</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
