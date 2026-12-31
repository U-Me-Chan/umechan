<?php

use IH\File;
use IH\FileCollection;
use IH\FileMetaRepository;
use IH\FileRepository;
use IH\Utils\DirectoryIterator;
use Medoo\Medoo;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FileRepositoryTest extends TestCase
{
    private const STATIC_URL = 'https://domain.tld/files';

    private MockObject|Medoo $db;
    private MockObject|DirectoryIterator $directory_iterator;
    private MockObject|FileMetaRepository $file_meta_repository;
    private FileRepository $file_repository;

    public function setUp(): void
    {
        /** @var MockObject|Medoo */
        $this->db = $this->createMock(Medoo::class);

        // Medoo::query(...)->fetchAll($this->db->pdo::FETCH_ASSOC) — на моке $pdo пуст, задаём заглушку
        $this->db->pdo = $this->createMock(\PDO::class);

        /** @var MockObject|DirectoryIterator */
        $this->directory_iterator = $this->createMock(DirectoryIterator::class);

        /** @var MockObject|FileMetaRepository */
        $this->file_meta_repository = $this->createMock(FileMetaRepository::class);

        $this->file_repository = new FileRepository(
            $this->db,
            $this->directory_iterator,
            self::STATIC_URL,
            $this->file_meta_repository
        );
    }

    public function testFindMany(): void
    {
        $this->directory_iterator->method('count')->willReturn(3);
        $this->directory_iterator->method('getSlice')->willReturnCallback(function (int $offset, int $limit) {
            $this->assertEquals(0, $offset);
            $this->assertEquals(20, $limit);

            $file_jpeg = $this->createMock(\SplFileInfo::class);
            $file_jpeg->method('getBasename')->willReturn('1q2w3e4r.jpeg');

            $file_webm = $this->createMock(\SplFileInfo::class);
            $file_webm->method('getBasename')->willReturn('1q2w3e4r.webm');

            $file_mp4 = $this->createMock(\SplFileInfo::class);
            $file_mp4->method('getBasename')->willReturn('1q2w3e4r.mp4');

            return [$file_jpeg, $file_webm, $file_mp4];
        });

        $this->db->method('quote')->willReturnCallback(static fn(string $value): string => "'" . $value . "'");

        /** @var MockObject|\PDOStatement */
        $statement = $this->createMock(\PDOStatement::class);
        $statement->method('fetchAll')->willReturn([
            ['file_name' => '1q2w3e4r.jpeg', 'post_ids' => '1'],
            ['file_name' => '1q2w3e4r.webm', 'post_ids' => '2'],
            ['file_name' => '1q2w3e4r.mp4', 'post_ids' => null],
        ]);

        $this->db->method('query')->willReturn($statement);

        $this->file_meta_repository->expects($this->once())
            ->method('findMetaForNames')
            ->with(['1q2w3e4r.jpeg', '1q2w3e4r.webm', '1q2w3e4r.mp4'])
            ->willReturn([
                '1q2w3e4r.jpeg' => [
                    'size' => 1024,
                    'hash' => str_repeat('a', 64),
                    'tags' => ['type:image']
                ],
                '1q2w3e4r.webm' => [
                    'size' => 2048,
                    'hash' => str_repeat('b', 64),
                    'tags' => ['type:video', 'user:катя']
                ],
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
                $this->assertEquals(['type:image'], $file->tags);
            } else if ($k == 1) {
                $this->assertInstanceOf(File::class, $file);
                $this->assertEquals('1q2w3e4r.webm', $file->name);
                $this->assertEquals(self::STATIC_URL . '/' . $file->name, $file->original);
                $this->assertEquals(self::STATIC_URL . '/' . 'thumb.' . $file->name . '.jpeg', $file->thumbnail);
                $this->assertEquals([2], $file->post_ids);
                $this->assertEquals(2048, $file->size);
                $this->assertEquals(str_repeat('b', 64), $file->hash);
                $this->assertEquals(['type:video', 'user:катя'], $file->tags);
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
    }

    public function testFindManyWithLimitExceeding(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->file_repository->findMany(['limit' => 21]);
    }

    public function testFindPostsForFile(): void
    {
        $this->db->method('quote')->willReturn("'1q2w.jpeg'");

        /** @var MockObject|\PDOStatement */
        $stmt = $this->createMock(\PDOStatement::class);
        $stmt->method('fetchAll')->willReturn([
            ['id' => 1234567890123456, 'tag' => 'gdn', 'is_public' => 'yes'],
            ['id' => 9876543210987654, 'tag' => 'te', 'is_public' => 'no'],
        ]);

        $this->db->method('query')->willReturnCallback(function (string $query) use ($stmt) {
            // Проверяем, что имя файла попало в запрос (регрессия на sprintf с '%' в формате)
            $this->assertStringContainsString("CONCAT('%', '1q2w.jpeg', '%')", $query);

            return $stmt;
        });

        $posts = $this->file_repository->findPostsForFile('1q2w.jpeg');

        $this->assertSame(
            [
                ['id' => 1234567890123456, 'tag' => 'gdn', 'is_public' => 'yes'],
                ['id' => 9876543210987654, 'tag' => 'te', 'is_public' => 'no'],
            ],
            $posts
        );
    }

    public function testSearchByTags(): void
    {
        /** @var MockObject|\PDOStatement */
        $count_stmt = $this->createMock(\PDOStatement::class);
        $count_stmt->method('fetch')->willReturn(['cnt' => 2]);

        /** @var MockObject|\PDOStatement */
        $names_stmt = $this->createMock(\PDOStatement::class);
        $names_stmt->method('fetchAll')->willReturn([
            ['name' => '1q2w3e4r.jpeg'],
            ['name' => '1q2w3e4r.webm'],
        ]);

        /** @var MockObject|\PDOStatement */
        $posts_stmt = $this->createMock(\PDOStatement::class);
        $posts_stmt->method('fetchAll')->willReturn([
            ['file_name' => '1q2w3e4r.jpeg', 'post_ids' => '1'],
            ['file_name' => '1q2w3e4r.webm', 'post_ids' => null],
        ]);

        /** @var list<MockObject|\PDOStatement> $statements */
        $statements = [$count_stmt, $names_stmt, $posts_stmt];

        /** @var list<array{query: string, map: array<string, string|int>}> $calls */
        $calls = [];

        $this->db->method('query')->willReturnCallback(
            function (string $query, array $map = []) use (&$statements, &$calls) {
                $calls[] = ['query' => $query, 'map' => $map];

                return array_shift($statements);
            }
        );

        $this->db->method('quote')->willReturnCallback(static fn(string $value): string => "'" . $value . "'");

        $this->file_meta_repository->method('findMetaForNames')->willReturn([
            '1q2w3e4r.jpeg' => [
                'size' => 1024,
                'hash' => str_repeat('a', 64),
                'tags' => ['type:image', 'user:катя']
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
                $this->assertEquals([1], $file->post_ids);
                $this->assertEquals(['type:image', 'user:катя'], $file->tags);
            } else if ($k == 1) {
                $this->assertEquals('1q2w3e4r.webm', $file->name);
                $this->assertEquals([], $file->post_ids);
                $this->assertEquals(['type:video'], $file->tags);
            }
        }

        // WHERE собран из двух условий: пересечение включаемых и исключение
        $this->assertStringContainsString('files.id IN (SELECT files_tags.file_id', $calls[0]['query']);
        // AND: файл должен иметь каждый include-тег — считаем совпавшие теги
        $this->assertStringContainsString('HAVING COUNT(DISTINCT tags.name) = :include_count', $calls[0]['query']);
        $this->assertSame(2, $calls[0]['map'][':include_count']);
        $this->assertStringContainsString('files.id NOT IN (SELECT files_tags.file_id', $calls[0]['query']);

        // Теги уходят bind-параметрами, не интерполяцией в SQL
        $this->assertContains('user:катя', array_values($calls[0]['map']));
        $this->assertContains('type:image', array_values($calls[0]['map']));
        $this->assertContains('rating:nsfw', array_values($calls[0]['map']));

        // Пагинация — во втором запросе (имена файлов)
        $this->assertStringContainsString('LIMIT 2 OFFSET 0', $calls[1]['query']);
    }

    public function testSearchByTagsWithoutMatches(): void
    {
        /** @var MockObject|\PDOStatement */
        $count_stmt = $this->createMock(\PDOStatement::class);
        $count_stmt->method('fetch')->willReturn(['cnt' => 0]);

        $this->db->method('query')->willReturn($count_stmt);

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
