<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Wad\ImageCompressor\Compressor;

$compressor = new Compressor();
$inputImage = __DIR__ . '/new_offer_banner.png';
$outputImage = __DIR__ . '/new_offer_banner-compressed.png';

echo "Original size: " . filesize($inputImage) . " bytes\n";

$result = $compressor->compressToPercentage($inputImage, $outputImage, 0.5);

if ($result !== false) {
    echo "Compressed to 50%: $result bytes\n";
} else {
    echo "Compression failed.\n";
}

// $compressor = new Compressor();
// $result = $compressor->compressToSize(
//     __DIR__ . '/new_offer_banner.png',
//     __DIR__ . '/new_offer_banner-compressed.png',
//     300
// );

// if ($result !== false) {
//     echo "Compressed to size: $result bytes";
// } else {
//     echo "Could not reach desired file size.";
// }