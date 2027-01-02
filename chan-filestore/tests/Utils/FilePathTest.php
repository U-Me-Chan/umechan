<?php

use IH\Utils\FilePath;
use PHPUnit\Framework\TestCase;

class FilePathTest extends TestCase
{
    public function testWithoutThumbnailPrefix(): void
    {
        // Миниатюра изображения и оригинал — одно имя
        $this->assertSame('1q2w.jpeg', FilePath::withoutThumbnailPrefix('thumb.1q2w.jpeg'));

        // Миниатюра видео хранится в jpeg — суффикс формата тоже снимается
        $this->assertSame('1q2w.webm', FilePath::withoutThumbnailPrefix('thumb.1q2w.webm.jpeg'));
        $this->assertSame('1q2w.gif', FilePath::withoutThumbnailPrefix('thumb.1q2w.gif.jpeg'));

        // Имя без префикса — как есть
        $this->assertSame('1q2w.jpeg', FilePath::withoutThumbnailPrefix('1q2w.jpeg'));

        // .jpeg без видео-расширения перед ним — не миниатюра видео
        $this->assertSame('1q2w.jpeg.jpeg', FilePath::withoutThumbnailPrefix('thumb.1q2w.jpeg.jpeg'));
    }

    public function testIsServiceFile(): void
    {
        $this->assertTrue(FilePath::isServiceFile('thumb.1q2w.jpeg'));
        $this->assertTrue(FilePath::isServiceFile('deleted.1q2w.jpeg'));
        $this->assertFalse(FilePath::isServiceFile('1q2w.jpeg'));
    }

    public function testThumbnailName(): void
    {
        // Изображение — просто с префиксом
        $this->assertSame('thumb.1q2w.jpeg', FilePath::thumbnailName('1q2w.jpeg'));

        // Видео — с суффиксом формата миниатюры
        $this->assertSame('thumb.1q2w.webm.jpeg', FilePath::thumbnailName('1q2w.webm'));
    }
}
