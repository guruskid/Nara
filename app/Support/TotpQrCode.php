<?php

namespace App\Support;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;

final class TotpQrCode
{
    public static function dataUri(string $provisioningUri): string
    {
        $result = (new Builder(
            writer: new PngWriter,
            data: $provisioningUri,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 220,
            margin: 8,
            foregroundColor: new Color(6, 78, 59),
            backgroundColor: new Color(255, 255, 255),
        ))->build();

        return $result->getDataUri();
    }
}
