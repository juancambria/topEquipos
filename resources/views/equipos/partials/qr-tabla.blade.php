<div class="imprimir-qr-tabla-wrap">
<table class="tabla-imprimir-qr">
<thead><tr><th>ID de equipo</th><th>Serie</th><th>Tipo</th><th>QR</th><th>Vinculación</th><th>Acción</th></tr></thead>
<tbody>
@forelse($equipos as $equipo)
<tr><td>{{ $equipo->id }}</td><td>{{ $equipo->serie ?: '—' }}</td><td>{{ $equipo->tipo->nombreTipo ?? '—' }}</td>
<td>{{ $equipo->id > 0 && $equipo->id <= 999999 ? sprintf('%06d', $equipo->id) : 'Fuera del rango QR' }}</td>
<td>{{ $equipo->qr_vinculado ? 'Vinculado' : 'Sin vincular' }}</td>
<td>@if($equipo->id > 0 && $equipo->id <= 999999)<button type="button" class="btn btn-secundario" data-qr="{{ sprintf('%06d', $equipo->id) }}">Ver detalle</button>@else<a href="{{ route('equipos.qr.vista', $equipo->id) }}">Ver detalle</a>@endif</td></tr>
@empty
<tr><td colspan="6">No hay equipos que coincidan con los filtros.</td></tr>
@endforelse
</tbody></table>
</div>
<nav class="qr-pagination" aria-label="Paginación de equipos">
@if($equipos->previousPageUrl())<a class="btn btn-secundario" href="{{ $equipos->previousPageUrl() }}">Anterior</a>@endif
<span>Página {{ $equipos->currentPage() }} de {{ $equipos->lastPage() }} · {{ $equipos->total() }} equipos</span>
@if($equipos->nextPageUrl())<a class="btn btn-secundario" href="{{ $equipos->nextPageUrl() }}">Siguiente</a>@endif
</nav>
