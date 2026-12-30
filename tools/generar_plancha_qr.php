<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Zxing\QrReader;

const QR_PAGE_WIDTH_MM = 280.0;
const QR_PAGE_HEIGHT_MM = 500.0;
const QR_LABEL_HEIGHT_MM = 8.0;
const QR_LARGE_CARD_WIDTH_MM = 25.0;
const QR_SMALL_CARD_WIDTH_MM = 14.0;
const QR_SMALL_CARD_HEIGHT_MM = 18.0;
const QR_PIXEL_TO_POINT = 72 / 96;
const QR_PIXEL_TO_MM = QR_PIXEL_TO_POINT * 25.4 / 72;
const QR_GAP_MM = 15 * QR_PIXEL_TO_MM;
const QR_LEFT_MARGIN_MM = 15 * QR_PIXEL_TO_MM;
const QR_RIGHT_MARGIN_MM = 15 * QR_PIXEL_TO_MM;
const QR_TOP_MARGIN_MM = 15 * QR_PIXEL_TO_MM;
const QR_BORDER_RADIUS_MM = 2.0;

final class RoundedQrPdf extends FPDF
{
    public function beginRoundedRectClip(float $x, float $y, float $width, float $height, float $radius): void
    {
        $this->_out('q');
        $this->roundedRect($x, $y, $width, $height, $radius, 'CLIP');
    }

    public function endClip(): void
    {
        $this->_out('Q');
    }

    public function roundedRect(float $x, float $y, float $width, float $height, float $radius, string $style = ''): void
    {
        $radius = min($radius, $width / 2, $height / 2);
        $bezier = 0.5522847498;
        $right = $x + $width;
        $bottom = $y + $height;

        $topY = ($this->h - $y) * $this->k;
        $bottomY = ($this->h - $bottom) * $this->k;
        $leftX = $x * $this->k;
        $rightX = $right * $this->k;

        $commands = [
            sprintf('%.2F %.2F m', ($x + $radius) * $this->k, $topY),
            sprintf('%.2F %.2F l', ($right - $radius) * $this->k, $topY),
            sprintf(
                '%.2F %.2F %.2F %.2F %.2F %.2F c',
                ($right - $radius + $radius * $bezier) * $this->k,
                $topY,
                $rightX,
                (($this->h - $y - $radius + $radius * $bezier) * $this->k),
                $rightX,
                (($this->h - $y - $radius) * $this->k),
            ),
            sprintf('%.2F %.2F l', $rightX, ($this->h - $bottom + $radius) * $this->k),
            sprintf(
                '%.2F %.2F %.2F %.2F %.2F %.2F c',
                $rightX,
                ($this->h - $bottom + $radius - $radius * $bezier) * $this->k,
                ($right - $radius + $radius * $bezier) * $this->k,
                $bottomY,
                ($right - $radius) * $this->k,
                $bottomY,
            ),
            sprintf('%.2F %.2F l', ($x + $radius) * $this->k, $bottomY),
            sprintf(
                '%.2F %.2F %.2F %.2F %.2F %.2F c',
                ($x + $radius - $radius * $bezier) * $this->k,
                $bottomY,
                $leftX,
                ($this->h - $bottom + $radius - $radius * $bezier) * $this->k,
                $leftX,
                ($this->h - $bottom + $radius) * $this->k,
            ),
            sprintf('%.2F %.2F l', $leftX, ($this->h - $y - $radius) * $this->k),
            sprintf(
                '%.2F %.2F %.2F %.2F %.2F %.2F c',
                $leftX,
                (($this->h - $y - $radius + $radius * $bezier) * $this->k),
                ($x + $radius - $radius * $bezier) * $this->k,
                $topY,
                ($x + $radius) * $this->k,
                $topY,
            ),
            'h',
        ];

        $operation = match (strtoupper($style)) {
            'F' => 'f',
            'FD', 'DF' => 'B',
            'CLIP' => 'W n',
            default => 'S',
        };

        $this->_out(implode(' ', $commands) . ' ' . $operation);
    }
}

final class QrSheetError extends RuntimeException
{
}

final readonly class QrAsset
{
    public function __construct(
        public string $equipmentId,
        public string $filename,
        public string $imageBytes,
        public int $width,
        public int $height,
    ) {
    }
}

function extractEquipmentId(string $payload): string
{
    $url = parse_url($payload);
    if (
        $url === false
        || ($url['scheme'] ?? null) !== 'http'
        || strtolower((string) ($url['host'] ?? '')) !== 'super-imperio.com.ar'
        || ($url['port'] ?? null) !== 90
        || ($url['path'] ?? null) !== '/consultaequipo.php'
        || !isset($url['query'])
    ) {
        throw new QrSheetError('el QR no apunta a la URL de consulta de equipos esperada');
    }

    parse_str($url['query'], $values);
    $equipmentValues = $values['equipo'] ?? null;
    if (!is_array($equipmentValues) && isset($values['equipo'])) {
        $equipmentValues = [$values['equipo']];
    }

    if (
        !is_array($equipmentValues)
        || count($equipmentValues) !== 1
        || !preg_match('/^[0-9]{6}$/D', (string) $equipmentValues[0])
        || $equipmentValues[0] === '000000'
    ) {
        throw new QrSheetError('el parámetro equipo debe contener un ID de seis dígitos entre 000001 y 999999');
    }

    return (string) $equipmentValues[0];
}

function pngDimensions(string $imageBytes, string $filename): array
{
    if (substr($imageBytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
        throw new QrSheetError($filename . ': el archivo no tiene formato PNG');
    }

    $width = unpack('Nwidth', substr($imageBytes, 16, 4))['width'] ?? 0;
    $height = unpack('Nheight', substr($imageBytes, 20, 4))['height'] ?? 0;
    if ($width < 1 || $height < 1) {
        throw new QrSheetError($filename . ': no se pudo determinar el tamaño del PNG');
    }

    return [$width, $height];
}

function decodeQrText(string $imageBytes, string $filename): string
{
    $temporaryPath = tempnam(sys_get_temp_dir(), 'qr-');
    if ($temporaryPath === false) {
        throw new QrSheetError('no se pudo crear un archivo temporal para leer el QR');
    }

    try {
        file_put_contents($temporaryPath, $imageBytes);
        if (function_exists('imagecreatefromstring')) {
            $reader = new QrReader($temporaryPath);
            $text = $reader->text();
        } else {
            $text = decodeQrTextWithoutGd($temporaryPath, $filename);
        }
    } catch (Throwable $error) {
        throw new QrSheetError($filename . ': no se pudo leer el QR: ' . $error->getMessage(), 0, $error);
    } finally {
        @unlink($temporaryPath);
    }

    if (!is_string($text) || $text === '') {
        throw new QrSheetError($filename . ': no se pudo detectar exactamente un QR');
    }

    return $text;
}

/** Decode PNG pixels in PHP when the web runtime has no GD extension. */
function decodeQrTextWithoutGd(string $imagePath, string $filename): string
{
    [$luminances, $width, $height] = decodePngLuminance((string) file_get_contents($imagePath), $filename);
    $source = new class($luminances, $width, $height) extends \Zxing\LuminanceSource
    {
        public function __construct(private array $luminances, int $width, int $height)
        {
            parent::__construct($width, $height);
        }

        public function getMatrix(): array
        {
            return $this->luminances;
        }

        public function getRow(int $y, array $row = []): array
        {
            $width = (int) $this->getWidth();
            if ($y < 0 || $y >= $this->getHeight()) {
                throw new OutOfRangeException('La fila solicitada queda fuera de la imagen.');
            }

            return array_slice($this->luminances, $y * $width, $width);
        }

        public function crop($left, $top, $width, $height): \Zxing\LuminanceSource
        {
            throw new LogicException('El recorte no está disponible para esta imagen.');
        }

        public function rotateCounterClockwise(): void
        {
            throw new LogicException('La rotación no está disponible para esta imagen.');
        }

        public function rotateCounterClockwise45(): void
        {
            throw new LogicException('La rotación no está disponible para esta imagen.');
        }
    };
    $reader = new \Zxing\Qrcode\QRCodeReader();
    $result = $reader->decode(new \Zxing\BinaryBitmap(new \Zxing\Common\HybridBinarizer($source)));

    return $result->getText();
}

/** @return array{0: array<int, int>, 1: int, 2: int} */
function decodePngLuminance(string $png, string $filename): array
{
    if (substr($png, 0, 8) !== "\x89PNG\r\n\x1a\n") {
        throw new QrSheetError($filename . ': el archivo no tiene formato PNG');
    }

    $offset = 8;
    $width = $height = $bitDepth = $colorType = $interlace = null;
    $compressed = '';
    $palette = '';
    while ($offset + 12 <= strlen($png)) {
        $length = unpack('Nlength', substr($png, $offset, 4))['length'];
        $type = substr($png, $offset + 4, 4);
        $data = substr($png, $offset + 8, $length);
        if (strlen($data) !== $length) {
            throw new QrSheetError($filename . ': PNG truncado');
        }
        if ($type === 'IHDR') {
            $header = unpack('Nwidth/Nheight/CbitDepth/CcolorType/Ccompression/Cfilter/Cinterlace', $data);
            $width = (int) $header['width'];
            $height = (int) $header['height'];
            $bitDepth = (int) $header['bitDepth'];
            $colorType = (int) $header['colorType'];
            $interlace = (int) $header['interlace'];
        } elseif ($type === 'PLTE') {
            $palette = $data;
        } elseif ($type === 'IDAT') {
            $compressed .= $data;
        } elseif ($type === 'IEND') {
            break;
        }
        $offset += 12 + $length;
    }

    if (!$width || !$height || $width * $height > 50000000 || $interlace !== 0) {
        throw new QrSheetError($filename . ': PNG con dimensiones inválidas o entrelazado no compatible');
    }
    $channels = match ($colorType) {
        0 => 1,
        2 => 3,
        3 => 1,
        4 => 2,
        6 => 4,
        default => 0,
    };
    $validDepths = match ($colorType) {
        0 => [1, 2, 4, 8, 16],
        2, 4, 6 => [8, 16],
        3 => [1, 2, 4, 8],
        default => [],
    };
    if ($channels === 0 || !in_array($bitDepth, $validDepths, true)) {
        throw new QrSheetError($filename . ': formato de color o profundidad PNG no compatible');
    }

    $rowBytes = (int) ceil($width * $channels * $bitDepth / 8);
    $bytesPerPixel = max(1, (int) ceil($channels * $bitDepth / 8));
    $raw = @zlib_decode($compressed, $height * ($rowBytes + 1));
    if (!is_string($raw) || strlen($raw) !== $height * ($rowBytes + 1)) {
        throw new QrSheetError($filename . ': no se pudieron descomprimir los píxeles del PNG');
    }

    $rows = [];
    $previous = array_fill(0, $rowBytes, 0);
    $position = 0;
    for ($y = 0; $y < $height; $y++) {
        $filter = ord($raw[$position++]);
        $row = array_values(unpack('C*', substr($raw, $position, $rowBytes)) ?: []);
        $position += $rowBytes;
        for ($x = 0; $x < $rowBytes; $x++) {
            $left = $x >= $bytesPerPixel ? $row[$x - $bytesPerPixel] : 0;
            $up = $previous[$x];
            $upperLeft = $x >= $bytesPerPixel ? $previous[$x - $bytesPerPixel] : 0;
            $row[$x] = ($row[$x] + match ($filter) {
                0 => 0,
                1 => $left,
                2 => $up,
                3 => intdiv($left + $up, 2),
                4 => pngPaethPredictor($left, $up, $upperLeft),
                default => throw new QrSheetError($filename . ': filtro PNG inválido'),
            }) & 0xff;
        }
        $rows[] = $row;
        $previous = $row;
    }

    $luminances = [];
    $maxSample = $bitDepth === 16 ? 65535 : (1 << $bitDepth) - 1;
    for ($y = 0; $y < $height; $y++) {
        $row = $rows[$y];
        for ($x = 0; $x < $width; $x++) {
            if ($colorType === 3) {
                $index = pngReadSample($row, $x, $bitDepth);
                $paletteOffset = $index * 3;
                if ($paletteOffset + 2 >= strlen($palette)) {
                    throw new QrSheetError($filename . ': índice de paleta PNG inválido');
                }
                $red = ord($palette[$paletteOffset]);
                $green = ord($palette[$paletteOffset + 1]);
                $blue = ord($palette[$paletteOffset + 2]);
                $luminances[] = (int) round((299 * $red + 587 * $green + 114 * $blue) / 1000);
                continue;
            }

            $base = $x * $channels;
            if ($colorType === 0 || $colorType === 4) {
                $gray = pngReadSample($row, $base, $bitDepth);
                $luminances[] = (int) round($gray * 255 / $maxSample);
                continue;
            }

            $red = pngReadSample($row, $base, $bitDepth);
            $green = pngReadSample($row, $base + 1, $bitDepth);
            $blue = pngReadSample($row, $base + 2, $bitDepth);
            $luminances[] = (int) round((299 * $red + 587 * $green + 114 * $blue) / (1000 * $maxSample) * 255);
        }
    }

    return [$luminances, $width, $height];
}

function pngReadSample(array $row, int $sampleIndex, int $bitDepth): int
{
    if ($bitDepth === 16) {
        $offset = $sampleIndex * 2;

        return ($row[$offset] << 8) | $row[$offset + 1];
    }
    if ($bitDepth === 8) {
        return $row[$sampleIndex];
    }

    $perByte = 8 / $bitDepth;
    $shift = (int) ((($perByte - 1) - ($sampleIndex % $perByte)) * $bitDepth);

    return ($row[(int) ($sampleIndex / $perByte)] >> $shift) & ((1 << $bitDepth) - 1);
}

function pngPaethPredictor(int $left, int $up, int $upperLeft): int
{
    $prediction = $left + $up - $upperLeft;
    $leftDistance = abs($prediction - $left);
    $upDistance = abs($prediction - $up);
    $upperLeftDistance = abs($prediction - $upperLeft);

    return $leftDistance <= $upDistance && $leftDistance <= $upperLeftDistance
        ? $left
        : ($upDistance <= $upperLeftDistance ? $up : $upperLeft);
}

function loadQrAssets(string $archivePath, ?callable $decoder = null): array
{
    if (!is_file($archivePath)) {
        throw new QrSheetError('el archivo ZIP no existe: ' . $archivePath);
    }

    $archive = new ZipArchive();
    if ($archive->open($archivePath) !== true) {
        throw new QrSheetError('el archivo no es un ZIP válido: ' . $archivePath);
    }

    $assets = [];
    for ($index = 0; $index < $archive->numFiles; $index++) {
        $entry = $archive->statIndex($index);
        $filename = $entry['name'] ?? '';
        if ($entry === false || str_ends_with(rtrim($filename, '/'), '/') || strcasecmp(substr($filename, -4), '.png') !== 0) {
            continue;
        }

        $imageBytes = $archive->getFromIndex($index);
        if ($imageBytes === false) {
            throw new QrSheetError($filename . ': no se pudo leer la imagen PNG');
        }

        [$width, $height] = pngDimensions($imageBytes, $filename);
        try {
            $payload = $decoder === null ? decodeQrText($imageBytes, $filename) : $decoder($imageBytes);
            $equipmentId = extractEquipmentId($payload);
        } catch (QrSheetError $error) {
            throw new QrSheetError($filename . ': ' . $error->getMessage(), 0, $error);
        }

        $assets[] = new QrAsset($equipmentId, $filename, $imageBytes, $width, $height);
    }

    $archive->close();
    if ($assets === []) {
        throw new QrSheetError('el archivo ZIP no contiene PNG: ' . $archivePath);
    }

    usort(
        $assets,
        static fn (QrAsset $left, QrAsset $right): int =>
            (int) $left->equipmentId <=> (int) $right->equipmentId
            ?: strcasecmp($left->filename, $right->filename),
    );

    return $assets;
}

function deriveSmallOutputPath(string $outputPath): string
{
    $directory = dirname($outputPath);
    $extension = pathinfo($outputPath, PATHINFO_EXTENSION);
    $filename = pathinfo($outputPath, PATHINFO_FILENAME);

    return $directory . DIRECTORY_SEPARATOR . $filename . '-pequena.' . $extension;
}

/** Count PNG entries in a ZIP without decoding them. */
function countQrPngEntries(string $archivePath): int
{
    $archive = new ZipArchive();
    if ($archive->open($archivePath) !== true) {
        throw new QrSheetError('el archivo no es un ZIP válido');
    }

    $count = 0;
    for ($index = 0; $index < $archive->numFiles; $index++) {
        $entry = $archive->statIndex($index);
        $filename = $entry['name'] ?? '';
        if ($entry !== false && !str_ends_with(rtrim($filename, '/'), '/') && strcasecmp(substr($filename, -4), '.png') === 0) {
            $count++;
        }
    }
    $archive->close();

    return $count;
}

function fitEquipmentIdFontSize(RoundedQrPdf $pdf, string $equipmentId, float $availableWidthMm, float $maximumSizePt = 7.5): float
{
    $fontSizePt = $maximumSizePt;
    do {
        $pdf->SetFont('Helvetica', '', $fontSizePt);
        if ($pdf->GetStringWidth($equipmentId) <= $availableWidthMm - 1.0) {
            return $fontSizePt;
        }
        $fontSizePt -= 0.25;
    } while ($fontSizePt >= 5.0);

    return 5.0;
}

function generatePdf(
    array $assets,
    string $outputPath,
    bool $overwrite = false,
    float $scale = 1.0,
    ?float $qrWidthMm = null,
    ?float $cardWidthMm = null,
    ?float $cardHeightMm = null,
    float $idFontSizePt = 7.5,
    ?float $labelHeightMm = null,
): int
{
    if ($assets === []) {
        throw new QrSheetError('no hay QR para colocar en la plancha');
    }
    if ($scale <= 0 || $scale > 1) {
        throw new QrSheetError('el factor de escala debe ser mayor que cero y menor o igual que uno');
    }
    if ($qrWidthMm !== null && ($qrWidthMm <= 0 || $qrWidthMm > QR_PAGE_WIDTH_MM)) {
        throw new QrSheetError('el ancho fijo del QR debe ser mayor que cero y menor que el ancho de la hoja');
    }
    if (
        ($cardWidthMm !== null && ($cardWidthMm <= 0 || $cardWidthMm > QR_PAGE_WIDTH_MM))
        || ($cardHeightMm !== null && ($cardHeightMm <= 0 || $cardHeightMm > QR_PAGE_HEIGHT_MM))
        || (($cardWidthMm === null) !== ($cardHeightMm === null))
    ) {
        throw new QrSheetError('el ancho y el alto fijos de la etiqueta deben ser mayores que cero');
    }
    if (strcasecmp(pathinfo($outputPath, PATHINFO_EXTENSION), 'pdf') !== 0) {
        throw new QrSheetError('el archivo de salida debe tener extensión .pdf');
    }
    if (is_file($outputPath) && !$overwrite) {
        throw new QrSheetError('el archivo de salida ya existe: ' . $outputPath . ' (usa --overwrite para reemplazarlo)');
    }

    $outputDirectory = dirname($outputPath);
    if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0775, true) && !is_dir($outputDirectory)) {
        throw new QrSheetError('no se pudo crear el directorio de salida: ' . $outputDirectory);
    }

    $pdf = new RoundedQrPdf('P', 'mm', [QR_PAGE_WIDTH_MM, QR_PAGE_HEIGHT_MM]);
    $pdf->SetTitle('Planchas de codigos QR de equipos');
    $pdf->SetAutoPageBreak(false);
    $pdf->AddPage();

    $availableWidth = QR_PAGE_WIDTH_MM - QR_LEFT_MARGIN_MM - QR_RIGHT_MARGIN_MM;
    $rows = [];
    $row = [];
    $rowWidth = 0.0;
    foreach ($assets as $asset) {
        $naturalQrWidth = $asset->width * QR_PIXEL_TO_MM;
        $naturalQrHeight = $asset->height * QR_PIXEL_TO_MM;
        $fixedCardMode = $cardWidthMm !== null;
        $cardWidth = $cardWidthMm ?? ($qrWidthMm ?? $naturalQrWidth * $scale);
        $qrWidth = $fixedCardMode
            ? $cardWidthMm
            : $cardWidth;
        $qrHeight = $fixedCardMode
            ? $cardHeightMm - 4.0
            : ($qrWidthMm === null
                ? $naturalQrHeight * $scale
                : $naturalQrHeight * ($qrWidth / $naturalQrWidth));
        $itemScale = $cardWidthMm !== null
            ? $cardWidthMm / QR_SMALL_CARD_WIDTH_MM
            : ($qrWidthMm === null ? $scale : $qrWidth / $naturalQrWidth);
        $scaledLabelHeight = $labelHeightMm ?? QR_LABEL_HEIGHT_MM * $itemScale;
        $copyHeight = $cardHeightMm ?? ($qrHeight + $scaledLabelHeight);

        if ($cardWidth > $availableWidth) {
            throw new QrSheetError($asset->filename . ': el QR supera el ancho disponible de la hoja');
        }
        if ($copyHeight > QR_PAGE_HEIGHT_MM - QR_TOP_MARGIN_MM) {
            throw new QrSheetError($asset->filename . ': el QR y su etiqueta superan el alto disponible de la hoja');
        }

        for ($copy = 0; $copy < 2; $copy++) {
            $nextRowWidth = $rowWidth + ($row === [] ? 0 : QR_GAP_MM) + $cardWidth;
            if ($row !== [] && $nextRowWidth > $availableWidth) {
                $rows[] = $row;
                $row = [];
                $rowWidth = 0.0;
                $nextRowWidth = $cardWidth;
            }

            $row[] = [
                'asset' => $asset,
                'qrWidth' => $qrWidth,
                'qrHeight' => $qrHeight,
                'copyHeight' => $copyHeight,
                'cardWidth' => $cardWidth,
                'cardHeight' => $copyHeight,
            ];
            $rowWidth = $nextRowWidth;
        }
    }
    if ($row !== []) {
        $rows[] = $row;
    }

    $rowTop = QR_TOP_MARGIN_MM;
    $pageCount = 1;

    foreach ($rows as $row) {
        $rowHeight = max(array_column($row, 'copyHeight'));
        if ($rowTop + $rowHeight > QR_PAGE_HEIGHT_MM) {
            $pdf->AddPage();
            $pageCount++;
            $rowTop = QR_TOP_MARGIN_MM;
        }

        $rowWidth = array_sum(array_column($row, 'cardWidth')) + QR_GAP_MM * (count($row) - 1);
        $x = (QR_PAGE_WIDTH_MM - $rowWidth) / 2;
        foreach ($row as $item) {
            $asset = $item['asset'];
            $qrWidth = $item['qrWidth'];
            $qrHeight = $item['qrHeight'];
            $copyHeight = $item['copyHeight'];
            $cardWidth = $item['cardWidth'];
            $itemScale = $qrWidthMm === null
                ? $scale
                : $qrWidth / ($asset->width * QR_PIXEL_TO_MM);
            $cardY = $rowTop;
            $qrY = $cardY;
            $labelHeight = $cardHeightMm === null
                ? ($labelHeightMm ?? QR_LABEL_HEIGHT_MM * $itemScale)
                : $cardHeightMm - $qrHeight;
            $labelY = $cardY + $qrHeight;
            $qrX = $x;
            $temporaryPath = tempnam(sys_get_temp_dir(), 'qr-png-');
            if ($temporaryPath === false) {
                throw new QrSheetError('no se pudo crear un archivo temporal para el PDF');
            }

            try {
                file_put_contents($temporaryPath, $asset->imageBytes);
                $pdf->SetFillColor(255, 255, 255);
                $pdf->SetDrawColor(180, 180, 180);
                $pdf->SetLineWidth(0.25);
                $borderRadius = QR_BORDER_RADIUS_MM * $itemScale;
                $pdf->roundedRect($qrX, $cardY, $qrWidth, $copyHeight, $borderRadius, 'DF');
                $pdf->beginRoundedRectClip($qrX, $cardY, $qrWidth, $copyHeight, $borderRadius);
                try {
                    $pdf->SetFillColor(230, 230, 230);
                    $pdf->Rect($qrX, $qrY, $qrWidth, $qrHeight, 'F');
                    $pdf->Image($temporaryPath, $qrX, $qrY, $qrWidth, $qrHeight, 'PNG');
                    $pdf->SetFillColor(245, 245, 245);
                    $pdf->Rect($qrX, $labelY, $qrWidth, $labelHeight, 'F');
                } finally {
                    $pdf->endClip();
                }
                $pdf->roundedRect($qrX, $cardY, $qrWidth, $copyHeight, $borderRadius, 'D');
            } catch (Throwable $error) {
                throw new QrSheetError($asset->filename . ': no se pudo insertar el PNG en el PDF: ' . $error->getMessage(), 0, $error);
            } finally {
                @unlink($temporaryPath);
            }

            $pdf->SetFillColor(0, 0, 0);
            $pdf->SetTextColor(0, 0, 0);
            $fontSizePt = fitEquipmentIdFontSize($pdf, $asset->equipmentId, $qrWidth, $idFontSizePt);
            $textHeightMm = $fontSizePt * 25.4 / 72;
            $textY = $labelY + max(0, ($labelHeight - $textHeightMm) / 2);
            $pdf->SetXY($qrX, $textY);
            $pdf->SetFont('Helvetica', '', $fontSizePt);
            $pdf->Cell($qrWidth, $textHeightMm, $asset->equipmentId, 0, 0, 'C');

            $x += $cardWidth + QR_GAP_MM;
        }
        $rowTop += $rowHeight + QR_GAP_MM;
    }

    $temporaryOutput = tempnam($outputDirectory, '.qr-pdf-');
    if ($temporaryOutput === false) {
        throw new QrSheetError('no se pudo crear el PDF temporal');
    }

    try {
        $pdf->Output('F', $temporaryOutput);
        chmod($temporaryOutput, 0644);
        if (!rename($temporaryOutput, $outputPath)) {
            throw new QrSheetError('no se pudo guardar el PDF: ' . $outputPath);
        }
    } finally {
        @unlink($temporaryOutput);
    }

    return $pageCount;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $root = dirname(__DIR__);
    $input = $root . '/storage/app/public/codigosQR/qr-000001-001000.zip';
    $output = $root . '/storage/app/public/codigosQR/plancha-qr-000001-001000.pdf';
    $smallOutput = null;
    $overwrite = false;

    foreach (array_slice($argv ?? [], 1) as $argument) {
        if ($argument === '--overwrite') {
            $overwrite = true;
            continue;
        }
        if (str_starts_with($argument, '--input=')) {
            $input = substr($argument, 8);
            continue;
        }
        if (str_starts_with($argument, '--output=')) {
            $output = substr($argument, 9);
            continue;
        }
        if (str_starts_with($argument, '--small-output=')) {
            $smallOutput = substr($argument, 15);
            continue;
        }
        if ($argument === '--help' || $argument === '-h') {
            echo "Uso: php tools/generar_plancha_qr.php [--input=ruta.zip] [--output=ruta.pdf] [--small-output=ruta.pdf] [--overwrite]\n";
            exit(0);
        }
        fwrite(STDERR, "Argumento no reconocido: {$argument}\n");
        exit(1);    
    }

    try {
        $assets = loadQrAssets($input);
        $pages = generatePdf($assets, $output, $overwrite);
        $smallOutput ??= deriveSmallOutputPath($output);
        $smallPages = generatePdf(
            $assets,
            $smallOutput,
            $overwrite,
            1.0,
            null,
            QR_SMALL_CARD_WIDTH_MM,
            QR_SMALL_CARD_HEIGHT_MM,
        );
    } catch (Throwable $error) {
        fwrite(STDERR, 'Error: ' . $error->getMessage() . PHP_EOL);
        exit(1);
    }

    echo "PDF generado: {$output}\n";
    echo 'Equipos: ' . count($assets) . ' · QR colocados: ' . (count($assets) * 2) . " · Páginas: {$pages}\n";
    echo "PDF pequeño generado: {$smallOutput}\n";
    echo 'Equipos: ' . count($assets) . ' · QR colocados: ' . (count($assets) * 2) . " · Páginas: {$smallPages}\n";
}
