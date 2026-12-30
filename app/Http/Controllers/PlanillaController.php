<?php

namespace App\Http\Controllers;

use App\Models\Puesto;
use App\Models\Sector;
use App\Models\Ubicacion;
use FPDF;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlanillaController extends Controller
{
    public function index(Request $request)
    {
        $this->autorizarPersonaNivelTres($request);

        $ubicaciones = Ubicacion::activos()->orderBy('codigo')->orderBy('nombre')->get(['id', 'codigo', 'nombre']);
        $sectores = Sector::activos()
            ->with('ubicaciones:id')
            ->orderBy('nombre')
            ->get(['id', 'nombre']);
        $puestos = Puesto::activos()
            ->orderBy('nombre')
            ->get(['id', 'ubicacion_id', 'sector_id', 'nombre']);
        $sectoresOpciones = $sectores->map(fn (Sector $sector) => [
            'id' => $sector->id,
            'nombre' => $sector->nombre,
            'ubicaciones' => $sector->ubicaciones->pluck('id')->map(fn ($id) => (int) $id)->values(),
        ])->values();
        $puestosOpciones = $puestos->map(fn (Puesto $puesto) => [
            'id' => $puesto->id,
            'nombre' => $puesto->nombre,
            'ubicacion_id' => $puesto->ubicacion_id,
            'sector_id' => $puesto->sector_id,
        ])->values();

        return view('planillas.index', compact('ubicaciones', 'sectoresOpciones', 'puestosOpciones'));
    }

    public function imprimir(Request $request)
    {
        $this->autorizarPersonaNivelTres($request);

        $seleccion = $request->validate([
            'ubicacion_id' => ['required', 'integer', 'exists:ubicaciones,id'],
            'sector_id' => ['nullable', 'required_with:puesto_id', 'integer', 'exists:sectores,id'],
            'puesto_id' => ['nullable', 'integer', 'exists:puestos,id'],
        ]);

        $ubicacion = Ubicacion::activos()->findOrFail($seleccion['ubicacion_id']);
        $sector = null;
        $puesto = null;

        if (! empty($seleccion['sector_id'])) {
            $sector = Sector::activos()
                ->whereKey($seleccion['sector_id'])
                ->whereHas('ubicaciones', fn ($query) => $query->where('ubicaciones.id', $ubicacion->id))
                ->firstOrFail();
        }

        if (! empty($seleccion['puesto_id'])) {
            $puesto = Puesto::activos()
                ->whereKey($seleccion['puesto_id'])
                ->where('ubicacion_id', $ubicacion->id)
                ->where('sector_id', $sector->id)
                ->firstOrFail();
        }

        $asignaciones = DB::table('LUGARSECTORTIPO as lst')
            ->join('tipos', 'tipos.idTipo', '=', 'lst.CODIGOTIPO')
            ->join('sectores', 'sectores.id', '=', 'lst.CODIGOSECTOR')
            ->leftJoin('puestos', 'puestos.id', '=', 'lst.CODIGOPUESTO')
            ->where('lst.CODIGOLUGAR', $ubicacion->id)
            ->where('sectores.estado', 'activo')
            ->where('tipos.estado', 'activo')
            ->where(function ($query) {
                $query->whereNull('lst.CODIGOPUESTO')
                    ->orWhere('puestos.estado', 'activo');
            })
            ->when($sector, fn ($query) => $query->where('lst.CODIGOSECTOR', $sector->id))
            ->when($puesto, fn ($query) => $query->where('lst.CODIGOPUESTO', $puesto->id))
            ->orderBy('sectores.nombre')
            ->orderBy('puestos.nombre')
            ->orderBy('tipos.nombreTipo')
            ->get([
                'lst.CODIGOSECTOR as sector_id',
                'sectores.nombre as sector_nombre',
                'lst.CODIGOPUESTO as puesto_id',
                'puestos.nombre as puesto_nombre',
                'tipos.nombreTipo as equipo_nombre',
                'lst.CANTIDAD as cantidad',
            ]);

        $grupos = $asignaciones
            ->groupBy(fn ($asignacion) => $asignacion->sector_id.'-'.($asignacion->puesto_id ?? 'sin-puesto'))
            ->map(function ($asignacionesGrupo) {
                $primeraAsignacion = $asignacionesGrupo->first();
                $filas = $asignacionesGrupo->flatMap(function ($asignacion) {
                    // Si la cantidad histórica quedó sin cargar, conservar el tipo en la planilla.
                    $cantidad = max(1, (int) ($asignacion->cantidad ?? 0));

                    return collect(range(1, $cantidad))->map(fn () => (object) [
                        'nombreTipo' => $asignacion->equipo_nombre,
                    ]);
                });

                return [
                    'sector' => $primeraAsignacion->sector_nombre,
                    'puesto' => $primeraAsignacion->puesto_nombre ?? 'Sin puesto',
                    'equipos' => $filas,
                ];
            })
            ->sortBy(fn (array $grupo) => strtolower($grupo['sector'].' '.$grupo['puesto']))
            ->values();

        $pdf = $this->crearPdf($ubicacion, $sector, $puesto, $grupos);
        $nombreArchivo = Str::slug('planilla-'.$ubicacion->nombre).'.pdf';

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombreArchivo.'"',
        ]);
    }

    private function autorizarPersonaNivelTres(Request $request): void
    {
        $user = $request->user();

        abort_unless(
            $user
                && ! $user->esSucursal()
                && $user->nivel === 3
                && ($user->tipo_usuario ?? 'persona') === 'persona',
            403
        );
    }

    private function crearPdf(Ubicacion $ubicacion, ?Sector $sector, ?Puesto $puesto, $grupos): FPDF
    {
        $pdf = new class($this->textoPdf($ubicacion->nombre), $this->textoPdf($sector?->nombre ?? 'Todos los sectores'), $this->textoPdf($puesto?->nombre ?? 'Todos los puestos')) extends FPDF
        {
            public function __construct(
                private string $ubicacion,
                private string $sector,
                private string $puesto
            ) {
                parent::__construct('P', 'mm', 'A4');
                $this->SetMargins(10, 10, 10);
                $this->SetAutoPageBreak(true, 12);
            }

            public function Header(): void
            {
                $this->SetFont('Arial', 'B', 16);
                $this->Cell(0, 9, 'PLANILLA DE INVENTARIO', 0, 1, 'C');
                $this->SetFont('Arial', '', 10);
                $this->Cell(0, 6, 'Ubicacion: '.$this->ubicacion, 0, 1);
                $this->Cell(0, 6, 'Sector: '.$this->sector.'    Puesto: '.$this->puesto, 0, 1);
                $this->SetDrawColor(120, 130, 140);
                $this->Line(10, $this->GetY() + 1, 200, $this->GetY() + 1);
                $this->Ln(5);
            }
        };

        $pdf->AddPage();
        $anchos = [40, 45, 45, 60];
        $dibujarEncabezadoTabla = function () use ($pdf, $anchos): void {
            $pdf->SetFillColor(45, 67, 87);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Arial', 'B', 9);
            foreach (['Equipo', 'Marca', 'Modelo', 'Serie/ID'] as $indice => $titulo) {
                $pdf->Cell($anchos[$indice], 8, $titulo, 1, $indice === 3 ? 1 : 0, 'C', true);
            }
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('Arial', '', 9);
        };

        if ($grupos->isEmpty()) {
            $pdf->SetFont('Arial', 'I', 10);
            $pdf->Cell(0, 10, $this->textoPdf('No hay tipos asignados en Gestión de equipos por sector para estos filtros.'), 0, 1);

            return $pdf;
        }

        foreach ($grupos as $grupo) {
            if ($pdf->GetY() + 25 > $pdf->GetPageHeight() - 12) {
                $pdf->AddPage();
            }

            $tituloGrupo = $this->textoPdf('SECTOR: '.$grupo['sector'].'    |    PUESTO: '.$grupo['puesto']);
            $pdf->SetFillColor(230, 235, 240);
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->Cell(190, 8, $tituloGrupo, 1, 1, 'L', true);
            $dibujarEncabezadoTabla();

            foreach ($grupo['equipos'] as $equipo) {
                $nombreEquipo = $this->textoPdf($equipo->nombreTipo ?? 'Equipo');
                $lineasEquipo = $this->envolverTextoPdf($pdf, $nombreEquipo, $anchos[0] - 4);
                $altoFila = max(11, 5 * count($lineasEquipo));

                if ($pdf->GetY() + $altoFila > $pdf->GetPageHeight() - 12) {
                    $pdf->AddPage();
                    $pdf->SetFillColor(230, 235, 240);
                    $pdf->SetFont('Arial', 'B', 9);
                    $pdf->Cell(190, 8, $tituloGrupo.' (continuacion)', 1, 1, 'L', true);
                    $dibujarEncabezadoTabla();
                }

                $y = $pdf->GetY();
                $pdf->SetFont('Arial', '', 9);
                $pdf->SetXY(10, $y);
                $pdf->MultiCell($anchos[0], 5, implode("\n", $lineasEquipo), 0, 'L');
                $pdf->Rect(10, $y, $anchos[0], $altoFila);
                $pdf->SetXY(10 + $anchos[0], $y);
                $pdf->Cell($anchos[1], $altoFila, '', 1, 0);
                $pdf->Cell($anchos[2], $altoFila, '', 1, 0);
                $pdf->Cell($anchos[3], $altoFila, '', 1, 1);
            }

            $pdf->Ln(5);
        }

        return $pdf;
    }

    private function textoPdf(?string $texto): string
    {
        return iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $texto ?? '') ?: '';
    }

    private function envolverTextoPdf(FPDF $pdf, string $texto, float $ancho): array
    {
        $lineas = [];
        $lineaActual = '';

        foreach (preg_split('/\s+/', trim($texto)) ?: [] as $palabra) {
            $candidata = $lineaActual === '' ? $palabra : $lineaActual.' '.$palabra;
            if ($pdf->GetStringWidth($candidata) <= $ancho) {
                $lineaActual = $candidata;

                continue;
            }

            if ($lineaActual !== '') {
                $lineas[] = $lineaActual;
                $lineaActual = '';
            }

            if ($pdf->GetStringWidth($palabra) <= $ancho) {
                $lineaActual = $palabra;

                continue;
            }

            foreach (str_split($palabra) as $caracter) {
                if ($lineaActual !== '' && $pdf->GetStringWidth($lineaActual.$caracter) > $ancho) {
                    $lineas[] = $lineaActual;
                    $lineaActual = '';
                }
                $lineaActual .= $caracter;
            }
        }

        if ($lineaActual !== '') {
            $lineas[] = $lineaActual;
        }

        return $lineas ?: [''];
    }
}
