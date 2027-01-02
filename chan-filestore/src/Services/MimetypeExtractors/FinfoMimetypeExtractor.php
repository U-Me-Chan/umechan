<?php

namespace IH\Services\MimetypeExtractors;

use finfo;
use IH\Enums\Filetype;
use IH\Enums\Mimetype;
use IH\Exceptions\FileUnsupportedMimetype;
use IH\Services\MimetypeExtractor;

class FinfoMimetypeExtractor implements MimetypeExtractor
{
    private finfo $finfo;

    // Кэш MIME по пути: uploadFile() дважды спрашивает тип одного и того же
    // файла (Filetype для бизнес-логики, extension для имени на диске),
    // а finfo каждый раз читает заголовок файла с диска
    private array $mimetypes = [];

    public function __construct()
    {
        $this->finfo = new finfo(FILEINFO_MIME);
    }

    public function extract(string $path_to_file): Filetype
    {
        return match ($this->detect($path_to_file)) {
            Mimetype::image_bmp->value   => Filetype::image,
            Mimetype::image_jpeg->value  => Filetype::image,
            Mimetype::image_pjpeg->value => Filetype::image,
            Mimetype::image_tiff->value  => Filetype::image,
            Mimetype::image_png->value   => Filetype::image,
            Mimetype::image_webp->value  => Filetype::image,
            Mimetype::image_gif->value   => Filetype::video, // некоторые тамбнейлы с артефактами, если обрабатывать как изображение
            Mimetype::video_webm->value  => Filetype::video,
            Mimetype::video_mp4->value   => Filetype::video,
            Mimetype::video_mov->value   => Filetype::video,
            default               => Filetype::unsupported
        };
    }

    public function extension(string $path_to_file): string
    {
        $extension = match ($this->detect($path_to_file)) {
            Mimetype::image_bmp->value   => 'bmp',
            Mimetype::image_jpeg->value  => 'jpeg',
            Mimetype::image_pjpeg->value => 'jpeg',
            Mimetype::image_tiff->value  => 'tiff',
            Mimetype::image_png->value   => 'png',
            Mimetype::image_webp->value  => 'webp',
            Mimetype::image_gif->value   => 'gif',
            Mimetype::video_webm->value  => 'webm',
            Mimetype::video_mp4->value   => 'mp4',
            Mimetype::video_mov->value   => 'mov',
            default               => throw new FileUnsupportedMimetype()
        };

        return $extension;
    }

    /**
     * MIME файла по сигнатуре заголовка (без charset-хвоста).
     */
    private function detect(string $path_to_file): string
    {
        if (!isset($this->mimetypes[$path_to_file])) {
            $mimetype = $this->finfo->file($path_to_file);
            $this->mimetypes[$path_to_file] = explode(';', $mimetype)[0];
        }

        return $this->mimetypes[$path_to_file];
    }
}
