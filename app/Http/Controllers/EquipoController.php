<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\Factura;
use App\Models\FacturaDetalle;
use App\Models\Marca;
use App\Models\Tipo;
use App\Models\Modelo;
use App\Models\Proveedor;
use App\Models\Ubicacion;
use App\Models\Sector;
use App\Models\Puesto;
use App\Models\TipoAtributoEspecificacion;
use App\Models\EquipoAtributoValor;
use App\Services\EquipoQrIdAllocator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class EquipoController extends Controller
{
    public function index(Request $request)
    {
        $query = Equipo::where('equipos.estado', 'activo')
            ->visiblesPara($request->user())
            ->with(['marca', 'tipo', 'modelo', 'proveedor', 'ubicacion', 'sector', 'puesto', 'atributoValores.atributo']);

        if ($request->filled('search')) {
            if ($request->filled('searchColumn')) {
                $column = $request->searchColumn;
                $searchTerm = '%' . $request->search . '%';
                switch ($column) {
                    case 'id':
                        $query->where('equipos.id', 'like', $searchTerm);
                        break;
                    case 'serie':
                        $query->where('equipos.serie', 'like', $searchTerm);
                        break;
                    case 'tipo':
                        $query->whereHas('tipo', function($q) use ($searchTerm) {
                            $q->where('nombreTipo', 'like', $searchTerm);
                        });
                        break;
                    case 'marca':
                        $query->whereHas('marca', function($q) use ($searchTerm) {
                            $q->where('marca', 'like', $searchTerm);
                        });
                        break;
                    case 'modelo':
                        $query->whereHas('modelo', function($q) use ($searchTerm) {
                            $q->where('modelo', 'like', $searchTerm);
                        });
                        break;
                    case 'proveedor':
                        $query->whereHas('proveedor', function($q) use ($searchTerm) {
                            $q->where('proveedor', 'like', $searchTerm);
                        });
                        break;
                    case 'numeroFactura':
                        $query->where('equipos.numeroFactura', 'like', $searchTerm);
                        break;
                    case 'ubicacion':
                        $query->whereHas('ubicacion', function($q) use ($searchTerm) {
                            $q->where('nombre', 'like', $searchTerm);
                        });
                        break;
                    case 'sector':
                        $query->whereHas('sector', function($q) use ($searchTerm) {
                            $q->where('nombre', 'like', $searchTerm);
                        });
                        break;
                    case 'puesto':
                        $query->whereHas('puesto', function($q) use ($searchTerm) {
                            $q->where('nombre', 'like', $searchTerm);
                        });
                        break;
                    default:
                        // Búsqueda general si no se especifica columna válida
                        $query->where(function($q) use ($request) {
                            $q->where('equipos.serie', 'like', '%' . $request->search . '%')
                              ->orWhere('equipos.observacion', 'like', '%' . $request->search . '%')
                              ->orWhereHas('marca', function($sub) use ($request) { $sub->where('marca', 'like', '%' . $request->search . '%'); })
                              ->orWhereHas('modelo', function($sub) use ($request) { $sub->where('modelo', 'like', '%' . $request->search . '%'); })
                              ->orWhereHas('proveedor', function($sub) use ($request) { $sub->where('proveedor', 'like', '%' . $request->search . '%'); });
                        });
                        break;
                }
            } else {
                $query->where(function($q) use ($request) {
                    $q->where('equipos.serie', 'like', '%' . $request->search . '%')
                      ->orWhere('equipos.observacion', 'like', '%' . $request->search . '%')
                      ->orWhereHas('marca', function($sub) use ($request) { $sub->where('marca', 'like', '%' . $request->search . '%'); })
                      ->orWhereHas('modelo', function($sub) use ($request) { $sub->where('modelo', 'like', '%' . $request->search . '%'); })
                      ->orWhereHas('proveedor', function($sub) use ($request) { $sub->where('proveedor', 'like', '%' . $request->search . '%'); });
                });
            }
        }

        // Ordenamiento por columna
        $column = $request->input('column', 'id');
        $order = $request->input('order', 'asc');
        
        $allowedColumns = ['id', 'serie', 'observacion', 'estado', 'marca', 'tipo', 'modelo', 'proveedor', 'ubicacion', 'sector', 'puesto', 'created_at'];
        if (!in_array($column, $allowedColumns)) {
            $column = 'id';
        }
        
        $order = in_array($order, ['asc', 'desc']) ? $order : 'asc';

        // Ordenamiento según la columna
        switch ($column) {
            case 'marca':
                $query->join('marcas', 'equipos.idMarca', '=', 'marcas.idMarca')
                      ->orderBy('marcas.marca', $order)
                      ->select('equipos.*');
                break;
            case 'tipo':
                $query->join('tipos', 'equipos.idTipo', '=', 'tipos.idTipo')
                      ->orderBy('tipos.nombreTipo', $order)
                      ->select('equipos.*');
                break;
            case 'modelo':
                $query->join('modelos', 'equipos.idModelo', '=', 'modelos.idModelo')
                      ->orderBy('modelos.modelo', $order)
                      ->select('equipos.*');
                break;
            case 'proveedor':
                $query->leftJoin('proveedores', 'equipos.idProveedor', '=', 'proveedores.idProveedor')
                      ->orderBy('proveedores.proveedor', $order)
                      ->select('equipos.*');
                break;
            case 'ubicacion':
                $query->join('ubicaciones', 'equipos.ubicacion_id', '=', 'ubicaciones.id')
                      ->orderBy('ubicaciones.nombre', $order)
                      ->select('equipos.*');
                break;
            case 'sector':
                $query->join('sectores', 'equipos.sector_id', '=', 'sectores.id')
                      ->orderBy('sectores.nombre', $order)
                      ->select('equipos.*');
                break;
            case 'puesto':
                $query->leftJoin('puestos', 'equipos.puesto_id', '=', 'puestos.id')
                      ->orderBy('puestos.nombre', $order)
                      ->select('equipos.*');
                break;
            default:
                $query->orderBy($column, $order);
                break;
        }

        $equipos = $query->get();
        if (auth()->user()?->nivel === 1) {
            return view('equipos.index', compact('equipos'));
        }

        $this->anexarDatosFacturaAEquipos($equipos);

        $marcas      = Marca::activos()->orderBy('marca')->get();
        $tipos       = Tipo::activos()->orderBy('nombreTipo')->get();
        $modelos     = Modelo::activos()->orderBy('modelo')->get();
        $ubicaciones = Ubicacion::activos()->orderBy('codigo')->orderBy('nombre')->get();
        $sectores    = Sector::activos()->orderBy('nombre')->get();

        return view('equipos.index', compact(
            'equipos', 'marcas', 'tipos', 'modelos', 'ubicaciones', 'sectores'
        ));
    }

    public function inactivos(Request $request)
    {
        $query = Equipo::where('equipos.estado', 'baja')
            ->with(['marca', 'tipo', 'modelo', 'proveedor', 'ubicacion', 'sector', 'puesto', 'atributoValores.atributo']);

        if ($request->filled('search')) {
            $query->where(function($q) use ($request) {
                $q->where('equipos.serie', 'like', '%' . $request->search . '%')
                  ->orWhere('equipos.observacion', 'like', '%' . $request->search . '%')
                  ->orWhereHas('marca', function($sub) use ($request) { $sub->where('marca', 'like', '%' . $request->search . '%'); })
                  ->orWhereHas('modelo', function($sub) use ($request) { $sub->where('modelo', 'like', '%' . $request->search . '%'); })
                  ->orWhereHas('proveedor', function($sub) use ($request) { $sub->where('proveedor', 'like', '%' . $request->search . '%'); });
            });
        }

        $column = $request->input('column', 'id');
        $order = $request->input('order', 'asc');
        
        $allowedColumns = ['id', 'serie', 'observacion', 'estado', 'marca', 'tipo', 'modelo', 'proveedor', 'ubicacion', 'sector', 'puesto', 'created_at'];
        if (!in_array($column, $allowedColumns)) {
            $column = 'id';
        }
        
        $order = in_array($order, ['asc', 'desc']) ? $order : 'asc';

        switch ($column) {
            case 'marca':
                $query->join('marcas', 'equipos.idMarca', '=', 'marcas.idMarca')
                      ->orderBy('marcas.marca', $order)
                      ->select('equipos.*');
                break;
            case 'tipo':
                $query->join('tipos', 'equipos.idTipo', '=', 'tipos.idTipo')
                      ->orderBy('tipos.nombreTipo', $order)
                      ->select('equipos.*');
                break;
            case 'modelo':
                $query->join('modelos', 'equipos.idModelo', '=', 'modelos.idModelo')
                      ->orderBy('modelos.modelo', $order)
                      ->select('equipos.*');
                break;
            case 'proveedor':
                $query->leftJoin('proveedores', 'equipos.idProveedor', '=', 'proveedores.idProveedor')
                      ->orderBy('proveedores.proveedor', $order)
                      ->select('equipos.*');
                break;
            case 'ubicacion':
                $query->join('ubicaciones', 'equipos.ubicacion_id', '=', 'ubicaciones.id')
                      ->orderBy('ubicaciones.nombre', $order)
                      ->select('equipos.*');
                break;
            case 'sector':
                $query->join('sectores', 'equipos.sector_id', '=', 'sectores.id')
                      ->orderBy('sectores.nombre', $order)
                      ->select('equipos.*');
                break;
            case 'puesto':
                $query->leftJoin('puestos', 'equipos.puesto_id', '=', 'puestos.id')
                      ->orderBy('puestos.nombre', $order)
                      ->select('equipos.*');
                break;
            default:
                $query->orderBy($column, $order);
                break;
        }

        $equipos = $query->get();
        $this->anexarDatosFacturaAEquipos($equipos);

        $marcas      = Marca::orderBy('marca')->get();
        $tipos       = Tipo::orderBy('nombreTipo')->get();
        $modelos     = Modelo::orderBy('modelo')->get();
        $ubicaciones = Ubicacion::orderBy('codigo')->orderBy('nombre')->get();
        $sectores    = Sector::orderBy('nombre')->get();

        return view('equipos.index', compact(
            'equipos', 'marcas', 'tipos', 'modelos', 'ubicaciones', 'sectores'
        ));
    }

    public function crear(Request $request)
    {
        $this->mergeCleaned($request, [
            'serie' => $this->cleanString($request->input('serie')),
            'observacion' => $this->cleanTextarea($request->input('observacion')),
            'idProveedor' => $request->input('idProveedor') ?: null,
            'numeroFactura' => $this->cleanString($request->input('numeroFactura')),
            'puesto_id' => $request->input('puesto_id') ?: null,
        ]);

        $data = $request->validate([
            'serie'         => 'required|string|max:30|unique:equipos,serie',
            'observacion'   => 'nullable|string|max:1000',
            'idMarca'       => 'required|exists:marcas,idMarca',
            'idTipo'        => 'required|exists:tipos,idTipo',
            'idModelo'      => 'required|exists:modelos,idModelo',
            'idProveedor'   => 'nullable|exists:proveedores,idProveedor',
            'numeroFactura' => 'nullable|string|max:50',
            'ubicacion_id'  => 'required|exists:ubicaciones,id',
            'sector_id'     => 'required|exists:sectores,id',
            'puesto_id'     => 'nullable|exists:puestos,id',
            'imagen'        => 'nullable|image|mimes:jpeg,png,gif|max:2048',
            'vtoGarantia'   => 'nullable|date',
            'precio'        => 'required|numeric|gt:0',
            'idDetalleFactura' => 'nullable|integer|exists:factura_detalles,idFacturaDet',
            'qr_grande' => 'nullable|boolean',
            'qr_pequeno' => 'nullable|boolean',
        ], [
            'precio.required' => 'Debe ingresar un precio para el equipo.',
            'precio.gt' => 'El precio del equipo debe ser mayor a 0.',
        ]);

        $qrGrande = $request->boolean('qr_grande');
        $qrPequeno = $request->boolean('qr_pequeno');
        if (! $qrGrande && ! $qrPequeno) {
            throw ValidationException::withMessages([
                'qr_tamano' => 'Seleccioná QR grande, QR pequeño o ambos.',
            ]);
        }
        $qrTipo = $qrGrande && $qrPequeno ? 'ambos' : ($qrGrande ? 'grande' : 'pequeno');
        unset($data['qr_grande'], $data['qr_pequeno']);

        $data['informa_al_seguro'] = $this->normalizarInformaSeguroRequest($request);
        if (array_key_exists('vtoGarantia', $data) && ($data['vtoGarantia'] === '' || $data['vtoGarantia'] === null)) {
            $data['vtoGarantia'] = null;
        }
        
        $this->validarRelacionEquipo($data);
        $this->validarUbicacionSectorPuesto($data);
        $this->validarCupoGestionEquipos($data);

        // Guardar primero con nombre único para evitar colisiones entre altas seguidas.
        if ($request->hasFile('imagen') && $request->file('imagen')->isValid()) {
            $imagenPath = $request->file('imagen')->store('equipos', 'public');
            if (! $imagenPath) {
                throw ValidationException::withMessages([
                    'imagen' => 'No se pudo guardar la imagen del equipo.',
                ]);
            }
            $data['imagen'] = $imagenPath;
        }

        // Eliminar campos que no existen en la tabla
        unset($data['imagen_actual']);

        $equipo = DB::transaction(function () use ($data, $qrTipo): Equipo {
            $data['id'] = app(EquipoQrIdAllocator::class)->siguiente($qrTipo, true);
            $data['qr_tamano'] = $qrTipo;

            return Equipo::crear($data);
        });
        $this->sincronizarAtributosEquipo($equipo, (int) $data['idTipo'], (array) $request->input('atributo_valores', []));

        // Asegurar que numeroFactura sea asignado correctamente
        if (empty($equipo->numeroFactura)) {
            // Si viene numeroFactura en data (desde form), usarlo
            if (!empty($data['numeroFactura'])) {
                $equipo->numeroFactura = $data['numeroFactura'];
            }
            // Si vino idFactura, buscar su número
            elseif ($request->filled('idFactura')) {
                $factura = \App\Models\Factura::find($request->input('idFactura'));
                if ($factura) {
                    $equipo->numeroFactura = $factura->numero;
                }
            }
            // Si es alta desde equipos (sin factura), usar id
            else {
                $equipo->numeroFactura = (string) $equipo->id;
            }
            $equipo->save();
        }

        $esSolicitudFactura = $request->input('origen') === 'factura';
        if ($esSolicitudFactura && $request->filled('idDetalleFactura')) {
            $detalle = FacturaDetalle::query()
                ->where('idFacturaDet', (int) $request->input('idDetalleFactura'))
                ->first();
            if ($detalle) {
                $cantidad = (float) ($detalle->cantidad ?? 0);
                $precioRenglon = (float) ($detalle->precioUnitario ?? 0);
                $data['precio'] = $cantidad > 0 ? ($precioRenglon / $cantidad) : 0;
            }
        }

        if ($esSolicitudFactura) {
            return response()->json([
                'success' => true,
                'id' => $equipo->id,
                'message' => 'Equipo creado correctamente',
            ]);
        }

        if ($request->has('window')) {
            return redirect()->route('equipos.index', ['window' => 1])
                ->with('success', 'Equipo creado correctamente');
        }

        return redirect()->route('equipos.index')
            ->with('success', 'Equipo creado correctamente');
    }

    public function serieExiste(Request $request)
    {
        $serie = $this->cleanString($request->query('serie', ''));
        if (trim($serie) === '') {
            return response()->json(['exists' => false]);
        }

        $exists = Equipo::where('serie', $serie)->exists();
        return response()->json(['exists' => $exists]);
    }

    public function siguienteId(Request $request)
    {
        $qrGrande = $request->boolean('qr_grande', true);
        $qrPequeno = $request->boolean('qr_pequeno', true);
        if (! $qrGrande && ! $qrPequeno) {
            return response()->json(['success' => false, 'message' => 'Seleccioná al menos un tamaño de QR.'], 422);
        }

        $tipo = $qrGrande && $qrPequeno ? 'ambos' : ($qrGrande ? 'grande' : 'pequeno');

        return response()->json([
            'success' => true,
            'id' => app(EquipoQrIdAllocator::class)->siguiente($tipo),
            'qr_tamano' => $tipo,
        ]);
    }

    public function actualizar(Request $request, $id)
    {
        $equipo = Equipo::activos()->findOrFail($id);
        $this->mergeCleaned($request, [
            'serie'         => $this->cleanString($request->input('serie')),
            'observacion'   => $this->cleanTextarea($request->input('observacion')),
            'numeroFactura' => $this->cleanString($request->input('numeroFactura')),
            'puesto_id' => $request->input('puesto_id') ?: null,
        ]);

        $data = $request->validate([
            'serie'         => 'required|string|max:30|unique:equipos,serie,' . $id . ',id',
            'observacion'   => 'nullable|string|max:1000',
            'idMarca'       => 'required|exists:marcas,idMarca',
            'idTipo'        => 'required|exists:tipos,idTipo',
            'idModelo'      => 'required|exists:modelos,idModelo',
            'numeroFactura' => 'nullable|string|max:50',
            'ubicacion_id'  => 'required|exists:ubicaciones,id',
            'sector_id'     => 'required|exists:sectores,id',
            'puesto_id'     => 'nullable|exists:puestos,id',
            'imagen'        => 'nullable|image|mimes:jpeg,png,gif|max:2048',
            'vtoGarantia'   => 'nullable|date',
            'precio'        => 'nullable|numeric|min:0',
        ]);

        $data['informa_al_seguro'] = $this->normalizarInformaSeguroRequest($request);
        if (array_key_exists('vtoGarantia', $data) && ($data['vtoGarantia'] === '' || $data['vtoGarantia'] === null)) {
            $data['vtoGarantia'] = null;
        }

        $this->validarRelacionEquipo($data);
        $this->validarUbicacionSectorPuesto($data);
        $this->validarCupoGestionEquipos($data, (int) $id);

        $imagenAnterior = $equipo->imagen;
        $imagenNueva = null;
        if ($request->hasFile('imagen') && $request->file('imagen')->isValid()) {
            $imagenNueva = $request->file('imagen')->store('equipos', 'public');
            if (! $imagenNueva) {
                throw ValidationException::withMessages([
                    'imagen' => 'No se pudo guardar la imagen del equipo.',
                ]);
            }
            $data['imagen'] = $imagenNueva;
        } elseif ($request->input('eliminar_imagen') === '1') {
            $data['imagen'] = null;
        }
        // Si no se envía nueva imagen ni se elimina, mantener la actual (no incluir en $data)

        // Eliminar campos que no existen en la tabla
        unset($data['imagen_actual']);
        unset($data['eliminar_imagen']);

        // Preservar numeroFactura si no viene en los datos o si está vacío
        if (empty($data['numeroFactura'])) {
            $data['numeroFactura'] = $equipo->numeroFactura;
        }

        if (! $equipo->actualizar($data)) {
            if ($imagenNueva) {
                Storage::disk('public')->delete($imagenNueva);
            }
            throw ValidationException::withMessages([
                'equipo' => 'No se pudieron guardar los cambios del equipo.',
            ]);
        }
        $this->sincronizarAtributosEquipo($equipo, (int) $data['idTipo'], (array) $request->input('atributo_valores', []));

        if (
            $imagenAnterior
            && $imagenAnterior !== $equipo->imagen
            && Storage::disk('public')->exists($imagenAnterior)
        ) {
            Storage::disk('public')->delete($imagenAnterior);
        }

        if ($request->ajax() || $request->wantsJson()) {
            $equipo->refresh()->load([
                'marca',
                'tipo',
                'modelo',
                'proveedor',
                'ubicacion',
                'sector',
                'puesto',
                'atributoValores.atributo',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Equipo actualizado correctamente',
                'equipo' => [
                    'id' => $equipo->id,
                    'serie' => $equipo->serie,
                    'idTipo' => $equipo->idTipo,
                    'tipo' => $equipo->tipo?->nombreTipo ?? '—',
                    'idMarca' => $equipo->idMarca,
                    'marca' => $equipo->marca?->marca ?? '—',
                    'idModelo' => $equipo->idModelo,
                    'modelo' => $equipo->modelo?->modelo ?? '—',
                    'idProveedor' => $equipo->idProveedor,
                    'proveedor' => $equipo->proveedor?->proveedor ?? '—',
                    'numeroFactura' => $equipo->numeroFactura,
                    'ubicacionId' => $equipo->ubicacion_id,
                    'ubicacion' => $equipo->ubicacion?->nombre ?? '—',
                    'sectorId' => $equipo->sector_id,
                    'sector' => $equipo->sector?->nombre ?? '—',
                    'puestoId' => $equipo->puesto_id,
                    'puesto' => $equipo->puesto?->nombre ?? '—',
                    'observacion' => $equipo->observacion,
                    'vtoGarantia' => $equipo->vtoGarantia,
                    'fechaInicioGarantia' => $equipo->created_at?->format('Y-m-d'),
                    'precio' => $equipo->precio,
                    'informaSeguro' => $equipo->informa_al_seguro ? 1 : 0,
                    'imagen' => $equipo->imagen,
                    'imagenUrl' => $equipo->imagen_url,
                    'atributosValores' => $equipo->atributoValores
                        ->mapWithKeys(fn ($valor) => [(string) $valor->idAtributo => $valor->valor])
                        ->all(),
                ],
            ]);
        }

        return redirect()->route('equipos.index')
            ->with('success', 'Equipo actualizado correctamente');
    }

    public function baja(Request $request, $id)
    {
        $request->validate([
            'observacion' => 'required|string|max:1000',
        ]);

        $equipo = Equipo::activos()->findOrFail($id);
        $equipo->baja($request->observacion);

        return redirect()->route('equipos.index')
            ->with('success', 'Equipo dado de baja');
    }

    public function alta($id)
    {
        $equipo = Equipo::where('estado', 'baja')->findOrFail($id);
        $this->validarCupoGestionEquipos([
            'idTipo' => $equipo->idTipo,
            'ubicacion_id' => $equipo->ubicacion_id,
            'sector_id' => $equipo->sector_id,
            'puesto_id' => $equipo->puesto_id,
        ], (int) $equipo->id);
        $equipo->darDeAlta();

        return redirect()->route('equipos.index')
            ->with('success', 'Equipo activado correctamente');
    }

    public function eliminarLote(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|min:1',
        ]);

        $ids = collect($data['ids'])->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return response()->json([
                'success' => true,
                'deleted' => 0,
                'deleted_ids' => [],
            ]);
        }

        DB::beginTransaction();
        try {
            $equipos = Equipo::whereIn('id', $ids)->get()->keyBy('id');
            $faltantes = $ids->diff($equipos->keys())->values();
            if ($faltantes->isNotEmpty()) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Algunos equipos ya no existen o no se pudieron ubicar.',
                    'missing_ids' => $faltantes->all(),
                ], 409);
            }

            foreach ($equipos as $equipo) {
                if ($equipo->imagen && Storage::disk('public')->exists($equipo->imagen)) {
                    Storage::disk('public')->delete($equipo->imagen);
                }
                $equipo->delete();
            }

            DB::commit();
            return response()->json([
                'success' => true,
                'deleted' => $ids->count(),
                'deleted_ids' => $ids->all(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'No se pudieron eliminar los equipos asociados.',
            ], 500);
        }
    }

    public function vistaQr(int $id)
    {
        $equipo = Equipo::query()
            ->with(['tipo:idTipo,nombreTipo'])
            ->findOrFail($id);

        return view('equipos.qr-vista', compact('equipo'));
    }

    /**
     * Checkbox + input hidden pueden llegar duplicados; sin hidden, el campo ausente implica false.
     */
    protected function normalizarInformaSeguroRequest(Request $request): bool
    {
        $raw = $request->input('informa_al_seguro', '0');
        if (is_array($raw)) {
            $raw = (string) collect($raw)->last();
        }

        return $raw === '1' || $raw === 1 || $raw === true;
    }

    protected function validarRelacionEquipo(array $data): void
    {
        $marcaValida = Marca::where('idMarca', $data['idMarca'])
            ->whereHas('tipos', function ($query) use ($data) {
                $query->where('tipos.idTipo', $data['idTipo']);
            })
            ->exists();

        if (! $marcaValida) {
            throw ValidationException::withMessages([
                'idMarca' => 'La marca seleccionada no corresponde al tipo elegido.',
            ]);
        }

        $modeloValido = Modelo::where('idModelo', $data['idModelo'])
            ->where('idMarca', $data['idMarca'])
            ->where('idTipo', $data['idTipo'])
            ->exists();

        if (! $modeloValido) {
            throw ValidationException::withMessages([
                'idModelo' => 'El modelo seleccionado no corresponde a la marca y tipo elegidos.',
            ]);
        }
    }

    protected function validarUbicacionSectorPuesto(array &$data): void
    {
        $sectorPertenece = DB::table('sector_ubicacion')
            ->where('ubicacion_id', (int) $data['ubicacion_id'])
            ->where('sector_id', (int) $data['sector_id'])
            ->exists();

        if (! $sectorPertenece) {
            throw ValidationException::withMessages([
                'sector_id' => 'El sector seleccionado no pertenece a la ubicación.',
            ]);
        }

        $puestosSector = Puesto::activos()
            ->where('ubicacion_id', (int) $data['ubicacion_id'])
            ->where('sector_id', (int) $data['sector_id']);

        if ($puestosSector->exists()) {
            if (empty($data['puesto_id'])) {
                throw ValidationException::withMessages([
                    'puesto_id' => 'Debe seleccionar un puesto para el sector elegido.',
                ]);
            }

            $puestoValido = Puesto::activos()
                ->where('id', (int) $data['puesto_id'])
                ->where('ubicacion_id', (int) $data['ubicacion_id'])
                ->where('sector_id', (int) $data['sector_id'])
                ->exists();

            if (! $puestoValido) {
                throw ValidationException::withMessages([
                    'puesto_id' => 'El puesto seleccionado no corresponde a la ubicación y sector.',
                ]);
            }

            return;
        }

        $data['puesto_id'] = null;
    }

    protected function validarCupoGestionEquipos(array $data, ?int $ignoreEquipoId = null): void
    {
        $ubicacionId = (int) ($data['ubicacion_id'] ?? 0);
        $sectorId = (int) ($data['sector_id'] ?? 0);
        $tipoId = (int) ($data['idTipo'] ?? 0);
        $puestoIdRaw = $data['puesto_id'] ?? null;
        $puestoId = $puestoIdRaw ? (int) $puestoIdRaw : null;

        if ($ubicacionId <= 0 || $sectorId <= 0 || $tipoId <= 0) {
            return;
        }

        $limiteQuery = DB::table('LUGARSECTORTIPO')
            ->where('CODIGOLUGAR', $ubicacionId)
            ->where('CODIGOSECTOR', $sectorId)
            ->where('CODIGOTIPO', $tipoId);

        if ($puestoId === null) {
            $limiteQuery->whereNull('CODIGOPUESTO');
        } else {
            $limiteQuery->where('CODIGOPUESTO', $puestoId);
        }

        $limiteRow = $limiteQuery->first(['CANTIDAD']);
        if (!$limiteRow || $limiteRow->CANTIDAD === null) {
            return;
        }

        $limite = (int) $limiteRow->CANTIDAD;
        if ($limite <= 0) {
            return;
        }

        $activosQuery = Equipo::query()
            ->where('estado', 'activo')
            ->where('idTipo', $tipoId)
            ->where('ubicacion_id', $ubicacionId)
            ->where('sector_id', $sectorId);

        if ($puestoId === null) {
            $activosQuery->whereNull('puesto_id');
        } else {
            $activosQuery->where('puesto_id', $puestoId);
        }

        if ($ignoreEquipoId) {
            $activosQuery->where('id', '!=', $ignoreEquipoId);
        }

        $cantidadActivos = (int) $activosQuery->count();
        if ($cantidadActivos < $limite) {
            return;
        }

        $idsExistentes = $activosQuery->orderBy('id')->limit(15)->pluck('id')->all();
        $idsTexto = empty($idsExistentes) ? 'sin IDs disponibles' : implode(', ', $idsExistentes);
        $alcance = $puestoId === null
            ? 'ubicación/sector'
            : 'ubicación/sector/puesto';

        throw ValidationException::withMessages([
            'idTipo' => "No se puede dar de alta este equipo: se alcanzó el límite ({$limite}) para este tipo en {$alcance}. Equipos activos en ese lugar: ID {$idsTexto}. Debe dar de baja uno para poder cargar otro.",
        ]);
    }

    protected function anexarDatosFacturaAEquipos($equipos): void
    {
        $numerosFactura = $equipos->pluck('numeroFactura')->filter()->unique()->values();
        if ($numerosFactura->isEmpty()) {
            return;
        }

        $facturasPorNumero = Factura::query()
            ->with('proveedor:idProveedor,proveedor')
            ->whereIn('numero', $numerosFactura)
            ->get()
            ->keyBy('numero');

        $idsFactura = $facturasPorNumero->pluck('idFactura')->filter()->unique()->values();
        $detallesPorFacturaConcepto = FacturaDetalle::query()
            ->whereIn('idFactura', $idsFactura)
            ->where('operacion', 'compra')
            ->where('de', 'Equipo')
            ->get(['idFactura', 'concepto', 'cantidad', 'precioUnitario'])
            ->groupBy(function ($detalle) {
                $concepto = trim((string) ($detalle->concepto ?? ''));
                return (string) $detalle->idFactura . '|' . mb_strtolower($concepto);
            });

        $equipos->each(function ($equipo) use ($facturasPorNumero, $detallesPorFacturaConcepto) {
            $factura = $facturasPorNumero->get($equipo->numeroFactura);
            $equipo->factura_total = $factura?->total;
            $equipo->factura_fecha = $factura?->fecha?->format('Y-m-d');
            $equipo->factura_proveedor_id = $factura?->idProveedor;
            $equipo->factura_proveedor_nombre = $factura?->proveedor?->proveedor;

            $equipo->factura_precio_equipo = null;
            if (! $factura) {
                return;
            }

            $prefijo = 'Creado desde factura - ';
            $obs = trim((string) ($equipo->observacion ?? ''));
            if (!str_starts_with($obs, $prefijo)) {
                return;
            }

            $concepto = trim(substr($obs, strlen($prefijo)));
            if ($concepto === '') {
                return;
            }

            $clave = (string) $factura->idFactura . '|' . mb_strtolower($concepto);
            $detalle = $detallesPorFacturaConcepto->get($clave)?->first();
            if (! $detalle) {
                return;
            }

            $cantidad = (float) ($detalle->cantidad ?? 0);
            $precioRenglon = (float) ($detalle->precioUnitario ?? 0);
            $equipo->factura_precio_equipo = $cantidad > 0 ? ($precioRenglon / $cantidad) : 0;
        });
    }

    public function atributosPorTipo(int $idTipo)
    {
        $tipo = Tipo::activos()->where('idTipo', $idTipo)->firstOrFail();

        $atributos = TipoAtributoEspecificacion::query()
            ->with('atributo:idAtributo,nombre')
            ->where('idTipo', $tipo->idTipo)
            ->orderBy('idAtributo')
            ->get()
            ->map(function (TipoAtributoEspecificacion $esp) {
                $opciones = $this->extraerOpciones($esp->valores_permitidos);
                return [
                    'idAtributo' => (int) $esp->idAtributo,
                    'nombre' => $esp->atributo?->nombre ?? ('Atributo #' . $esp->idAtributo),
                    'unidad_medida' => $esp->unidad_medida,
                    'tipo_especificacion' => 'rango_valores',
                    'opciones' => $opciones,
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'tipo' => [
                'idTipo' => $tipo->idTipo,
                'nombreTipo' => $tipo->nombreTipo,
            ],
            'atributos' => $atributos,
        ]);
    }

    protected function sincronizarAtributosEquipo(Equipo $equipo, int $idTipo, array $valores): void
    {
        $definidos = TipoAtributoEspecificacion::query()
            ->where('idTipo', $idTipo)
            ->get(['idAtributo', 'valores_permitidos'])
            ->keyBy('idAtributo');

        if ($definidos->isEmpty()) {
            EquipoAtributoValor::where('equipo_id', $equipo->id)->delete();
            return;
        }

        $permitidosPorAtributo = [];
        foreach ($definidos as $idAtributo => $def) {
            $permitidosPorAtributo[(int) $idAtributo] = $this->extraerOpciones($def->valores_permitidos);
        }

        $aGuardar = [];
        foreach ($valores as $idAtributoRaw => $valorRaw) {
            $idAtributo = (int) $idAtributoRaw;
            if (!isset($permitidosPorAtributo[$idAtributo])) {
                continue;
            }

            $valor = $this->cleanString(is_scalar($valorRaw) ? (string) $valorRaw : null);
            if ($valor === null) {
                continue;
            }

            $permitidos = $permitidosPorAtributo[$idAtributo];
            if (!empty($permitidos)) {
                $esValido = collect($permitidos)->contains(function ($op) use ($valor) {
                    return mb_strtolower(trim((string) $op)) === mb_strtolower($valor);
                });
                if (!$esValido) {
                    continue;
                }
            }

            $aGuardar[$idAtributo] = $valor;
        }

        DB::transaction(function () use ($equipo, $aGuardar) {
            $ids = array_keys($aGuardar);
            if (empty($ids)) {
                EquipoAtributoValor::where('equipo_id', $equipo->id)->delete();
                return;
            }

            EquipoAtributoValor::where('equipo_id', $equipo->id)
                ->whereNotIn('idAtributo', $ids)
                ->delete();

            foreach ($aGuardar as $idAtributo => $valor) {
                EquipoAtributoValor::updateOrCreate(
                    ['equipo_id' => $equipo->id, 'idAtributo' => $idAtributo],
                    ['valor' => $valor]
                );
            }
        });
    }

    protected function extraerOpciones(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $json = json_decode($raw, true);
        if (is_array($json)) {
            return collect($json)
                ->map(fn ($item) => trim((string) $item))
                ->filter(fn ($item) => $item !== '')
                ->values()
                ->all();
        }

        if (str_contains($raw, "\n")) {
            return collect(preg_split('/\R/u', $raw) ?: [])
                ->map(fn ($item) => trim((string) $item))
                ->filter(fn ($item) => $item !== '')
                ->values()
                ->all();
        }

        return collect(explode(',', $raw))
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->values()
            ->all();
    }
}
