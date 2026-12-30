@extends('layouts.dashboard')

@section('title', 'Crear remito')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/envios-usuarios.css') }}">
@endsection

@section('content')
<div class="page-container pagina-envios">
    <header class="envios-header">
        <div>
            <h1>Crear remito</h1>
            <p>Agregá los artículos que se envían y completá los datos del destino.</p>
        </div>
        <a class="btn btn-secundario" href="{{ route('envios.index') }}">Volver a remitos</a>
    </header>

    @if($errors->any())
        <div class="envio-pendiente envio-error" role="alert">
            <strong>Revisá los datos del remito:</strong>
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('envios.store') }}" id="formEnvio" target="_blank" rel="noopener"
        data-sectores-url="{{ route('envios.sectores', ['ubicacionId' => '__UBICACION__']) }}"
        data-puestos-url="{{ route('envios.puestos', ['ubicacionId' => '__UBICACION__', 'sectorId' => '__SECTOR__']) }}">
        @csrf
        @if($pedido)
            <input type="hidden" name="pedido_sucursal_id" value="{{ $pedido->id }}">
        @endif
        <section class="envios-card">
            <div class="envios-card-heading">
                <div>
                    <h2>Destino del remito</h2>
                    <p>
                        @if(auth()->user()?->esSucursal())
                            Los remitos de sucursal se envían únicamente al Centro de Distribución.
                        @else
                            Elegí la ubicación común. El sector, puesto y uso se completan para cada ítem.
                        @endif
                    </p>
                </div>
            </div>
            <div class="envio-form-grid">
                <label class="envio-field">
                    <span>Ubicación destino <span class="campo-requerido">*</span></span>
                    <select name="ubicacion_id" id="envioUbicacion" required>
                        @unless(auth()->user()?->esSucursal())
                            <option value="">Seleccionar ubicación</option>
                        @endunless
                        @foreach($ubicaciones as $ubicacion)
                            <option value="{{ $ubicacion->id }}" @selected($ubicacionDefaultId == $ubicacion->id)>
                                {{ $ubicacion->codigo ? $ubicacion->codigo . ' - ' : '' }}{{ $ubicacion->nombre }}
                            </option>
                        @endforeach
                    </select>
                </label>
            </div>
        </section>

        <section class="envios-card">
            <div class="envios-card-heading">
                <div>
                    <h2>Detalle del remito</h2>
                    <p>
                        @if($pedido)
                            Preparación del pedido {{ $pedido->numero }}: podés enviar cantidades parciales. El stock del material se descuenta al registrar el despacho.
                        @else
                            Elegí equipos, materiales o artículos sin especificar, e indicá el sector y puesto de cada ítem. El stock se descuenta al registrar el despacho.
                        @endif
                    </p>
                </div>
                <button class="btn btn-secundario" type="button" id="agregarItem">Agregar ítem</button>
            </div>
            <div class="envios-tabla-wrap">
                <table class="tabla-equipos envios-items-tabla">
                    <thead>
                        <tr><th>Cantidad</th><th>Tipo</th><th>Detalle</th><th></th></tr>
                    </thead>
                    <tbody id="envioItems"></tbody>
                </table>
            </div>
        </section>

        <section class="envios-card">
            <div class="envios-card-heading">
                <div>
                    <h2>Datos del remito</h2>
                </div>
            </div>

            <div class="envio-form-grid">
                <label class="envio-field">
                    <span>Solicitó</span>
                    <input name="solicitado_por" maxlength="150" value="{{ old('solicitado_por') }}" placeholder="Nombre de quien solicita">
                </label>
                <label class="envio-field">
                    <span>Autorizó</span>
                    <input name="autorizado_por" maxlength="150" value="{{ old('autorizado_por') }}" placeholder="Nombre de quien autoriza">
                </label>
                <label class="envio-field envio-field-wide">
                    <span>Observaciones</span>
                    <textarea name="observacion" maxlength="2000" rows="3" placeholder="Aclaraciones para el traslado">{{ old('observacion') }}</textarea>
                </label>
            </div>

            <label class="envio-fragil">
                <input type="checkbox" name="fragil" value="1" @checked(old('fragil'))>
                <span><strong>Marcar como frágil</strong><small>El remito indicará que el envío requiere cuidado especial.</small></span>
            </label>
            <div class="envios-form-actions">
                <a class="btn btn-secundario" href="{{ route('envios.index') }}">Cancelar</a>
                <button type="submit" class="btn btn-primario">Guardar y generar remito</button>
            </div>
        </section>
    </form>

    <template id="envioItemTemplate">
        <tr class="envio-item-row">
            <td><input class="envio-cantidad" type="number" min="0.0001" step="0.0001" value="1" required></td>
            <td>
                <select class="envio-tipo" required>
                    <option value="equipo">Equipo</option>
                    <option value="material">Material</option>
                    <option value="sin_especificar">Sin especificar</option>
                </select>
            </td>
            <td>
                <div class="envio-item-opcion envio-item-equipo">
                    <select class="envio-equipo-select">
                        <option value="">Seleccionar equipo</option>
                        @foreach($equipos as $equipo)
                            <option value="{{ $equipo->id }}">{{ trim($equipo->serie . ' - ' . $equipo->tipo?->nombreTipo . ' ' . $equipo->marca?->marca . ' ' . $equipo->modelo?->modelo) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="envio-item-opcion envio-item-material" hidden>
                    <select class="envio-material-select">
                        <option value="">Seleccionar material</option>
                        @foreach($materiales as $material)
                            <option value="{{ $material->id }}" data-stock="{{ $material->stock }}">
                                {{ trim(($material->familia?->nombre ? $material->familia->nombre . ' - ' : '') . $material->descripcion . ' ' . $material->marca?->nombre . ' ' . $material->modelo?->nombre) }}
                                (stock: {{ rtrim(rtrim(number_format((float) $material->stock, 4, ',', '.'), '0'), ',') }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="envio-item-opcion envio-item-libre" hidden>
                    <input class="envio-detalle-libre" type="text" maxlength="1000" placeholder="Escribí el detalle del artículo">
                </div>
                <label class="envio-field envio-pedido-linea" @if(!$pedido) hidden @endif>
                    <span>Línea aprobada del pedido</span>
                    <select class="envio-pedido-linea-select" @if($pedido) required @endif>
                        <option value="">Asociar a una línea</option>
                        @foreach($pedido?->detalles ?? [] as $detallePedido)
                            @php($pendientePedido = max(0, (float) $detallePedido->cantidad_aprobada - (float) $detallePedido->cantidad_despachada))
                            @if($pendientePedido > 0)
                                @php($detallePedidoTexto = trim(implode(' - ', array_filter([
                                    $detallePedido->tipo_solicitado !== 'Sin especificar' ? $detallePedido->tipo_solicitado : null,
                                    $detallePedido->descripcion_solicitada,
                                ]))) ?: $detallePedido->tipo_solicitado)
                                <option value="{{ $detallePedido->id }}"
                                    data-detalle="{{ $detallePedidoTexto }}"
                                    data-para="{{ $detallePedido->para_utilizar_en }}"
                                    data-pendiente="{{ $pendientePedido }}">
                                    {{ $detallePedidoTexto }} · {{ $detallePedido->para_utilizar_en }} (pendiente: {{ $pendientePedido }})
                                </option>
                            @endif
                        @endforeach
                    </select>
                </label>
            </td>
            <td><button class="btn btn-secundario envio-quitar-item" type="button" aria-label="Quitar ítem">Quitar</button></td>
        </tr>
        <tr class="envio-destino-item">
            <td colspan="4">
                <div class="envio-destino-item-grid">
                    <strong>Destino de este ítem</strong>
                    <label class="envio-field">
                        <span>Sector <span class="campo-requerido">*</span></span>
                        <select class="envio-sector-select" required disabled>
                            <option value="">Seleccioná una ubicación primero</option>
                        </select>
                    </label>
                    <label class="envio-field">
                        <span>Puesto</span>
                        <select class="envio-puesto-select" disabled>
                            <option value="">Sin puesto / Seleccioná un sector</option>
                        </select>
                    </label>
                    <label class="envio-field envio-para-utilizar">
                        <span>Para utilizar en</span>
                        <input class="envio-para-utilizar-input" type="text" maxlength="200" placeholder="Uso o sector solicitante">
                    </label>
                </div>
            </td>
        </tr>
    </template>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('formEnvio');
    const rows = document.getElementById('envioItems');
    const template = document.getElementById('envioItemTemplate');
    const initialItems = @json($initialItems);
    const ubicacion = document.getElementById('envioUbicacion');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let rowIndex = 0;

    const loadOptions = async (select, url, emptyLabel) => {
        select.replaceChildren(new Option(emptyLabel, ''));
        select.disabled = true;
        if (!url) return;
        const response = await fetch(url, {headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}});
        if (!response.ok) throw new Error('No se pudieron cargar las opciones del destino.');
        const options = await response.json();
        options.forEach(item => select.add(new Option(item.nombre, item.id)));
        select.disabled = false;
    };
    const notifyError = message => {
        if (typeof mostrarToast === 'function') mostrarToast(message, 'error');
        else console.error(message);
    };
    const sectorsUrl = () => ubicacion.value
        ? form.dataset.sectoresUrl.replace('__UBICACION__', ubicacion.value)
        : null;
    const postsUrl = sectorId => ubicacion.value && sectorId
        ? form.dataset.puestosUrl.replace('__UBICACION__', ubicacion.value).replace('__SECTOR__', sectorId)
        : null;
    const loadItemDestination = async (row, selectedSector = '', selectedPuesto = '') => {
        const sector = row.querySelector('.envio-sector-select');
        const puesto = row.querySelector('.envio-puesto-select');
        await loadOptions(sector, sectorsUrl(), 'Seleccionar sector');
        if (selectedSector && [...sector.options].some(option => option.value === String(selectedSector))) {
            sector.value = String(selectedSector);
            await loadOptions(puesto, postsUrl(sector.value), 'Sin puesto');
            if (selectedPuesto && [...puesto.options].some(option => option.value === String(selectedPuesto))) {
                puesto.value = String(selectedPuesto);
            }
        } else {
            await loadOptions(puesto, null, 'Seleccioná un sector');
        }
    };

    const updateEquipmentOptions = () => {
        const selected = [...rows.querySelectorAll('.envio-equipo-select')]
            .map(select => select.value)
            .filter(Boolean);
        rows.querySelectorAll('.envio-equipo-select').forEach(select => {
            [...select.options].forEach(option => {
                option.disabled = option.value !== '' && option.value !== select.value && selected.includes(option.value);
            });
        });
    };

    const configureRow = (fragment, item = {}) => {
        const row = fragment.querySelector('.envio-item-row');
        const destinationRow = fragment.querySelector('.envio-destino-item');
        const index = rowIndex++;
        const type = row.querySelector('.envio-tipo');
        const quantity = row.querySelector('.envio-cantidad');
        const equipment = row.querySelector('.envio-equipo-select');
        const material = row.querySelector('.envio-material-select');
        const freeDetail = row.querySelector('.envio-detalle-libre');
        const sector = destinationRow.querySelector('.envio-sector-select');
        const puesto = destinationRow.querySelector('.envio-puesto-select');
        const paraUtilizar = destinationRow.querySelector('.envio-para-utilizar-input');
        const pedidoLinea = row.querySelector('.envio-pedido-linea-select');
        const pedidoDetalle = document.createElement('input');
        pedidoDetalle.type = 'hidden';
        pedidoDetalle.name = `items[${index}][pedido_sucursal_detalle_id]`;
        pedidoDetalle.value = item.pedido_sucursal_detalle_id || '';
        type.name = `items[${index}][tipo]`;
        quantity.name = `items[${index}][cantidad]`;
        equipment.name = `items[${index}][equipo_id]`;
        material.name = `items[${index}][material_id]`;
        freeDetail.name = `items[${index}][detalle]`;
        sector.name = `items[${index}][sector_id]`;
        puesto.name = `items[${index}][puesto_id]`;
        paraUtilizar.name = `items[${index}][para_utilizar_en]`;
        type.value = item.tipo || 'equipo';
        equipment.value = item.equipo_id || '';
        material.value = item.material_id || '';
        freeDetail.value = item.detalle || '';
        paraUtilizar.value = item.para_utilizar_en || '';
        if (pedidoLinea) pedidoLinea.value = item.pedido_sucursal_detalle_id || '';
        quantity.value = item.cantidad || 1;

        const syncType = () => {
            const selectedType = type.value;
            row.querySelector('.envio-item-equipo').hidden = selectedType !== 'equipo';
            row.querySelector('.envio-item-material').hidden = selectedType !== 'material';
            row.querySelector('.envio-item-libre').hidden = selectedType !== 'sin_especificar';
            equipment.required = selectedType === 'equipo';
            material.required = selectedType === 'material';
            freeDetail.required = selectedType === 'sin_especificar';
            quantity.readOnly = selectedType === 'equipo';
            quantity.step = selectedType === 'equipo' ? '1' : '0.0001';
            if (selectedType === 'equipo') quantity.value = '1';
            updateEquipmentOptions();
        };
        const updateMaterialLimit = () => {
            const stock = material.selectedOptions[0]?.dataset.stock;
            quantity.max = type.value === 'material' && stock ? stock : '';
        };
        type.addEventListener('change', syncType);
        equipment.addEventListener('change', updateEquipmentOptions);
        material.addEventListener('change', updateMaterialLimit);
        pedidoLinea?.addEventListener('change', () => {
            const option = pedidoLinea.selectedOptions[0];
            pedidoDetalle.value = pedidoLinea.value;
            if (option?.value) {
                if (!freeDetail.value) freeDetail.value = option.dataset.detalle || '';
                if (!paraUtilizar.value) paraUtilizar.value = option.dataset.para || '';
                quantity.max = option.dataset.pendiente || '';
            } else {
                quantity.max = '';
            }
        });
        sector.addEventListener('change', async () => {
            try {
                await loadOptions(puesto, postsUrl(sector.value), 'Sin puesto');
            } catch (error) {
                notifyError(error.message);
            }
        });
        row.querySelector('.envio-quitar-item').addEventListener('click', () => {
            row.remove();
            destinationRow.remove();
            updateEquipmentOptions();
        });
        rows.append(fragment);
        row.append(pedidoDetalle);
        if (pedidoLinea?.value) pedidoDetalle.value = pedidoLinea.value;
        syncType();
        updateMaterialLimit();
        loadItemDestination(destinationRow, item.sector_id || '', item.puesto_id || '')
            .catch(error => notifyError(error.message));
    };

    (Array.isArray(initialItems) && initialItems.length ? initialItems : [{}])
        .forEach(item => configureRow(template.content.cloneNode(true), item));
    document.getElementById('agregarItem').addEventListener('click', () => {
        configureRow(template.content.cloneNode(true));
    });

    ubicacion.addEventListener('change', async () => {
        try {
            for (const destinationRow of rows.querySelectorAll('.envio-destino-item')) {
                await loadItemDestination(destinationRow);
            }
        } catch (error) {
            notifyError(error.message);
        }
    });
})();
</script>
@endpush
