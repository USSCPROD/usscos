<?php

declare(strict_types=1);

namespace App\Services;

use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;

/**
 * A QR code as inline SVG.
 *
 * SVG rather than PNG: it stays sharp on every screen, needs no GD or Imagick, and
 * nothing is written to disk — the markup goes straight into the page. A QR of an
 * enrolment secret is a credential in picture form, and a PNG of one would be a file
 * sitting in the web root waiting to be found.
 *
 * The dependency lives behind this one class on purpose. Nothing else in the application
 * knows which library draws these, so replacing it later is one file.
 */
class QrSvg
{
    /**
     * @param int $size pixels for the drawn square, before the page scales it
     * @return string SVG markup ready to drop into a page, or '' if it could not be drawn
     */
    public static function render(string $data, int $size = 210): string
    {
        if (trim($data) === '') {
            return '';
        }

        try {
            $svg = (new SvgWriter())->write(
                new QrCode(
                    data: $data,
                    // Medium survives a slightly dirty screen or a poor camera without
                    // making the pattern dense enough to be hard to scan at this size.
                    errorCorrectionLevel: ErrorCorrectionLevel::Medium,
                    size: $size,
                    margin: 8,
                )
            )->getString();
        } catch (\Throwable $e) {
            // A QR that cannot be drawn must never take the page down with it: the typed
            // key underneath it is the fallback, and it always works.
            \App\Core\Logger::error('QR render failed: ' . $e->getMessage());

            return '';
        }

        /*
         * The writer emits a standalone XML document. An XML declaration part way down
         * an HTML page is a parse error in every browser, so the leading one goes.
         * (Written as a block comment deliberately: the closing angle of an XML
         * declaration inside a // comment ends PHP mode and breaks this file.)
         */
        return trim(preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg) ?? '');
    }
}
