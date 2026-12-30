@extends('layouts.dashboard')

@section('title', 'Remitos a Confirmar')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/envios-usuarios.css') }}">
@endsection

@section('content')
<div class="page-container pagina-envios">
    <header class="envios-header">
        <div>
            <h1>Remitos a Confirmar</h1>
            <p>Confirmá la recepción para actualizar la ubicación de los equipos.</p>
        </div>
    </header>

    @if(session('success') || session('warning') || session('error'))
        <div class="envio-pendiente @if(session('error')) envio-error @endif" role="{{ session('error') ? 'alert' : 'status' }}">
            {{ session('success') ?? session('warning') ?? session('error') }}
        </div>
    @endif

    <section class="envios-card envios-recientes">
        @if($envios->isEmpty())
            <div class="envios-empty">
                <h2>No hay remitos pendientes</h2>
                <p>Los remitos enviados a tu destino aparecerán acá hasta que confirmes su recepción.</p>
            </div>
        @else
            <div class="envios-tabla-wrap">
                <table class="tabla-equipos envios-tabla">
                    <thead>
                        <tr><th>Remito</th><th>Fecha</th><th>Destino</th><th>Ítems</th><th>Confirmación</th></tr>
                    </thead>
                    <tbody>
                    @foreach($envios as $envio)
                        <tr>
                            <td><strong>{{ $envio->numero }}</strong></td>
                            <td>{{ $envio->created_at?->format('d/m/Y H:i') }}</td>
                            <td>{{ $envio->ubicacionDestino?->nombre }}</td>
                            <td>{{ $envio->detalles_count ?: $envio->equipos_count }}</td>
                            <td>
                                <form method="POST" action="{{ route('envios.confirmar', $envio) }}" onsubmit="return confirm('¿Estás seguro de que recibiste este remito?');">
                                    @csrf
                                    <button class="btn btn-primario" type="submit">Confirmar</button>
                                </form>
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
