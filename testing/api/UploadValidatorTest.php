<?php

declare(strict_types=1);

use EduSmart\helpers\HttpException;
use EduSmart\validators\UploadValidator;
use PHPUnit\Framework\TestCase;

final class UploadValidatorTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'edusmart_upload_test_' . uniqid();
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            $files = glob($this->tempDir . DIRECTORY_SEPARATOR . '*') ?: [];
            foreach ($files as $f) {
                @unlink($f);
            }
            @rmdir($this->tempDir);
        }
    }

    public function testAcceptsValidPngAndGeneratesSafeFilename(): void
    {
        $pngPath = $this->tempDir . DIRECTORY_SEPARATOR . 'evil name..png';
        // Minimal valid 1x1 PNG binary
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );
        file_put_contents($pngPath, $pngBytes);

        $validated = UploadValidator::validateFile(
            [
                'name' => 'evil name..png',
                'tmp_name' => $pngPath,
                'size' => strlen((string) $pngBytes),
                'error' => UPLOAD_ERR_OK,
            ],
            ['image/jpeg', 'image/png'],
            5
        );

        $this->assertSame('image/png', $validated['mime_type']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $validated['safe_name']);
        $this->assertSame('evil_name..png', $validated['original_name']);
    }

    public function testAcceptsValidPdfFile(): void
    {
        $pdfPath = $this->tempDir . DIRECTORY_SEPARATOR . 'tugas.pdf';
        $pdfBytes = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";
        file_put_contents($pdfPath, $pdfBytes);

        $validated = UploadValidator::validateFile(
            [
                'name' => 'tugas.pdf',
                'tmp_name' => $pdfPath,
                'size' => strlen($pdfBytes),
                'error' => UPLOAD_ERR_OK,
            ],
            ['application/pdf'],
            10
        );

        $this->assertSame('application/pdf', $validated['mime_type']);
        $this->assertStringEndsWith('.pdf', $validated['safe_name']);
    }

    public function testRejectsDisguisedTextFileClaimingToBeJpg(): void
    {
        $fakePath = $this->tempDir . DIRECTORY_SEPARATOR . 'script.jpg';
        $text = "<?php echo 'hack'; ?>";
        file_put_contents($fakePath, $text);

        $this->expectException(HttpException::class);
        $this->expectExceptionCode(422);

        UploadValidator::validateFile(
            [
                'name' => 'script.jpg',
                'tmp_name' => $fakePath,
                'size' => strlen($text),
                'error' => UPLOAD_ERR_OK,
            ],
            ['image/jpeg', 'image/png'],
            5
        );
    }

    public function testRejectsOversizedFile(): void
    {
        $pngPath = $this->tempDir . DIRECTORY_SEPARATOR . 'big.png';
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );
        file_put_contents($pngPath, $pngBytes);

        $this->expectException(HttpException::class);
        $this->expectExceptionCode(422);

        UploadValidator::validateFile(
            [
                'name' => 'big.png',
                'tmp_name' => $pngPath,
                'size' => 11 * 1024 * 1024,
                'error' => UPLOAD_ERR_OK,
            ],
            ['image/png'],
            10
        );
    }
}
