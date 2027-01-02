<?php

use IH\Utils\WorkerShard;
use PHPUnit\Framework\TestCase;

class WorkerShardTest extends TestCase
{
    public function testSliceCoversAllNamesWithoutOverlap(): void
    {
        $names = ['a.jpeg', 'b.jpeg', 'c.webm', 'd.jpeg', 'e.mp4'];

        $shard0 = WorkerShard::slice($names, 0, 2);
        $shard1 = WorkerShard::slice($names, 1, 2);

        // Доли не пересекаются и в сумме покрывают список
        $this->assertSame([], array_intersect($shard0, $shard1));
        $this->assertSame([], array_diff($names, array_merge($shard0, $shard1)));

        // Порядок внутри доли сохранён
        $this->assertSame(['a.jpeg', 'c.webm', 'e.mp4'], $shard0);
        $this->assertSame(['b.jpeg', 'd.jpeg'], $shard1);
    }

    public function testSingleWorkerGetsEverything(): void
    {
        $names = ['a.jpeg', 'b.jpeg'];

        $this->assertSame($names, WorkerShard::slice($names, 0, 1));
    }

    public function testMoreWorkersThanNames(): void
    {
        // Воркеры без файлов получают пустую долю — обход завершается без работы
        $this->assertSame(['b.jpeg'], WorkerShard::slice(['a.jpeg', 'b.jpeg'], 1, 5));
        $this->assertSame([], WorkerShard::slice(['a.jpeg', 'b.jpeg'], 3, 5));
    }

    public function testSliceIsDeterministic(): void
    {
        // Повторный запуск с теми же параметрами обрабатывает те же файлы
        $names = ['a.jpeg', 'b.jpeg', 'c.jpeg'];

        $this->assertSame(
            WorkerShard::slice($names, 1, 3),
            WorkerShard::slice($names, 1, 3)
        );
    }
}
