@extends('layouts.dashboard')

@section('title', 'Generar planchas QR')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/planillas.css') }}">
@endsection

@section('content')
<main class="page-container pagina-planillas">
    <header class="planillas-header">
        <div>
            <h1>Generar planchas QR</h1>
            <p class="planillas-intro">Generá planchas desde los IDs disponibles o reimprimí un rango existente sin cambiar sus códigos.</p>
        </div>
    </header>

    <section class="planillas-card" aria-labelledby="qr-generar-titulo">
        <div class="planillas-card-heading">
            <h2 id="qr-generar-titulo">Rangos de QR</h2>
            <p>Los IDs se imprimen con seis dígitos. Para reimprimir, indicá el mismo rango: se conserva el mismo QR.</p>
        </div>
        @error('tamano')<p class="qr-error" role="alert">{{ $message }}</p>@enderror
        @error('generacion')<p class="qr-error" role="alert">{{ $message }}</p>@enderror
        <div class="qr-tabla-wrap">
            <table class="qr-plancha-tabla">
                <thead>
                    <tr>
                        <th scope="col">QR</th>
                        <th scope="col">Próximo ID pendiente</th>
                        <th scope="col">Generar o reimprimir</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach(['grande' => 'Grande', 'pequeno' => 'Pequeño'] as $tamano => $etiqueta)
                        @php($proximo = $proximos[$tamano])
                        <tr>
                            <th scope="row">QR {{ $etiqueta }}</th>
                            <td class="qr-id">{{ $proximo ? sprintf('%06d', $proximo['desde']) : '—' }}</td>
                            <td>
                                <form class="qr-plancha-form" method="POST" action="{{ route('qr-planchas.generar') }}">
                                    @csrf
                                    <input type="hidden" name="tamano" value="{{ $tamano }}">
                                    <label>
                                        Desde
                                        <input name="desde" type="text" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required
                                            value="{{ old('tamano') === $tamano ? old('desde') : ($proximo ? sprintf('%06d', $proximo['desde']) : '') }}">
                                    </label>
                                    <label>
                                        Hasta
                                        <input name="hasta" type="text" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required
                                            value="{{ old('tamano') === $tamano ? old('hasta') : ($proximo ? sprintf('%06d', $proximo['hasta']) : '') }}">
                                    </label>
                                    <button class="btn btn-primario" type="submit">Generar PDF</button>
                                </form>
                                @if(old('tamano') === $tamano)
                                    @error('desde')<p class="qr-error">{{ $message }}</p>@enderror
                                    @error('hasta')<p class="qr-error">{{ $message }}</p>@enderror
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="planillas-card" aria-labelledby="qr-rangos-titulo">
        <div class="planillas-card-heading">
            <h2 id="qr-rangos-titulo">Último QR asociado a un equipo</h2>
            <p>El ID más alto de cada tamaño que ya se usó al dar de alta un equipo.</p>
        </div>
        <div class="qr-tabla-wrap">
            <table class="qr-plancha-tabla qr-rangos-tabla">
                <thead>
                    <tr><th scope="col">Tamaño</th><th scope="col">Último ID asociado</th></tr>
                </thead>
                <tbody>
                    <tr><th scope="row">Último QR grande asociado</th><td class="qr-id">{{ $ultimos['grande'] ? sprintf('%06d', $ultimos['grande']) : '—' }}</td></tr>
                    <tr><th scope="row">Último QR pequeño asociado</th><td class="qr-id">{{ $ultimos['pequeno'] ? sprintf('%06d', $ultimos['pequeno']) : '—' }}</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="planillas-card" aria-labelledby="qr-nuevo-rango-titulo">
        <div class="planillas-card-heading">
            <h2 id="qr-nuevo-rango-titulo">Agregar un nuevo rango de QR</h2>
            <p>Los rangos no pueden cruzarse con IDs que ya estén reservados para otro tamaño.</p>
        </div>
        @if(session('status'))<p class="qr-status" role="status">{{ session('status') }}</p>@endif
        @error('rango')<p class="qr-error" role="alert">{{ $message }}</p>@enderror
        <form class="qr-nuevo-rango-form" method="POST" action="{{ route('qr-planchas.rangos.guardar') }}">
            @csrf
            <label for="qr_nuevo_tamano">Tamaño
                <select id="qr_nuevo_tamano" name="tamano" required>
                    <option value="grande" @selected(old('tamano') === 'grande')>QR grande</option>
                    <option value="pequeno" @selected(old('tamano') === 'pequeno')>QR pequeño</option>
                </select>
            </label>
            <label for="qr_nuevo_desde">Desde
                <input id="qr_nuevo_desde" name="desde" type="text" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="003001" value="{{ old('desde') }}" required>
            </label>
            <label for="qr_nuevo_hasta">Hasta
                <input id="qr_nuevo_hasta" name="hasta" type="text" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="004000" value="{{ old('hasta') }}" required>
            </label>
            <button class="btn btn-primario" type="submit">Agregar rango</button>
        </form>
        @error('desde')<p class="qr-error">{{ $message }}</p>@enderror
        @error('hasta')<p class="qr-error">{{ $message }}</p>@enderror
    </section>
</main>
@endsection
