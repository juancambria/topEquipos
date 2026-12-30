<?php

namespace App\Http\Controllers;

use App\Models\Puesto;
use App\Models\Sector;
use App\Models\Ubicacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PuestoController extends Controller
{
    public function index(Request $request)
    {
        $query = Puesto::with(['ubicacion:id,nombre,codigo', 'sector:id,nombre'])->activos();

        if ($request->filled('search')) {
            $search = '%' . $request->search . '%';
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', $search)
                    ->orWhereHas('ubicacion', fn ($u) => $u->where('nombre', 'like', $search)->orWhere('codigo', 'like', $search))
                    ->orWhereHas('sector', fn ($s) => $s->where('nombre', 'like', $search));
            });
        }

        $column = $request->input('column', 'id');
        $order = in_array($request->input('order', 'asc'), ['asc', 'desc'], true) ? $request->input('order', 'asc') : 'asc';
        if (!in_array($column, ['id', 'nombre', 'created_at'], true)) {
            $column = 'id';
        }

        $puestos = $query->orderBy($column, $order)->get();
        $ubicaciones = Ubicacion::activos()->orderBy('codigo')->orderBy('nombre')->get(['id', 'codigo', 'nombre']);

        return view('puestos.index', compact('puestos', 'ubicaciones'));
    }

    public function apiPorSector(int $ubicacionId, int $sectorId): JsonResponse
    {
        $puestos = Puesto::activos()
            ->where('ubicacion_id', $ubicacionId)
            ->where('sector_id', $sectorId)
            ->orderBy('nombre')
            ->get(['id', 'nombre']);

        return response()->json($puestos);
    }

    public function crear(Request $request)
    {
        $data = $this->validarAltaMultiple($request);
        $puestos = DB::transaction(function () use ($data) {
            return collect($data['nombres'])->map(function (string $nombre) use ($data) {
                return Puesto::create([
                    'ubicacion_id' => $data['ubicacion_id'],
                    'sector_id' => $data['sector_id'],
                    'nombre' => $nombre,
                ]);
            });
        });

        $cantidad = $puestos->count();
        $message = $cantidad === 1
            ? 'Puesto creado correctamente'
            : $cantidad . ' puestos creados correctamente';

        if ($request->ajax() || $request->wantsJson()) {
            $ubicacion = Ubicacion::find($data['ubicacion_id']);
            $sector = Sector::find($data['sector_id']);
            return response()->json([
                'success' => true,
                'id' => $puestos->first()->id,
                'nombre' => $puestos->first()->nombre,
                'puestos' => $puestos->map(fn (Puesto $puesto) => [
                    'id' => $puesto->id,
                    'nombre' => $puesto->nombre,
                ])->values(),
                'ubicacion' => [
                    'id' => $ubicacion->id,
                    'codigo' => $ubicacion->codigo,
                    'nombre' => $ubicacion->nombre,
                ],
                'sector' => [
                    'id' => $sector->id,
                    'nombre' => $sector->nombre,
                ],
                'message' => $message,
            ]);
        }

        return redirect()->route('puestos.index')->with('success', $message);
    }

    public function actualizar(Request $request, int $id)
    {
        $puesto = Puesto::activos()->findOrFail($id);
        $data = $this->validar($request, $puesto->id);
        $puesto->update($data);

        if ($request->ajax() || $request->wantsJson()) {
            $puesto->load(['ubicacion:id,nombre,codigo', 'sector:id,nombre']);
            return response()->json([
                'success' => true,
                'message' => 'Puesto actualizado correctamente',
                'puesto' => [
                    'id' => $puesto->id,
                    'nombre' => $puesto->nombre,
                    'ubicacion_id' => $puesto->ubicacion_id,
                    'ubicacion' => [
                        'id' => $puesto->ubicacion?->id,
                        'codigo' => $puesto->ubicacion?->codigo,
                        'nombre' => $puesto->ubicacion?->nombre,
                    ],
                    'sector_id' => $puesto->sector_id,
                    'sector' => [
                        'id' => $puesto->sector?->id,
                        'nombre' => $puesto->sector?->nombre,
                    ],
                ],
            ]);
        }

        return redirect()->route('puestos.index')->with('success', 'Puesto actualizado correctamente');
    }

    public function baja(Request $request, int $id)
    {
        $puesto = Puesto::activos()->findOrFail($id);
        if ($puesto->equipos()->where('estado', 'activo')->exists()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar el puesto porque tiene equipos activos.',
                ], 409);
            }

            return redirect()->back()->with('error', 'No se puede eliminar el puesto porque tiene equipos activos.');
        }

        $puesto->update(['estado' => 'baja']);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Puesto eliminado correctamente',
            ]);
        }

        return redirect()->route('puestos.index')->with('success', 'Puesto eliminado correctamente');
    }

    protected function validar(Request $request, ?int $ignoreId = null): array
    {
        $this->mergeCleaned($request, [
            'nombre' => $this->cleanUpperString($request->input('nombre')),
        ]);

        $data = $request->validate([
            'ubicacion_id' => 'required|integer|exists:ubicaciones,id',
            'sector_id' => 'required|integer|exists:sectores,id',
            'nombre' => 'required|string|max:60',
        ]);

        $pertenece = DB::table('sector_ubicacion')
            ->where('ubicacion_id', $data['ubicacion_id'])
            ->where('sector_id', $data['sector_id'])
            ->exists();

        if (!$pertenece) {
            throw ValidationException::withMessages([
                'sector_id' => 'El sector seleccionado no pertenece a la ubicación.',
            ]);
        }

        $duplicado = Puesto::activos()
            ->where('ubicacion_id', $data['ubicacion_id'])
            ->where('sector_id', $data['sector_id'])
            ->whereRaw('LOWER(TRIM(nombre)) = ?', [strtolower(trim($data['nombre']))])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($duplicado) {
            $validator = Validator::make([], []);
            $validator->errors()->add('nombre', 'Ya existe un puesto con ese nombre para el sector seleccionado.');
            throw new ValidationException($validator);
        }

        return $data;
    }

    protected function validarAltaMultiple(Request $request): array
    {
        $this->mergeCleaned($request, [
            'nombre' => $this->cleanUpperString($request->input('nombre')),
        ]);

        $data = $request->validate([
            'ubicacion_id' => 'required|integer|exists:ubicaciones,id',
            'sector_id' => 'required|integer|exists:sectores,id',
            'nombre' => 'required|string',
        ]);

        $pertenece = DB::table('sector_ubicacion')
            ->where('ubicacion_id', $data['ubicacion_id'])
            ->where('sector_id', $data['sector_id'])
            ->exists();

        if (!$pertenece) {
            throw ValidationException::withMessages([
                'sector_id' => 'El sector seleccionado no pertenece a la ubicación.',
            ]);
        }

        $nombres = $this->parsearNombresPuestos($data['nombre']);

        if (empty($nombres)) {
            throw ValidationException::withMessages([
                'nombre' => 'Ingrese al menos un puesto.',
            ]);
        }

        $largos = array_filter($nombres, fn (string $nombre) => mb_strlen($nombre) > 60);
        if (!empty($largos)) {
            throw ValidationException::withMessages([
                'nombre' => 'Cada puesto debe tener 60 caracteres como máximo.',
            ]);
        }

        $normalizados = array_map(fn (string $nombre) => mb_strtolower(trim($nombre)), $nombres);
        $repetidos = array_diff_assoc($normalizados, array_unique($normalizados));
        if (!empty($repetidos)) {
            throw ValidationException::withMessages([
                'nombre' => 'Hay puestos repetidos en la carga.',
            ]);
        }

        $duplicados = Puesto::activos()
            ->where('ubicacion_id', $data['ubicacion_id'])
            ->where('sector_id', $data['sector_id'])
            ->whereIn(DB::raw('LOWER(TRIM(nombre))'), $normalizados)
            ->pluck('nombre')
            ->all();

        if (!empty($duplicados)) {
            throw ValidationException::withMessages([
                'nombre' => 'Ya existe uno o más puestos para el sector seleccionado: ' . implode(', ', $duplicados) . '.',
            ]);
        }

        return [
            'ubicacion_id' => $data['ubicacion_id'],
            'sector_id' => $data['sector_id'],
            'nombres' => $nombres,
        ];
    }

    protected function parsearNombresPuestos(string $nombre): array
    {
        return collect(explode('-', $nombre))
            ->map(fn (string $parte) => $this->cleanUpperString($parte))
            ->filter()
            ->values()
            ->all();
    }
}
