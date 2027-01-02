<?php

namespace IH\Services;

/**
 * Чтение размеров видеофайлов для тега ориентации.
 *
 * Отдельно от MimetypeExtractor: MIME определяется finfo, а размеры видео —
 * внешним инструментом (ffprobe), которого в образе контейнера по умолчанию
 * нет. Для юнит-тестов читатель внедряется и мокается — по образцу
 * MimetypeExtractor.
 */
interface VideoProbe
{
    /**
     * Размеры [ширина, высота] первого видеопотока; false — у файла нет
     * видеопотока или его нельзя прочитать.
     *
     * @param string $path_to_file путь к файлу
     *
     * @return array{0: int, 1: int}|false
     */
    public function probe(string $path_to_file): array|false;
}
