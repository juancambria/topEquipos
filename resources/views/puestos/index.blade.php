@extends('layouts.dashboard')

@section('title', 'Puestos')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/proveedores.css') }}">
@endsection

@section('content')
<div class="page-container pagina-proveedores pagina-puestos">
    <header class="proveedores-header">
        <h1>Puestos</h1>
        <div class="proveedores-toolbar">
            <div class="search-wrapper">
                <span class="search-icon" aria-hidden="true">🔍</span>
                <input type="search" id="searchInput" class="input-buscar" placeholder="Buscar puesto..." autocomplete="off" value="{{ request('search') }}">
            </div>
            <span id="selectedPuestoInfo" class="selected-info">Ningún puesto seleccionado</span>
            <button type="button" class="btn btn-primario tool-btn" data-toolbar-key="a" onclick="abrirModalPuesto('crear')" title="Alt+A"><span class="tool-icon">➕</span><span class="tool-label"><span class="acc-k">A</span>ñadir</span></button>
            <button type="button" id="btnEditarPuesto" class="btn btn-primario tool-btn" data-toolbar-key="e" disabled title="Alt+E"><span class="tool-icon">✏️</span><span class="tool-label"><span class="acc-k">E</span>ditar</span></button>
            <button type="button" id="btnEliminarPuesto" class="btn btn-baja tool-btn" data-toolbar-key="b" disabled title="Alt+B"><span class="tool-icon">🗑️</span><span class="tool-label"><span class="acc-k">B</span>aja</span></button>
        </div>
    </header>

    <div class="proveedores-tabla-wrap">
        <table class="tabla-proveedores" id="tablaPuestos">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Ubicación</th>
                    <th>Sector</th>
                    <th>Puesto</th>
                </tr>
            </thead>
            <tbody>
                @forelse($puestos as $p)
                    <tr data-id="{{ $p->id }}" data-nombre="{{ e($p->nombre) }}" data-ubicacion-id="{{ $p->ubicacion_id }}" data-sector-id="{{ $p->sector_id }}">
                        <td>{{ $p->id }}</td>
                        <td>{{ trim(($p->ubicacion?->codigo ? $p->ubicacion->codigo . ' - ' : '') . ($p->ubicacion?->nombre ?? '—')) }}</td>
                        <td>{{ $p->sector?->nombre ?? '—' }}</td>
                        <td>{{ $p->nombre }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="td-vacio">No hay puestos. <button type="button" class="btn btn-link" onclick="abrirModalPuesto('crear')">Crear el primero</button></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div id="modalPuesto" class="modal-overlay" data-modal-focus="#puestoUbicacionId" aria-hidden="true">
    <div class="modal-sector">
        <div class="modal-sector-header">
            <h2 id="modalPuestoTitulo">Puesto</h2>
            <button type="button" class="modal-cerrar" onclick="cerrarModalPuesto()" aria-label="Cerrar">&times;</button>
        </div>
        <form id="formPuesto" method="POST" class="modal-sector-body">
            @csrf
            <div class="form-grupo">
                <label for="puestoUbicacionId">Ubicación *</label>
                <select id="puestoUbicacionId" name="ubicacion_id" required class="form-control">
                    <option value="">— Seleccionar ubicación —</option>
                    @foreach($ubicaciones as $u)
                        <option value="{{ $u->id }}">{{ trim(($u->codigo ? $u->codigo . ' - ' : '') . $u->nombre) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-grupo">
                <label for="puestoSectorId">Sector *</label>
                <select id="puestoSectorId" name="sector_id" required class="form-control">
                    <option value="">— Seleccionar sector —</option>
                </select>
            </div>
            <div class="form-grupo">
                <label for="puestoNombre">Puesto *</label>
                <input type="text" id="puestoNombre" name="nombre" required autocomplete="off" class="form-control" data-no-maxlength="true" placeholder="Ej: CAJA - DEPÓSITO - RECEPCIÓN">
                <small class="texto-ayuda">Para cargar varios puestos, separalos con guiones.</small>
            </div>
            <div class="modal-sector-footer">
                <button type="button" class="btn btn-secundario" onclick="cerrarModalPuesto()">Cancelar</button>
                <button type="submit" id="modalPuestoSubmit" class="btn btn-primario">Guardar</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/puestos.js') }}?v={{ time() }}"></script>
@endpush
