<?php

namespace IH\Services\Thumbnailers;

use IH\Enums\Filetype;
use IH\Services\Thumbnailer;
use IH\Utils\FilePath;

class ImageThumbnailer implements Thumbnailer
{
    // Порог размера изображения: файл больше порога по стороне роняет
    // воркер fpm при декодировании — Imagick выделяет нативную память вне
    // кучи PHP (memory_limit не спасает). ImageMagick сверяет порог с
    // заголовком (IHDR) до выделения буфера пикселей, поэтому бомба
    // отклоняется на стадии чтения, не доходя до декодирования.
    //
    // То же значение проверяется в Files::uploadFile до переноса файла
    // на диск — источник правды: этот класс
    public const MAX_SIDE = 8192;

    private \Imagick $image;

    public static function getType(): Filetype
    {
        return Filetype::image;
    }

    public function __construct(
        private string $upload_dir_path
    ) {
        $this->image = new \Imagick();

        // Жёсткий барьер до декодирования: ImageMagick отклоняет
        // изображение с стороной больше порога на стадии заголовка (IHDR)
        $this->image->setResourceLimit(\Imagick::RESOURCETYPE_WIDTH, self::MAX_SIDE);
        $this->image->setResourceLimit(\Imagick::RESOURCETYPE_HEIGHT, self::MAX_SIDE);
    }

    public function readFromFile(string $filename): void
    {
        $fh = fopen($this->upload_dir_path . $filename, 'r');

        $this->image->readImageFile($fh);

        fclose($fh);
    }

    public function create(int $width, int $height): void
    {
        $this->image->scaleImage($width, $height, true);
    }

    public function save(string $filename): string
    {
        $thumbname = FilePath::thumbnailName($filename);

        $this->image->writeImage($this->upload_dir_path . $thumbname);

        return $thumbname;
    }
}
