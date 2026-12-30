@extends('layouts.dashboard')

@section('title', 'Usuarios')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/envios-usuarios.css') }}">
<link rel="stylesheet" href="{{ asset('css/proveedores.css') }}">
@endsection

@section('content')
<div class="page-container pagina-usuarios">
    <header class="usuarios-header">
        <div>
            <h1>Usuarios y permisos</h1>
            <p>Administrá las cuentas y definí qué puede consultar o gestionar cada persona.</p>
        </div>
        <div class="proveedores-toolbar usuarios-toolbar">
            <div class="search-wrapper">
                <span class="search-icon" aria-hidden="true">🔍</span>
                <input type="search" id="searchUsuarios" class="input-buscar" placeholder="Buscar usuario..." autocomplete="off">
            </div>
            <span id="selectedUsuarioInfo" class="selected-info">Ningún usuario seleccionado</span>
            <button type="button" class="btn btn-primario tool-btn" id="btnAgregarUsuario" title="Agregar usuario">
                <span class="tool-icon">➕</span><span class="tool-label">Agregar</span>
            </button>
            <button type="button" class="btn btn-primario tool-btn" id="btnEditarUsuario" disabled title="Editar usuario">
                <span class="tool-icon">✏️</span><span class="tool-label">Editar</span>
            </button>
            <button type="button" class="btn btn-baja tool-btn" id="btnEliminarUsuario" disabled title="Eliminar usuario">
                <span class="tool-icon">🗑️</span><span class="tool-label">Eliminar</span>
            </button>
        </div>
    </header>

    <div class="proveedores-tabla-wrap usuarios-tabla-wrap">
        <table class="tabla-proveedores" id="tablaUsuarios">
            <thead>
                <tr><th>ID</th><th>Nombre</th><th>Email</th><th>Tipo / acceso</th></tr>
            </thead>
            <tbody>
                @forelse($usuarios as $usuario)
                    @php
                        $tipoUsuario = $usuario->tipo_usuario ?? 'persona';
                        $sucursalNombre = \App\Models\User::SUCURSALES[$usuario->sucursal_codigo] ?? $usuario->sucursal_codigo;
                    @endphp
                    <tr data-user-id="{{ $usuario->id }}" data-name="{{ $usuario->name }}" data-email="{{ $usuario->email }}" data-tipo="{{ $tipoUsuario }}" data-nivel="{{ $usuario->nivel }}" data-sucursal="{{ $usuario->sucursal_codigo }}" data-sucursal-nombre="{{ $sucursalNombre }}">
                        <td>{{ $usuario->id }}</td>
                        <td>{{ $usuario->name }}</td>
                        <td>{{ $usuario->email }}</td>
                        <td>{{ $tipoUsuario === 'sucursal' ? 'Sucursal · ' . $usuario->sucursal_codigo . ' - ' . $sucursalNombre : 'Persona · Nivel ' . $usuario->nivel }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="td-vacio">Todavía no hay usuarios registrados. Usá “Agregar” para crear el primero.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div id="modalUsuario" class="modal-overlay" aria-hidden="true">
    <section class="modal-sector modal-usuario-dialog" role="dialog" aria-modal="true" aria-labelledby="modalUsuarioTitulo">
        <div class="modal-sector-header">
            <h2 id="modalUsuarioTitulo">Agregar usuario</h2>
            <button type="button" class="modal-cerrar" id="cerrarModalUsuario" aria-label="Cerrar">&times;</button>
        </div>
        <form id="formUsuario" method="POST" class="modal-sector-body usuario-form" action="{{ route('usuarios.store') }}">
            @csrf
            <input type="hidden" name="_method" value="PUT" id="usuarioMethod" disabled>
            <label class="usuario-field">
                <span>Nombre</span>
                <input name="name" required maxlength="255" autocomplete="name" placeholder="Nombre y apellido">
            </label>
            <label class="usuario-field">
                <span>Email</span>
                <input type="email" name="email" required maxlength="255" autocomplete="email" placeholder="nombre@empresa.com">
            </label>
            <label class="usuario-field">
                <span>Tipo de usuario</span>
                <select name="tipo_usuario" data-tipo-usuario required>
                    <option value="persona">Persona</option>
                    <option value="sucursal">Sucursal</option>
                </select>
            </label>
            <label class="usuario-field" data-solo-persona>
                <span>Nivel de acceso</span>
                <select name="nivel" data-nivel-persona required>
                    <option value="1">Nivel 1 — Envíos</option>
                    <option value="2">Nivel 2 — Consulta</option>
                    <option value="3">Nivel 3 — Administrador</option>
                </select>
            </label>
            <label class="usuario-field" data-solo-sucursal hidden>
                <span>Sucursal</span>
                <select name="sucursal_codigo" data-sucursal-codigo required disabled>
                    <option value="">Seleccioná una sucursal</option>
                    @foreach(\App\Models\User::SUCURSALES as $codigo => $nombre)
                        <option value="{{ $codigo }}">{{ $codigo }} - {{ $nombre }}</option>
                    @endforeach
                </select>
            </label>
            <input type="hidden" name="nivel" value="1" data-nivel-sucursal disabled>
            <label class="usuario-field">
                <span>Contraseña <small data-password-ayuda>(mínimo 12 caracteres)</small></span>
                <input type="password" name="password" required minlength="12" autocomplete="new-password" placeholder="Mínimo 12 caracteres">
            </label>
            <label class="usuario-field">
                <span>Repetir contraseña</span>
                <input type="password" name="password_confirmation" required minlength="12" autocomplete="new-password" placeholder="Repetí la contraseña">
            </label>
            <div class="modal-sector-footer usuario-form-actions">
                <button type="button" class="btn btn-secundario" id="cancelarModalUsuario">Cancelar</button>
                <button type="submit" class="btn btn-primario" id="guardarUsuario">Guardar</button>
            </div>
        </form>
    </section>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/usuarios.js') }}?v={{ time() }}"></script>
@endpush
