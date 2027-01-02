<?php

use PHPUnit\Framework\TestCase;
use IH\Services\Thumbnailers\ImageThumbnailer;
use IH\Utils\FilePath;

class ImageThumbnailerTest extends TestCase
{
    public function testOversizedImageIsRejectedBeforeDecoding(): void
    {
        if (!extension_loaded('imagick')) {
            $this->markTestSkipped('Требует расширение imagick');
        }

        // Пиксельная бомба: 65535×65535 — десятки гигабайт при декодировании.
        // Пиксельные данные не нужны: ImageMagick сверяет порог с заголовком
        $filepath = '/tmp/oversized.png';
        file_put_contents($filepath, self::pngHeader(65535, 65535));

        try {
            $thumbnailer = new ImageThumbnailer('/tmp/');

            // Отклонение происходит на стадии чтения (заголовок IHDR),
            // до выделения буфера пикселей
            $this->expectException(ImagickException::class);

            $thumbnailer->readFromFile('oversized.png');
        } finally {
            unlink($filepath);
        }
    }

    public function testImageWithinLimitIsProcessed(): void
    {
        if (!extension_loaded('imagick')) {
            $this->markTestSkipped('Требует расширение imagick');
        }

        $filepath = '/tmp/within-limit.png';

        // Настоящий PNG с пиксельными данными: декодирование требует IDAT
        $source = new \Imagick();
        $source->newImage(100, 100, 'white');
        $source->writeImage($filepath);

        try {
            $thumbnailer = new ImageThumbnailer('/tmp/');

            $thumbnailer->readFromFile('within-limit.png');
            $thumbnailer->create(240, 320);

            $thumbname = $thumbnailer->save('within-limit.png');

            $this->assertSame(FilePath::thumbnailName('within-limit.png'), $thumbname);

            unlink('/tmp/' . $thumbname);
        } finally {
            if (is_file($filepath)) {
                unlink($filepath);
            }
        }
    }

    /**
     * PNG с заданными размерами в заголовке (IHDR) и без пиксельных данных:
     * заголовок читается без декодирования.
     */
    private static function pngHeader(int $width, int $height): string
    {
        $ihdr = pack('N', $width) . pack('N', $height) . chr(8) . chr(0) . chr(0) . chr(0) . chr(0);

        return "\x89PNG\r\n\x1a\n" . self::chunk('IHDR', $ihdr) . self::chunk('IEND', '');
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
