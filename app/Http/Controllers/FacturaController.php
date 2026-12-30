<?php

namespace App\Http\Controllers;

use App\Models\Factura;
use App\Models\FacturaDetalle;
use App\Models\FacturaPdf;
use App\Models\Historial;
use App\Models\Proveedor;
use App\Models\Equipo;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Tipo;
use App\Models\Ubicacion;
use App\Models\Sector;
use App\Models\Herramienta;
use App\Models\Material;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FacturaController extends Controller
{
    /** Cantidad máxima de PDF por factura (ya guardados + nuevos en un mismo guardado). */
    private const MAX_PDFS_POR_FACTURA = 5;
    private const DOLAR_CACHE_KEY = 'dolar.oficial.v1';
    private const DOLAR_OFICIAL_API_URL = 'https://dolarapi.com/v1/dolares/oficial';
    private static ?bool $facturasTieneCamposUsd = null;

    public function index(Request $request)
    {
        $query = Factura::with('proveedor');

        // Filtro por proveedor
        if ($request->filled('proveedor')) {
            $query->where('idProveedor', $request->proveedor);
        }

        // Busqueda por numero o observacion
        if ($request->filled('buscar')) {
            $query->buscar($request->buscar);
        }

        // Ordenamiento
        $column = $request->input('column', 'idFactura');
        $order = $request->input('order', 'desc');
        
        $allowedColumns = ['idFactura', 'numero', 'fecha', 'total', 'created_at'];
        if (!in_array($column, $allowedColumns)) {
            $column = 'idFactura';
        }
        
        $order = in_array($order, ['asc', 'desc']) ? $order : 'desc';
        
        $query->orderBy($column, $order);

        $facturas = $query->get();
        $proveedores = Proveedor::activos()->orderBy('proveedor')->get();

        // Variables para el modal de equipos
        $marcas = Marca::activos()->orderBy('marca')->get();
        $modelos = Modelo::activos()->with('marca')->orderBy('modelo')->get();
        $tipos = Tipo::activos()->orderBy('nombreTipo')->get();
        $ubicaciones = Ubicacion::activos()->orderBy('nombre')->get();
        $sectores = Sector::activos()->orderBy('nombre')->get();

        return view('facturas.index', compact('facturas', 'proveedores', 'marcas', 'modelos', 'tipos', 'ubicaciones', 'sectores'));
    }

    public function show($id)
    {
        try {
            $factura = Factura::with('proveedor')->findOrFail($id);
            $factura->load(['detalles.equipo.tipo', 'detalles.ubicacion', 'detalles.sector', 'pdfs']);
            
            $detallesCompra = $factura->detalles->filter(fn($d) => $d->operacion === 'compra');

            $detallesConAltas = $detallesCompra->map(function ($detalle) use ($factura) {
                $equipos = collect();
                $herramientas = collect();
                $materiales = collect();

                if ($detalle->de === 'Equipo') {
                    $equipos = Equipo::where('numeroFactura', $factura->numero)
                        ->where('observacion', 'LIKE', '%' . $detalle->concepto . '%')
                        ->with('tipo')
                        ->get(['id', 'serie', 'idTipo'])
                        ->map(fn($e) => [
                            'id' => $e->id,
                            'serie' => $e->serie,
                            'tipo' => $e->tipo->nombreTipo ?? 'N/A'
                        ]);
                }

                if ($detalle->de === 'Herramienta') {
                    $queryHerramientas = Herramienta::with(['familia', 'marca', 'modelo']);
                    if (!empty($detalle->idCodigoCodigo)) {
                        $queryHerramientas->where('id', (int) $detalle->idCodigoCodigo);
                    } else {
                        $queryHerramientas->where('descripcion', $detalle->concepto)->latest('id')->limit(1);
                    }
                    $herramientas = $queryHerramientas->get()
                        ->map(fn($h) => [
                            'id' => $h->id,
                            'descripcion' => $h->descripcion,
                            'familia' => $h->familia->nombre ?? 'N/A',
                            'marca' => $h->marca->nombre ?? 'N/A',
                            'modelo' => $h->modelo->nombre ?? 'N/A',
                        ]);
                }

                if ($detalle->de === 'Material') {
                    $queryMateriales = Material::with(['familia', 'marca', 'modelo']);
                    if (!empty($detalle->idCodigoCodigo)) {
                        $queryMateriales->where('id', (int) $detalle->idCodigoCodigo);
                    } else {
                        $queryMateriales->where('descripcion', $detalle->concepto)->latest('id')->limit(1);
                    }
                    $materiales = $queryMateriales->get()
                        ->map(fn($m) => [
                            'id' => $m->id,
                            'descripcion' => $m->descripcion,
                            'familia' => $m->familia->nombre ?? 'N/A',
                            'marca' => $m->marca->nombre ?? 'N/A',
                            'modelo' => $m->modelo->nombre ?? 'N/A',
                            'cantidad_alta' => $detalle->cantidad,
                        ]);
                }

                return [
                    'detalle' => $detalle,
                    'equipos' => $equipos,
                    'herramientas' => $herramientas,
                    'materiales' => $materiales,
                ];
            });
            
            $detallesOrdenados = $factura->detalles->sortBy('renglonFactura')->values();

            return response()->json([
                'idFactura' => $factura->idFactura,
                'numero' => $factura->numero,
                'fecha' => $factura->fecha ? $factura->fecha->format('Y-m-d') : null,
                'idProveedor' => $factura->idProveedor,
                'proveedor' => $factura->proveedor ? $factura->proveedor->proveedor : null,
                'observacion' => $factura->observacion,
                'idOrdenDeCompra' => $factura->idOrdenDeCompra,
                'idPresupuesto' => $factura->idPresupuesto,
                'obra' => $factura->obra,
                'descripcion_contenido' => $factura->descripcion_contenido,
                'porcentajeBonificacion' => $factura->porcentajeBonificacion,
                'importeBonificacion' => $factura->importeBonificacion,
                'neto' => $factura->neto,
                'iva105' => $factura->iva105,
                'iva21' => $factura->iva21,
                'total' => $factura->total,
                'cotizacionDolar' => $factura->cotizacionDolar,
                'totalUsd' => $factura->totalUsd,
                'estado' => $factura->estado,
                'detalles' => $detallesOrdenados->map(static fn ($d) => [
                    'idFacturaDet' => $d->idFacturaDet,
                    'operacion' => $d->operacion,
                    'de' => $d->de,
                    'cantidad' => $d->cantidad,
                    'concepto' => $d->concepto,
                    'precioUnitario' => $d->precioUnitario,
                    'porcentajeIva' => $d->porcentajeIva,
                    'porcentajeDto' => $d->porcentajeDto,
                    'subtotal' => $d->subtotal,
                    'obra' => $d->obra,
                    'idCodigoCodigo' => $d->idCodigoCodigo,
                    'equipoVinculado' => $d->operacion === 'mano_obra' && $d->equipo ? [
                        'id' => $d->equipo->id,
                        'serie' => $d->equipo->serie,
                        'tipo' => $d->equipo->tipo?->nombreTipo ?? '—',
                    ] : null,
                    'ubicacionVinculada' => $d->operacion === 'mano_obra' && $d->ubicacion ? [
                        'id' => $d->ubicacion->id,
                        'codigo' => $d->ubicacion->codigo,
                        'nombre' => $d->ubicacion->nombre,
                    ] : null,
                    'sectorVinculado' => $d->operacion === 'mano_obra' && $d->sector ? [
                        'id' => $d->sector->id,
                        'nombre' => $d->sector->nombre,
                    ] : null,
                ]),
                'pdfs' => $factura->pdfs->map(static fn ($p) => [
                    'idFacturaPdf' => $p->idFacturaPdf,
                    'nombre_original' => $p->nombre_original,
                    'tamano_bytes' => $p->tamano_bytes,
                    'created_at' => $p->created_at?->format('Y-m-d H:i'),
                ]),
                'detalles_con_altas' => $detallesConAltas,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'error' => 'Factura no encontrada',
                'message' => 'La factura con ID ' . $id . ' no existe'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al obtener la factura',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function crear(Request $request)
    {
        $this->mergeCleaned($request, [
            'numero' => $this->cleanString($request->input('numero')),
            'observacion' => $this->cleanTextarea($request->input('observacion')),
            'idOrdenDeCompra' => $this->cleanDigits((string) $request->input('idOrdenDeCompra')),
            'idPresupuesto' => $this->cleanDigits((string) $request->input('idPresupuesto')),
            'obra' => $this->cleanString($request->input('obra')),
            'descripcion_contenido' => $this->cleanTextarea($request->input('descripcion_contenido')),
        ]);

        $data = $request->validate(array_merge([
            'numero' => ['required', 'string', 'max:20', 'regex:/^(\d{5}-\d{8}|\d{6}-\d{8})$/', 'unique:facturas,numero'],
            'fecha' => 'nullable|date',
            'idProveedor' => 'required|exists:proveedores,idProveedor',
            'observacion' => 'nullable|string|max:1000',
            'idOrdenDeCompra' => 'nullable|digits_between:1,10',
            'idPresupuesto' => 'nullable|digits_between:1,10',
            'obra' => 'nullable|string|max:15',
            'descripcion_contenido' => 'nullable|string|max:1000',
            'porcentajeBonificacion' => 'nullable|numeric|min:0|max:100',
            'importeBonificacion' => 'nullable|numeric|min:0',
            'detalles' => 'nullable|array|max:100',
            'detalles.*.operacion' => 'nullable|in:compra,mano_obra',
            'detalles.*.de' => 'nullable|in:Equipo,Herramienta,Material,Sucursal',
            'detalles.*.cantidad' => 'nullable|numeric|min:0.0001',
            'detalles.*.concepto' => 'nullable|string|max:150',
            'detalles.*.precioUnitario' => 'nullable|numeric|min:0',
            'detalles.*.porcentajeIva' => 'nullable|numeric|min:0|max:21',
            'detalles.*.porcentajeDto' => 'nullable|numeric|min:0|max:100',
            'detalles.*.subtotal' => 'nullable|numeric|min:0',
            'detalles.*.obra' => 'nullable|string|max:15',
            'detalles.*.idCodigoCodigo' => 'nullable|integer|min:0',
            'detalles.*.ubicacion_id' => 'nullable|integer|min:1',
            'detalles.*.sector_id' => 'nullable|integer|min:1',
            'detalles.*.ubicacion_id' => 'nullable|integer|min:1',
            'detalles.*.sector_id' => 'nullable|integer|min:1',
        ], $this->facturaPdfUploadRules()));
        $this->validarEquiposVinculadosManoObra($data['detalles'] ?? []);

        DB::beginTransaction();

        try {
            $factura = Factura::create([
                'numero' => $data['numero'],
                'fecha' => $data['fecha'] ?? null,
                'idProveedor' => $data['idProveedor'],
                'observacion' => $data['observacion'] ?? null,
                'idOrdenDeCompra' => $data['idOrdenDeCompra'] ?? null,
                'idPresupuesto' => $data['idPresupuesto'] ?? null,
                'obra' => $data['obra'] ?? null,
                'descripcion_contenido' => $data['descripcion_contenido'] ?? null,
                'porcentajeBonificacion' => $data['porcentajeBonificacion'] ?? 0,
                'importeBonificacion' => $data['importeBonificacion'] ?? 0,
            ]);

            $equiposPorCrear = [];

            // Si hay detalles, procesarlos
            if (!empty($data['detalles']) && is_array($data['detalles'])) {
                foreach ($data['detalles'] as $index => $detalleData) {
                    if (!empty($detalleData['concepto'])) {
                        $detalleData['idCodigoCodigo'] = (int) ($detalleData['idCodigoCodigo'] ?? 0);
                        $detalle = new FacturaDetalle($detalleData);
                        $detalle->idFactura = $factura->idFactura;
                        $detalle->renglonFactura = $index + 1;
                        $detalle->calcularSubtotal();
                        $detalle->save();
                        $this->registrarHistorialServicioTecnico($factura, $detalle);
                        
                        // Si es una operacion de compra de equipo, agregar a la lista
                        // Se crea una entrada por cada unidad de equipo
                        if (!empty($detalleData['operacion']) && $detalleData['operacion'] === 'compra' 
                            && !empty($detalleData['de']) && $detalleData['de'] === 'Equipo') {
                            $cantidadEquipos = intval($detalleData['cantidad'] ?? 1);
                            $precioRenglon = (float) ($detalleData['precioUnitario'] ?? 0);
                            $porcentajeIva = (float) ($detalleData['porcentajeIva'] ?? 0);
                            $precioPorEquipo = $precioRenglon * (1 + max(0, $porcentajeIva) / 100);
                            
                            // Crear una entrada por cada equipo
                            for ($i = 0; $i < $cantidadEquipos; $i++) {
                                $equiposPorCrear[] = [
                                    'idDetalle' => $detalle->idFacturaDet,
                                    'concepto' => $detalleData['concepto'] ?? '',
                                    'cantidad' => 1,
                                    'precioPorEquipo' => $precioPorEquipo,
                                    // Agregar información de grupo para auto-completar
                                    'cantidadOriginal' => $cantidadEquipos,
                                    'grupoIndex' => $i,
                                ];
                            }
                        }
                    }
                }
                
                // Calcular totales de la factura
                $factura->calcularTotales();
            }

            if ($this->facturasSoportaTotalesUsd()) {
                $cotizacionDolar = $this->obtenerCotizacionDolarVentaActual();
                $totalFactura = (float) ($factura->total ?? 0);

                $factura->cotizacionDolar = $cotizacionDolar;
                $factura->totalUsd = ($cotizacionDolar !== null && $cotizacionDolar > 0)
                    ? ($totalFactura / $cotizacionDolar)
                    : null;
                $factura->save();
            }

            DB::commit();

            // Calcular el total de equipos a crear
            $totalEquiposPorCrear = count($equiposPorCrear);

            // Si hay equipos por crear, redirigir con datos para mostrar modales
            session()->forget(['equiposPorCrear', 'idFactura', 'idProveedor']);

            $warningPdf = null;
            try {
                $this->persistFacturaPdfsDesdeRequest($request, (int) $factura->idFactura);
            } catch (ValidationException $ve) {
                $errs = $ve->errors();
                $warningPdf = $errs['pdfs'][0]
                    ?? (\is_array($errs) ? collect($errs)->flatten()->first() : null)
                    ?? 'No se pudieron adjuntar los PDF.';
            } catch (\Throwable $ePdf) {
                report($ePdf);
                $warningPdf = 'La factura quedó registrada, pero no se pudieron adjuntar uno o más PDF. Podés intentar cargarlos al editar la factura.';
            }

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Factura creada correctamente.',
                    'warning' => $warningPdf,
                    'factura' => $this->datosFacturaRespuesta($factura->fresh('proveedor')),
                    'equiposPorCrear' => $equiposPorCrear,
                ]);
            }

            $redir = redirect()->to(url()->previous())
                ->with('success', 'Factura creada correctamente.');

            return $warningPdf ? $redir->with('warning', $warningPdf) : $redir;
                
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al crear la factura: ' . $e->getMessage(),
                ], 500);
            }
            return redirect()->back()->with('error', 'Error al crear la factura: ' . $e->getMessage());
        }
    }

    /**
     * Actualizar factura con todos los campos nuevos
     */
    public function actualizar(Request $request, $id)
    {
        $factura = Factura::where('idFactura', $id)->firstOrFail();

        $this->mergeCleaned($request, [
            'numero' => $this->cleanString($request->input('numero')),
            'observacion' => $this->cleanTextarea($request->input('observacion')),
            'idOrdenDeCompra' => $this->cleanDigits((string) $request->input('idOrdenDeCompra')),
            'idPresupuesto' => $this->cleanDigits((string) $request->input('idPresupuesto')),
            'obra' => $this->cleanString($request->input('obra')),
            'descripcion_contenido' => $this->cleanTextarea($request->input('descripcion_contenido')),
        ]);

        $data = $request->validate(array_merge([
            'numero' => ['required', 'string', 'max:20', 'regex:/^(\d{5}-\d{8}|\d{6}-\d{8})$/', 'unique:facturas,numero,' . $id . ',idFactura'],
            'fecha' => 'nullable|date',
            'idProveedor' => 'required|exists:proveedores,idProveedor',
            'observacion' => 'nullable|string|max:1000',
            'idOrdenDeCompra' => 'nullable|digits_between:1,10',
            'idPresupuesto' => 'nullable|digits_between:1,10',
            'obra' => 'nullable|string|max:15',
            'descripcion_contenido' => 'nullable|string|max:1000',
            'porcentajeBonificacion' => 'nullable|numeric|min:0|max:100',
            'importeBonificacion' => 'nullable|numeric|min:0',
            'detalles' => 'nullable|array|max:100',
            'detalles.*.operacion' => 'nullable|in:compra,mano_obra',
            'detalles.*.de' => 'nullable|in:Equipo,Herramienta,Material,Sucursal',
            'detalles.*.cantidad' => 'nullable|numeric|min:0.0001',
            'detalles.*.concepto' => 'nullable|string|max:150',
            'detalles.*.precioUnitario' => 'nullable|numeric|min:0',
            'detalles.*.porcentajeIva' => 'nullable|numeric|min:0|max:21',
            'detalles.*.porcentajeDto' => 'nullable|numeric|min:0|max:100',
            'detalles.*.subtotal' => 'nullable|numeric|min:0',
            'detalles.*.obra' => 'nullable|string|max:15',
            'detalles.*.idCodigoCodigo' => 'nullable|integer|min:0',
        ], $this->facturaPdfUploadRules()));
        $this->validarEquiposVinculadosManoObra($data['detalles'] ?? []);

        DB::beginTransaction();

        try {
            $factura->update([
                'numero' => $data['numero'],
                'fecha' => $data['fecha'] ?? null,
                'idProveedor' => $data['idProveedor'],
                'observacion' => $data['observacion'] ?? null,
                'idOrdenDeCompra' => $data['idOrdenDeCompra'] ?? null,
                'idPresupuesto' => $data['idPresupuesto'] ?? null,
                'obra' => $data['obra'] ?? null,
                'descripcion_contenido' => $data['descripcion_contenido'] ?? null,
                'porcentajeBonificacion' => $data['porcentajeBonificacion'] ?? 0,
                'importeBonificacion' => $data['importeBonificacion'] ?? 0,
            ]);

            // Si hay detalles, procesarlos
            if (!empty($data['detalles']) && is_array($data['detalles'])) {
                // Eliminar detalles existentes
                FacturaDetalle::where('idFactura', $factura->idFactura)->delete();
                
                foreach ($data['detalles'] as $index => $detalleData) {
                    if (!empty($detalleData['concepto'])) {
                        $detalleData['idCodigoCodigo'] = (int) ($detalleData['idCodigoCodigo'] ?? 0);
                        $detalle = new FacturaDetalle($detalleData);
                        $detalle->idFactura = $factura->idFactura;
                        $detalle->renglonFactura = $index + 1;
                        $detalle->calcularSubtotal();
                        $detalle->save();
                        $this->registrarHistorialServicioTecnico($factura, $detalle);
                    }
                }
                
                // Calcular totales de la factura
                $factura->calcularTotales();
            }

            DB::commit();

            $warningPdf = null;
            try {
                $this->persistFacturaPdfsDesdeRequest($request, (int) $factura->idFactura);
            } catch (ValidationException $ve) {
                $errs = $ve->errors();
                $warningPdf = $errs['pdfs'][0]
                    ?? (\is_array($errs) ? collect($errs)->flatten()->first() : null)
                    ?? 'No se pudieron adjuntar los PDF.';
            } catch (\Throwable $ePdf) {
                report($ePdf);
                $warningPdf = 'Los cambios se guardaron, pero no se pudieron adjuntar uno o más PDF.';
            }

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Factura actualizada correctamente.',
                    'warning' => $warningPdf,
                    'factura' => $this->datosFacturaRespuesta($factura->fresh('proveedor')),
                ]);
            }

            $redir = redirect()->back()->with('success', 'Factura actualizada correctamente');

            return $warningPdf ? $redir->with('warning', $warningPdf) : $redir;
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al actualizar la factura: ' . $e->getMessage(),
                ], 500);
            }
            return redirect()->back()->with('error', 'Error al actualizar la factura: ' . $e->getMessage());
        }
    }

    /**
     * Siguiente número sugerido: #####-######## (5 dígitos fecha compacta + 8 correlativos).
     * Los 5 dígitos izquierdos son los últimos de yymmdd (ej. 260502 → 60502).
     * Se mantiene el correlativo máximo del día entre formato nuevo y el histórico YYMMDD-########.
     */
    public function siguienteNumero()
    {
        $prefijoNuevo = substr(date('ymd'), 1);
        $prefijoViejo = date('ymd');
        $hoy = date('Y-m-d');

        $numeros = Factura::query()
            ->whereDate('created_at', $hoy)
            ->where(function ($q) use ($prefijoNuevo, $prefijoViejo): void {
                $q->where('numero', 'like', $prefijoNuevo . '-%')
                    ->orWhere('numero', 'like', $prefijoViejo . '-%');
            })
            ->pluck('numero');

        $maxSeq = 0;

        foreach ($numeros as $n) {
            $n = (string) $n;
            if (preg_match('/^(\d{5})-(\d{8})$/', $n, $m) === 1 && $m[1] === $prefijoNuevo) {
                $maxSeq = max($maxSeq, (int) $m[2]);
            }
            if (preg_match('/^(\d{6})-(\d{8})$/', $n, $m) === 1 && $m[1] === $prefijoViejo) {
                $maxSeq = max($maxSeq, (int) $m[2]);
            }
        }

        $secuencial = $maxSeq + 1;
        $numero = $prefijoNuevo . '-' . str_pad((string) $secuencial, 8, '0', STR_PAD_LEFT);

        return response()->json(['numero' => $numero]);
    }

    /**
     * Obtener equipos para autocomplete
     */
    public function equipos(Request $request)
    {
        $query = $request->get('q', '');
        $equipos = Equipo::activos()
            ->where('serie', 'like', "%{$query}%")
            ->with(['marca', 'modelo'])
            ->limit(20)
            ->get();
        
        return response()->json($equipos->map(function ($equipo) {
            return [
                'id' => $equipo->id,
                'texto' => $equipo->serie . ' - ' . ($equipo->marca->marca ?? '') . ' ' . ($equipo->modelo->modelo ?? ''),
                'serie' => $equipo->serie,
            ];
        }));
    }

    public function equiposVinculables(Request $request)
    {
        $buscar = trim((string) $request->query('q', ''));

        $equipos = Equipo::query()
            ->with(['tipo', 'marca', 'modelo'])
            ->when($buscar !== '', function ($query) use ($buscar) {
                $query->where(function ($equipoQuery) use ($buscar) {
                    $equipoQuery->where('serie', 'like', '%' . $buscar . '%')
                        ->orWhereHas('tipo', fn ($tipoQuery) => $tipoQuery->where('nombreTipo', 'like', '%' . $buscar . '%'))
                        ->orWhereHas('marca', fn ($marcaQuery) => $marcaQuery->where('marca', 'like', '%' . $buscar . '%'))
                        ->orWhereHas('modelo', fn ($modeloQuery) => $modeloQuery->where('modelo', 'like', '%' . $buscar . '%'));
                    if (ctype_digit($buscar)) {
                        $equipoQuery->orWhere('id', (int) $buscar);
                    }
                });
            })
            ->orderBy('id')
            ->get()
            ->map(fn (Equipo $equipo) => [
                'id' => $equipo->id,
                'serie' => $equipo->serie,
                'tipo' => $equipo->tipo?->nombreTipo ?? '—',
                'marca' => $equipo->marca?->marca ?? '—',
                'modelo' => $equipo->modelo?->modelo ?? '—',
            ])
            ->values();

        return response()->json(['data' => $equipos]);
    }

    public function ubicacionesVinculables(Request $request)
    {
        $buscar = trim((string) $request->query('q', ''));

        $ubicaciones = Ubicacion::activos()
            ->when($buscar !== '', function ($query) use ($buscar) {
                $query->where(function ($ubicacionQuery) use ($buscar) {
                    $ubicacionQuery->where('nombre', 'like', '%' . $buscar . '%')
                        ->orWhere('codigo', 'like', '%' . $buscar . '%')
                        ->orWhere('ciudad', 'like', '%' . $buscar . '%');
                    if (ctype_digit($buscar)) {
                        $ubicacionQuery->orWhere('id', (int) $buscar);
                    }
                });
            })
            ->orderByRaw("CAST(COALESCE(codigo, '0') AS UNSIGNED) ASC")
            ->orderBy('nombre')
            ->get(['id', 'codigo', 'nombre', 'ciudad', 'provincia'])
            ->map(fn (Ubicacion $ubicacion) => [
                'id' => $ubicacion->id,
                'codigo' => $ubicacion->codigo,
                'nombre' => $ubicacion->nombre,
                'ciudad' => $ubicacion->ciudad,
                'provincia' => $ubicacion->provincia,
            ])
            ->values();

        return response()->json(['data' => $ubicaciones]);
    }

    public function sectoresVinculables(int $ubicacionId)
    {
        Ubicacion::activos()->findOrFail($ubicacionId);

        $sectores = Sector::activos()
            ->whereHas('ubicaciones', fn ($query) => $query->where('ubicaciones.id', $ubicacionId))
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->values();

        return response()->json(['data' => $sectores]);
    }

    /**
     * Obtener modelos por marca
     */
    public function modelosPorMarca($idMarca)
    {
        $modelos = Modelo::where('idMarca', $idMarca)->activos()->get();
        return response()->json($modelos);
    }

    /**
     * Obtener sectores por ubicacion
     */
    public function sectoresPorUbicacion($idUbicacion)
    {
        $sectores = Sector::whereHas('ubicaciones', function ($query) use ($idUbicacion) {
            $query->where('ubicaciones.id', $idUbicacion);
        })->activos()->get();
        return response()->json($sectores);
    }

    public function agregarDetalle(Request $request, $id)
    {
        $factura = Factura::findOrFail($id);

        $this->mergeCleaned($request, [
            'concepto' => $this->cleanString($request->input('concepto')),
            'obra' => $this->cleanString($request->input('obra')),
        ]);

        $data = $request->validate([
            'concepto' => 'required|string|max:150',
            'cantidad' => 'required|numeric|min:0',
            'precioUnitario' => 'required|numeric|min:0',
            'porcentajeIva' => 'nullable|numeric|min:0|max:21',
            'porcentajeDto' => 'nullable|numeric|min:0|max:100',
            'operacionDe' => 'nullable|integer|min:1|max:3',
            'tipoOperacion' => 'nullable|integer|min:1|max:2',
            'obra' => 'nullable|string|max:15',
        ]);

        $ultimoRenglon = FacturaDetalle::where('idFactura', $id)->max('renglonFactura') ?? 0;

        $detalle = new FacturaDetalle($data);
        $detalle->idFactura = $id;
        $detalle->renglonFactura = $ultimoRenglon + 1;
        $detalle->save();

        // Recalcular totales
        $factura->calcularTotales();

        return redirect()->back()->with('success', 'Detalle agregado correctamente');
    }

    public function eliminarDetalle($id, $detalleId)
    {
        $detalle = FacturaDetalle::where('idFactura', $id)->findOrFail($detalleId);
        $factura = Factura::findOrFail($id);
        
        $detalle->delete();
        
        // Renumerar renglones
        $detalles = FacturaDetalle::where('idFactura', $id)->orderBy('renglonFactura')->get();
        foreach ($detalles as $index => $d) {
            $d->renglonFactura = $index + 1;
            $d->save();
        }

        // Recalcular totales
        $factura->calcularTotales();

        return redirect()->back()->with('success', 'Detalle eliminado correctamente');
    }

    public function apiTieneEquipos($id)
    {
        $count = \App\Models\FacturaDetalle::where('idFactura', $id)
            ->where('operacion', 'compra')
            ->where('de', 'Equipo')
            ->count();
        
        return response()->json(['tieneEquipos' => $count > 0, 'cantidad' => $count]);
    }

    public function baja(Request $request, $id)
    {
        $request->validate([
            'observacion' => 'nullable|string|max:1000',
        ]);

        $factura = Factura::where('idFactura', $id)->firstOrFail();

        $eliminarEquipos = $request->boolean('eliminar_equipos', false);

        DB::beginTransaction();
        try {
            if ($eliminarEquipos) {
                Equipo::where('numeroFactura', $factura->numero)->delete();
            }

            $factura->delete();
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se pudo eliminar la factura: ' . $e->getMessage(),
                ], 500);
            }

            return redirect()->back()->with('error', 'No se pudo eliminar la factura: ' . $e->getMessage());
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Factura eliminada correctamente',
            ]);
        }

        return redirect()->back()->with('success', 'Factura eliminada correctamente');
    }

    private function datosFacturaRespuesta(Factura $factura): array
    {
        return [
            'idFactura' => $factura->idFactura,
            'numero' => $factura->numero,
            'fecha' => $factura->fecha ? $factura->fecha->format('Y-m-d') : null,
            'idProveedor' => $factura->idProveedor,
            'proveedor' => $factura->proveedor?->proveedor ?? 'N/A',
            'total' => (float) ($factura->total ?? 0),
            'observacion' => $factura->observacion ?? '',
            'estado' => $factura->estado,
        ];
    }

    public function porProveedor($idProveedor)
    {
        $facturas = Factura::where('idProveedor', $idProveedor)
            ->orderBy('fecha', 'desc')
            ->get();

        return response()->json($facturas);
    }

    /**
     * Limpiar sesión de equipos pendientes
     */
    public function limpiarSesionEquipos()
    {
        // Limpiar los datos de sesión
        session()->forget('equiposPorCrear');
        session()->forget('idFactura');
        session()->forget('idProveedor');
        
        return response()->json(['success' => true]);
    }

    /**
     * Opcional: hasta 5 PDF por factura en total; en un envío no más de los que quepan (16 MB c/u).
     *
     * @return array<string, mixed>
     */
    protected function facturaPdfUploadRules(): array
    {
        return [
            'pdfs' => ['nullable', 'array', 'max:' . self::MAX_PDFS_POR_FACTURA],
            'pdfs.*' => ['file', 'mimes:pdf', 'max:16384'],
        ];
    }

    /**
     * @throws ValidationException
     */
    protected function assertTotalPdfsFacturaNoExcede(int $idFactura, int $nuevosValidos): void
    {
        if ($nuevosValidos < 1) {
            return;
        }

        $ya = FacturaPdf::where('idFactura', $idFactura)->count();

        if ($ya + $nuevosValidos > self::MAX_PDFS_POR_FACTURA) {
            throw ValidationException::withMessages([
                'pdfs' => 'Cada factura admite como máximo ' . self::MAX_PDFS_POR_FACTURA
                    . ' archivos PDF en total (incluye los ya guardados).',
            ]);
        }
    }

    /**
     * Persiste PDFs subidos después de tener id de factura.
     *
     * @throws \Throwable
     */
    protected function persistFacturaPdfsDesdeRequest(Request $request, int $idFactura): void
    {
        $raw = $request->file('pdfs');

        /** @var list<\Illuminate\Http\UploadedFile>|array<int, mixed> */
        $uploads = match (true) {
            $raw instanceof \Illuminate\Http\UploadedFile => [$raw],
            is_array($raw) => array_values($raw),
            default => [],
        };

        $validUploads = array_values(array_filter(
            $uploads,
            static fn ($f) => $f instanceof \Illuminate\Http\UploadedFile && $f->isValid()
        ));

        if ($validUploads === []) {
            return;
        }

        $this->assertTotalPdfsFacturaNoExcede($idFactura, count($validUploads));

        foreach ($validUploads as $file) {
            $dir = 'facturas/' . $idFactura . '/pdfs';
            $storedPath = $file->store($dir, 'local');

            FacturaPdf::create([
                'idFactura' => $idFactura,
                'ruta_archivo' => $storedPath,
                'nombre_original' => substr($file->getClientOriginalName(), 0, 255),
                'tamano_bytes' => $file->getSize(),
            ]);
        }
    }

    /**
     * Nombre de archivo solo ASCII para el último segmento de la URL (título de pestaña en muchos navegadores).
     */
    private static function slugNombrePdfParaUrl(?string $nombreOriginal, ?string $numeroFactura, int|string $pdfId): string
    {
        $num = ($numeroFactura !== null && $numeroFactura !== '')
            ? trim((string) $numeroFactura)
            : '';
        $numSlug = $num !== '' ? preg_replace('/[^\w.-]+/u', '-', $num) : 'sin-numero';
        $fallback = 'Factura-' . $numSlug . '-' . $pdfId . '.pdf';

        if ($nombreOriginal === null || $nombreOriginal === '' || ! preg_match('/\.pdf$/i', $nombreOriginal)) {
            return $fallback;
        }

        $base = Str::ascii(trim($nombreOriginal));
        $base = preg_replace('/\s+/u', '_', $base);
        $base = preg_replace('/[^a-zA-Z0-9._-]/u', '', $base);

        if ($base === '' || strlen($base) < 5 || ! preg_match('/\.pdf$/i', $base)) {
            return $fallback;
        }

        $nombreSinExtension = preg_replace('/\.pdf$/i', '', $base);

        return substr($nombreSinExtension, 0, 116) . '.pdf';
    }

    /**
     * Elimina PDF temporales de vista previa más antiguos que 1 hora (best-effort).
     */
    protected function limpiarPrevistasPdfAntiguas(): void
    {
        $disk = Storage::disk('local');
        $dir = 'tmp_factura_pdf_preview';

        if (! $disk->exists($dir)) {
            return;
        }

        $cutoff = time() - 3600;

        foreach ($disk->files($dir) as $relPath) {
            if ($disk->lastModified($relPath) < $cutoff) {
                $disk->delete($relPath);
            }
        }
    }

    /**
     * Guarda un PDF subido solo para vista previa en alta/edición (antes de persistir la factura).
     */
    public function subirVistaPreviaPdf(Request $request)
    {
        $numero = $this->cleanString($request->input('numero_factura'));
        $request->merge(['numero_factura' => $numero]);

        try {
            $request->validate([
                'pdf' => ['required', 'file', 'max:16384', function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof \Illuminate\Http\UploadedFile) {
                        return;
                    }
                    if (! $value->isValid()) {
                        $fail(match ($value->getError()) {
                            \UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE => 'El PDF supera el tamaño máximo permitido (16 MB). Revisá también upload_max_filesize y post_max_size en PHP.',
                            \UPLOAD_ERR_PARTIAL => 'La subida quedó incompleta. Probá de nuevo.',
                            default => 'No se pudo subir el archivo.',
                        });

                        return;
                    }
                    if (strtolower($value->getClientOriginalExtension()) !== 'pdf') {
                        $fail('El archivo debe tener extensión .pdf');

                        return;
                    }
                    $real = $value->getRealPath();
                    if ($real === false || ! is_readable($real)) {
                        $fail('No se pudo leer el archivo subido.');

                        return;
                    }
                    $head = file_get_contents($real, false, null, 0, 5);
                    if ($head === false || ! str_starts_with($head, '%PDF')) {
                        $fail('El contenido no es un PDF válido.');
                    }
                }],
                'numero_factura' => ['nullable', 'string', 'max:20'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => $e->validator->errors()->first() ?: 'Datos no válidos.',
                'errors' => $e->errors(),
            ], 422);
        }

        $file = $request->file('pdf');

        if (! $file instanceof \Illuminate\Http\UploadedFile || ! $file->isValid()) {
            return response()->json(['message' => 'Archivo PDF no válido.'], 422);
        }

        $this->limpiarPrevistasPdfAntiguas();

        $token = Str::random(40);
        $storedPath = $file->storeAs('tmp_factura_pdf_preview', $token . '.pdf', 'local');

        $slug = self::slugNombrePdfParaUrl(
            substr($file->getClientOriginalName(), 0, 255),
            $request->input('numero_factura'),
            'preview'
        );

        Cache::put(
            'factura_pdf_preview:' . $token,
            [
                'path' => $storedPath,
                'user_id' => (int) auth()->id(),
                'slug' => $slug,
            ],
            now()->addMinutes(15)
        );

        return response()->json([
            'url' => route('facturas.pdfs.vista_previa_ver', [
                'token' => $token,
                'nombreArchivo' => $slug,
            ]),
        ]);
    }

    public function verVistaPreviaPdf(string $token, string $nombreArchivo)
    {
        /** @var array{path: string, user_id: int, slug: string}|null $payload */
        $payload = Cache::get('factura_pdf_preview:' . $token);

        if (
            ! is_array($payload)
            || ! isset($payload['path'], $payload['user_id'], $payload['slug'])
            || (int) $payload['user_id'] !== (int) auth()->id()
        ) {
            abort(404);
        }

        if ($nombreArchivo !== $payload['slug']) {
            return redirect()->route('facturas.pdfs.vista_previa_ver', [
                'token' => $token,
                'nombreArchivo' => $payload['slug'],
            ]);
        }

        if (! Storage::disk('local')->exists($payload['path'])) {
            Cache::forget('factura_pdf_preview:' . $token);
            abort(404);
        }

        return Storage::disk('local')->response(
            $payload['path'],
            $payload['slug'],
            ['Content-Type' => 'application/pdf'],
            'inline'
        );
    }

    public function descargarPdfLegacy($id, $pdfId)
    {
        $pdf = FacturaPdf::where('idFactura', $id)
            ->where('idFacturaPdf', $pdfId)
            ->firstOrFail();
        $factura = Factura::query()->findOrFail($id);
        $slug = self::slugNombrePdfParaUrl($pdf->nombre_original, $factura->numero, $pdfId);

        return redirect()->route('facturas.pdfs.ver', [
            'id' => $id,
            'pdfId' => $pdfId,
            'nombreArchivo' => $slug,
        ]);
    }

    public function descargarPdf($id, $pdfId, string $nombreArchivo)
    {
        $pdf = FacturaPdf::where('idFactura', $id)
            ->where('idFacturaPdf', $pdfId)
            ->firstOrFail();

        if (! Storage::disk('local')->exists($pdf->ruta_archivo)) {
            abort(404, 'Archivo no encontrado');
        }

        $factura = Factura::query()->findOrFail($id);
        $nombreCabecera = self::slugNombrePdfParaUrl($pdf->nombre_original, $factura->numero, $pdfId);
        if ($nombreArchivo !== $nombreCabecera) {
            return redirect()->route('facturas.pdfs.ver', [
                'id' => $id,
                'pdfId' => $pdfId,
                'nombreArchivo' => $nombreCabecera,
            ]);
        }

        return Storage::disk('local')->response(
            $pdf->ruta_archivo,
            $nombreCabecera,
            ['Content-Type' => 'application/pdf'],
            'inline'
        );
    }

    public function eliminarPdf(Request $request, $id, $pdfId)
    {
        $pdf = FacturaPdf::where('idFactura', $id)
            ->where('idFacturaPdf', $pdfId)
            ->firstOrFail();

        $pdf->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('success', 'PDF eliminado correctamente');
    }

    private function obtenerCotizacionDolarVentaActual(): ?float
    {
        $cached = Cache::get(self::DOLAR_CACHE_KEY);
        $ventaCache = is_array($cached) ? (float) ($cached['venta'] ?? 0) : 0.0;
        if ($ventaCache > 0) {
            return $ventaCache;
        }

        try {
            $response = Http::timeout(8)->acceptJson()->get(self::DOLAR_OFICIAL_API_URL);
            if ($response->ok()) {
                $payload = $response->json();
                $venta = is_array($payload) ? (float) ($payload['venta'] ?? 0) : 0.0;
                if ($venta > 0) {
                    $data = [
                        'moneda' => (string) ($payload['moneda'] ?? 'USD'),
                        'casa' => (string) ($payload['casa'] ?? 'oficial'),
                        'nombre' => (string) ($payload['nombre'] ?? 'Oficial'),
                        'compra' => (float) ($payload['compra'] ?? 0),
                        'venta' => $venta,
                        'fechaActualizacion' => (string) ($payload['fechaActualizacion'] ?? ''),
                        'fetchedAt' => now()->toIso8601String(),
                    ];

                    Cache::put(self::DOLAR_CACHE_KEY, $data, now()->addSeconds(120));

                    return $venta;
                }
            }
        } catch (\Throwable $e) {
            // Mantener flujo de alta de factura aun si falla la cotización.
        }

        return null;
    }

    private function validarEquiposVinculadosManoObra(array $detalles): void
    {
        $errores = [];
        foreach ($detalles as $index => $detalle) {
            if (($detalle['operacion'] ?? null) !== 'mano_obra' || empty($detalle['de'])) {
                continue;
            }

            if ($detalle['de'] === 'Equipo') {
                $equipoId = (int) ($detalle['idCodigoCodigo'] ?? 0);
                if ($equipoId < 1 || !Equipo::whereKey($equipoId)->exists()) {
                    $errores["detalles.{$index}.idCodigoCodigo"] = 'Vinculá un equipo existente a cada renglón de mano de obra.';
                }
            } elseif ($detalle['de'] === 'Sucursal') {
                $ubicacionId = (int) ($detalle['ubicacion_id'] ?? 0);
                if ($ubicacionId < 1 || !Ubicacion::activos()->whereKey($ubicacionId)->exists()) {
                    $errores["detalles.{$index}.ubicacion_id"] = 'Seleccioná una ubicación activa para el renglón de mano de obra.';
                }

                $sectorId = (int) ($detalle['sector_id'] ?? 0);
                if ($sectorId > 0) {
                    $sectorPertenece = Sector::activos()
                        ->whereKey($sectorId)
                        ->whereHas('ubicaciones', fn ($query) => $query->where('ubicaciones.id', $ubicacionId))
                        ->exists();
                    if (! $sectorPertenece) {
                        $errores["detalles.{$index}.sector_id"] = 'El sector seleccionado no pertenece a la ubicación indicada.';
                    }
                }
            }
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    private function registrarHistorialServicioTecnico(Factura $factura, FacturaDetalle $detalle): void
    {
        if ($detalle->operacion !== 'mano_obra' || (int) $detalle->idCodigoCodigo < 1) {
            return;
        }

        $fechaServicio = $factura->fecha?->copy()->startOfDay() ?? now();
        Historial::create([
            'equipo_id' => (int) $detalle->idCodigoCodigo,
            'factura_detalle_id' => (int) $detalle->idFacturaDet,
            'accion' => 'SERVICIO TÉCNICO',
            'detalle' => "Para más detalle, buscar la factura N° {$factura->numero} (renglón {$detalle->renglonFactura}).",
            'observacion' => $detalle->concepto,
            'user_id' => auth()->id(),
            'created_at' => $fechaServicio,
            'updated_at' => now(),
        ]);
    }

    private function facturasSoportaTotalesUsd(): bool
    {
        if (self::$facturasTieneCamposUsd !== null) {
            return self::$facturasTieneCamposUsd;
        }

        self::$facturasTieneCamposUsd = Schema::hasColumns('facturas', ['cotizacionDolar', 'totalUsd']);

        return self::$facturasTieneCamposUsd;
    }
}
