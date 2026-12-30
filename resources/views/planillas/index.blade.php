@extends('layouts.dashboard')

@section('title', 'Planillas')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/planillas.css') }}">
@endsection

@section('content')
<main class="page-container pagina-planillas">
    <header class="planillas-header">
        <div>
            <h1>Planillas</h1>
            <p class="planillas-intro">Prepará una planilla para que la sucursal revise y complete los datos de sus equipos a mano.</p>
        </div>
    </header>

    <section class="planillas-card" aria-labelledby="planillas-form-titulo">
        <div class="planillas-card-heading">
            <h2 id="planillas-form-titulo">Imprimir planilla</h2>
            <p>Elegí una ubicación. El sector y el puesto son opcionales.</p>
        </div>

        <form class="planillas-form" method="GET" action="{{ route('planillas.imprimir') }}" target="_blank">
            <div class="planillas-campo">
                <label for="ubicacion_id">Ubicación <span aria-hidden="true">*</span></label>
                <select id="ubicacion_id" name="ubicacion_id" required>
                    <option value="">Seleccioná una ubicación</option>
                    @foreach($ubicaciones as $ubicacion)
                        <option value="{{ $ubicacion->id }}">
                            {{ $ubicacion->codigo ? $ubicacion->codigo . ' - ' : '' }}{{ $ubicacion->nombre }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="planillas-campo">
                <label for="sector_id">Sector <span class="planillas-opcional">(opcional)</span></label>
                <select id="sector_id" name="sector_id" disabled>
                    <option value="">Todos los sectores</option>
                </select>
            </div>

            <div class="planillas-campo">
                <label for="puesto_id">Puesto <span class="planillas-opcional">(opcional)</span></label>
                <select id="puesto_id" name="puesto_id" disabled>
                    <option value="">Todos los puestos</option>
                </select>
            </div>

            <div class="planillas-ayuda" role="note">
                <p>El PDF se basará en los tipos y cantidades de <strong>Gestión de equipos por sector</strong>. Dejará <strong>Marca, Modelo y Serie/ID</strong> en blanco para completarlos con lapicera o lápiz.</p>
            </div>

            <div class="planillas-acciones">
                <button type="submit" class="btn btn-primario">Imprimir planilla</button>
            </div>
        </form>
    </section>
</main>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ubicacionSelect = document.getElementById('ubicacion_id');
    const sectorSelect = document.getElementById('sector_id');
    const puestoSelect = document.getElementById('puesto_id');

    const sectores = @json($sectoresOpciones);
    const puestos = @json($puestosOpciones);

    function agregarOpcion(select, value, label) {
        const option = document.createElement('option');
        option.value = value;
        option.textContent = label;
        select.appendChild(option);
    }

    function actualizarSectores() {
        const ubicacionId = Number(ubicacionSelect.value);
        sectorSelect.replaceChildren();
        agregarOpcion(sectorSelect, '', 'Todos los sectores');
        sectorSelect.disabled = !ubicacionId;
        puestoSelect.replaceChildren();
        agregarOpcion(puestoSelect, '', 'Todos los puestos');
        puestoSelect.disabled = true;

        if (!ubicacionId) return;

        sectores
            .filter(sector => sector.ubicaciones.includes(ubicacionId))
            .forEach(sector => agregarOpcion(sectorSelect, sector.id, sector.nombre));
    }

    function actualizarPuestos() {
        const ubicacionId = Number(ubicacionSelect.value);
        const sectorId = Number(sectorSelect.value);
        puestoSelect.replaceChildren();
        agregarOpcion(puestoSelect, '', 'Todos los puestos');
        puestoSelect.disabled = !ubicacionId || !sectorId;

        if (!ubicacionId || !sectorId) return;

        puestos
            .filter(puesto => Number(puesto.ubicacion_id) === ubicacionId && Number(puesto.sector_id) === sectorId)
            .forEach(puesto => agregarOpcion(puestoSelect, puesto.id, puesto.nombre));
    }

    ubicacionSelect.addEventListener('change', actualizarSectores);
    sectorSelect.addEventListener('change', actualizarPuestos);
});
</script>
@endpush