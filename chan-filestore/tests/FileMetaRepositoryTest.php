<?php

use IH\Exceptions\FileMetaNotFound;
use IH\FileMetaRepository;
use Medoo\Medoo;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FileMetaRepositoryTest extends TestCase
{
    private MockObject|Medoo $db;
    private FileMetaRepository $repository;

    /** @var list<array{table: string, data: array<string, mixed>}> */
    private array $inserts = [];

    /** @var list<array{table: string, data: array<string, mixed>, where: mixed}> */
    private array $updates = [];

    /** @var list<array{table: string, where: mixed}> */
    private array $deletes = [];

    public function setUp(): void
    {
        /** @var MockObject|Medoo */
        $this->db = $this->createMock(Medoo::class);

        $this->db->method('insert')->willReturnCallback(
            function (string $table, array $values): void {
                $this->inserts[] = ['table' => $table, 'data' => $values];
            }
        );

        $this->db->method('update')->willReturnCallback(
            function (string $table, array $values, $where): void {
                $this->updates[] = ['table' => $table, 'data' => $values, 'where' => $where];
            }
        );

        $this->db->method('delete')->willReturnCallback(
            function (string $table, $where): void {
                $this->deletes[] = ['table' => $table, 'where' => $where];
            }
        );

        $this->repository = new FileMetaRepository($this->db);
    }

    public function testHasHash(): void
    {
        $this->mockSelect([42]);

        $this->assertTrue($this->repository->hasHash(str_repeat('a', 64)));
    }

    public function testHasHashReturnsFalseForUnknownHash(): void
    {
        $this->mockSelect([]);

        $this->assertFalse($this->repository->hasHash(str_repeat('b', 64)));
    }

    /**
     * @param mixed ...$results По одному результату на каждый вызов select
     */
    private function mockSelect(mixed ...$results): void
    {
        $this->db->method('select')->willReturn(...$results);
    }

    public function testHasMeta(): void
    {
        $this->mockSelect([5]);

        $this->assertTrue($this->repository->hasMeta('1q2w.jpeg'));
    }

    public function testHasMetaReturnsFalseForUnknownFile(): void
    {
        $this->mockSelect([]);

        $this->assertFalse($this->repository->hasMeta('1q2w.jpeg'));
    }

    public function testSaveMetaCreatesFileAndTag(): void
    {
        // файлы, теги, связи — всё ещё пусто
        $this->mockSelect([], [], []);
        $this->db->method('id')->willReturn('1', '2');

        $this->repository->saveMeta('1q2w.jpeg', 1024, str_repeat('a', 64), ['image']);

        $this->assertEquals(
            ['table' => 'files', 'data' => ['name' => '1q2w.jpeg', 'size' => 1024, 'hash' => str_repeat('a', 64)]],
            $this->inserts[0]
        );

        $this->assertEquals(
            ['table' => 'tags', 'data' => ['name' => 'image', 'file_count' => 0]],
            $this->inserts[1]
        );

        $this->assertEquals(
            ['table' => 'files_tags', 'data' => ['file_id' => 1, 'tag_id' => 2]],
            $this->inserts[2]
        );

        $this->assertEquals(
            ['table' => 'tags', 'data' => ['file_count[+]' => 1], 'where' => ['id' => 2]],
            $this->updates[0]
        );

        $this->assertEquals([], $this->deletes);
    }

    public function testSaveMetaUpdatesExistingFile(): void
    {
        // файл есть, тега нет, связи нет
        $this->mockSelect([5], [], []);
        $this->db->method('id')->willReturn('9');

        $this->repository->saveMeta('1q2w.jpeg', 2048, str_repeat('b', 64), ['video']);

        $this->assertEquals(
            ['table' => 'files', 'data' => ['size' => 2048, 'hash' => str_repeat('b', 64)], 'where' => ['id' => 5]],
            $this->updates[0]
        );

        $this->assertEquals(
            ['table' => 'tags', 'data' => ['name' => 'video', 'file_count' => 0]],
            $this->inserts[0]
        );

        $this->assertEquals(
            ['table' => 'files_tags', 'data' => ['file_id' => 5, 'tag_id' => 9]],
            $this->inserts[1]
        );

        $this->assertEquals(
            ['table' => 'tags', 'data' => ['file_count[+]' => 1], 'where' => ['id' => 9]],
            $this->updates[1]
        );
    }

    public function testSaveMetaDoesNotCountExistingLinkTwice(): void
    {
        // файл и тег есть, связь уже существует
        $this->mockSelect([5], [9], [9]);

        $this->repository->saveMeta('1q2w.jpeg', 1024, str_repeat('a', 64), ['image']);

        $this->assertEquals([], $this->inserts);

        // только обновление размера/хеша файла, инкремент счётчика — нет
        $this->assertEquals(
            ['table' => 'files', 'data' => ['size' => 1024, 'hash' => str_repeat('a', 64)], 'where' => ['id' => 5]],
            $this->updates[0]
        );

        $this->assertEquals(1, count($this->updates));
    }

    public function testAddTagLinkCreatesMissingTag(): void
    {
        $this->mockSelect([5], [], []);
        $this->db->method('id')->willReturn('9');

        $this->repository->addTagLink('1q2w.jpeg', 'user:катя');

        $this->assertEquals(
            ['table' => 'tags', 'data' => ['name' => 'user:катя', 'file_count' => 0]],
            $this->inserts[0]
        );

        $this->assertEquals(
            ['table' => 'files_tags', 'data' => ['file_id' => 5, 'tag_id' => 9]],
            $this->inserts[1]
        );

        $this->assertEquals(
            ['table' => 'tags', 'data' => ['file_count[+]' => 1], 'where' => ['id' => 9]],
            $this->updates[0]
        );
    }

    public function testAddTagLinkIsIdempotent(): void
    {
        $this->mockSelect([5], [9], [9]);

        $this->repository->addTagLink('1q2w.jpeg', 'user:катя');

        $this->assertEquals([], $this->inserts);
        $this->assertEquals([], $this->updates);
    }

    public function testAddTagLinkOnFileWithoutMeta(): void
    {
        $this->mockSelect([]);

        $this->expectException(FileMetaNotFound::class);

        $this->repository->addTagLink('1q2w.jpeg', 'user:катя');
    }

    public function testRemoveTagLinkDeletesTagWhenLastFile(): void
    {
        // файл, тег и связь существуют; по тегу последний файл
        $this->mockSelect([5], [9], [9], [1]);

        $this->repository->removeTagLink('1q2w.jpeg', 'user:катя');

        $this->assertEquals(
            ['table' => 'files_tags', 'where' => ['file_id' => 5, 'tag_id' => 9]],
            $this->deletes[0]
        );

        $this->assertEquals(
            ['table' => 'tags', 'where' => ['id' => 9]],
            $this->deletes[1]
        );

        $this->assertEquals([], $this->updates);
    }

    public function testRemoveTagLinkDecrementsCounter(): void
    {
        // по тегу ещё три файла
        $this->mockSelect([5], [9], [9], [3]);

        $this->repository->removeTagLink('1q2w.jpeg', 'user:катя');

        $this->assertEquals(
            ['table' => 'files_tags', 'where' => ['file_id' => 5, 'tag_id' => 9]],
            $this->deletes[0]
        );

        $this->assertEquals(
            ['table' => 'tags', 'data' => ['file_count[-]' => 1], 'where' => ['id' => 9]],
            $this->updates[0]
        );

        $this->assertEquals(1, count($this->deletes));
    }

    public function testRemoveTagLinkOnFileWithoutMeta(): void
    {
        $this->mockSelect([]);

        $this->expectException(FileMetaNotFound::class);

        $this->repository->removeTagLink('1q2w.jpeg', 'user:катя');
    }

    public function testDeleteMetaDecrementsTagsAndRemovesLast(): void
    {
        // у файла два тега: по одному остаётся этот файл, у второго — ещё один
        $this->mockSelect([5], [['tag_id' => 9], ['tag_id' => 10]], [1], [2]);

        $this->repository->deleteMeta('1q2w.jpeg');

        $this->assertEquals(
            ['table' => 'files', 'where' => ['id' => 5]],
            $this->deletes[0]
        );

        $this->assertEquals(
            ['table' => 'tags', 'where' => ['id' => 9]],
            $this->deletes[1]
        );

        $this->assertEquals(
            ['table' => 'tags', 'data' => ['file_count[-]' => 1], 'where' => ['id' => 10]],
            $this->updates[0]
        );
    }

    public function testGetTagsReturnsSortedList(): void
    {
        $this->mockSelect(
            [5],
            [['tag_id' => 9], ['tag_id' => 10]],
            [['name' => 'video'], ['name' => 'user:катя']]
        );

        $tags = $this->repository->getTags('1q2w.webm');

        $this->assertEquals(['user:катя', 'video'], $tags);
    }

    public function testGetTagsOnFileWithoutMeta(): void
    {
        $this->mockSelect([]);

        $this->assertEquals([], $this->repository->getTags('1q2w.jpeg'));
    }

    public function testGetTagsListCastsCountsAndRequestsOrderingAndLimit(): void
    {
        /** @var list<array{table: string, columns: mixed, where: mixed}> $select_calls */
        $select_calls = [];

        /** @var MockObject|Medoo */
        $db = $this->createMock(Medoo::class);

        $db->method('select')->willReturnCallback(
            function (string $table, $columns, $where = null) use (&$select_calls) {
                $select_calls[] = ['table' => $table, 'columns' => $columns, 'where' => $where];

                return [
                    ['name' => 'type:image', 'file_count' => 10],
                    ['name' => 'user:катя', 'file_count' => '3']
                ];
            }
        );

        $repository = new FileMetaRepository($db);

        $tags = $repository->getTagsList();

        // Счётчики приводятся к int, порядок и лимит задаются запросом, а не кодом
        $this->assertEquals(
            [
                ['name' => 'type:image', 'file_count' => 10],
                ['name' => 'user:катя', 'file_count' => 3]
            ],
            $tags
        );

        $this->assertSame('tags', $select_calls[0]['table']);
        $this->assertSame(['name', 'file_count'], $select_calls[0]['columns']);
        $this->assertSame(
            ['ORDER' => ['file_count' => 'DESC', 'name' => 'ASC'], 'LIMIT' => 25],
            $select_calls[0]['where']
        );
    }

    public function testGetTagsListSearchesBySubstring(): void
    {
        /** @var list<array{table: string, columns: mixed, where: mixed}> $select_calls */
        $select_calls = [];

        /** @var MockObject|Medoo */
        $db = $this->createMock(Medoo::class);

        $db->method('select')->willReturnCallback(
            function (string $table, $columns, $where = null) use (&$select_calls) {
                $select_calls[] = ['table' => $table, 'columns' => $columns, 'where' => $where];

                return [['name' => 'type:video', 'file_count' => '7']];
            }
        );

        $repository = new FileMetaRepository($db);

        $tags = $repository->getTagsList('видео');

        $this->assertSame([['name' => 'type:video', 'file_count' => 7]], $tags);

        // LIKE (оператор '~') по подстроке, сортировка и лимит — как у выдачи без фильтра
        $this->assertSame(
            [
                'ORDER'   => ['file_count' => 'DESC', 'name' => 'ASC'],
                'LIMIT'   => 25,
                'name[~]' => '%видео%'
            ],
            $select_calls[0]['where']
        );
    }

    public function testGetTagsListEscapesLikeWildcards(): void
    {
        /** @var list<array{table: string, columns: mixed, where: mixed}> $select_calls */
        $select_calls = [];

        /** @var MockObject|Medoo */
        $db = $this->createMock(Medoo::class);

        $db->method('select')->willReturnCallback(
            function (string $table, $columns, $where = null) use (&$select_calls) {
                $select_calls[] = ['table' => $table, 'columns' => $columns, 'where' => $where];

                return [];
            }
        );

        $repository = new FileMetaRepository($db);

        $this->assertEquals([], $repository->getTagsList('100%_\\'));

        // Wildcards экранированы бэкслешем — подстрока ищется буквально
        $this->assertSame(
            '%100\%\_\\\\%',
            $select_calls[0]['where']['name[~]']
        );
    }

    public function testGetTagsListOnEmptyTable(): void
    {
        $this->mockSelect([]);

        $this->assertEquals([], $this->repository->getTagsList());
    }

    public function testFindExistingNames(): void
    {
        // Medoo при запросе одной колонки возвращает плоский массив значений
        $this->mockSelect(['a.jpeg', 'b.jpeg']);

        $this->assertSame(
            ['a.jpeg', 'b.jpeg'],
            $this->repository->findExistingNames(['a.jpeg', 'b.jpeg', 'c.jpeg'])
        );
    }

    public function testSaveMetaBatchInsertsFilesAndTagsInBatches(): void
    {
        // Порядок выборок: id файлов до вставки (пусто) → id файлов после
        // вставки → id тегов (пусто) → id тегов после вставки → существующие связи
        $this->mockSelect(
            [],
            [['id' => 1, 'name' => 'a.jpeg'], ['id' => 2, 'name' => 'b.jpeg']],
            [],
            [['id' => 10, 'name' => 'type:video'], ['id' => 11, 'name' => 'type:image']],
            []
        );

        $this->repository->saveMetaBatch([
            'a.jpeg' => ['size' => 100, 'hash' => str_repeat('a', 64), 'tags' => ['type:video']],
            'b.jpeg' => ['size' => 200, 'hash' => str_repeat('b', 64), 'tags' => ['type:image']],
        ]);

        // Файлы вставлены одной мультистроковой пачкой, а не по запросу на файл
        $this->assertSame('files', $this->inserts[0]['table']);
        $this->assertSame([
            ['name' => 'a.jpeg', 'size' => 100, 'hash' => str_repeat('a', 64)],
            ['name' => 'b.jpeg', 'size' => 200, 'hash' => str_repeat('b', 64)],
        ], $this->inserts[0]['data']);

        // Недостающие теги созданы пачкой
        $this->assertSame('tags', $this->inserts[1]['table']);
        $this->assertSame([
            ['name' => 'type:video', 'file_count' => 0],
            ['name' => 'type:image', 'file_count' => 0],
        ], $this->inserts[1]['data']);

        // Связи файлов-тегов — одной мультистроковой пачкой
        $this->assertSame('files_tags', $this->inserts[2]['table']);
        $this->assertSame([
            ['file_id' => 1, 'tag_id' => 10],
            ['file_id' => 2, 'tag_id' => 11],
        ], $this->inserts[2]['data']);

        // Счётчики обновлены дельтой — по одному запросу на тег,
        // вместо инкремента на каждую связь
        $this->assertSame('tags', $this->updates[0]['table']);
        $this->assertSame(['file_count[+]' => 1], $this->updates[0]['data']);
        $this->assertSame(['id' => 10], $this->updates[0]['where']);
        $this->assertSame(['file_count[+]' => 1], $this->updates[1]['data']);
        $this->assertSame(['id' => 11], $this->updates[1]['where']);
    }

    public function testSaveMetaBatchUpdatesExistingFileAndSkipsExistingLink(): void
    {
        // Файл и тег уже есть, связь уже проставлена — ничего не создаётся
        $this->mockSelect(
            [['id' => 1, 'name' => 'a.jpeg']],
            [['id' => 10, 'name' => 'type:video']],
            [['file_id' => 1, 'tag_id' => 10]]
        );

        $this->repository->saveMetaBatch([
            'a.jpeg' => ['size' => 999, 'hash' => str_repeat('c', 64), 'tags' => ['type:video']],
        ]);

        // Существующий файл — обновлением size/hash, вставка не требуется
        $this->assertSame([], $this->inserts);

        $this->assertSame('files', $this->updates[0]['table']);
        $this->assertSame(['size' => 999, 'hash' => str_repeat('c', 64)], $this->updates[0]['data']);
        $this->assertSame(['id' => 1], $this->updates[0]['where']);
    }

    public function testSaveMetaBatchRecoversRowsRejectedByDuplicate(): void
    {
        // Мультистроковая вставка пачки отклонена целиком: параллельный воркер
        // вставил 'a.jpeg' между выбором и вставкой (уникальный индекс молча
        // отклоняет дубликат, PDO в режиме ERRMODE_SILENT). Пропавшая строка
        // добивается поштучно, её id берётся выбором.
        $this->mockSelect(
            [],
            [['id' => 2, 'name' => 'b.jpeg']],
            [['id' => 1, 'name' => 'a.jpeg']],
            [],
            [['id' => 10, 'name' => 'type:video']],
            []
        );

        $this->repository->saveMetaBatch([
            'a.jpeg' => ['size' => 100, 'hash' => str_repeat('a', 64), 'tags' => ['type:video']],
            'b.jpeg' => ['size' => 200, 'hash' => str_repeat('b', 64), 'tags' => ['type:video']],
        ]);

        // Пачка с обоими файлами…
        $this->assertSame('files', $this->inserts[0]['table']);
        $this->assertCount(2, $this->inserts[0]['data']);

        // …и поштучный добив пропавшей строки
        $this->assertSame('files', $this->inserts[1]['table']);
        $this->assertSame([['name' => 'a.jpeg', 'size' => 100, 'hash' => str_repeat('a', 64)]], $this->inserts[1]['data']);

        // Обе связи созданы, счётчик тега — дельтой 2 одним запросом
        $this->assertSame('files_tags', $this->inserts[3]['table']);
        $this->assertSame([
            ['file_id' => 1, 'tag_id' => 10],
            ['file_id' => 2, 'tag_id' => 10],
        ], $this->inserts[3]['data']);

        $this->assertSame(['file_count[+]' => 2], $this->updates[0]['data']);
        $this->assertSame(['id' => 10], $this->updates[0]['where']);
    }

    public function testAddTagLinksBatchSkipsFileWithoutMeta(): void
    {
        // 'b.jpeg' в базе нет (метаданные не записаны) — его теги пропускаются;
        // связь a ↔ post:1 уже существует
        $this->mockSelect(
            [['id' => 1, 'name' => 'a.jpeg']],
            [['id' => 10, 'name' => 'post:1'], ['id' => 11, 'name' => 'board:gdn']],
            [['file_id' => 1, 'tag_id' => 10]]
        );

        $this->repository->addTagLinksBatch([
            'a.jpeg' => ['post:1', 'board:gdn'],
            'b.jpeg' => ['post:1'],
        ]);

        // Новая связь одна: a ↔ board:gdn
        $this->assertSame('files_tags', $this->inserts[0]['table']);
        $this->assertSame([['file_id' => 1, 'tag_id' => 11]], $this->inserts[0]['data']);

        // Счётчик — дельтой, одним запросом на затронутый тег
        $this->assertSame(['file_count[+]' => 1], $this->updates[0]['data']);
        $this->assertSame(['id' => 11], $this->updates[0]['where']);
    }

    public function testAddTagLinksBatchOnEmptyInput(): void
    {
        $this->db->expects($this->exactly(0))->method('select');
        $this->db->expects($this->exactly(0))->method('insert');
        $this->db->expects($this->exactly(0))->method('update');

        $this->repository->addTagLinksBatch([]);
    }
}
