<?php

namespace IH\Services;

use IH\Enums\Filetype;

interface MimetypeExtractor
{
    public function extract(string $path_to_file): Filetype;

    /**
     * Каноничное расширение файла по его фактическому типу (MIME).
     *
     * Расширение выводится из содержимого файла, а не из имени,
     * присланного клиентом, — так отбиваются метасимволы, длинные
     * расширения и любые форматы вне whitelist.
     *
     * @throws \IH\Exceptions\FileUnsupportedMimetype если формат не поддерживается
     */
    public function extension(string $path_to_file): string;
}
