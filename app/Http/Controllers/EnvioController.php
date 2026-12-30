<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\Envio;
use App\Models\Historial;
use App\Models\Material;
use App\Models\MaterialStockMovimiento;
use App\Models\PedidoSucursal;
use App\Models\PedidoSucursalDetalle;
use App\Models\Puesto;
use App\Models\Sector;
use App\Models\Ubicacion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use FPDF;
use RuntimeException;

class EnvioController extends Controller
{
    public function index(Request $request)
    {
        $seleccion = $request->validate([
            'equipos' => ['sometimes', 'array', 'max:100'],
            'equipos.*' => ['required', 'integer', 'distinct'],
            'vista' => ['sometimes', 'in:enviados,recibidos'],
        ]);
        if (! empty($seleccion['equipos'])) {
            return redirect()->route('envios.create', ['equipos' => $seleccion['equipos']]);
        }

        $user = $request->user();
        $vista = $seleccion['vista'] ?? ($user->nivel === 2 ? 'recibidos' : 'enviados');
        $puedeVerEnviados = $user->nivel !== 2;
        if ($vista === 'enviados') {
            abort_unless($puedeVerEnviados, 403);
        }

        $codigoDestino = null;
        if ($user->esSucursal() && isset(User::SUCURSALES[$user->sucursal_codigo])) {
            $codigoDestino = $user->sucursal_codigo;
        } elseif (($user->tipo_usuario ?? 'persona') === 'persona') {
            $codigoDestino = '90';
        }

        $recibidosQuery = Envio::whereIn('estado', [Envio::ESTADO_EN_TRANSITO, Envio::ESTADO_CONFIRMADO])
            ->where(function ($query) use ($codigoDestino, $user) {
                if ($codigoDestino !== null) {
                    $query->whereHas(
                        'ubicacionDestino',
                        fn ($ubicaciones) => $ubicaciones->where('codigo', $codigoDestino)
                    );
                } else {
                    $query->whereRaw('1 = 0');
                }

                if (! $user->esSucursal() && ($user->tipo_usuario ?? 'persona') === 'persona') {
                    $query->orWhereNotNull('pedido_sucursal_id');
                }
            });
        $pendientesConfirmacion = (clone $recibidosQuery)
            ->where('estado', Envio::ESTADO_EN_TRANSITO)
            ->count();

        if ($vista === 'enviados') {
            $envios = Envio::with(['ubicacionDestino', 'sectorDestino'])
                ->withCount(['equipos', 'detalles'])
                ->when($user->esSucursal(), fn ($query) => $query->where('user_id', $user->id))
                ->latest()
                ->limit(20)
                ->get();
        } else {
            $envios = (clone $recibidosQuery)
                ->with(['ubicacionDestino', 'confirmadoPor'])
                ->withCount(['equipos', 'detalles'])
                ->latest()
                ->get();
        }

        return view('envios.index', compact('envios', 'vista', 'puedeVerEnviados', 'pendientesConfirmacion'));
    }

    public function pendientes(Request $request)
    {
        return redirect()->route('envios.index', ['vista' => 'recibidos']);
    }

    public function confirmar(Envio $envio, Request $request)
    {
        $user = $request->user();

        $confirmado = DB::transaction(function () use ($envio, $user) {
            $envio = Envio::whereKey($envio->id)->lockForUpdate()->firstOrFail();
            $envio->load(['ubicacionDestino', 'equipos', 'detalles.sector', 'detalles.puesto']);

            abort_unless($this->puedeConfirmar($envio, $user), 403);
            if ($envio->estado !== Envio::ESTADO_EN_TRANSITO) {
                return false;
            }

            $detallesPorEquipo = $envio->detalles
                ->where('tipo', 'equipo')
                ->keyBy('equipo_id');

            foreach ($envio->equipos as $envioEquipo) {
                $detalle = $detallesPorEquipo->get($envioEquipo->equipo_id);
                if (! $detalle || ! $detalle->sector_id) {
                    throw new RuntimeException("El equipo {$envioEquipo->equipo_id} no tiene un destino de sector válido.");
                }

                $equipo = Equipo::whereKey($envioEquipo->equipo_id)->lockForUpdate()->firstOrFail();
                $equipo->update([
                    'ubicacion_id' => $envio->ubicacion_destino_id,
                    'sector_id' => $detalle->sector_id,
                    'puesto_id' => $detalle->puesto_id,
                ]);

                Historial::registrar(
                    $equipo->id,
                    'MOVIMIENTO',
                    sprintf(
                        'Remito %s: %s / %s / %s → %s / %s / %s',
                        $envio->numero,
                        $envioEquipo->origen_ubicacion ?? 'Sin ubicación',
                        $envioEquipo->origen_sector ?? 'Sin sector',
                        $envioEquipo->origen_puesto ?? 'Sin puesto',
                        $envio->ubicacionDestino->nombre,
                        $detalle->sector->nombre,
                        $detalle->puesto?->nombre ?? 'Sin puesto'
                    ),
                    $envio->observacion,
                    $user->id,
                    $envio->id
                );
            }

            $envio->update([
                'estado' => Envio::ESTADO_CONFIRMADO,
                'confirmado_por_user_id' => $user->id,
                'confirmado_at' => now(),
            ]);

            if ($envio->pedido_sucursal_id) {
                $pedido = PedidoSucursal::whereKey($envio->pedido_sucursal_id)->lockForUpdate()->firstOrFail();
                $hayPendienteDespacho = $pedido->detalles()
                    ->whereRaw('cantidad_aprobada > cantidad_despachada')
                    ->exists();
                $hayRemitoPendiente = $pedido->envios()
                    ->where('estado', '!=', Envio::ESTADO_CONFIRMADO)
                    ->exists();
                if (! $hayPendienteDespacho && ! $hayRemitoPendiente) {
                    $pedido->update(['estado' => PedidoSucursal::ESTADO_RECIBIDO]);
                }
            }

            return true;
        }); 

        return redirect()->route('envios.index', ['vista' => 'recibidos'])->with(
            $confirmado ? 'success' : 'warning',
            $confirmado
                ? 'El remito fue confirmado y se actualizó la ubicación de sus equipos.'
                : 'Este remito ya no se encuentra pendiente de confirmación.'
        );
    }
    //esta funcion "public fuction create" lo que hace es que recibe una solicitud HTTP, valida los equipos seleccionados, obtiene los equipos activos y visibles para el usuario, verifica que los equipos seleccionados sean válidos, obtiene los materiales activos con stock disponible, obtiene las ubicaciones activas según el tipo de usuario, establece la ubicación predeterminada y los ítems iniciales del remito, y finalmente devuelve la vista de creación de envíos con los datos necesarios.
    public function create(Request $request)
    {
        abort_if($request->user()->esSucursal(), 403);
        $seleccion = $request->validate([
            'equipos' => ['sometimes', 'array', 'max:100'],
            'equipos.*' => ['required', 'integer', 'distinct'],
            'pedido' => ['sometimes', 'integer', 'exists:pedidos_sucursal,id'],
        ]);
        $pedido = null;
        if (isset($seleccion['pedido'])) {
            $pedido = PedidoSucursal::with('detalles')->findOrFail($seleccion['pedido']);
            abort_unless(in_array($pedido->estado, [
                PedidoSucursal::ESTADO_APROBADO,
                PedidoSucursal::ESTADO_APROBADO_PARCIAL,
                PedidoSucursal::ESTADO_DESPACHO_PARCIAL,
            ], true), 403);
        }
        $ids = array_map('intval', $seleccion['equipos'] ?? []);
        $equipos = Equipo::activos()
            ->visiblesPara($request->user())
            ->whereNotIn('id', DB::table('envio_equipos')
                ->join('envios', 'envios.id', '=', 'envio_equipos.envio_id')
                ->where('envios.estado', Envio::ESTADO_EN_TRANSITO)
                ->select('envio_equipos.equipo_id'))
            ->with(['tipo', 'marca', 'modelo', 'ubicacion', 'sector', 'puesto'])
            ->orderBy('serie')
            ->get();
        $idsValidos = $equipos->pluck('id')->all();
        if (array_diff($ids, $idsValidos)) {
            throw ValidationException::withMessages([
                'equipos' => 'Uno o más equipos seleccionados ya no están activos.',
            ]);
        }

        $materiales = Material::activos()
            ->with(['familia', 'marca', 'modelo'])
            ->where('stock', '>', 0)
            ->orderBy('descripcion')
            ->get();
        $ubicacionesQuery = Ubicacion::activos();
        if ($pedido) {
            $ubicacionesQuery->where('codigo', $pedido->sucursal_codigo);
        } elseif ($request->user()->esSucursal()) {
            $ubicacionesQuery->where('codigo', '90');
        }
        $ubicaciones = $ubicacionesQuery->orderBy('nombre')->get(['id', 'nombre', 'codigo']);
        abort_if($pedido && $ubicaciones->isEmpty(), 409, 'La ubicación de la sucursal solicitante no está activa.');
        $ubicacionDefaultId = old('ubicacion_id', $pedido?->sucursal_codigo
            ? $ubicaciones->first()?->id
            : ($request->user()->esSucursal() ? $ubicaciones->first()?->id : null));
        $initialItems = old('items');
        if (! is_array($initialItems) || $initialItems === []) {
            $initialItems = $pedido
                ? $pedido->detalles
                    ->filter(fn (PedidoSucursalDetalle $detalle) => (float) $detalle->cantidad_aprobada > (float) $detalle->cantidad_despachada)
                    ->map(fn (PedidoSucursalDetalle $detalle) => [
                        'tipo' => 'sin_especificar',
                        'cantidad' => round((float) $detalle->cantidad_aprobada - (float) $detalle->cantidad_despachada, 4),
                        'detalle' => trim(implode(' - ', array_filter([
                            $detalle->tipo_solicitado !== 'Sin especificar' ? $detalle->tipo_solicitado : null,
                            $detalle->descripcion_solicitada,
                        ]))) ?: $detalle->tipo_solicitado,
                        'para_utilizar_en' => $detalle->para_utilizar_en,
                        'pedido_sucursal_detalle_id' => $detalle->id,
                    ])->values()->all()
                : (count($ids)
                ? array_map(
                    fn (int $id) => ['tipo' => 'equipo', 'cantidad' => 1, 'equipo_id' => $id],
                    $ids
                )
                : [['tipo' => 'equipo', 'cantidad' => 1]]);
        } else {
            $initialItems = array_map(function (array $item): array {
                if (empty($item['sector_id']) && old('sector_id')) {
                    $item['sector_id'] = old('sector_id');
                }
                if (empty($item['puesto_id']) && old('puesto_id')) {
                    $item['puesto_id'] = old('puesto_id');
                }

                return $item;
            }, array_values(array_filter($initialItems, 'is_array')));
            if ($initialItems === []) {
                $initialItems = [['tipo' => 'equipo', 'cantidad' => 1]];
            }
        }

        return view('envios.create', compact('equipos', 'materiales', 'ubicaciones', 'ubicacionDefaultId', 'ids', 'initialItems', 'pedido'));
    }

    public function sectores(int $ubicacionId, Request $request)
    {
        $ubicacion = Ubicacion::activos()->findOrFail($ubicacionId);
        abort_if($request->user()->esSucursal() && $ubicacion->codigo !== '90', 404);
        $sectores = $ubicacion->sectores()
            ->where('sectores.estado', 'activo')
            ->orderBy('sectores.nombre')
            ->get(['sectores.id', 'sectores.nombre']);

        return response()->json($sectores);
    }

    public function puestos(int $ubicacionId, int $sectorId, Request $request)
    {
        $ubicacion = Ubicacion::activos()->findOrFail($ubicacionId);
        abort_if($request->user()->esSucursal() && $ubicacion->codigo !== '90', 404);
        $sectorValido = DB::table('sector_ubicacion')
            ->join('sectores', 'sectores.id', '=', 'sector_ubicacion.sector_id')
            ->where('sector_ubicacion.ubicacion_id', $ubicacionId)
            ->where('sector_ubicacion.sector_id', $sectorId)
            ->where('sectores.estado', 'activo')
            ->exists();
        if (! $sectorValido) {
            abort(404);
        }

        return response()->json(
            Puesto::activos()
                ->where('ubicacion_id', $ubicacionId)
                ->where('sector_id', $sectorId)
                ->orderBy('nombre')
                ->get(['id', 'nombre'])
        );
    }
    //esta funcion "public function store" recibe la solicitud de envio de un remito, valida los datos ingresados, verifica que los equipos y materiales sean válidos y estén disponibles, y luego crea un nuevo registro de envio en la base de datos.
    public function store(Request $request)
    {
        abort_if($request->user()->esSucursal(), 403);
        $data = $request->validate([
            'equipos' => ['nullable', 'array', 'max:100'],
            'equipos.*' => ['required', 'integer', 'distinct', 'exists:equipos,id'],
            'items' => ['nullable', 'array', 'min:1', 'max:100'],
            'items.*.tipo' => ['required_with:items', 'in:equipo,material,sin_especificar'],
            'items.*.cantidad' => ['required_with:items', 'numeric', 'gt:0', 'max:999999999999'],
            'items.*.equipo_id' => ['nullable', 'integer', 'exists:equipos,id'],
            'items.*.material_id' => ['nullable', 'integer', 'exists:materiales,id'],
            'items.*.detalle' => ['nullable', 'string', 'max:1000'],
            'items.*.para_utilizar_en' => ['nullable', 'string', 'max:200'],
            'items.*.sector_id' => ['nullable', 'integer', 'exists:sectores,id'],
            'items.*.puesto_id' => ['nullable', 'integer', 'exists:puestos,id'],
            'items.*.pedido_sucursal_detalle_id' => ['nullable', 'integer', 'exists:pedido_sucursal_detalles,id'],
            'pedido_sucursal_id' => ['nullable', 'integer', 'exists:pedidos_sucursal,id'],
            'ubicacion_id' => ['required', 'integer', 'exists:ubicaciones,id'],
            'sector_id' => ['nullable', 'integer', 'exists:sectores,id'],
            'puesto_id' => ['nullable', 'integer', 'exists:puestos,id'],
            'para_utilizar_en' => ['nullable', 'string', 'max:200'],
            'solicitado_por' => ['nullable', 'string', 'max:150'],
            'autorizado_por' => ['nullable', 'string', 'max:150'],
            'observacion' => ['nullable', 'string', 'max:2000'],
            'fragil' => ['nullable', 'boolean'],
        ]);

        $items = $data['items'] ?? [];
        if (empty($items)) {
            foreach ($data['equipos'] ?? [] as $equipoId) {
                $items[] = [
                    'tipo' => 'equipo',
                    'cantidad' => 1,
                    'equipo_id' => $equipoId,
                    'sector_id' => $data['sector_id'] ?? null,
                    'puesto_id' => $data['puesto_id'] ?? null,
                    'para_utilizar_en' => null,
                ];
            }
        }
        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => 'Agregá al menos un detalle al remito.',
            ]);
        }

        $idsEquipos = [];
        $ubicacion = Ubicacion::activos()->findOrFail($data['ubicacion_id']);
        $pedido = null;
        if (! empty($data['pedido_sucursal_id'])) {
            $pedido = PedidoSucursal::with('detalles')->findOrFail($data['pedido_sucursal_id']);
            if (! in_array($pedido->estado, [
                PedidoSucursal::ESTADO_APROBADO,
                PedidoSucursal::ESTADO_APROBADO_PARCIAL,
                PedidoSucursal::ESTADO_DESPACHO_PARCIAL,
            ], true) || $ubicacion->codigo !== $pedido->sucursal_codigo) {
                throw ValidationException::withMessages([
                    'pedido_sucursal_id' => 'El pedido no está disponible para despacho a esa ubicación.',
                ]);
            }
        }
        $sectoresPorItem = [];
        $puestosPorItem = [];
        foreach ($items as $index => $item) {
            $campo = "items.{$index}";
            $sectorId = $item['sector_id'] ?? $data['sector_id'] ?? null;
            $puestoId = $item['puesto_id'] ?? $data['puesto_id'] ?? null;
            if (! $sectorId) {
                throw ValidationException::withMessages([
                    "{$campo}.sector_id" => 'Seleccioná el sector de destino para este ítem.',
                ]);
            }
            $sector = Sector::activos()->find($sectorId);
            $sectorPertenece = $sector && DB::table('sector_ubicacion')
                ->where('ubicacion_id', $ubicacion->id)
                ->where('sector_id', $sector->id)
                ->exists();
            if (! $sectorPertenece) {
                throw ValidationException::withMessages([
                    "{$campo}.sector_id" => 'El sector no corresponde a la ubicación destino seleccionada.',
                ]);
            }
            $puesto = null;
            if ($puestoId) {
                $puesto = Puesto::activos()
                    ->where('ubicacion_id', $ubicacion->id)
                    ->where('sector_id', $sector->id)
                    ->find($puestoId);
                if (! $puesto) {
                    throw ValidationException::withMessages([
                        "{$campo}.puesto_id" => 'El puesto no corresponde al sector y la ubicación destino seleccionados.',
                    ]);
                }
            }
            $items[$index]['sector_id'] = $sector->id;
            $items[$index]['puesto_id'] = $puesto?->id;
            $items[$index]['para_utilizar_en'] = trim((string) ($item['para_utilizar_en'] ?? $data['para_utilizar_en'] ?? '')) ?: null;
            $sectoresPorItem[$index] = $sector;
            $puestosPorItem[$index] = $puesto;

            if (round((float) $item['cantidad'], 4) <= 0 || abs((float) $item['cantidad'] - round((float) $item['cantidad'], 4)) > 0.0000001) {
                throw ValidationException::withMessages([
                    "{$campo}.cantidad" => 'La cantidad debe ser positiva y admitir hasta cuatro decimales.',
                ]);
            }
            if ($item['tipo'] === 'equipo') {
                if (empty($item['equipo_id'])) {
                    throw ValidationException::withMessages(["{$campo}.equipo_id" => 'Seleccioná un equipo.']);
                }
                if ((float) $item['cantidad'] !== 1.0) {
                    throw ValidationException::withMessages(["{$campo}.cantidad" => 'La cantidad de un equipo debe ser 1.']);
                }
                $idsEquipos[] = (int) $item['equipo_id'];
            } elseif ($item['tipo'] === 'material' && empty($item['material_id'])) {
                throw ValidationException::withMessages(["{$campo}.material_id" => 'Seleccioná un material.']);
            } elseif ($item['tipo'] === 'sin_especificar' && trim((string) ($item['detalle'] ?? '')) === '') {
                throw ValidationException::withMessages(["{$campo}.detalle" => 'Escribí el detalle del artículo.']);
            }
            if ($pedido && empty($item['pedido_sucursal_detalle_id'])) {
                throw ValidationException::withMessages([
                    "{$campo}.pedido_sucursal_detalle_id" => 'Cada artículo despachado debe estar asociado a una línea aprobada del pedido.',
                ]);
            }
        }
        if (count($idsEquipos) !== count(array_unique($idsEquipos))) {
            throw ValidationException::withMessages([
                'items' => 'No se puede incluir el mismo equipo más de una vez.',
            ]);
        }

        $primerSector = reset($sectoresPorItem);
        $primerPuesto = reset($puestosPorItem);
        $envio = DB::transaction(function () use ($data, $items, $idsEquipos, $ubicacion, $sectoresPorItem, $puestosPorItem, $primerSector, $primerPuesto, $request, $pedido) {
            $pedidoLineas = collect();
            if ($pedido) {
                $pedido = PedidoSucursal::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
                if (! in_array($pedido->estado, [
                    PedidoSucursal::ESTADO_APROBADO,
                    PedidoSucursal::ESTADO_APROBADO_PARCIAL,
                    PedidoSucursal::ESTADO_DESPACHO_PARCIAL,
                ], true)) {
                    throw ValidationException::withMessages([
                        'pedido_sucursal_id' => 'El pedido ya no está disponible para despacho.',
                    ]);
                }
                $pedidoLineas = $pedido->detalles()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $cantidadesDespachadas = [];
                foreach ($items as $item) {
                    $detalleId = (int) ($item['pedido_sucursal_detalle_id'] ?? 0);
                    $detallePedido = $pedidoLineas->get($detalleId);
                    if (! $detallePedido) {
                        throw ValidationException::withMessages([
                            'items' => 'Uno o más artículos no pertenecen a este pedido.',
                        ]);
                    }
                    $cantidadesDespachadas[$detalleId] = round(
                        ($cantidadesDespachadas[$detalleId] ?? 0) + (float) $item['cantidad'],
                        4
                    );
                }
                foreach ($cantidadesDespachadas as $detalleId => $cantidad) {
                    $linea = $pedidoLineas->get($detalleId);
                    $pendiente = round((float) $linea->cantidad_aprobada - (float) $linea->cantidad_despachada, 4);
                    if ($cantidad > $pendiente) {
                        throw ValidationException::withMessages([
                            'items' => 'La cantidad despachada supera la cantidad aprobada pendiente.',
                        ]);
                    }
                }
            }

            $equipos = Equipo::activos()
                ->visiblesPara($request->user())
                ->whereIn('id', $idsEquipos)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($equipos->count() !== count($idsEquipos)) {
                throw ValidationException::withMessages([
                    'equipos' => 'Uno o más equipos ya no están activos o no existen.',
                ]);
            }
            $equipoEnTransito = DB::table('envio_equipos')
                ->join('envios', 'envios.id', '=', 'envio_equipos.envio_id')
                ->whereIn('envio_equipos.equipo_id', $idsEquipos)
                ->where('envios.estado', Envio::ESTADO_EN_TRANSITO)
                ->exists();
            if ($equipoEnTransito) {
                throw ValidationException::withMessages([
                    'equipos' => 'Uno o más equipos ya tienen un remito en tránsito.',
                ]);
            }

            $cantidadesMateriales = [];
            foreach ($items as $item) {
                if ($item['tipo'] === 'material') {
                    $materialId = (int) $item['material_id'];
                    $cantidadesMateriales[$materialId] = round(($cantidadesMateriales[$materialId] ?? 0) + (float) $item['cantidad'], 4);
                }
            }
            $materiales = Material::activos()
                ->whereIn('id', array_keys($cantidadesMateriales))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            foreach ($cantidadesMateriales as $materialId => $cantidad) {
                $material = $materiales->get($materialId);
                if (! $material || round((float) $material->stock, 4) < round($cantidad, 4)) {
                    throw ValidationException::withMessages([
                        'items' => 'El stock disponible de uno o más materiales no alcanza para el remito.',
                    ]);
                }
            }

            $envio = Envio::create([
                'user_id' => $request->user()->id,
                'pedido_sucursal_id' => $pedido?->id,
                'ubicacion_destino_id' => $ubicacion->id,
                'sector_destino_id' => $primerSector->id,
                'puesto_destino_id' => $primerPuesto?->id,
                'para_utilizar_en' => $data['para_utilizar_en'] ?? null,
                'solicitado_por' => $data['solicitado_por'] ?? null,
                'autorizado_por' => $data['autorizado_por'] ?? null,
                'observacion' => $data['observacion'] ?? null,
                'fragil' => (bool) ($data['fragil'] ?? false),
                'estado' => $this->requiereConfirmacion($ubicacion)
                    ? Envio::ESTADO_EN_TRANSITO
                    : Envio::ESTADO_CONFIRMADO,
            ]);
            $envio->update(['numero' => sprintf('%s-%08d', config('remito.punto_venta'), $envio->id)]);

            foreach ($items as $itemIndex => $item) {
                $sectorItem = $sectoresPorItem[$itemIndex];
                $puestoItem = $puestosPorItem[$itemIndex];
                if ($item['tipo'] === 'equipo') {
                    $equipo = $equipos->firstWhere('id', (int) $item['equipo_id']);
                    $equipo->loadMissing(['ubicacion', 'sector', 'puesto']);
                    $origenUbicacion = $equipo->ubicacion?->nombre;
                    $origenSector = $equipo->sector?->nombre;
                    $origenPuesto = $equipo->puesto?->nombre;
                    $detalle = trim(implode(' ', array_filter([
                        $equipo->serie,
                        $equipo->tipo?->nombreTipo,
                        $equipo->marca?->marca,
                        $equipo->modelo?->modelo,
                    ])));

                    $envio->equipos()->create([
                        'equipo_id' => $equipo->id,
                        'origen_ubicacion' => $origenUbicacion,
                        'origen_sector' => $origenSector,
                        'origen_puesto' => $origenPuesto,
                    ]);
                    if ($envio->estado === Envio::ESTADO_CONFIRMADO) {
                        $equipo->update([
                            'ubicacion_id' => $ubicacion->id,
                            'sector_id' => $sectorItem->id,
                            'puesto_id' => $puestoItem?->id,
                        ]);
                        Historial::registrar(
                            $equipo->id,
                            'MOVIMIENTO',
                            sprintf(
                                'Remito %s: %s / %s / %s → %s / %s / %s',
                                $envio->numero,
                                $origenUbicacion ?? 'Sin ubicación',
                                $origenSector ?? 'Sin sector',
                                $origenPuesto ?? 'Sin puesto',
                                $ubicacion->nombre,
                                $sectorItem->nombre,
                                $puestoItem?->nombre ?? 'Sin puesto'
                            ),
                            $envio->observacion,
                            $request->user()->id,
                            $envio->id
                        );
                    }

                    $envio->detalles()->create([
                        'tipo' => 'equipo',
                        'cantidad' => 1,
                        'detalle' => $detalle,
                        'para_utilizar_en' => $item['para_utilizar_en'],
                        'equipo_id' => $equipo->id,
                        'sector_id' => $sectorItem->id,
                        'puesto_id' => $puestoItem?->id,
                        'pedido_sucursal_detalle_id' => $item['pedido_sucursal_detalle_id'] ?? null,
                    ]);
                    continue;
                }

                if ($item['tipo'] === 'material') {
                    $material = $materiales->get((int) $item['material_id']);
                    $material->loadMissing(['familia', 'marca', 'modelo']);
                    $detalle = trim(implode(' ', array_filter([
                        $material->familia?->nombre,
                        $material->descripcion,
                        $material->marca?->nombre,
                        $material->modelo?->nombre,
                    ])));
                    $cantidad = (float) $item['cantidad'];
                    $material->stock = round((float) $material->stock - $cantidad, 4);
                    $material->save();
                    MaterialStockMovimiento::create([
                        'material_id' => $material->id,
                        'envio_id' => $envio->id,
                        'fecha_movimiento' => now()->toDateString(),
                        'cantidad' => -$cantidad,
                        'origen' => 'remito',
                        'observacion' => 'Remito ' . $envio->numero,
                    ]);
                    $envio->detalles()->create([
                        'tipo' => 'material',
                        'cantidad' => $cantidad,
                        'detalle' => $detalle,
                        'para_utilizar_en' => $item['para_utilizar_en'],
                        'material_id' => $material->id,
                        'sector_id' => $sectorItem->id,
                        'puesto_id' => $puestoItem?->id,
                        'pedido_sucursal_detalle_id' => $item['pedido_sucursal_detalle_id'] ?? null,
                    ]);
                    continue;
                }

                $envio->detalles()->create([
                    'tipo' => 'sin_especificar',
                    'cantidad' => (float) $item['cantidad'],
                    'detalle' => trim($item['detalle']),
                    'para_utilizar_en' => $item['para_utilizar_en'],
                    'sector_id' => $sectorItem->id,
                    'puesto_id' => $puestoItem?->id,
                    'pedido_sucursal_detalle_id' => $item['pedido_sucursal_detalle_id'] ?? null,
                ]);
            }

            if ($pedido) {
                foreach ($items as $item) {
                    $linea = $pedidoLineas->get((int) $item['pedido_sucursal_detalle_id']);
                    $linea->cantidad_despachada = round((float) $linea->cantidad_despachada + (float) $item['cantidad'], 4);
                    $linea->save();
                }
                $pendienteDespacho = $pedidoLineas->contains(
                    fn (PedidoSucursalDetalle $linea) => (float) $linea->cantidad_aprobada > (float) $linea->cantidad_despachada
                );
                $pedido->update([
                    'estado' => $pendienteDespacho
                        ? PedidoSucursal::ESTADO_DESPACHO_PARCIAL
                        : PedidoSucursal::ESTADO_DESPACHADO,
                ]);
            }

            return $envio;
        });

        return redirect()->route('envios.remito', ['envio' => $envio->id]);
    }
    //esta funcion "public function remito" lo que hace es que recibe un objeto Envio y una solicitud HTTP, verifica si el usuario tiene acceso al remito de la sucursal correspondiente, carga las relaciones necesarias del envío, genera un PDF del remito y lo devuelve como respuesta HTTP con el tipo de contenido adecuado para que se muestre en línea en el navegador.
    public function remito(Envio $envio, Request $request)
    {
        $this->autorizarAccesoRemitoSucursal($envio, $request->user());
        $envio->load(['usuario', 'ubicacionDestino', 'sectorDestino', 'puestoDestino', 'equipos.equipo.tipo', 'equipos.equipo.marca', 'equipos.equipo.modelo', 'detalles.sector', 'detalles.puesto']);
        $pdf = $this->crearRemito($envio, $request->boolean('reimpresion'));

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="remito-' . $envio->numero . '.pdf"',
        ]);
    }

    public function reimprimir(Envio $envio, Request $request)
    {
        $this->autorizarAccesoRemitoSucursal($envio, $request->user());

        return redirect()->route('envios.remito', ['envio' => $envio->id, 'reimpresion' => 1]);
    }

    private function autorizarAccesoRemitoSucursal(Envio $envio, User $user): void
    {
        if ($user->esSucursal()) {
            $esRemitoPropioAnterior = (int) $envio->user_id === (int) $user->id
                && (string) $envio->ubicacionDestino()->value('codigo') === '90';
            $esRemitoDePedido = (string) $envio->ubicacionDestino()->value('codigo') === $user->sucursal_codigo
                && (string) $envio->pedidoSucursal()->value('sucursal_codigo') === $user->sucursal_codigo;
            abort_unless($esRemitoPropioAnterior || $esRemitoDePedido, 403);
        }
    }

    //la funcion requiereConfirmacion verifica si una ubicacion requiere confirmacion para un envio. Retorna true si la ubicacion es una sucursal o si el codigo de la ubicacion es '90', de lo contrario retorna false
    private function requiereConfirmacion(Ubicacion $ubicacion): bool
    {
        $codigo = (string) $ubicacion->codigo;

        return isset(User::SUCURSALES[$codigo]) || $codigo === '90';
    }


    //la funcion puedeConfirmar verifica si un usuario puede confirmar un envio. Retorna true si es usuario de sucursal y el codigo de la ubicacion destino coincide con el codigo de la sucursal del usuario, o si es un usuario de tipo persona y el codigo de la ubicacion destino es '90'. De lo contrario, retorna false.
    private function puedeConfirmar(Envio $envio, User $user): bool
    {
        $codigoDestino = (string) $envio->ubicacionDestino?->codigo;
        if ($user->esSucursal()) {
            return isset(User::SUCURSALES[$codigoDestino])
                && $user->sucursal_codigo === $codigoDestino;
        }

        if (($user->tipo_usuario ?? 'persona') !== 'persona') {
            return false;
        }

        return $codigoDestino === '90'
            || ($envio->pedido_sucursal_id !== null && isset(User::SUCURSALES[$codigoDestino]));
    }

    private function crearRemito(Envio $envio, bool $reimpresion): FPDF
    {
        $marcaFragil = $envio->fragil ? $this->rutaMarcaAguaFragil($envio->id) : null;

        $pdf = new class($marcaFragil) extends FPDF {
            private float $proporcionMarcaFragil = 1;

            public function __construct(private ?string $marcaFragil)
            {
                parent::__construct('P', 'mm', 'A4');
                if ($this->marcaFragil !== null) {
                    $dimensiones = getimagesize($this->marcaFragil);
                    if ($dimensiones === false) {
                        throw new RuntimeException('No se pudieron leer las dimensiones de la marca de agua de frágil.');
                    }
                    $this->proporcionMarcaFragil = $dimensiones[1] / $dimensiones[0];
                }
            }

            public function Header(): void
            {
                if ($this->marcaFragil === null) {
                    return;
                }

                $ancho = 190;
                $alto = $ancho * $this->proporcionMarcaFragil;
                $this->_out('q');
                $this->_out('/GSFragil gs');
                $this->Image(
                    $this->marcaFragil,
                    ($this->GetPageWidth() - $ancho) / 2,
                    ($this->GetPageHeight() - $alto) / 2,
                    $ancho,
                    $alto,
                    'PNG',
                );
                $this->_out('Q');
            }

            public function NbLines(float $width, string $text): int
            {
                $cw = $this->CurrentFont['cw'];
                if ($width == 0) {
                    $width = $this->w - $this->rMargin - $this->x;
                }
                $maxWidth = ($width - 2 * $this->cMargin) * 1000 / $this->FontSize;
                $text = str_replace("\r", '', $text);
                $length = strlen($text);
                if ($length > 0 && $text[$length - 1] === "\n") {
                    $length--;
                }

                $separator = -1;
                $i = 0;
                $lineLength = 0;
                $lines = 1;
                while ($i < $length) {
                    $character = $text[$i];
                    if ($character === "\n") {
                        $i++;
                        $separator = -1;
                        $lineLength = 0;
                        $lines++;
                        continue;
                    }
                    if ($character === ' ') {
                        $separator = $i;
                    }
                    $lineLength += $cw[$character] ?? 0;
                    if ($lineLength > $maxWidth) {
                        if ($separator === -1) {
                            if ($i === 0) {
                                $i++;
                            }
                        } else {
                            $i = $separator + 1;
                        }
                        $separator = -1;
                        $lineLength = 0;
                        $lines++;
                    } else {
                        $i++;
                    }
                }

                return $lines;
            }

            protected function _putresources()
            {
                $this->_putfonts();
                $this->_putimages();
                if ($this->marcaFragil !== null) {
                    $this->_newobj();
                    $this->estadoTransparenciaId = $this->n;
                    $this->_put('<</Type /ExtGState /ca 0.18 /CA 0.18>>');
                    $this->_put('endobj');
                }

                $this->_newobj(2);
                $this->_put('<<');
                $this->_putresourcedict();
                $this->_put('>>');
                $this->_put('endobj');
            }

            protected function _putresourcedict()
            {
                parent::_putresourcedict();
                if ($this->estadoTransparenciaId > 0) {
                    $this->_put('/ExtGState << /GSFragil ' . $this->estadoTransparenciaId . ' 0 R >>');
                }
            }

            private int $estadoTransparenciaId = 0;
        };
        $pdf->SetMargins(12, 10, 12);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->AddPage();

        $pdf->SetFont('Arial', 'B', 20);
        $pdf->Cell(0, 10, $this->texto(config('remito.empresa')), 0, 1);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(0, 5, $this->texto(config('remito.sucursal')), 0, 1);
        $pdf->SetFont('Arial', '', 8);
        $pdf->Cell(0, 4, $this->texto(config('remito.direccion')), 0, 1);
        $pdf->Cell(0, 4, $this->texto(trim(config('remito.telefono') . ' - ' . config('remito.localidad'), ' -')), 0, 1);
        $pdf->SetFont('Arial', '', 8);
        $pdf->Cell(0, 4, $this->texto(now()->format('d/m/Y H:i') . ' - Creado por ' . ($envio->usuario?->name ?? 'Usuario')), 0, 1, 'R');
        $pdf->Cell(0, 4, $this->texto('Impreso por ' . auth()->user()?->name), 0, 1, 'R');
        $pdf->Line(12, $pdf->GetY() + 1, 198, $pdf->GetY() + 1);
        $pdf->Ln(5);

        $pdf->SetDrawColor(180, 0, 0);
        $pdf->SetLineWidth(1);
        $pdf->SetFillColor(255, 242, 242);
        $pdf->Rect(12, $pdf->GetY(), 186, 30, 'DF');
        $pdf->SetTextColor(150, 0, 0);
        $pdf->SetFont('Arial', 'B', 20);
        $pdf->Cell(186, 12, 'REMITO', 0, 1, 'C');
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(186, 7, $this->texto('N° ' . $envio->numero), 0, 1, 'C');
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(186, 7, $reimpresion ? 'REIMPRESION' : 'IMPRESION', 0, 1, 'C');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.2);
        $pdf->Ln(5);
        $destinoPrincipal = trim(
            ($envio->ubicacionDestino?->codigo ? $envio->ubicacionDestino->codigo . '-' : '')
            . ($envio->ubicacionDestino?->nombre ?? '')
        );
        $pdf->SetFont('Arial', 'B', 13);
        $pdf->Cell(0, 7, $this->texto($destinoPrincipal), 0, 1);
        $pdf->Ln(4);

        $pdf->SetFillColor(0, 0, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(35, 7, 'Cantidad', 1, 0, 'C', true);
        $pdf->Cell(151, 7, 'Detalle', 1, 1, 'L', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Arial', '', 9);
        $dibujarLinea = function (float $cantidad, string $detalle, ?string $sector, ?string $puesto, ?string $paraUtilizar) use ($pdf, $envio): void {
            $codigoUbicacion = trim((string) ($envio->ubicacionDestino?->codigo ?? ''));
            $sectorDestino = trim(implode('-', array_filter([
                $codigoUbicacion,
                trim((string) $sector),
            ])));
            $informacionDestino = 'SECTOR : ' . $sectorDestino;
            if (trim((string) $puesto) !== '') {
                $informacionDestino .= ' / ' . trim((string) $puesto);
            }
            if (trim((string) $paraUtilizar) !== '') {
                $informacionDestino .= ' | Para utilizar en: ' . trim((string) $paraUtilizar) . '.';
            }
            $detalle = $this->texto($detalle);
            $informacionDestino = $this->texto($informacionDestino);
            $altoDetalle = max(5, 5 * $pdf->NbLines(151, $detalle));
            $pdf->SetFont('Arial', '', 8);
            $altoInformacionDestino = max(4, 4 * $pdf->NbLines(151, $informacionDestino));
            $altoTotal = $altoDetalle + $altoInformacionDestino;
            if ($pdf->GetY() + $altoTotal > $pdf->GetPageHeight() - 12) {
                $pdf->AddPage();
            }

            $y = $pdf->GetY();
            $pdf->SetFont('Arial', '', 9);
            $pdf->SetXY(12, $y);
            $pdf->Cell(35, $altoDetalle, $this->texto($this->formatearCantidad($cantidad)), 1, 0, 'C');
            $pdf->SetXY(47, $y);
            $pdf->MultiCell(151, 5, $detalle, 1);
            $pdf->SetFont('Arial', '', 8);
            $pdf->SetXY(47, $y + $altoDetalle);
            $pdf->SetTextColor(70, 70, 70);
            $pdf->MultiCell(151, 4, $informacionDestino);
            $pdf->SetTextColor(0, 0, 0);
        };
        if ($envio->detalles->isNotEmpty()) {
            foreach ($envio->detalles as $linea) {
                $dibujarLinea(
                    (float) $linea->cantidad,
                    $linea->detalle,
                    $linea->sector?->nombre ?? $envio->sectorDestino?->nombre,
                    $linea->puesto?->nombre ?? $envio->puestoDestino?->nombre,
                    $linea->para_utilizar_en ?? $envio->para_utilizar_en,
                );
            }
        } else {
            foreach ($envio->equipos as $linea) {
                $equipo = $linea->equipo;
                $detalle = trim(implode(' ', array_filter([
                    $equipo?->serie,
                    $equipo?->tipo?->nombreTipo,
                    $equipo?->marca?->marca,
                    $equipo?->modelo?->modelo,
                ])));
                $dibujarLinea(
                    1,
                    $detalle,
                    $envio->sectorDestino?->nombre,
                    $envio->puestoDestino?->nombre,
                    $envio->para_utilizar_en,
                );
            }
        }

        $pdf->Ln(8);
        $pdf->SetFillColor(0, 0, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(93, 7, 'Solicito', 1, 0, 'C', true);
        $pdf->Cell(93, 7, 'Autorizo', 1, 1, 'C', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Arial', '', 8);
        $pdf->Cell(93, 8, $this->texto($envio->solicitado_por), 1, 0, 'C');
        $pdf->Cell(93, 8, $this->texto($envio->autorizado_por), 1, 1, 'C');
        $pdf->SetFillColor(0, 0, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(186, 7, 'Observaciones', 1, 1, 'C', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Arial', '', 8);
        $pdf->MultiCell(186, 6, $this->texto($envio->observacion ?: ' '), 1);

        $destinoFinal = $this->texto($destinoPrincipal);
        $logoEmpresa = storage_path('app/public/logo/logoTop.png');
        if (! is_file($logoEmpresa)) {
            throw new RuntimeException('No se encontró el logo de la empresa para el remito.');
        }
        $altoRecuadroDestino = 42;
        $margenInferior = 12;
        $yRecuadroDestino = $pdf->GetPageHeight() - $margenInferior - $altoRecuadroDestino;
        if ($pdf->GetY() + 8 > $yRecuadroDestino) {
            $pdf->AddPage();
        }

        $xRecuadroDestino = 12;
        $pdf->SetY($yRecuadroDestino);
        $anchoRecuadroDestino = 186;
        $anchoDestino = $anchoRecuadroDestino * 0.85;
        $anchoLogo = $anchoRecuadroDestino * 0.15;
        $pdf->SetDrawColor(180, 0, 0);
        $pdf->SetLineWidth(1);
        $pdf->SetFillColor(255, 242, 242);
        $pdf->Rect($xRecuadroDestino, $yRecuadroDestino, $anchoRecuadroDestino, $altoRecuadroDestino, 'DF');
        $pdf->Line($xRecuadroDestino + $anchoDestino, $yRecuadroDestino, $xRecuadroDestino + $anchoDestino, $yRecuadroDestino + $altoRecuadroDestino);

        $tamanoFuenteDestino = 72;
        while ($tamanoFuenteDestino > 10) {
            $pdf->SetFont('Arial', 'B', $tamanoFuenteDestino);
            if ($pdf->GetStringWidth($destinoFinal) <= $anchoDestino - 6) {
                break;
            }
            $tamanoFuenteDestino--;
        }
        $pdf->SetXY($xRecuadroDestino + 3, $yRecuadroDestino);
        $pdf->Cell($anchoDestino - 6, $altoRecuadroDestino, $destinoFinal, 0, 0, 'C');

        $xLogo = $xRecuadroDestino + $anchoDestino;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect($xLogo + 1, $yRecuadroDestino + 1, $anchoLogo - 2, $altoRecuadroDestino - 2, 'F');
        $dimensionesLogo = getimagesize($logoEmpresa);
        $anchoLogoImagen = min($anchoLogo - 6, ($altoRecuadroDestino - 6) * $dimensionesLogo[0] / $dimensionesLogo[1]);
        $altoLogoImagen = $anchoLogoImagen * $dimensionesLogo[1] / $dimensionesLogo[0];
        $pdf->Image(
            $logoEmpresa,
            $xLogo + ($anchoLogo - $anchoLogoImagen) / 2,
            $yRecuadroDestino + ($altoRecuadroDestino - $altoLogoImagen) / 2,
            $anchoLogoImagen,
            $altoLogoImagen,
        );

        return $pdf;
    }

    private function rutaMarcaAguaFragil(int $envioId): ?string
    {
        $ruta = storage_path('app/public/remitos/marcadeagua.png');
        if (is_file($ruta)) {
            return $ruta;
        }

        Log::warning('No se encontró la marca de agua de frágil; se generará el remito sin ella.', [
            'envio_id' => $envioId,
            'ruta_esperada' => $ruta,
        ]);

        return null;
    }

    private function texto(?string $value): string
    {
        $converted = iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $value ?? '');
        if ($converted === false) {
            throw new RuntimeException('No se pudo convertir el texto del remito al formato de impresión.');
        }

        return $converted;
    }

    private function formatearCantidad(float $cantidad): string
    {
        return rtrim(rtrim(number_format($cantidad, 4, ',', '.'), '0'), ',');
    }
}
