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
}
