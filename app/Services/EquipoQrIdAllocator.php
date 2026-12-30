<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EquipoQrIdAllocator
{
    public function siguiente(string $tipo, bool $reservar = false): int
    {
        if (! in_array($tipo, ['ambos', 'grande', 'pequeno'], true)) {
            throw ValidationException::withMessages(['qr_tamano' => 'Seleccioná QR grande, QR pequeño o ambos.']);
        }

        $query = DB::table('qr_id_sequences')->where('tipo', $tipo);
        $secuencia = $reservar ? $query->lockForUpdate()->first() : $query->first();
        if (! $secuencia) {
            throw ValidationException::withMessages(['qr_tamano' => 'No está configurada la secuencia de IDs para este tamaño de QR.']);
        }

        $id = (int) $secuencia->siguiente_id;
        $limite = (int) $secuencia->limite_id;
        $inicioRango = match ($tipo) {
            'grande' => 1001,
            'pequeno' => 2000,
            default => 1,
        };
        $codeSizes = $tipo === 'ambos' ? ['grande', 'pequeno'] : [$tipo];
        $registeredRows = DB::table('qr_codigos')
            ->whereIn('tamano', $codeSizes)
            ->whereBetween('qr_id', [$inicioRango, $limite])
            ->get(['qr_id', 'tamano']);
        $codeIdsBySize = [];
        foreach ($registeredRows as $registeredRow) {
            $codeIdsBySize[(int) $registeredRow->qr_id][$registeredRow->tamano] = true;
        }
        $registeredIds = [];
        foreach ($codeIdsBySize as $qrId => $sizes) {
            if (collect($codeSizes)->every(static fn (string $size): bool => isset($sizes[$size]))) {
                $registeredIds[$qrId] = true;
            }
        }
        $assignedIds = DB::table('equipos')
            ->whereBetween('id', [$id, $limite])
            ->pluck('id')
            ->mapWithKeys(static fn ($equipmentId): array => [(int) $equipmentId => true])
            ->all();
        $hasRegisteredCode = $registeredIds !== [];
        while ($id <= $limite && (! isset($registeredIds[$id]) || isset($assignedIds[$id]))) {
            $id++;
        }

        if ($id > $limite) {
            if (! $hasRegisteredCode) {
                $sizeLabel = $tipo === 'ambos' ? 'grandes y pequeños' : ($tipo === 'grande' ? 'grandes' : 'pequeños');
                throw ValidationException::withMessages([
                    'qr_tamano' => "Todavía no hay QR {$sizeLabel} generados y registrados para asignar en este rango.",
                ]);
            }
            $rango = match ($tipo) {
                'grande' => '001001–001999',
                'pequeno' => '002000–002999',
                default => '000001–001000',
            };
            throw ValidationException::withMessages([
                'qr_tamano' => "No quedan IDs libres en el rango {$rango} para esta opción de QR.",
            ]);
        }

        if ($reservar) {
            DB::table('qr_id_sequences')->where('tipo', $tipo)->update([
                'siguiente_id' => $id + 1,
                'updated_at' => now(),
            ]);
        }

        return $id;
    }
}
