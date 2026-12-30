@extends(request()->attributes->get('mobile_qr', false) ? 'mobile.layout' : 'layouts.dashboard')
@section('title', 'Vinculación QR')
@section('styles')
<link rel="stylesheet" href="{{ asset('css/imprimir-qr.css') }}">
<link rel="stylesheet" href="{{ asset('css/vinculacion-qr.css') }}">
@endsection
@section('content')
<div class="page-container pagina-imprimir-qr" id="vinculacionQr" data-consultar="{{ route('equipos.vinculacionQr.consultar', [], false) }}" data-confirmar="{{ route('equipos.vinculacionQr.confirmar', [], false) }}">
<header class="imprimir-qr-header"><h1>Vinculación QR</h1>
@if(!request()->attributes->get('mobile_qr', false))
<div class="qr-stats">
@foreach(['total' => 'Total de equipos', 'vinculados' => 'Equipos con QR vinculado', 'sin_vincular' => 'Equipos sin QR vinculado'] as $clave => $etiqueta)
<div><strong data-counter="{{ $clave }}">{{ $contadores[$clave] }}</strong><span>{{ $etiqueta }}</span></div>
@endforeach
</div>
@endif
<div class="imprimir-qr-toolbar"><button class="btn btn-primario" id="qrEscanear" type="button">{{ request()->attributes->get('mobile_qr', false) ? '📷 Escanear con cámara' : '📷 Escanear QR' }}</button>
<form id="qrManual"><label for="qrCodigo">Código manual</label> <input id="qrCodigo" name="codigo" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="000025" autocomplete="off"> <button class="btn btn-secundario">Consultar</button></form>
@if(!request()->attributes->get('mobile_qr', false))
<a class="btn btn-secundario" href="{{ route('equipos.index') }}">Volver a Equipos</a>
@endif
</div>
@if(!request()->attributes->get('mobile_qr', false))
<form method="GET" class="imprimir-qr-toolbar" id="qrFiltros">
<input class="input-buscar" name="buscar" value="{{ request('buscar') }}" placeholder="Buscar equipo..." aria-label="Buscar equipo">
<select class="search-column" name="tipo" aria-label="Tipo"><option value="">Todos los tipos</option>@foreach($tipos as $tipo)<option value="{{ $tipo->idTipo }}" @selected(request('tipo') == $tipo->idTipo)>{{ $tipo->nombreTipo }}</option>@endforeach</select>
<select class="search-column" name="factura" aria-label="Factura"><option value="">Todas las facturas</option>@foreach($facturas as $factura)<option value="{{ $factura }}" @selected(request('factura') === (string) $factura)>{{ $factura }}</option>@endforeach</select>
<div class="qr-id-rango"><input class="input-buscar input-id-rango" type="number" name="desde" min="1" value="{{ request('desde') }}" placeholder="ID desde" aria-label="ID desde"><input class="input-buscar input-id-rango" type="number" name="hasta" min="1" value="{{ request('hasta') }}" placeholder="ID hasta" aria-label="ID hasta"></div>
<select class="search-column" name="vinculacion" aria-label="Vinculación"><option value="">Todos</option><option value="1" @selected(request('vinculacion') === '1')>Vinculados</option><option value="0" @selected(request('vinculacion') === '0')>Sin vincular</option></select>
<button class="btn btn-secundario">Filtrar</button><a href="{{ route('equipos.vinculacionQr') }}">Limpiar</a></form>
@endif
</div>
</header>
<p id="qrAviso" role="status" aria-live="polite"></p>
@if(!request()->attributes->get('mobile_qr', false))
<div id="qrTabla">@include('equipos.partials.qr-tabla')</div>
@endif
<dialog id="qrCamara" aria-labelledby="qrCamaraTitulo"><h2 id="qrCamaraTitulo">Escanear QR</h2><p>Apuntá al código QR del equipo.</p><div id="qrReader"></div><p id="qrCamaraMensaje" role="status"></p><button type="button" class="btn btn-secundario" id="qrCancelar">Cerrar cámara</button></dialog>
<dialog id="qrDetalle" aria-labelledby="qrDetalleTitulo"><h2 id="qrDetalleTitulo">Detalle del equipo</h2><p id="qrResultado" role="status"></p><p>Código QR: <strong id="qrLeido"></strong></p><iframe id="qrFicha" title="Ficha del equipo" hidden></iframe><p id="qrEstado"></p><div class="qr-actions"><button type="button" class="btn btn-primario" id="qrConfirmar" hidden>Confirmar vinculación</button><button type="button" class="btn btn-secundario" id="qrOtro">Escanear otro QR</button><button type="button" class="btn btn-secundario" id="qrCerrar">Cerrar</button></div></dialog>
</div>
@endsection
@push('scripts')
<script src="{{ asset('vendor/html5-qrcode/html5-qrcode.min.js') }}" defer></script>
<script src="{{ asset('js/vinculacion-qr.js') }}" defer></script>
@endpush
