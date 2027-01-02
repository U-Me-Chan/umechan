<?php

use IH\File;
use IH\FileCollection;
use IH\FileMetaRepository;
use IH\FileRepository;
use Medoo\Medoo;
use Medoo\Raw;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FileRepositoryTest extends TestCase
{
    private const STATIC_URL = 'https://domain.tld/files';

    private MockObject|Medoo $db;
    private MockObject|FileMetaRepository $file_meta_repository;
    private FileRepository $file_repository;

    public function setUp(): void
    {
        /** @var MockObject|Medoo */
        $this->db = $this->createMock(Medoo::class);

        /** @var MockObject|FileMetaRepository */
        $this->file_meta_repository = $this->createMock(FileMetaRepository::class);

        $this->file_repository = new FileRepository(
            $this->db,
            self::STATIC_URL,
            $this->file_meta_repository
        );
    }

    public function testFindMany(): void
    {
        $this->db->method('count')->willReturn(3);

        /** @var list<array{table: string, columns: string, options: array<string, mixed>}> $selects */
        $selects = [];

        $this->db->method('select')->willReturnCallback(
            function (string $table, string $columns, array $options = []) use (&$selects) {
                $selects[] = ['table' => $table, 'columns' => $columns, 'options' => $options];

                // Medoo при запросе одной колонки возвращает плоский массив значений
                return [
                    '1q2w3e4r.jpeg',
                    '1q2w3e4r.webm',
                    '1q2w3e4r.mp4',
                ];
            }
        );

        // post_ids берутся из тегов post:<id> — поиск постов по БД здесь не нужен
        $this->db->expects($this->exactly(0))->method('quote');

        $this->file_meta_repository->method('findMetaForNames')
            ->with(['1q2w3e4r.jpeg', '1q2w3e4r.webm', '1q2w3e4r.mp4'])
            ->willReturn([
                '1q2w3e4r.jpeg' => [
                    'size' => 1024,
                    'hash' => str_repeat('a', 64),
                    'tags' => ['type:image', 'post:1']
                ],
                '1q2w3e4r.webm' => [
                    'size' => 2048,
                    'hash' => str_repeat('b', 64),
                    'tags' => ['type:video', 'user:катя', 'post:2']
                ],
                // Для 1q2w3e4r.mp4 тега post: нет — post_ids пуст
            ]);

        $collection = $this->file_repository->findMany(['limit' => 20, 'offset' => 0]);

        $this->assertInstanceOf(FileCollection::class, $collection);
        $this->assertEquals(3, $collection->count);
        $this->assertCount(3, $collection->files);

        /** @var File $file */
        foreach ($collection->files as $k => $file) {
            if ($k == 0) {
                $this->assertInstanceOf(File::class, $file);
                $this->assertEquals('1q2w3e4r.jpeg', $file->name);
                $this->assertEquals(self::STATIC_URL . '/' . $file->name, $file->original);
                $this->assertEquals(self::STATIC_URL . '/' . 'thumb.' . $file->name, $file->thumbnail);
                $this->assertEquals([1], $file->post_ids);
                $this->assertEquals(1024, $file->size);
                $this->assertEquals(str_repeat('a', 64), $file->hash);
                $this->assertEquals(['type:image', 'post:1'], $file->tags);
            } else if ($k == 1) {
                $this->assertInstanceOf(File::class, $file);
                $this->assertEquals('1q2w3e4r.webm', $file->name);
                $this->assertEquals(self::STATIC_URL . '/' . $file->name, $file->original);
                $this->assertEquals(self::STATIC_URL . '/' . 'thumb.' . $file->name . '.jpeg', $file->thumbnail);
                $this->assertEquals([2], $file->post_ids);
                $this->assertEquals(2048, $file->size);
                $this->assertEquals(str_repeat('b', 64), $file->hash);
                $this->assertEquals(['type:video', 'user:катя', 'post:2'], $file->tags);
            } else if ($k == 2) {
                $this->assertInstanceOf(File::class, $file);
                $this->assertEquals('1q2w3e4r.mp4', $file->name);
                $this->assertEquals(self::STATIC_URL . '/' . $file->name, $file->original);
                $this->assertEquals(self::STATIC_URL . '/' . 'thumb.' . $file->name . '.jpeg', $file->thumbnail);
                $this->assertEquals([], $file->post_ids);
                $this->assertNull($file->size);
                $this->assertNull($file->hash);
                $this->assertEquals([], $file->tags);
            }
        }

        // Список берётся из таблицы files базы, а не обходом директории:
        // счётчик — Medoo::count, пагинация — select с ORDER/LIMIT
        $this->assertSame('files', $selects[0]['table']);
        $this->assertSame('name', $selects[0]['columns']);
        $this->assertSame(['name' => 'ASC'], $selects[0]['options']['ORDER']);
        $this->assertSame([0, 20], $selects[0]['options']['LIMIT']);
    }

    public function testFindManyWithoutFiles(): void
    {
        $this->db->method('count')->willReturn(0);

        $this->db->expects($this->exactly(0))->method('select');
        $this->db->expects($this->exactly(0))->method('query');

        $this->file_meta_repository->expects($this->exactly(0))->method('findMetaForNames');

        $collection = $this->file_repository->findMany(['limit' => 20, 'offset' => 0]);

        $this->assertEquals(0, $collection->count);
        $this->assertEquals([], $collection->files);
    }

    public function testFindManyWithLimitExceeding(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->file_repository->findMany(['limit' => 21]);
    }

    public function testFindPostsForFiles(): void
    {
        /** @var list<array{table: string, join: array<string, mixed>, columns: list<string>, where: array<string, mixed>}> $selects */
        $selects = [];

        $this->db->method('select')->willReturnCallback(
            function (string $table, $join, $columns = null, $where = null) use (&$selects) {
                $selects[] = ['table' => $table, 'join' => $join, 'columns' => $columns, 'where' => $where];

                // Посты обходятся пачками по возрастанию id: пачка меньше
                // POSTS_SCAN_CHUNK — обход завершается после первой пачки
                return [
                    [
                        'id' => 1234567890123456,
                        'message' => 'текст [![thumb](https://domain.tld/files/thumb.1q2w.jpeg)](https://domain.tld/files/1q2w.jpeg) и [ссылка](https://domain.tld/files/3e4r.webm)',
                        'tag' => 'gdn',
                        'is_public' => 'yes',
                    ],
                    [
                        // Один файл упомянут дважды и как миниатюра — дедупликация;
                        // миниатюра видео thumb.<имя>.jpeg — то же имя оригинала
                        'id' => 9876543210987654,
                        'message' => 'https://domain.tld/files/1q2w.jpeg https://domain.tld/files/thumb.1q2w.jpeg https://domain.tld/files/thumb.5t6y.webm.jpeg https://domain.tld/files/unknown.png',
                        'tag' => 'te',
                        'is_public' => 'no',
                    ],
                ];
            }
        );

        // Поиск связи файл-пост по базе — через обёртки Medoo, без сырого SQL
        $this->db->expects($this->exactly(0))->method('query');
        $this->db->expects($this->exactly(0))->method('quote');

        $map = $this->file_repository->findPostsForFiles(['1q2w.jpeg', '3e4r.webm', '5t6y.webm']);

        // Ссылки на миниатюры (thumb.<имя>, thumb.<имя>.jpeg) дают те же имена
        // оригиналов; файл не из списка обхода (unknown.png) отброшен;
        // повторные ссылки того же поста схлопнуты
        $this->assertSame(
            [
                '1q2w.jpeg' => [
                    ['id' => 1234567890123456, 'tag' => 'gdn', 'is_public' => 'yes'],
                    ['id' => 9876543210987654, 'tag' => 'te', 'is_public' => 'no'],
                ],
                '3e4r.webm' => [
                    ['id' => 1234567890123456, 'tag' => 'gdn', 'is_public' => 'yes'],
                ],
                '5t6y.webm' => [
                    ['id' => 9876543210987654, 'tag' => 'te', 'is_public' => 'no'],
                ],
            ],
            $map
        );

        // Один проход по posts: keyset-пагинация по id, пачка — LIMIT
        $this->assertSame('posts', $selects[0]['table']);
        $this->assertSame(['[><]boards' => ['posts.board_id' => 'id']], $selects[0]['join']);
        $this->assertSame(['posts.id', 'posts.message', 'boards.tag', 'boards.is_public'], $selects[0]['columns']);
        $this->assertSame(0, $selects[0]['where']['posts.id[>]']);
        $this->assertSame(['posts.id' => 'ASC'], $selects[0]['where']['ORDER']);
        $this->assertSame(500, $selects[0]['where']['LIMIT']);
    }

    public function testFindPostsForFilesWithEmptyNames(): void
    {
        // Пустой список — ни одного запроса к posts
        $this->db->expects($this->exactly(0))->method('select');

        $this->assertSame([], $this->file_repository->findPostsForFiles([]));
    }

    public function testSearchByTags(): void
    {
        /** @var list<array{table: string, where: array<string, mixed>}> $counts */
        $counts = [];

        $this->db->method('count')->willReturnCallback(
            function (string $table, $join = null) use (&$counts) {
                $counts[] = ['table' => $table, 'where' => $join];

                return 2;
            }
        );

        /** @var list<array{table: string, columns: string, options: array<string, mixed>}> $selects */
        $selects = [];

        $this->db->method('select')->willReturnCallback(
            function (string $table, string $columns, array $options = []) use (&$selects) {
                $selects[] = ['table' => $table, 'columns' => $columns, 'options' => $options];

                // Medoo при запросе одной колонки возвращает плоский массив значений
                return ['1q2w3e4r.jpeg', '1q2w3e4r.webm'];
            }
        );

        $this->file_meta_repository->method('findMetaForNames')->willReturn([
            '1q2w3e4r.jpeg' => [
                'size' => 1024,
                'hash' => str_repeat('a', 64),
                'tags' => ['type:image', 'user:катя', 'post:1']
            ],
            '1q2w3e4r.webm' => [
                'size' => 2048,
                'hash' => str_repeat('b', 64),
                'tags' => ['type:video']
            ],
        ]);

        $collection = $this->file_repository->searchByTags(['user:катя', 'type:image'], ['rating:nsfw'], 0, 2);

        $this->assertEquals(2, $collection->count);
        $this->assertCount(2, $collection->files);

        /** @var File $file */
        foreach ($collection->files as $k => $file) {
            if ($k == 0) {
                $this->assertEquals('1q2w3e4r.jpeg', $file->name);
                // post_ids — из тега post:1
                $this->assertEquals([1], $file->post_ids);
                $this->assertEquals(['type:image', 'user:катя', 'post:1'], $file->tags);
            } else if ($k == 1) {
                $this->assertEquals('1q2w3e4r.webm', $file->name);
                $this->assertEquals([], $file->post_ids);
                $this->assertEquals(['type:video'], $file->tags);
            }
        }

        // Условие include: файл имеет все теги из списка — тело подзапроса
        // с HAVING COUNT(DISTINCT ...); обёртку IN (files.id) добавляет Medoo
        /** @var Raw $include_raw */
        $include_raw = $counts[0]['where']['files.id'][0];
        $this->assertStringContainsString('files_tags', $include_raw->value);
        $this->assertStringContainsString('HAVING COUNT(DISTINCT tags.name) = :include_count', $include_raw->value);

        // Теги и счётчик include-пересечения уходят bind-параметрами Raw,
        // а не интерполяцией в SQL
        $this->assertSame('user:катя', $include_raw->map[':include_0']);
        $this->assertSame('type:image', $include_raw->map[':include_1']);
        $this->assertSame(2, $include_raw->map[':include_count']);

        // Условие exclude: [!] — файл не имеет ни одного тега из списка
        /** @var Raw $exclude_raw */
        $exclude_raw = $counts[0]['where']['files.id[!]'][0];
        $this->assertStringContainsString('files_tags', $exclude_raw->value);
        $this->assertSame('rating:nsfw', $exclude_raw->map[':exclude_0']);

        // Тот же where, что у count, плюс пагинация — в выборке имён
        $this->assertSame($counts[0]['where'] + ['ORDER' => ['name' => 'ASC'], 'LIMIT' => [0, 2]], $selects[0]['options']);
    }

    public function testSearchByTagsWithoutMatches(): void
    {
        $this->db->method('count')->willReturn(0);

        $this->db->expects($this->exactly(0))->method('select');

        $this->file_meta_repository->expects($this->exactly(0))->method('findMetaForNames');

        $collection = $this->file_repository->searchByTags(['user:катя'], [], 0, 20);

        $this->assertEquals(0, $collection->count);
        $this->assertEquals([], $collection->files);
    }

    public function testSearchByTagsWithLimitExceeding(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->file_repository->searchByTags(['user:катя'], [], 0, 21);
    }

    public function testSearchByTagsWithoutTags(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->file_repository->searchByTags([], [], 0, 20);
    }
}
