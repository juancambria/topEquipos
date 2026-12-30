@extends('layouts.dashboard')

@section('title', 'Nuevo pedido a Centro')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/envios-usuarios.css') }}">
<style>
    .pedido-sucursal-items { min-width: 1180px; }
</style>
@endsection

@section('content')
<div class="page-container pagina-envios">
    <header class="envios-header">
        <div>
            <h1>Nuevo pedido a Centro de Distribución</h1>
            <p>Seleccioná el tipo de envío y completá los datos de cada artículo solicitado.</p>
        </div>
        <a class="btn btn-secundario" href="{{ route('pedidos-sucursal.index') }}">Volver</a>
    </header>

    @if($errors->any())
        <div class="envio-pendiente envio-error" role="alert">
            <strong>Revisá los datos:</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('pedidos-sucursal.store') }}" id="pedidoSucursalForm">
        @csrf
        <section class="envios-card">
            <div class="envios-card-heading">
                <div>
                    <h2>Artículos solicitados</h2>
                    <p>Los tipos y sectores se seleccionan de los catálogos y asignaciones vigentes.</p>
                </div>
                <button class="btn btn-secundario" type="button" id="agregarPedidoItem">Agregar artículo</button>
            </div>
            <div class="envios-tabla-wrap">
                <table class="tabla-equipos envios-items-tabla pedido-sucursal-items">
                    <thead>
                        <tr>
                            <th>ENVÍO</th>
                            <th>TIPO</th>
                            <th>SECTOR</th>
                            <th>DESCRIPCIÓN</th>
                            <th>CANTIDAD</th>
                            <th>MOTIVO DEL PEDIDO</th>
                            <th>RAZÓN</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="pedidoSucursalItems"></tbody>
                </table>
            </div>
            <label class="envio-field envio-field-wide">
                <span>Observaciones generales</span>
                <textarea name="observacion" maxlength="2000" rows="3" placeholder="Prioridad, fecha necesaria u otros detalles">{{ old('observacion') }}</textarea>
            </label>
            <div class="envios-form-actions">
                <a class="btn btn-secundario" href="{{ route('pedidos-sucursal.index') }}">Cancelar</a>
                <button class="btn btn-primario" type="submit">Enviar pedido</button>
            </div>
        </section>
    </form>

    <template id="pedidoSucursalItemTemplate">
        <tr>
            <td>
                <select class="pedido-envio" required>
                    <option value="sin_especificar">Sin especificar</option>
                    <option value="equipo">Equipo</option>
                    <option value="material">Material</option>
                </select>
            </td>
            <td><select class="pedido-tipo" aria-label="Tipo"></select></td>
            <td><select class="pedido-sector" aria-label="Sector"></select></td>
            <td><input class="pedido-descripcion" type="text" maxlength="1000" required placeholder="Descripción solicitada"></td>
            <td><input class="pedido-cantidad" type="number" min="1" step="1" value="1" required></td>
            <td><input class="pedido-motivo" type="text" maxlength="1000" placeholder="Motivo"></td>
            <td>
                <select class="pedido-razon" required>
                    <option value="Sin especificar">Sin especificar</option>
                    <option value="Reemplazo">Reemplazo</option>
                    <option value="Repuesto">Repuesto</option>
                    <option value="Balance">Balance</option>
                </select>
            </td>
            <td><button class="btn btn-secundario pedido-quitar" type="button">Quitar</button></td>
        </tr>
    </template>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const body = document.getElementById('pedidoSucursalItems');
    const template = document.getElementById('pedidoSucursalItemTemplate');
    const tiposEquipo = @json($tiposEquipo->map(fn ($tipo) => ['id' => $tipo->idTipo, 'nombre' => $tipo->nombreTipo])->values());
    const tiposMaterial = @json($tiposMaterial->map(fn ($tipo) => ['id' => $tipo->id, 'nombre' => $tipo->nombre])->values());
    const sectoresMaterial = @json($sectoresMaterial->map(fn ($sector) => ['id' => $sector->id, 'nombre' => $sector->nombre])->values());
    const sectoresPorTipo = @json($sectoresPorTipo);
    let index = 0;

    const setOptions = (select, values, placeholder) => {
        select.replaceChildren(new Option(placeholder, ''));
        values.forEach(value => select.add(new Option(value.nombre, value.id)));
    };

    const addItem = (item = {}) => {
        const row = template.content.cloneNode(true);
        const tr = row.querySelector('tr');
        const envio = row.querySelector('.pedido-envio');
        const tipo = row.querySelector('.pedido-tipo');
        const sector = row.querySelector('.pedido-sector');
        const descripcion = row.querySelector('.pedido-descripcion');
        const cantidad = row.querySelector('.pedido-cantidad');
        const motivo = row.querySelector('.pedido-motivo');
        const razon = row.querySelector('.pedido-razon');

        envio.name = `items[${index}][envio]`;
        tipo.name = `items[${index}][tipo_catalogo_id]`;
        sector.name = `items[${index}][sector_id]`;
        descripcion.name = `items[${index}][descripcion]`;
        cantidad.name = `items[${index}][cantidad_solicitada]`;
        motivo.name = `items[${index}][motivo_pedido]`;
        razon.name = `items[${index}][razon]`;

        const updateTypesAndSectors = () => {
            const envioValue = envio.value;
            const tipos = envioValue === 'equipo' ? tiposEquipo : (envioValue === 'material' ? tiposMaterial : []);
            setOptions(tipo, tipos, envioValue === 'sin_especificar' ? 'No aplica' : 'Seleccionar tipo');
            tipo.disabled = envioValue === 'sin_especificar';
            tipo.required = envioValue !== 'sin_especificar';
            tipo.value = item.envio === envioValue ? (item.tipo_catalogo_id || '') : '';

            const sectores = envioValue === 'equipo'
                ? (sectoresPorTipo[tipo.value] || [])
                : (envioValue === 'material' ? sectoresMaterial : []);
            setOptions(sector, sectores, envioValue === 'equipo' && !sectores.length
                ? 'Sin sectores habilitados'
                : 'Sin especificar');
            sector.disabled = envioValue === 'sin_especificar';
            sector.required = envioValue === 'equipo';
            sector.value = item.sector_id && envioValue === item.envio ? item.sector_id : '';
        };

        envio.value = item.envio || 'sin_especificar';
        tipo.addEventListener('change', () => {
            item.sector_id = '';
            const sectores = envio.value === 'equipo'
                ? (sectoresPorTipo[tipo.value] || [])
                : (envio.value === 'material' ? sectoresMaterial : []);
            setOptions(sector, sectores, sectores.length ? 'Sin especificar' : 'Sin sectores habilitados');
            sector.required = envio.value === 'equipo';
        });
        envio.addEventListener('change', () => {
            item.tipo_catalogo_id = '';
            item.sector_id = '';
            updateTypesAndSectors();
        });
        updateTypesAndSectors();

        descripcion.value = item.descripcion || '';
        cantidad.value = item.cantidad_solicitada || 1;
        motivo.value = item.motivo_pedido || '';
        razon.value = item.razon || 'Sin especificar';

        row.querySelector('.pedido-quitar').addEventListener('click', () => tr.remove());
        body.append(row);
        index++;
    };

    document.getElementById('agregarPedidoItem').addEventListener('click', () => addItem());
    const oldItems = @json(old('items', []));
    if (Array.isArray(oldItems) && oldItems.length) oldItems.forEach(addItem);
    else addItem();
})();
</script>
@endpush
