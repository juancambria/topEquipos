<?php

namespace App\Http\Controllers;

use App\Models\PedidoSucursal;
use App\Models\PedidoSucursalDetalle;
use App\Models\MaterialTipificacion;
use App\Models\Tipo;
use App\Models\Ubicacion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PedidoSucursalController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $pedidos = PedidoSucursal::with('solicitadoPor')
            ->withCount('detalles')
            ->when(
                $user->esSucursal(),
                fn ($query) => $query->where('sucursal_codigo', $user->sucursal_codigo)
            )
            ->latest()
            ->paginate(25);

        return view('pedidos-sucursal.index', compact('pedidos'));
    }

    public function create(Request $request)
    {
        $user = $request->user();
        abort_unless($user->esSucursal(), 403);

        $ubicacion = Ubicacion::activos()->where('codigo', $user->sucursal_codigo)->first();
        abort_if(! $ubicacion, 409, 'No hay una ubicación activa configurada para esta sucursal.');

        $tiposEquipo = Tipo::activos()->orderBy('nombreTipo')->get(['idTipo', 'nombreTipo']);
        $tiposMaterial = MaterialTipificacion::activos()->orderBy('nombre')->get(['id', 'nombre']);
        $sectoresMaterial = $ubicacion->sectores()
            ->where('sectores.estado', 'activo')
            ->orderBy('sectores.nombre')
            ->get(['sectores.id', 'sectores.nombre']);
        $sectoresPorTipo = DB::table('LUGARSECTORTIPO as lst')
            ->join('sectores', 'sectores.id', '=', 'lst.CODIGOSECTOR')
            ->where('lst.CODIGOLUGAR', $ubicacion->id)
            ->where('sectores.estado', 'activo')
            ->select('lst.CODIGOTIPO as tipo_id', 'sectores.id', 'sectores.nombre')
            ->distinct()
            ->orderBy('sectores.nombre')
            ->get()
            ->groupBy('tipo_id')
            ->map(fn ($sectores) => $sectores->values());

        return view('pedidos-sucursal.create', compact(
            'tiposEquipo',
            'tiposMaterial',
            'sectoresMaterial',
            'sectoresPorTipo'
        ));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->esSucursal() && isset(User::SUCURSALES[$user->sucursal_codigo]), 403);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.envio' => ['required', 'in:sin_especificar,equipo,material'],
            'items.*.tipo_catalogo_id' => ['nullable', 'integer'],
            'items.*.sector_id' => ['nullable', 'integer'],
            'items.*.descripcion' => ['required', 'string', 'max:1000'],
            'items.*.cantidad_solicitada' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'items.*.motivo_pedido' => ['nullable', 'string', 'max:1000'],
            'items.*.razon' => ['required', 'in:Sin especificar,Reemplazo,Repuesto,Balance'],
            'observacion' => ['nullable', 'string', 'max:2000'],
        ]);

        $ubicacion = Ubicacion::activos()->where('codigo', $user->sucursal_codigo)->first();
        abort_if(! $ubicacion, 409, 'No hay una ubicación activa configurada para esta sucursal.');

        foreach ($data['items'] as $index => $item) {
            $envio = $item['envio'];
            $tipoId = $item['tipo_catalogo_id'] ?? null;
            $sectorId = $item['sector_id'] ?? null;

            if ($envio === 'sin_especificar') {
                if ($tipoId !== null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.tipo_catalogo_id" => 'No corresponde elegir un tipo cuando el envío es sin especificar.',
                    ]);
                }
                if ($sectorId !== null) {
                    $this->validarSectorDeUbicacion((int) $sectorId, (int) $ubicacion->id, $index);
                }
                continue;
            }

            if (! $tipoId) {
                throw ValidationException::withMessages([
                    "items.{$index}.tipo_catalogo_id" => 'Seleccioná un tipo de la lista.',
                ]);
            }

            if ($envio === 'equipo') {
                $tipo = Tipo::activos()->find($tipoId);
                if (! $tipo) {
                    throw ValidationException::withMessages([
                        "items.{$index}.tipo_catalogo_id" => 'El tipo de equipo seleccionado ya no está disponible.',
                    ]);
                }
                if (! $sectorId || ! DB::table('LUGARSECTORTIPO')
                    ->where('CODIGOLUGAR', $ubicacion->id)
                    ->where('CODIGOSECTOR', $sectorId)
                    ->where('CODIGOTIPO', $tipoId)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        "items.{$index}.sector_id" => 'Seleccioná un sector habilitado para ese tipo de equipo.',
                    ]);
                }
                $nombreTipo = $tipo->nombreTipo;
            } else {
                $tipo = MaterialTipificacion::activos()->find($tipoId);
                if (! $tipo) {
                    throw ValidationException::withMessages([
                        "items.{$index}.tipo_catalogo_id" => 'El tipo de material seleccionado ya no está disponible.',
                    ]);
                }
                $nombreTipo = $tipo->nombre;
                if ($sectorId !== null) {
                    $this->validarSectorDeUbicacion((int) $sectorId, (int) $ubicacion->id, $index);
                }
            }

            $data['items'][$index]['tipo_solicitado'] = $nombreTipo;
            $data['items'][$index]['para_utilizar_en'] = $sectorId
                ? (string) DB::table('sectores')->where('id', $sectorId)->value('nombre')
                : '';
        }

        $pedido = DB::transaction(function () use ($data, $user) {
            $pedido = PedidoSucursal::create([
                'sucursal_codigo' => $user->sucursal_codigo,
                'solicitado_por_user_id' => $user->id,
                'estado' => PedidoSucursal::ESTADO_PENDIENTE,
                'observacion' => $data['observacion'] ?? null,
            ]);
            $pedido->update(['numero' => sprintf('PED-%08d', $pedido->id)]);

            foreach ($data['items'] as $item) {
                $pedido->detalles()->create([
                    'envio_tipo' => $item['envio'],
                    'tipo_catalogo_id' => $item['tipo_catalogo_id'] ?? null,
                    'sector_solicitado_id' => $item['sector_id'] ?? null,
                    'tipo_solicitado' => $item['tipo_solicitado'] ?? 'Sin especificar',
                    'para_utilizar_en' => $item['para_utilizar_en'] ?? '',
                    'descripcion_solicitada' => trim($item['descripcion']),
                    'cantidad_solicitada' => (int) $item['cantidad_solicitada'],
                    'motivo_pedido' => isset($item['motivo_pedido']) ? trim($item['motivo_pedido']) : null,
                    'razon' => $item['razon'],
                ]);
            }

            return $pedido;
        });

        return redirect()->route('pedidos-sucursal.show', $pedido)
            ->with('success', 'El pedido fue enviado al Centro de Distribución.');
    }

    private function validarSectorDeUbicacion(int $sectorId, int $ubicacionId, int $itemIndex): void
    {
        $valido = DB::table('sector_ubicacion')
            ->join('sectores', 'sectores.id', '=', 'sector_ubicacion.sector_id')
            ->where('sector_ubicacion.ubicacion_id', $ubicacionId)
            ->where('sector_ubicacion.sector_id', $sectorId)
            ->where('sectores.estado', 'activo')
            ->exists();

        if (! $valido) {
            throw ValidationException::withMessages([
                "items.{$itemIndex}.sector_id" => 'El sector seleccionado no pertenece a la ubicación de esta sucursal.',
            ]);
        }
    }

    public function show(PedidoSucursal $pedido, Request $request)
    {
        $this->authorizePedido($pedido, $request->user());
        $pedido->load(['solicitadoPor', 'revisadoPor', 'detalles', 'envios']);

        return view('pedidos-sucursal.show', compact('pedido'));
    }

    public function resolver(PedidoSucursal $pedido, Request $request)
    {
        $this->authorizeCentro($request->user());
        $data = $request->validate([
            'decision' => ['required', 'in:aprobar,rechazar'],
            'respuesta_centro' => ['nullable', 'string', 'max:2000'],
            'cantidades' => ['required_if:decision,aprobar', 'array'],
            'cantidades.*' => ['required_if:decision,aprobar', 'numeric', 'min:0', 'max:999999999999'],
            'respuestas' => ['nullable', 'array'],
            'respuestas.*' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($pedido, $data, $request) {
            $pedido = PedidoSucursal::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if ($pedido->estado !== PedidoSucursal::ESTADO_PENDIENTE) {
                throw ValidationException::withMessages([
                    'decision' => 'Este pedido ya fue revisado y no se puede volver a modificar.',
                ]);
            }

            $detalles = $pedido->detalles()->lockForUpdate()->get();
            $cantidades = $data['cantidades'] ?? [];
            $respuestas = $data['respuestas'] ?? [];

            if ($data['decision'] === 'rechazar') {
                foreach ($detalles as $detalle) {
                    $detalle->update([
                        'cantidad_aprobada' => 0,
                        'respuesta_centro' => $respuestas[$detalle->id] ?? null,
                    ]);
                }
                $estado = PedidoSucursal::ESTADO_RECHAZADO;
            } else {
                $totalSolicitado = 0.0;
                $totalAprobado = 0.0;
                foreach ($detalles as $detalle) {
                    if (! array_key_exists($detalle->id, $cantidades)) {
                        throw ValidationException::withMessages([
                            'cantidades' => 'Indicá la cantidad aprobada para cada ítem.',
                        ]);
                    }
                    $solicitada = round((float) $detalle->cantidad_solicitada, 4);
                    $aprobada = round((float) $cantidades[$detalle->id], 4);
                    if ($aprobada > $solicitada) {
                        throw ValidationException::withMessages([
                            "cantidades.{$detalle->id}" => 'La cantidad aprobada no puede superar la solicitada.',
                        ]);
                    }
                    $totalSolicitado += $solicitada;
                    $totalAprobado += $aprobada;
                    $detalle->update([
                        'cantidad_aprobada' => $aprobada,
                        'respuesta_centro' => $respuestas[$detalle->id] ?? null,
                    ]);
                }

                if ($totalAprobado <= 0) {
                    throw ValidationException::withMessages([
                        'cantidades' => 'Aprobá al menos una unidad o rechazá el pedido.',
                    ]);
                }
                $estado = $totalAprobado < $totalSolicitado
                    ? PedidoSucursal::ESTADO_APROBADO_PARCIAL
                    : PedidoSucursal::ESTADO_APROBADO;
            }

            $pedido->update([
                'estado' => $estado,
                'respuesta_centro' => $data['respuesta_centro'] ?? null,
                'revisado_por_user_id' => $request->user()->id,
                'revisado_at' => now(),
            ]);
        });

        return redirect()->route('pedidos-sucursal.show', $pedido)
            ->with('success', 'La revisión del pedido quedó registrada.');
    }

    public function despachar(PedidoSucursal $pedido, Request $request)
    {
        $this->authorizeCentro($request->user());
        abort_unless(in_array($pedido->estado, [
            PedidoSucursal::ESTADO_APROBADO,
            PedidoSucursal::ESTADO_APROBADO_PARCIAL,
            PedidoSucursal::ESTADO_DESPACHO_PARCIAL,
        ], true), 403);

        return redirect()->route('envios.create', ['pedido' => $pedido->id]);
    }

    private function authorizePedido(PedidoSucursal $pedido, User $user): void
    {
        if ($user->esSucursal()) {
            abort_unless($pedido->sucursal_codigo === $user->sucursal_codigo, 403);
            return;
        }

        abort_unless(($user->tipo_usuario ?? 'persona') === 'persona', 403);
    }

    private function authorizeCentro(User $user): void
    {
        abort_unless(! $user->esSucursal() && ($user->tipo_usuario ?? 'persona') === 'persona', 403);
    }
}
