@extends('layouts.dashboard')

@section('title', 'Remitos')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/envios-usuarios.css') }}">
@endsection

@section('content')
<div class="page-container pagina-envios">
    <header class="envios-header">
        <div>
            <h1>Remitos</h1>
            <p>
                @if(auth()->user()?->esSucursal())
                    Consultá los remitos recibidos y confirmá la recepción de los pedidos.
                @else
                    Consultá los remitos enviados y recibidos, o creá uno nuevo.
                @endif
            </p>
        </div>
        @if(auth()->user()?->nivel !== 2 && !auth()->user()?->esSucursal())
            <a class="btn btn-primario" href="{{ route('envios.create') }}">Crear remito</a>
        @endif
    </header>

    @if(session('success') || session('warning') || session('error'))
        <div class="envio-pendiente @if(session('error')) envio-error @endif" role="{{ session('error') ? 'alert' : 'status' }}">
            {{ session('success') ?? session('warning') ?? session('error') }}
            @if(session('envioRemitoPendiente'))
                <a href="{{ route('envios.remito', ['envio' => session('envioRemitoPendiente')]) }}">Abrir remito</a>
            @endif
        </div>
    @endif

    <nav class="envios-tabs" aria-label="Tipo de remitos">
        @if($puedeVerEnviados)
            <a href="{{ route('envios.index', ['vista' => 'enviados']) }}"
                @class(['envios-tab', 'active' => $vista === 'enviados'])
                @if($vista === 'enviados') aria-current="page" @endif>Enviados</a>
        @endif
        <a href="{{ route('envios.index', ['vista' => 'recibidos']) }}"
            @class(['envios-tab', 'active' => $vista === 'recibidos'])
            @if($vista === 'recibidos') aria-current="page" @endif>
            Recibidos
            @if($pendientesConfirmacion > 0)
                <span class="envios-tab-count" aria-label="{{ $pendientesConfirmacion }} pendientes de confirmar">{{ $pendientesConfirmacion }}</span>
            @endif
        </a>
    </nav>

    <section class="envios-card envios-recientes">
        <div class="envios-card-heading">
            <div>
                <h2>{{ $vista === 'enviados' ? 'Remitos enviados' : 'Remitos recibidos' }}</h2>
                <p>{{ $vista === 'enviados' ? 'Consultá o volvé a imprimir los remitos registrados.' : 'Consultá los remitos pendientes y los que ya fueron confirmados.' }}</p>
            </div>
        </div>
        @if($envios->isEmpty())
            <div class="envios-empty">
                <h2>{{ $vista === 'enviados' ? 'Todavía no hay remitos enviados' : 'Todavía no hay remitos recibidos' }}</h2>
                <p>{{ $vista === 'enviados' ? 'Usá “Crear remito” para cargar el primer envío.' : 'Los remitos dirigidos a tu destino aparecerán acá.' }}</p>
            </div>
        @else
            <div class="envios-tabla-wrap">
                <table class="tabla-equipos envios-tabla">
                    <thead>
                        <tr>
                            <th>Remito</th>
                            <th>Fecha</th>
                            <th>{{ $vista === 'enviados' ? 'Destino' : 'Destino recibido' }}</th>
                            <th>Estado</th>
                            @if($vista === 'recibidos')<th>Confirmación</th>@endif
                            <th>Ítems</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($envios as $envio)
                        <tr @class(['envio-pendiente-confirmacion' => $vista === 'recibidos' && $envio->estado === \App\Models\Envio::ESTADO_EN_TRANSITO])>
                            <td><strong>{{ $envio->numero }}</strong></td>
                            <td>{{ $envio->created_at?->format('d/m/Y H:i') }}</td>
                            <td>{{ $envio->ubicacionDestino?->nombre }}</td>
                            <td>{{ $envio->estado }}</td>
                            @if($vista === 'recibidos')
                                <td>
                                    @if($envio->estado === \App\Models\Envio::ESTADO_CONFIRMADO)
                                        {{ $envio->confirmado_at?->format('d/m/Y H:i') ?? 'Confirmado' }}
                                        @if($envio->confirmadoPor)
                                            <br><small>{{ $envio->confirmadoPor->name }}</small>
                                        @endif
                                    @else
                                        Pendiente
                                    @endif
                                </td>
                            @endif
                            <td>{{ $envio->detalles_count ?: $envio->equipos_count }}</td>
                            <td>
                                @if($vista === 'enviados')
                                    <div class="envio-row-actions">
                                        <a class="btn btn-secundario" href="{{ route('envios.remito', ['envio' => $envio->id, 'reimpresion' => 1]) }}" target="_blank" rel="noopener noreferrer">Ver remito</a>
                                        <form method="POST" action="{{ route('envios.reimprimir', $envio) }}" target="_blank" rel="noopener">
                                            @csrf
                                            <button class="btn btn-secundario" type="submit">Reimprimir</button>
                                        </form>
                                    </div>
                                @else
                                    <div class="envio-row-actions">
                                        <a class="btn btn-secundario role-two-allowed" href="{{ route('envios.remito', ['envio' => $envio->id]) }}" target="_blank" rel="noopener noreferrer">Ver remito</a>
                                        @if($envio->estado === \App\Models\Envio::ESTADO_EN_TRANSITO)
                                            <form method="POST" class="role-two-allowed" action="{{ route('envios.confirmar', $envio) }}" onsubmit="return confirm('¿Estás seguro de que recibiste este remito?');">
                                                @csrf
                                                <button class="btn btn-primario role-two-allowed" type="submit">Confirmar</button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
