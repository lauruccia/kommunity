<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * QR code in SVG, generati sul server con chillerlan/php-qrcode
 * (già presente in vendor perché richiesto da Filament: nessun pacchetto nuovo).
 */
class QrCodeService
{
    public function svg(string $text, string $dark = '#020b12', string $light = '#ffffff'): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'drawLightModules' => false,
            'svgAddXmlHeader' => false,
            'connectPaths' => true,
        ]);

        $svg = (new QRCode($options))->render($text);

        // Sfondo bianco pieno: il QR resta leggibile anche su pagine scure e nel PNG scaricato.
        $svg = str_replace('fill="#000"', 'fill="' . e($dark) . '"', $svg);
        $svg = preg_replace('/<svg /', '<svg shape-rendering="crispEdges" role="img" ', $svg, 1);

        return preg_replace('/(<svg[^>]*>)/', '$1<rect width="100%" height="100%" fill="' . e($light) . '"/>', $svg, 1);
    }
}
