<?php

declare(strict_types=1);

namespace Genie\HdImage;

use Genie\Image\Image;
use Genie\Image\Options\SaveOptions;
use Genie\Image\Source\LocalFileSource;
use InvalidArgumentException;
use RuntimeException;

/**
 * Generates a multi-resolution pyramid of tiled JPEG images.
 *
 * The source image is used to create progressively smaller levels. Each level
 * is divided into tiles, with optional overlap between adjacent tiles. The
 * generated tiles and the metadata file can be consumed by an image-pyramid
 * viewer that supports this package's output structure.
 */
final class HDImage
{
    /** Name of the metadata file written to the destination directory. */
    public const JSON_FILE_NAME = 'data.json';

    /**
     * @param string $sourcePath Absolute or relative path to the source image.
     * @param array{width?: int, height?: int} $tileSize Tile dimensions in pixels.
     *        Missing dimensions default to 512 pixels.
     * @param array{top?: int, right?: int, bottom?: int, left?: int} $overlap
     *        Overlap in pixels on each edge. Missing values default to 4 pixels.
     *
     * @throws InvalidArgumentException If a tile dimension is less than 1 or an
     *                                  overlap value is negative.
     */
    public function __construct(
        private readonly string $sourcePath,
        private readonly array $tileSize = ['width' => 512, 'height' => 512],
        private readonly array $overlap = [
            'top' => 4,
            'right' => 4,
            'bottom' => 4,
            'left' => 4,
        ],
    ) {
        $this->validateConfiguration();
    }

    /**
     * Generates and saves the image pyramid into the specified directory.
     *
     * The output contains one directory per pyramid level, JPEG tiles named
     * `{row}_{column}.jpg`, and a `data.json` metadata file. Existing files in
     * the destination are not removed.
     *
     * @param string $name Destination directory path.
     * @param int $quality JPEG encoding quality, from 0 (lowest) to 100 (highest).
     *
     * @throws InvalidArgumentException If the JPEG quality is outside 0–100.
     * @throws RuntimeException If an output directory cannot be created or the
     *                          metadata file cannot be written.
     */
    public function saveAs(string $name, int $quality = 80): void
    {
        if ($quality < 0 || $quality > 100) {
            throw new InvalidArgumentException('JPEG quality must be between 0 and 100.');
        }

        $this->makeDirectory($name);

        $image = new Image(new LocalFileSource($this->sourcePath));

        try {
            $width = $image->getWidth();
            $height = $image->getHeight();
            $levels = $this->levels($width, $height);

            foreach (array_reverse($levels) as $level) {
                $this->saveTilesOfLevel($image, $name, $level, $quality);
            }

            $this->writeHdImageData($name, $width, $height);
        } finally {
            $image->destroy();
        }
    }

    /**
     * Generates all tiles for one pyramid level.
     *
     * The source is resized to the dimensions recorded for the level unless
     * the level represents the original image.
     *
     * @param Image $source Original source image.
     * @param string $dstDir Root destination directory.
     * @param array{level: int, rows: int, cols: int, width: int, height: int, scale: float} $level
     * @param int $quality JPEG encoding quality.
     */
    private function saveTilesOfLevel(Image $source, string $dstDir, array $level, int $quality): void
    {
        $levelDir = $dstDir . DIRECTORY_SEPARATOR . $level['level'];
        $this->makeDirectory($levelDir);

        $scaledImage = $level['scale'] === 1.0
            ? null
            : $source->resize($level['width'], $level['height']);

        $image = $scaledImage ?? $source;

        try {
            for ($row = 0; $row < $level['rows']; $row++) {
                for ($col = 0; $col < $level['cols']; $col++) {
                    $this->saveTile($image, $levelDir, $level, $row, $col, $quality);
                }
            }
        } finally {
            $scaledImage?->destroy();
        }
    }

    /**
     * Crops and saves one tile from a pyramid level.
     *
     * Overlap is added only on edges that have an adjacent tile. Tiles at the
     * outer image boundaries are clipped to the level dimensions.
     *
     * @param Image $image Image for the current pyramid level.
     * @param string $levelDir Directory in which the tile is saved.
     * @param array{level: int, rows: int, cols: int, width: int, height: int, scale: float} $level
     * @param int $row Zero-based tile row.
     * @param int $col Zero-based tile column.
     * @param int $quality JPEG encoding quality.
     */
    private function saveTile(
        Image $image,
        string $levelDir,
        array $level,
        int $row,
        int $col,
        int $quality,
    ): void {
        $tileWidth = $this->tileSize['width'] ?? 512;
        $tileHeight = $this->tileSize['height'] ?? 512;

        $left = $col > 0 ? ($this->overlap['left'] ?? 4) : 0;
        $top = $row > 0 ? ($this->overlap['top'] ?? 4) : 0;
        $right = $col < $level['cols'] - 1 ? ($this->overlap['right'] ?? 4) : 0;
        $bottom = $row < $level['rows'] - 1 ? ($this->overlap['bottom'] ?? 4) : 0;

        $x = $col * $tileWidth - $left;
        $y = $row * $tileHeight - $top;
        $width = min($tileWidth + $left + $right, $level['width'] - $x);
        $height = min($tileHeight + $top + $bottom, $level['height'] - $y);

        $tile = $image->crop($width, $height, $x, $y);

        try {
            $tile->save(
                $levelDir . DIRECTORY_SEPARATOR . $row . '_' . $col . '.jpg',
                new SaveOptions(quality: $quality),
            );
        } finally {
            $tile->destroy();
        }
    }

    /**
     * Calculates the dimensions and tile grid for every pyramid level.
     *
     * Each subsequent level is approximately half the width and height of the
     * previous one. Generation stops when the level fits in a single tile.
     * The returned list is ordered by ascending level number.
     *
     * @param int $width Original image width in pixels.
     * @param int $height Original image height in pixels.
     *
     * @return list<array{level: int, rows: int, cols: int, width: int, height: int, scale: float}>
     */
    private function levels(int $width, int $height): array
    {
        $tileWidth = $this->tileSize['width'] ?? 512;
        $tileHeight = $this->tileSize['height'] ?? 512;
        $maxLevel = (int) ceil(log(max($width, $height), 2));
        $levels = [];
        $scale = 1.0;

        for ($level = $maxLevel; $level >= 0; $level--) {
            $rows = (int) ceil($height / $tileHeight);
            $cols = (int) ceil($width / $tileWidth);

            $levels[] = [
                'level' => $level,
                'rows' => $rows,
                'cols' => $cols,
                'width' => $width,
                'height' => $height,
                'scale' => $scale,
            ];

            if ($rows === 1 && $cols === 1) {
                break;
            }

            $width = max(1, (int) floor($width / 2));
            $height = max(1, (int) floor($height / 2));
            $scale /= 2;
        }

        usort(
            $levels,
            static fn (array $a, array $b): int => $a['level'] <=> $b['level'],
        );

        return $levels;
    }

    /**
     * Writes the image and tile configuration to the output metadata file.
     *
     * @param string $dstDir Root destination directory.
     * @param int $width Original image width in pixels.
     * @param int $height Original image height in pixels.
     *
     * @throws RuntimeException If the metadata file cannot be written.
     */
    private function writeHdImageData(string $dstDir, int $width, int $height): void
    {
        $data = [
            'tileSize' => [
                'width' => $this->tileSize['width'] ?? 512,
                'height' => $this->tileSize['height'] ?? 512,
            ],
            'overlap' => [
                'top' => $this->overlap['top'] ?? 4,
                'right' => $this->overlap['right'] ?? 4,
                'bottom' => $this->overlap['bottom'] ?? 4,
                'left' => $this->overlap['left'] ?? 4,
            ],
            'format' => 'jpeg',
            'width' => $width,
            'height' => $height,
        ];

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $path = $dstDir . DIRECTORY_SEPARATOR . self::JSON_FILE_NAME;

        if (file_put_contents($path, $json) === false) {
            throw new RuntimeException("Unable to write HD image metadata: {$path}");
        }
    }

    /**
     * Creates a directory and its parents when they do not already exist.
     *
     * @param string $path Directory path.
     *
     * @throws RuntimeException If the directory cannot be created.
     */
    private function makeDirectory(string $path): void
    {
        if (is_dir($path)) {
            return;
        }

        if (!mkdir($path, 0755, true) && !is_dir($path)) {
            throw new RuntimeException("Unable to create directory: {$path}");
        }
    }

    /**
     * Validates the configured tile dimensions and overlap values.
     *
     * @throws InvalidArgumentException If a tile dimension is less than 1 or an
     *                                  overlap value is negative.
     */
    private function validateConfiguration(): void
    {
        foreach (['width', 'height'] as $dimension) {
            $value = $this->tileSize[$dimension] ?? 512;

            if ($value < 1) {
                throw new InvalidArgumentException("Tile {$dimension} must be greater than zero.");
            }
        }

        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $value = $this->overlap[$side] ?? 4;

            if ($value < 0) {
                throw new InvalidArgumentException("Overlap {$side} cannot be negative.");
            }
        }
    }
}
