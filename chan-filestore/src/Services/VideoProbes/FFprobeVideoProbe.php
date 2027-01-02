<?php

namespace IH\Services\VideoProbes;

use IH\Services\VideoProbe;

class FFprobeVideoProbe implements VideoProbe
{
    /**
     * Первый видеопоток — тот же, который ffmpegthumbnailer берёт для
     * миниатюры; -v error — информационный вывод не шумит, csv=p=0 —
     * размеры через запятую, без заголовков.
     *
     * @return array{0: int, 1: int}|false
     */
    public function probe(string $path_to_file): array|false
    {
        $shell = 'ffprobe -v error -select_streams v:0 -show_entries stream=width,height -of csv=p=0 ' . escapeshellarg($path_to_file) . ' 2>/dev/null';

        $output = exec($shell);

        if (!is_string($output) || $output === '') {
            return false;
        }

        $parts = explode(',', $output);

        if (count($parts) < 2) {
            return false;
        }

        return [(int) $parts[0], (int) $parts[1]];
    }
}
