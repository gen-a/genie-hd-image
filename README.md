# genie/hd-image

`genie/hd-image` is a PHP library for generating multi-resolution image
pyramids made of JPEG tiles. It uses
[`genie/image`](https://github.com/gen-a/genie-image) for image loading,
resizing, cropping, and encoding.

## Requirements

- PHP 8.2 or later
- `genie/image` ^1.1
- The Imagick PHP extension (required by the default `genie/image` driver)

## Installation

```bash
composer require genie/hd-image
```

## Basic usage

```php
use Genie\HdImage\HDImage;

$generator = new HDImage('/path/to/source-image.jpg');
$generator->saveAs('/path/to/output-directory');
```

By default, the generator uses:

- Tile size: 512 × 512 pixels
- Overlap: 4 pixels on each edge between adjacent tiles
- Output format: JPEG
- JPEG quality: 80

The source image is retained as the largest pyramid level. Smaller levels are
created by reducing the image dimensions by approximately half until the
image fits into a single tile. Each level is split into the configured tile
dimensions.

## Configuration

Tile width and height, and overlap on each edge, can be configured independently.
All values are in pixels.

```php
use Genie\HdImage\HDImage;

$generator = new HDImage(
    sourcePath: '/path/to/source-image.jpg',
    tileSize: [
        'width' => 512,
        'height' => 384,
    ],
    overlap: [
        'top' => 2,
        'right' => 4,
        'bottom' => 2,
        'left' => 4,
    ],
);

$generator->saveAs('/path/to/output-directory', quality: 85);
```

Both configuration arrays may omit individual keys. Omitted tile dimensions
default to 512 pixels; omitted overlap values default to 4 pixels.

Overlap is applied only where a neighboring tile exists. For example, the
`right` overlap is added to every tile except the last tile in a row. Tiles at
the image boundaries are clipped to the actual level dimensions.

### JPEG quality

`saveAs()` accepts an optional JPEG quality from `0` to `100`:

```php
$generator->saveAs('/path/to/output-directory', quality: 90);
```

Only JPEG tiles are generated. The default quality is `80`.

## Output structure

The destination directory contains `data.json` and one subdirectory for each
pyramid level. Tile filenames use the `{row}_{column}.jpg` convention, with
zero-based row and column indices.

```text
output-directory/
├── data.json
├── 0/
│   └── 0_0.jpg
├── 1/
│   ├── 0_0.jpg
│   └── ...
└── ...
```

The number of level directories and tiles depends on the source image
dimensions and configured tile dimensions.

### Metadata (`data.json`)

The metadata file describes the tile configuration and the original source
image dimensions. Its structure is:

```json
{
    "tileSize": {
        "width": 512,
        "height": 512
    },
    "overlap": {
        "top": 4,
        "right": 4,
        "bottom": 4,
        "left": 4
    },
    "format": "jpeg",
    "width": 1920,
    "height": 1080
}
```

`width` and `height` are the dimensions of the original source image, not the
dimensions of an individual pyramid level. `tileSize` and `overlap` contain
pixel values. The metadata filename is available as
`HDImage::JSON_FILE_NAME`.

## Validation and errors

- Tile width and height must be greater than zero.
- Overlap values must not be negative.
- JPEG quality must be between `0` and `100`, inclusive.
- An invalid configuration or quality value causes an
  `InvalidArgumentException`.
- An output directory that cannot be created, or metadata that cannot be
  written, causes a `RuntimeException`.

The destination directory may already exist. Existing unrelated files in it
are left in place; generated level directories and metadata are written there.
