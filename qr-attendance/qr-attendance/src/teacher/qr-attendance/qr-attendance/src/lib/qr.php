<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;

/**
 * Returns a base64 PNG of the QR code.
 * Works with endroid/qr-code v4, v5 and v6.
 */
function generate_qr_png_base64(string $payload, int $size = 300): string {
    if (!extension_loaded('gd')) {
        throw new RuntimeException('PHP GD extension is not enabled (needed by PngWriter).');
    }

    // v5+/v6 use enums, v4 uses classes
    $useEnums = enum_exists(ErrorCorrectionLevel::class);

    if ($useEnums && !method_exists(Builder::class, 'create')) {
        // v6 (Builder::create() removed) - named constructor arguments
        $builder = new Builder(
            writer: new PngWriter(),
            data: $payload,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 10,
            roundBlockSizeMode: RoundBlockSizeMode::Margin
        );
        return base64_encode($builder->build()->getString());
    }

    // v4 / v5 fluent builder
    $level = $useEnums
        ? ErrorCorrectionLevel::Medium
        : new \Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelMedium();

    $result = Builder::create()
        ->writer(new PngWriter())
        ->data($payload)
        ->encoding(new Encoding('UTF-8'))
        ->errorCorrectionLevel($level)
        ->size($size)
        ->margin(10)
        ->roundBlockSizeMode($useEnums
            ? RoundBlockSizeMode::Margin
            : new \Endroid\QrCode\RoundBlockSizeMode\RoundBlockSizeModeMargin())
        ->build();

    return base64_encode($result->getString());
}