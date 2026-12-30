<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\Tipo;
use App\Models\Puesto;
use App\Models\Ubicacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GestionEquipoSectorController extends Controller
{
    public function index()
    {
        $ubicaciones = Ubicacion::activos()
            ->orderBy('nombre')
            ->get(['id', 'nombre']);

        return view('lugares.gestion-equipos-sector', compact('ubicaciones'));
    }

    public function sectoresPorUbicacion(int $ubicacionId): JsonResponse
    {
        $sectores = DB::table('sectores')
            ->join('sector_ubicacion', 'sector_ubicacion.sector_id', '=', 'sectores.id')
            ->where('sector_ubicacion.ubicacion_id', $ubicacionId)
            ->where('sectores.estado', 'activo')
            ->orderBy('sectores.nombre')
            ->get([
                'sectores.id',
                'sectores.nombre',
            ]);

        return response()->json($sectores);
    }

    public function tiposPorSector(int $ubicacionId, int $sectorId): JsonResponse
    {
        $puestoId = request()->integer('puesto_id');
        $asociacionExiste = DB::table('sector_ubicacion')
            ->where('ubicacion_id', $ubicacionId)
            ->where('sector_id', $sectorId)
            ->exists();

        if (!$asociacionExiste) {
            return response()->json([
                'success' => false,
                'message' => 'El sector no pertenece a la ubicación seleccionada.',
            ], 404);
        }

        $puestos = Puesto::activos()
            ->where('ubicacion_id', $ubicacionId)
            ->where('sector_id', $sectorId)
            ->orderBy('nombre')
            ->get(['id', 'nombre']);

        $usaPuestos = $puestos->isNotEmpty();
        if ($usaPuestos && !$puestoId) {
            return response()->json([
                'success' => true,
                'usa_puestos' => true,
                'puestos' => $puestos,
                'asignados' => [],
                'disponibles' => [],
            ]);
        }

        if ($usaPuestos) {
            $puestoValido = $puestos->contains(fn ($puesto) => (int) $puesto->id === (int) $puestoId);
            if (!$puestoValido) {
                return response()->json([
                    'success' => false,
                    'message' => 'El puesto seleccionado no corresponde al sector elegido.',
                ], 422);
            }
        }

        $asignados = DB::table('LUGARSECTORTIPO as lst')
            ->join('tipos', 'tipos.idTipo', '=', 'lst.CODIGOTIPO')
            ->where('lst.CODIGOLUGAR', $ubicacionId)
            ->where('lst.CODIGOSECTOR', $sectorId)
            ->when(
                $usaPuestos,
                fn ($query) => $query->where('lst.CODIGOPUESTO', $puestoId),
                fn ($query) => $query->whereNull('lst.CODIGOPUESTO')
            )
            ->where('tipos.estado', 'activo')
            ->orderBy('tipos.nombreTipo')
            ->get([
                'tipos.idTipo',
                'tipos.nombreTipo',
                'lst.CANTIDAD',
            ]);

        $tiposAsignadosIds = $asignados->pluck('idTipo');

        $disponibles = Tipo::activos()
            ->when($tiposAsignadosIds->isNotEmpty(), function ($query) use ($tiposAsignadosIds) {
                $query->whereNotIn('idTipo', $tiposAsignadosIds);
            })
            ->orderBy('nombreTipo')
            ->get(['idTipo', 'nombreTipo']);

        return response()->json([
            'success' => true,
            'usa_puestos' => $usaPuestos,
            'puestos' => $puestos,
            'puesto_id' => $usaPuestos ? (int) $puestoId : null,
            'asignados' => $asignados,
            'disponibles' => $disponibles,
        ]);
    }

    public function asignarTipo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ubicacion_id' => 'required|integer|exists:ubicaciones,id',
            'sector_id' => 'required|integer|exists:sectores,id',
            'puesto_id' => 'nullable|integer|exists:puestos,id',
            'tipo_id' => 'required|integer|exists:tipos,idTipo',
        ]);

        $asociacionExiste = DB::table('sector_ubicacion')
            ->where('ubicacion_id', $data['ubicacion_id'])
            ->where('sector_id', $data['sector_id'])
            ->exists();

        if (!$asociacionExiste) {
            return response()->json([
                'success' => false,
                'message' => 'El sector no pertenece a la ubicación seleccionada.',
            ], 422);
        }

        $contexto = $this->resolverContextoPuesto(
            (int) $data['ubicacion_id'],
            (int) $data['sector_id'],
            isset($data['puesto_id']) ? (int) $data['puesto_id'] : null
        );
        if (!$contexto['ok']) {
            return response()->json([
                'success' => false,
                'message' => $contexto['message'],
            ], 422);
        }

        $puestoId = $contexto['puesto_id'];
        $yaExisteQuery = DB::table('LUGARSECTORTIPO')
            ->where('CODIGOLUGAR', $data['ubicacion_id'])
            ->where('CODIGOSECTOR', $data['sector_id'])
            ->where('CODIGOTIPO', $data['tipo_id']);
        if ($puestoId === null) {
            $yaExisteQuery->whereNull('CODIGOPUESTO');
        } else {
            $yaExisteQuery->where('CODIGOPUESTO', $puestoId);
        }
        $yaExiste = $yaExisteQuery->exists();

        if ($yaExiste) {
            return response()->json([
                'success' => false,
                'message' => 'Ese tipo ya está asignado al sector seleccionado.',
            ], 422);
        }

        DB::table('LUGARSECTORTIPO')->insert([
            'CODIGOLUGAR' => $data['ubicacion_id'],
            'CODIGOSECTOR' => $data['sector_id'],
            'CODIGOPUESTO' => $puestoId,
            'CODIGOTIPO' => $data['tipo_id'],
            'CANTIDAD' => 1,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Tipo asignado correctamente.',
        ]);
    }

    public function quitarTipo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ubicacion_id' => 'required|integer|exists:ubicaciones,id',
            'sector_id' => 'required|integer|exists:sectores,id',
            'puesto_id' => 'nullable|integer|exists:puestos,id',
            'tipo_id' => 'required|integer|exists:tipos,idTipo',
        ]);

        $contexto = $this->resolverContextoPuesto(
            (int) $data['ubicacion_id'],
            (int) $data['sector_id'],
            isset($data['puesto_id']) ? (int) $data['puesto_id'] : null
        );
        if (!$contexto['ok']) {
            return response()->json([
                'success' => false,
                'message' => $contexto['message'],
            ], 422);
        }

        $puestoId = $contexto['puesto_id'];

        $equiposQuery = Equipo::activos()
            ->where('ubicacion_id', $data['ubicacion_id'])
            ->where('sector_id', $data['sector_id'])
            ->where('idTipo', $data['tipo_id']);
        if ($puestoId === null) {
            $equiposQuery->whereNull('puesto_id');
        } else {
            $equiposQuery->where('puesto_id', $puestoId);
        }

        if ($equiposQuery->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'No se puede quitar este tipo porque tiene equipos activos asociados al sector o puesto seleccionado.',
            ], 422);
        }

        $query = DB::table('LUGARSECTORTIPO')
            ->where('CODIGOLUGAR', $data['ubicacion_id'])
            ->where('CODIGOSECTOR', $data['sector_id'])
            ->where('CODIGOTIPO', $data['tipo_id']);
        if ($puestoId === null) {
            $query->whereNull('CODIGOPUESTO');
        } else {
            $query->where('CODIGOPUESTO', $puestoId);
        }
        $query->delete();

        return response()->json([
            'success' => true,
            'message' => 'Tipo quitado del sector.',
        ]);
    }

    public function actualizarCantidad(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ubicacion_id' => 'required|integer|exists:ubicaciones,id',
            'sector_id' => 'required|integer|exists:sectores,id',
            'puesto_id' => 'nullable|integer|exists:puestos,id',
            'tipo_id' => 'required|integer|exists:tipos,idTipo',
            'cantidad' => 'nullable|integer|min:1',
        ]);

        $contexto = $this->resolverContextoPuesto(
            (int) $data['ubicacion_id'],
            (int) $data['sector_id'],
            isset($data['puesto_id']) ? (int) $data['puesto_id'] : null
        );
        if (!$contexto['ok']) {
            return response()->json([
                'success' => false,
                'message' => $contexto['message'],
            ], 422);
        }

        $puestoId = $contexto['puesto_id'];

        $query = DB::table('LUGARSECTORTIPO')
            ->where('CODIGOLUGAR', $data['ubicacion_id'])
            ->where('CODIGOSECTOR', $data['sector_id'])
            ->where('CODIGOTIPO', $data['tipo_id']);
        if ($puestoId === null) {
            $query->whereNull('CODIGOPUESTO');
        } else {
            $query->where('CODIGOPUESTO', $puestoId);
        }
        $afectadas = $query->update(['CANTIDAD' => $data['cantidad']]);

        if ($afectadas === 0) {
            return response()->json([
                'success' => false,
                'message' => 'No se encontró la relación para actualizar la cantidad.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Cantidad actualizada.',
        ]);
    }

    protected function resolverContextoPuesto(int $ubicacionId, int $sectorId, ?int $puestoId): array
    {
        $puestos = Puesto::activos()
            ->where('ubicacion_id', $ubicacionId)
            ->where('sector_id', $sectorId)
            ->get(['id']);

        if ($puestos->isEmpty()) {
            return ['ok' => true, 'puesto_id' => null];
        }

        if (!$puestoId) {
            return ['ok' => false, 'message' => 'Debe seleccionar un puesto para este sector.'];
        }

        $puestoValido = $puestos->contains(fn ($puesto) => (int) $puesto->id === $puestoId);
        if (!$puestoValido) {
            return ['ok' => false, 'message' => 'El puesto indicado no pertenece al sector seleccionado.'];
        }

        return ['ok' => true, 'puesto_id' => $puestoId];
    }
}
