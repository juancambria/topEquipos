<?php

namespace App\Services;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use QrAsset;

class QrPlanchaAssetGenerator
{
    public function generar(int $id): QrAsset
    {
        if (! class_exists(QRCode::class) || ! class_exists(QROptions::class)) {
            throw new \RuntimeException('Falta instalar chillerlan/php-qrcode en el servidor. Ejecutá composer install en el proyecto desplegado.');
        }
        if ($id < 1 || $id > 999999) {
            throw new \InvalidArgumentException('El ID del QR debe estar entre 000001 y 999999.');
        }

        $equipmentId = sprintf('%06d', $id);
        $url = rtrim((string) config('qr.consultation_url'), '?').'?equipo='.$equipmentId;
        $qrCode = new QRCode(new QROptions(['scale' => 6, 'quietzoneSize' => 4]));
        $qrCode->addByteSegment($url);
        $matrix = $qrCode->getQRMatrix()->getMatrix(true);
        $imageBytes = $this->encodePng($matrix, 6);
        $imageSize = count($matrix) * 6;

        return new QrAsset(
            $equipmentId,
            'qr-'.$equipmentId.'.png',
            $imageBytes,
            $imageSize,
            $imageSize,
        );
    }

    private function encodePng(array $matrix, int $scale): string
    {
        $modules = count($matrix);
        if ($modules === 0 || $scale < 1) {
            throw new \RuntimeException('No se pudo construir la matriz del QR.');
        }

        $size = $modules * $scale;
        $raw = '';
        foreach ($matrix as $moduleRow) {
            $row = '';
            foreach ($moduleRow as $dark) {
                $row .= str_repeat($dark ? "\x00" : "\xff", $scale);
            }
            for ($repeat = 0; $repeat < $scale; $repeat++) {
                $raw .= "\x00".$row;
            }
        }

        $header = pack('N2C5', $size, $size, 8, 0, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n"
            .$this->pngChunk('IHDR', $header)
            .$this->pngChunk('IDAT', gzcompress($raw, 9))
            .$this->pngChunk('IEND', '');
    }

    private function pngChunk(string $type, string $data): string
    {
        $chunk = $type.$data;

        return pack('N', strlen($data)).$chunk.pack('N', crc32($chunk));
    }
}
