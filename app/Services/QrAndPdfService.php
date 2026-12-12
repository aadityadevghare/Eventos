<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;

class QrAndPdfService
{
    public function generateQrDataUri(string $payload): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel'        => EccLevel::M,
            'scale'           => 6,
            'outputBase64'    => true,
        ]);

        return (new QRCode($options))->render($payload);
    }

    public function saveQrPng(string $payload, string $relativePath): string
    {
        $fullPath = WRITEPATH . ltrim($relativePath, '/');
        $dir      = dirname($fullPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel'        => EccLevel::M,
            'scale'           => 6,
            'outputBase64'    => false,
        ]);

        $binary = (new QRCode($options))->render($payload);
        file_put_contents($fullPath, $binary);

        return $relativePath;
    }

    public function renderPdfBytes(string $html, string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();

        return $dompdf->output();
    }

    public function streamPdf(string $html, string $filename, string $paper = 'A4', string $orientation = 'portrait', bool $attachment = true)
    {
        $bytes = $this->renderPdfBytes($html, $paper, $orientation);
        return service('response')
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', ($attachment ? 'attachment' : 'inline') . '; filename="' . basename($filename) . '"')
            ->setBody($bytes);
    }
}
