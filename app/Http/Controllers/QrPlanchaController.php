<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Services\QrPlanchaAssetGenerator;
use chillerlan\QRCode\QRCodeException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use QrSheetError;

require_once base_path('tools/generar_plancha_qr.php');

class QrPlanchaController extends Controller
{
    public function index()
    {
        $qrRanges = $this->rangosQr();
        $proximos = [];
        foreach (['grande', 'pequeno'] as $tamano) {
            $proximos[$tamano] = collect($qrRanges)->first(
                static fn (array $range): bool => $range['tamano'] === $tamano && $range['estado'] === 'Pendiente'
            );
        }
        $ultimos = [
            'grande' => Equipo::query()->whereIn('qr_tamano', ['ambos', 'grande'])->max('id'),
            'pequeno' => Equipo::query()->whereIn('qr_tamano', ['ambos', 'pequeno'])->max('id'),
        ];

        return view('qr-planchas.index', compact('qrRanges', 'proximos', 'ultimos'));
    }

    public function guardarRango(Request $request)
    {
        $this->autorizarPersonaNivelTres($request);
        $validated = $request->validate([
            'tamano' => ['required', 'in:grande,pequeno'],
            'desde' => ['required', 'regex:/^[0-9]{6}$/'],
            'hasta' => ['required', 'regex:/^[0-9]{6}$/'],
        ], [
            'desde.regex' => 'El ID debe tener seis dígitos, por ejemplo 003001.',
            'hasta.regex' => 'El ID debe tener seis dígitos, por ejemplo 004000.',
        ]);

        $desde = (int) $validated['desde'];
        $hasta = (int) $validated['hasta'];
        if ($desde < 1 || $desde > $hasta || $hasta > 999999) {
            return back()->withErrors(['desde' => 'El rango debe ser válido y Desde no puede ser mayor que Hasta.'])->withInput();
        }

        $overlap = DB::transaction(function () use ($validated, $desde, $hasta): bool {
            $rangos = DB::table('qr_rangos')->lockForUpdate()->get(['desde', 'hasta']);
            foreach ($rangos as $rango) {
                if ($desde <= (int) $rango->hasta && $hasta >= (int) $rango->desde) {
                    return true;
                }
            }

            DB::table('qr_rangos')->insert([
                'tamano' => $validated['tamano'],
                'desde' => $desde,
                'hasta' => $hasta,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return false;
        });

        if ($overlap) {
            return back()->withErrors([
                'rango' => 'Ese rango se cruza con IDs que ya están asignados a un tamaño de QR.',
            ])->withInput();
        }

        return redirect()->route('qr-planchas.index')->with('status', 'Se agregó el rango de QR. Ya podés generar su plancha.');
    }

    public function generar(Request $request, QrPlanchaAssetGenerator $assetGenerator)
    {
        $this->autorizarPersonaNivelTres($request);
        $validated = $request->validate([
            'tamano' => ['required', 'in:grande,pequeno'],
            'desde' => ['required', 'regex:/^[0-9]{6}$/'],
            'hasta' => ['required', 'regex:/^[0-9]{6}$/'],
        ], [
            'desde.regex' => 'El ID debe tener seis dígitos, por ejemplo 001001.',
            'hasta.regex' => 'El ID debe tener seis dígitos, por ejemplo 001999.',
        ]);

        $desde = (int) $validated['desde'];
        $hasta = (int) $validated['hasta'];
        $tamano = $validated['tamano'];
        if ($desde > $hasta) {
            return back()->withErrors(['desde' => 'El ID Desde no puede ser mayor que el ID Hasta.'])->withInput();
        }

        $rangoPermitido = DB::table('qr_rangos')
            ->where('tamano', $tamano)
            ->where('desde', '<=', $desde)
            ->where('hasta', '>=', $hasta)
            ->exists();
        if (! $rangoPermitido) {
            return back()->withErrors([
                'desde' => 'El rango debe estar dentro de un rango de QR configurado para ese tamaño.',
            ])->withInput();
        }

        $ids = range($desde, $hasta);
        $nombre = sprintf('plancha-qr-%s-%06d-%06d.pdf', $tamano, $desde, $hasta);
        $path = storage_path('app/qr-planchas/'.Str::uuid().'.pdf');
        $generado = false;

        try {
            $assets = array_map(
                static fn (int $id) => $assetGenerator->generar($id),
                $ids,
            );

            if ($tamano === 'grande') {
                generatePdf($assets, $path, true, 1.0, QR_LARGE_CARD_WIDTH_MM, null, null, 11.0, 8.0);
            } else {
                generatePdf($assets, $path, true, 1.0, null, QR_SMALL_CARD_WIDTH_MM, QR_SMALL_CARD_HEIGHT_MM);
            }

            DB::transaction(function () use ($ids, $tamano): void {
                foreach (array_chunk($ids, 500) as $chunk) {
                    DB::table('qr_codigos')->insertOrIgnore(array_map(
                        static fn (int $id): array => ['qr_id' => $id, 'tamano' => $tamano],
                        $chunk,
                    ));
                }
            });
            $generado = true;
        } catch (QRCodeException | \RuntimeException | \InvalidArgumentException $error) {
            return back()->withErrors(['generacion' => $error->getMessage()])->withInput();
        } finally {
            if (! $generado && is_file($path)) {
                unlink($path);
            }
        }

        return response()->download($path, $nombre)->deleteFileAfterSend(true);
    }

    private function autorizarPersonaNivelTres(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ! $user->esSucursal() && $user->nivel === 3 && ($user->tipo_usuario ?? 'persona') === 'persona', 403);
    }

    private function rangosQr(): array
    {
        $ranges = [];
        $configuredRanges = DB::table('qr_rangos')->orderBy('desde')->get();
        foreach ($configuredRanges as $configured) {
            $tamano = $configured->tamano;
            $first = (int) $configured->desde;
            $last = (int) $configured->hasta;
            $registered = array_fill_keys(
                DB::table('qr_codigos')
                    ->where('tamano', $tamano)
                    ->whereBetween('qr_id', [$first, $last])
                    ->pluck('qr_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all(),
                true,
            );
            $segmentStart = $first;
            $segmentState = isset($registered[$first]);

            for ($id = $first + 1; $id <= $last + 1; $id++) {
                $state = $id <= $last ? isset($registered[$id]) : ! $segmentState;
                if ($state !== $segmentState) {
                    $ranges[] = [
                        'tamano' => $tamano,
                        'desde' => $segmentStart,
                        'hasta' => $id - 1,
                        'estado' => $segmentState ? 'Generado' : 'Pendiente',
                    ];
                    $segmentStart = $id;
                    $segmentState = $state;
                }
            }
        }

        return $ranges;
    }
}
