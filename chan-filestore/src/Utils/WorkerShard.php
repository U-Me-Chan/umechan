<?php

namespace IH\Utils;

/**
 * Распределение списка файлов между параллельными воркерами консольных обходов
 * (files:backfill-meta, files:rebuild-thumbnails).
 *
 * Имена распределяются по воркерам по порядку: имя с индексом i обрабатывает
 * воркер с номером i % workers. Набор воркеров 0..workers-1 покрывает список
 * целиком, пересечений нет; порядок детерминирован — повторный запуск с теми же
 * параметрами обрабатывает те же файлы.
 */
final class WorkerShard
{
    /**
     * Доля имён для одного воркера.
     *
     * @param string[] $names отсортированный список имён файлов
     * @param int $worker номер воркера, от нуля
     * @param int $workers общее число воркеров; меньше одного — считается равным одному
     * @return string[] имена этого воркера, в исходном порядке
     */
    public static function slice(array $names, int $worker, int $workers): array
    {
        $workers = max(1, $workers);

        return array_values(array_filter(
            $names,
            static fn (string $_name, int $index): bool => $index % $workers === $worker,
            ARRAY_FILTER_USE_BOTH
        ));
    }
}
