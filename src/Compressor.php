<?php
namespace Wad\ImageCompressor;

class Compressor
{
    /**
     * Compression quality for JPEG images (0 - 100)
     * Default is 75
     * @var int
     */
    protected $jpegQuality;

    /**
     * Compression level for PNG images (0 - 9)
     * Default is 6 (balanced)
     * @var int
     */
    protected $pngCompressionLevel;

    /**
     * Constructor.
     * @param int $jpegQuality JPEG quality 0-100 (default 75)
     * @param int $pngCompressionLevel PNG compression 0-9 (default 6)
     */
    public function __construct(int $jpegQuality = 75, int $pngCompressionLevel = 6)
    {
        $this->jpegQuality = max(0, min(100, $jpegQuality));
        $this->pngCompressionLevel = max(0, min(9, $pngCompressionLevel));
    }
    
    /**
     * Compress an image (JPEG or PNG) to target file size (in KB).
     * For JPEG: reduces quality.
     * For PNG: increases compression and optionally resizes.
     *
     * @param string $inputFile
     * @param string $outputFile
     * @param int $targetSizeKB
     * @param int $minQuality
     * @param int $qualityStep
     * @param float $resizeStep Step to reduce dimensions by (e.g., 0.9 = 90%)
     * @param int $minWidth Minimum width to stop resizing
     * @return int|false Final file size in bytes, or false on failure
     */
    public function compressToSize(
        string $inputFile,
        string $outputFile,
        int $targetSizeKB,
        int $minQuality = 25,
        int $qualityStep = 5,
        float $resizeStep = 0.85,
        int $minWidth = 300
    ) {
        // Allow longer processing
        set_time_limit(60);
    
        if (!file_exists($inputFile)) {
            return false;
        }
    
        $info = getimagesize($inputFile);
        if ($info === false) {
            return false;
        }
    
        [$origWidth, $origHeight] = $info;
        $mime = $info['mime'];
        $targetBytes = $targetSizeKB * 1024;
        $initialSize = filesize($inputFile);
    
        // Short-circuit: file already small enough
        if ($initialSize <= $targetBytes) {
            copy($inputFile, $outputFile);
            return $initialSize;
        }
    
        // Load original image
        switch ($mime) {
            case 'image/jpeg':
                $sourceImage = @imagecreatefromjpeg($inputFile);
                break;
            case 'image/png':
                $sourceImage = @imagecreatefrompng($inputFile);
                break;
            default:
                return false; // Unsupported
        }
    
        if (!$sourceImage) {
            return false;
        }
    
        $width = $origWidth;
        $height = $origHeight;
        $quality = 90;
        $compressionLevel = 6;
    
        $maxSeconds = 25;
        $start = time();
        $resizeAttempts = 0;
        $maxResizeAttempts = 5;
    
        do {
            // Create resized image
            $resized = imagecreatetruecolor($width, $height);
    
            // Preserve transparency for PNG
            if ($mime === 'image/png') {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                imagefill($resized, 0, 0, $transparent);
            }
    
            imagecopyresampled($resized, $sourceImage, 0, 0, 0, 0, $width, $height, $origWidth, $origHeight);
    
            // Save to outputFile
            if ($mime === 'image/jpeg') {
                imagejpeg($resized, $outputFile, $quality);
            } else {
                imagepng($resized, $outputFile, $compressionLevel);
            }
    
            clearstatcache(true, $outputFile);
            $currentSize = filesize($outputFile);
            imagedestroy($resized);
    
            if ($currentSize <= $targetBytes) {
                imagedestroy($sourceImage);
                return $currentSize;
            }
    
            // Adjust quality or compression level
            if ($mime === 'image/jpeg') {
                $quality -= $qualityStep;
                if ($quality < $minQuality) {
                    $quality = 90;
                    $width = (int)($width * $resizeStep);
                    $height = (int)($height * $resizeStep);
                    $resizeAttempts++;
                }
            } else {
                $compressionLevel++;
                if ($compressionLevel > 9) {
                    $compressionLevel = 6;
                    $width = (int)($width * $resizeStep);
                    $height = (int)($height * $resizeStep);
                    $resizeAttempts++;
                }
            }
    
            // Safety breakers
            if ((time() - $start) > $maxSeconds || $width < $minWidth || $resizeAttempts > $maxResizeAttempts) {
                break;
            }
    
        } while (true);
    
        imagedestroy($sourceImage);
        return false; // Could not reach target
    }
    
    /**
     * Compress image to target percentage of original size (e.g., 0.5 = 50%)
     *
     * @param string $inputFile
     * @param string $outputFile
     * @param float $percentage Between 0.1 (10%) and 1.0 (100%)
     * @return int|false Compressed size in bytes or false on failure
     */
    public function compressToPercentage(string $inputFile, string $outputFile, float $percentage)
    {
        $originalSize = filesize($inputFile);
        if ($originalSize === false || $percentage <= 0 || $percentage > 1) {
            return false;
        }
    
        $targetSizeKB = (int)(($originalSize * $percentage) / 1024);
    
        return $this->compressToSize($inputFile, $outputFile, $targetSizeKB);
    }
    
        /**
     * Compress multiple images to a target file size in KB.
     *
     * @param string[] $inputFiles Array of input file paths
     * @param string|null $outputDir Directory to save output files (null = overwrite)
     * @param int $targetSizeKB
     * @return array Associative array: inputFile => compressed size in bytes or false on failure
     */
    public function compressMultipleToSize(array $inputFiles, ?string $outputDir, int $targetSizeKB): array
    {
        $results = [];

        if ($outputDir !== null && !is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }

        foreach ($inputFiles as $inputFile) {
            $outputFile = $outputDir
                ? rtrim($outputDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . basename($inputFile)
                : $inputFile;

            $results[$inputFile] = $this->compressToSize($inputFile, $outputFile, $targetSizeKB);
        }

        return $results;
    }

    /**
     * Compress multiple images to a percentage of their original size.
     *
     * @param string[] $inputFiles
     * @param string|null $outputDir
     * @param float $percentage (e.g., 0.5 for 50%)
     * @return array Associative array: inputFile => compressed size in bytes or false on failure
     */
    public function compressMultipleToPercentage(array $inputFiles, ?string $outputDir, float $percentage): array
    {
        $results = [];

        if ($outputDir !== null && !is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }

        foreach ($inputFiles as $inputFile) {
            $outputFile = $outputDir
                ? rtrim($outputDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . basename($inputFile)
                : $inputFile;

            $results[$inputFile] = $this->compressToPercentage($inputFile, $outputFile, $percentage);
        }

        return $results;
    }


}
