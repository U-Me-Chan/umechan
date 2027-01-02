<?php

use IH\Enums\Filetype;
use IH\Exceptions\FileUnsupportedMimetype;
use IH\Services\MimetypeExtractors\FinfoMimetypeExtractor;

class FinfoMimetypeExtractorTest extends PHPUnit\Framework\TestCase
{
    private FinfoMimetypeExtractor $extractor;

    public function setUp(): void
    {
        $this->extractor = new FinfoMimetypeExtractor();
    }

    public function testExtractAndExtensionOfImage(): void
    {
        $filepath = tempnam(sys_get_temp_dir(), 'mime');

        try {
            // Пиксельный PNG
            file_put_contents($filepath, $this->png(1, 1));

            $this->assertSame(Filetype::image, $this->extractor->extract($filepath));
            $this->assertSame('png', $this->extractor->extension($filepath));
        } finally {
            unlink($filepath);
        }
    }

    public function testExtractOfVideo(): void
    {
        $filepath = tempnam(sys_get_temp_dir(), 'mime');

        try {
            // GIF: finfo надёжно определяет по сигнатуре; в our схеме
            // gif обрабатывается как видео (thumbnail-артефакты)
            file_put_contents($filepath, "GIF89a" . str_repeat('\0', 64));

            $this->assertSame(Filetype::video, $this->extractor->extract($filepath));
            $this->assertSame('gif', $this->extractor->extension($filepath));
        } finally {
            unlink($filepath);
        }
    }

    public function testUnsupportedFileThrows(): void
    {
        $filepath = tempnam(sys_get_temp_dir(), 'mime');

        try {
            file_put_contents($filepath, 'просто текст, не файл');

            $this->assertSame(Filetype::unsupported, $this->extractor->extract($filepath));

            $this->expectException(FileUnsupportedMimetype::class);
            $this->extractor->extension($filepath);
        } finally {
            unlink($filepath);
        }
    }

    private function png(int $width, int $height): string
    {
        // Минимальный валидный PNG (1×1, чёрный пиксель)
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk' .
            '+M9DTxDq/oG3AEWb/wCAAACe0JEXlGgoAAABVJRU5ErkJggg=='
        );
    }
}
