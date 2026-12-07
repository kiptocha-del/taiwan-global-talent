<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Enrollment;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\LaravelPdf\Enums\Format;
use Spatie\LaravelPdf\Facades\Pdf;

class PDFGeneratorService
{
    private const DISK = 's3';

    /**
     * Blank modules left around the QR code so scanners can find its edges.
     */
    private const QR_QUIET_ZONE = 4;

    /**
     * Smallest font size, in points, a long name or title is shrunk to.
     */
    private const MIN_FONT_SIZE = 12;

    /**
     * Render the certificate to a PDF, store it, and return its path on the disk.
     */
    public function generate(Certificate $certificate): string
    {
        $pdf = Pdf::view('certificates.default', $this->viewData($certificate))
            ->driver('dompdf')
            ->format(Format::A4)
            ->landscape()
            ->margins(0, 0, 0, 0)
            ->generatePdfContent();

        $path = "certificates/Certificate-{$certificate->certificate_code}.pdf";

        // The disk is configured not to throw, so a rejected upload only shows up as false.
        if (! Storage::disk(self::DISK)->put($path, $pdf)) {
            throw new RuntimeException("The certificate PDF could not be stored at [{$path}].");
        }

        return $path;
    }

    /**
     * Everything the certificate template prints for this student and module.
     *
     * @return array{
     *     name: string,
     *     nameSize: int,
     *     module: string,
     *     moduleSize: int,
     *     course: string,
     *     level: string,
     *     teacher: string,
     *     code: string,
     *     completedDate: string,
     *     issuedDate: string,
     *     verifyUrl: string,
     *     qrCode: string,
     *     background: string|null,
     * }
     */
    public function viewData(Certificate $certificate): array
    {
        $module = $certificate->module->loadMissing(['category', 'teacher']);

        $completedAt = Enrollment::query()
            ->where('user_id', $certificate->user_id)
            ->where('module_id', $certificate->module_id)
            ->value('completed_at') ?? $certificate->issued_at;

        $verifyUrl = route('certificates.verify', $certificate->uuid);

        $name = (string) $certificate->user->name;
        $title = (string) $module->title;

        return [
            'name' => $name,
            'nameSize' => $this->fittedFontSize($name, 32),
            'module' => $title,
            'moduleSize' => $this->fittedFontSize($title, 20),
            'course' => (string) $module->category?->name,
            'level' => (string) $module->level,
            'teacher' => (string) $module->teacher?->name,
            'code' => $certificate->certificate_code,
            'completedDate' => $completedAt->translatedFormat('d F Y'),
            'issuedDate' => $certificate->issued_at->translatedFormat('d F Y'),
            'verifyUrl' => $verifyUrl,
            'qrCode' => $this->qrCode($verifyUrl),
            'background' => $this->background($module->certificate_background_path),
        ];
    }

    /**
     * Largest font size, in points, that keeps the text on one line of the certificate.
     *
     * The template gives each line 237mm (about 670pt); a bold character
     * averages two thirds of the font size in width.
     */
    private function fittedFontSize(string $text, int $preferred): int
    {
        $fitted = (int) floor(650 / (max(mb_strlen($text), 1) * 0.66));

        return max(self::MIN_FONT_SIZE, min($preferred, $fitted));
    }

    /**
     * The module's own certificate background as a data URI, or null to use the default design.
     */
    private function background(?string $path): ?string
    {
        if (! $path || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return 'data:image/jpeg;base64,'.base64_encode(Storage::disk(self::DISK)->get($path));
    }

    /**
     * A QR code for the URL as an SVG data URI.
     *
     * Drawn as plain rectangles so it needs no image extension and stays sharp in print.
     */
    private function qrCode(string $url): string
    {
        $matrix = Encoder::encode($url, ErrorCorrectionLevel::M())->getMatrix();
        $size = $matrix->getWidth() + self::QR_QUIET_ZONE * 2;
        $rects = '';

        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            $runStart = null;

            for ($x = 0; $x <= $matrix->getWidth(); $x++) {
                $isDark = $x < $matrix->getWidth() && $matrix->get($x, $y) === 1;

                if ($isDark && $runStart === null) {
                    $runStart = $x;
                } elseif (! $isDark && $runStart !== null) {
                    $rects .= sprintf(
                        '<rect x="%d" y="%d" width="%d" height="1"/>',
                        $runStart + self::QR_QUIET_ZONE,
                        $y + self::QR_QUIET_ZONE,
                        $x - $runStart,
                    );
                    $runStart = null;
                }
            }
        }

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%1$d" viewBox="0 0 %1$d %1$d">'
            .'<rect width="%1$d" height="%1$d" fill="#ffffff"/><g fill="#000000">%2$s</g></svg>',
            $size,
            $rects,
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
