<?php

declare(strict_types=1);

namespace Genie\HdImage\Tests\Unit;

use FilesystemIterator;
use Genie\HdImage\HDImage;
use Imagick;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class HDImageTest extends TestCase
{
    private string $temporaryDirectory;

    protected function setUp(): void
    {
        $this->temporaryDirectory = sys_get_temp_dir() . '/genie-hd-image-' . uniqid('', true);
        mkdir($this->temporaryDirectory, 0755, true);
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->temporaryDirectory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $this->temporaryDirectory,
                FilesystemIterator::SKIP_DOTS,
            ),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($this->temporaryDirectory);
    }

    public function testItCreatesPyramidAndMetadataUsingDefaultConfiguration(): void
    {
        $source = $this->createSourceImage(1024, 768);
        $destination = $this->temporaryDirectory . '/output';

        (new HDImage($source))->saveAs($destination);

        self::assertFileExists($destination . '/data.json');
        self::assertFileExists($destination . '/9/0_0.jpg');
        self::assertFileExists($destination . '/10/0_0.jpg');
        self::assertFileExists($destination . '/10/1_1.jpg');
        $files = glob($destination . '/10/*.jpg');

        self::assertNotFalse($files);
        self::assertCount(4, $files);

        $data = $this->readMetadata($destination);

        self::assertSame(
            [
                'tileSize' => ['width' => 512, 'height' => 512],
                'overlap' => ['top' => 4, 'right' => 4, 'bottom' => 4, 'left' => 4],
                'format' => 'jpeg',
                'width' => 1024,
                'height' => 768,
            ],
            $data,
        );
        self::assertSame('JPEG', $this->readImageFormat($destination . '/10/0_0.jpg'));
    }

    public function testItSupportsIndependentTileDimensionsAndOverlap(): void
    {
        $source = $this->createSourceImage(600, 300);
        $destination = $this->temporaryDirectory . '/custom';

        (new HDImage(
            $source,
            ['width' => 256, 'height' => 128],
            ['top' => 1, 'right' => 2, 'bottom' => 3, 'left' => 4],
        ))->saveAs($destination, 90);

        $data = $this->readMetadata($destination);

        self::assertSame(256, $data['tileSize']['width']);
        self::assertSame(128, $data['tileSize']['height']);
        self::assertSame(
            ['top' => 1, 'right' => 2, 'bottom' => 3, 'left' => 4],
            $data['overlap'],
        );

        self::assertSame([258, 131], $this->readImageDimensions($destination . '/10/0_0.jpg'));
        self::assertSame([262, 131], $this->readImageDimensions($destination . '/10/0_1.jpg'));
        self::assertSame([92, 131], $this->readImageDimensions($destination . '/10/0_2.jpg'));
        self::assertSame([258, 132], $this->readImageDimensions($destination . '/10/1_0.jpg'));
        self::assertSame([262, 132], $this->readImageDimensions($destination . '/10/1_1.jpg'));
        self::assertSame([92, 132], $this->readImageDimensions($destination . '/10/1_2.jpg'));
        ;
    }

    public function testItCreatesOneTileForAnImageSmallerThanTheConfiguredTile(): void
    {
        $source = $this->createSourceImage(300, 200);
        $destination = $this->temporaryDirectory . '/small';

        (new HDImage($source))->saveAs($destination);

        self::assertFileExists($destination . '/9/0_0.jpg');
        self::assertSame([300, 200], $this->readImageDimensions($destination . '/9/0_0.jpg'));
        $files = glob($destination . '/*/*.jpg');

        self::assertNotFalse($files);
        self::assertCount(1, $files);
    }

    public function testItHandlesSinglePixelImages(): void
    {
        $source = $this->createSourceImage(1, 1);
        $destination = $this->temporaryDirectory . '/single-pixel';

        (new HDImage($source))->saveAs($destination);

        self::assertFileExists($destination . '/0/0_0.jpg');
        self::assertSame([1, 1], $this->readImageDimensions($destination . '/0/0_0.jpg'));
    }

    public function testItCreatesExpectedLevelsForPortraitImages(): void
    {
        $source = $this->createSourceImage(300, 900);
        $destination = $this->temporaryDirectory . '/portrait';

        (new HDImage($source, ['width' => 256, 'height' => 256]))->saveAs($destination);

        self::assertDirectoryExists($destination . '/10');
        self::assertDirectoryExists($destination . '/9');
        self::assertDirectoryExists($destination . '/8');
        self::assertFileExists($destination . '/10/1_1.jpg');
        self::assertFileExists($destination . '/9/1_0.jpg');
        self::assertFileExists($destination . '/8/0_0.jpg');
        $metadata = $this->readMetadata($destination);
        self::assertSame(300, $metadata['width']);
        self::assertSame(900, $metadata['height']);
    }

    public function testItSupportsZeroOverlap(): void
    {
        $source = $this->createSourceImage(512, 256);
        $destination = $this->temporaryDirectory . '/zero-overlap';

        (new HDImage(
            $source,
            ['width' => 256, 'height' => 256],
            ['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0],
        ))->saveAs($destination);

        self::assertSame([256, 256], $this->readImageDimensions($destination . '/9/0_0.jpg'));
        self::assertSame([256, 256], $this->readImageDimensions($destination . '/9/0_1.jpg'));
        self::assertSame([0, 0, 0, 0], array_values($this->readMetadata($destination)['overlap']));
    }

    public function testItRejectsInvalidTileWidth(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HDImage('/unused', ['width' => 0, 'height' => 512]);
    }

    public function testItRejectsInvalidTileHeight(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HDImage('/unused', ['width' => 512, 'height' => -1]);
    }

    public function testItRejectsNegativeOverlap(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HDImage('/unused', overlap: ['left' => -1]);
    }

    public function testItRejectsQualityOutsideTheJpegRange(): void
    {
        $source = $this->createSourceImage(32, 32);

        $this->expectException(InvalidArgumentException::class);

        (new HDImage($source))->saveAs($this->temporaryDirectory . '/invalid-quality', 101);
    }

    public function testItRejectsMissingSourceFiles(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new HDImage($this->temporaryDirectory . '/missing.png'))
            ->saveAs($this->temporaryDirectory . '/missing-source');
    }

    public function testItCanWriteIntoAnExistingDestinationDirectory(): void
    {
        $source = $this->createSourceImage(64, 48);
        $destination = $this->temporaryDirectory . '/existing';
        mkdir($destination);
        file_put_contents($destination . '/keep.txt', 'keep');

        (new HDImage($source))->saveAs($destination);

        self::assertFileExists($destination . '/keep.txt');
        self::assertFileExists($destination . '/data.json');
        self::assertFileExists($destination . '/6/0_0.jpg');
    }

    /**
     * @return array<string, mixed>
     */
    private function readMetadata(string $directory): array
    {
        return json_decode(
            (string) file_get_contents($directory . '/data.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function readImageDimensions(string $path): array
    {
        $image = new Imagick($path);

        try {
            return [$image->getImageWidth(), $image->getImageHeight()];
        } finally {
            $image->destroy();
        }
    }

    private function readImageFormat(string $path): string
    {
        $image = new Imagick($path);

        try {
            return $image->getImageFormat();
        } finally {
            $image->destroy();
        }
    }

    private function createSourceImage(int $width, int $height): string
    {
        $path = $this->temporaryDirectory . '/source-' . $width . 'x' . $height . '.png';
        $image = new Imagick();
        $image->newImage($width, $height, 'white');
        $image->setImageFormat('png');
        $image->writeImage($path);
        $image->destroy();

        return $path;
    }
}
