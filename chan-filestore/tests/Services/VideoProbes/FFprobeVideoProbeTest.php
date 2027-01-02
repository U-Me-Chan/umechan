<?php

use PHPUnit\Framework\TestCase;
use IH\Services\VideoProbes\FFprobeVideoProbe;

/**
 * Интеграционный тест: проба — обёртка над ffprobe, мокать здесь нечего.
 * Видео для проверки генерируется ffmpeg; если инструментов в окружении
 * нет — тест пропускается (в образе контейнера они есть: images/chan-filestore/Dockerfile).
 */
class FFprobeVideoProbeTest extends TestCase
{
    private FFprobeVideoProbe $probe;

    public function setUp(): void
    {
        $this->probe = new FFprobeVideoProbe();
    }

    public function testProbeReturnsVideoDimensions(): void
    {
        if (!exec('command -v ffmpeg 2>/dev/null') || !exec('command -v ffprobe 2>/dev/null')) {
            self::markTestSkipped('ffmpeg/ffprobe недоступны в этом окружении');
        }

        $path = '/tmp/' . uniqid() . '-probe.mp4';

        // Небольшое горизонтальное видео: 64x32
        exec('ffmpeg -v error -f lavfi -i testsrc=size=64x32 -frames:v 1 -c:v libx264 -pix_fmt yuv420p -y ' . escapeshellarg($path) . ' 2>/dev/null');

        try {
            if (!is_file($path) || filesize($path) === 0) {
                self::markTestSkipped('Не удалось сгенерировать тестовое видео через ffmpeg');
            }

            $this->assertSame([64, 32], $this->probe->probe($path));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testProbeOfNonVideoFileReturnsFalse(): void
    {
        // Файл есть, но видео-потока в нём нет
        $path = '/tmp/' . uniqid() . '-probe.webm';
        file_put_contents($path, 'not an image at all');

        try {
            $this->assertFalse($this->probe->probe($path));
        } finally {
            unlink($path);
        }
    }

    public function testProbeOfMissingFileReturnsFalse(): void
    {
        $this->assertFalse($this->probe->probe('/tmp/' . uniqid() . '-probe-missing.mp4'));
    }
}
