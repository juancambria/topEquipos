<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use QrAsset;
use QrSheetError;

require_once dirname(__DIR__, 2) . '/tools/generar_plancha_qr.php';

final class QrSheetTest extends TestCase
{
    private const URL = 'http://super-imperio.com.ar:90/consultaequipo.php?equipo=';

    public function test_uses_balanced_margins_and_individual_copy_spacing(): void
    {
        $this->assertEqualsWithDelta(15 * QR_PIXEL_TO_MM, QR_LEFT_MARGIN_MM, 0.0001);
        $this->assertEqualsWithDelta(15 * QR_PIXEL_TO_MM, QR_RIGHT_MARGIN_MM, 0.0001);
        $this->assertEqualsWithDelta(15 * QR_PIXEL_TO_MM, QR_TOP_MARGIN_MM, 0.0001);
        $this->assertEqualsWithDelta(15 * QR_PIXEL_TO_MM, QR_GAP_MM, 0.0001);
        $this->assertEquals(2.0, QR_BORDER_RADIUS_MM);
    }

    public function test_derives_small_pdf_output_name(): void
    {
        $this->assertSame(
            '/tmp/plancha-qr-000001-001000-pequena.pdf',
            deriveSmallOutputPath('/tmp/plancha-qr-000001-001000.pdf'),
        );
    }

    public function test_extract_equipment_id_preserves_leading_zeroes(): void
    {
        $this->assertSame('000001', extractEquipmentId(self::URL . '000001'));
    }

    public function test_extract_equipment_id_rejects_invalid_urls_and_ids(): void
    {
        foreach ([
            'http://example.com/consultaequipo.php?equipo=000001',
            self::URL . '1',
            self::URL . '000000',
            self::URL . '000001&equipo=000002',
        ] as $payload) {
            $this->expectException(QrSheetError::class);
            extractEquipmentId($payload);
        }
    }

    public function test_loads_png_assets_and_sorts_them_by_id(): void
    {
        $archivePath = tempnam(sys_get_temp_dir(), 'qr-test-') . '.zip';
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($archivePath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));

        $archive->addFromString('qr/qr2.png', $this->pngBytes(94, 94, 2));
        $archive->addFromString('qr/qr1.png', $this->pngBytes(94, 94, 1));
        $archive->close();

        $call = 0;
        $assets = loadQrAssets(
            $archivePath,
            static function (string $bytes) use (&$call): string {
                $call++;
                return self::URL . ($call === 1 ? '000025' : '000001');
            },
        );

        $this->assertSame(['000001', '000025'], array_map(
            static fn (QrAsset $asset): string => $asset->equipmentId,
            $assets,
        ));

        @unlink($archivePath);
    }

    public function test_generates_pdf_and_does_not_replace_by_default(): void
    {
        $outputPath = tempnam(sys_get_temp_dir(), 'qr-sheet-') . '.pdf';
        file_put_contents($outputPath, 'existing');

        $asset = new QrAsset('000001', '000001.png', $this->pngBytes(94, 94, 1), 94, 94);
        try {
            generatePdf([$asset], $outputPath);
            $this->fail('Debía rechazar una salida existente');
        } catch (QrSheetError $error) {
            $this->assertStringContainsString('ya existe', $error->getMessage());
        }

        $this->assertSame('existing', file_get_contents($outputPath));

        $pdfPath = $outputPath . '.pdf';
        $pages = generatePdf([$asset, $asset], $pdfPath, true);
        $this->assertGreaterThanOrEqual(1, $pages);
        $pdfContents = (string) file_get_contents($pdfPath);
        $this->assertStringStartsWith('%PDF', $pdfContents);
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdfContents, $streams);
        $contentStreams = array_filter(array_map(
            static fn (string $stream): string|false => @gzuncompress($stream),
            $streams[1],
        ));
        $this->assertStringContainsString('W n', implode("\n", $contentStreams));

        @unlink($outputPath);
        @unlink($pdfPath);
    }

    public function test_generates_reduced_size_pdf(): void
    {
        $pdfPath = tempnam(sys_get_temp_dir(), 'qr-small-sheet-') . '.pdf';
        $asset = new QrAsset('000001', '000001.png', $this->pngBytes(94, 94, 1), 94, 94);

        $pages = generatePdf(
            [$asset],
            $pdfPath,
            true,
            1.0,
            null,
            QR_SMALL_CARD_WIDTH_MM,
            QR_SMALL_CARD_HEIGHT_MM,
        );

        $this->assertGreaterThanOrEqual(1, $pages);
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($pdfPath));
        $this->assertSame(14.0, QR_SMALL_CARD_WIDTH_MM);
        $this->assertSame(18.0, QR_SMALL_CARD_HEIGHT_MM);
        @unlink($pdfPath);
    }

    private function pngBytes(int $width, int $height, int $shade): string
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, $shade, $shade, $shade);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagepng($image);
        imagedestroy($image);

        return (string) ob_get_clean();
    }
}
