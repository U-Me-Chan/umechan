<?php

use Medoo\Medoo;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PK\Services\FileMetaStorage;

/**
 * Medoo 1.7.10 (pin chan-api) содержит неканонический каст (double) —
 * PHP 8.5 поднимает deprecation при компиляции vendor-файла.
 */
#[IgnoreDeprecations]
final class FileMetaStorageTest extends TestCase
{
    private MockObject|Medoo $db;
    private FileMetaStorage $storage;

    public function setUp(): void
    {
        /**
         * @var MockObject|Medoo
         *
         * @phpstan-ignore varTag.noVariable
         */
        $this->db = $this->createMock(Medoo::class);

        $this->storage = new FileMetaStorage($this->db);
    }

    public function testFindByNamesWithEmptyInput(): void
    {
        $this->db->expects($this->exactly(0))->method('select');

        $this->assertEquals([], $this->storage->findByNames([]));
    }

    public function testFindByNamesWithUnknownFiles(): void
    {
        $this->db->method('select')->willReturn([]);

        $this->assertEquals([], $this->storage->findByNames(['1q2w3e4r.jpeg']));
    }

    public function testFindByNamesWithoutTags(): void
    {
        $this->db->method('select')->willReturn(
            [['id' => 1, 'name' => '1q2w3e4r.jpeg', 'size' => 1024, 'hash' => str_repeat('a', 64)]],
            []
        );

        $meta = $this->storage->findByNames(['1q2w3e4r.jpeg']);

        $this->assertEquals([
            '1q2w3e4r.jpeg' => [
                'size' => 1024,
                'hash' => str_repeat('a', 64),
                'tags' => []
            ]
        ], $meta);
    }

    public function testFindByNamesWithTags(): void
    {
        $this->db->method('select')->willReturn(
            [
                ['id' => 1, 'name' => '1q2w3e4r.jpeg', 'size' => 1024, 'hash' => str_repeat('a', 64)],
                ['id' => 2, 'name' => '1q2w3e4r.webm', 'size' => 2048, 'hash' => str_repeat('b', 64)],
            ],
            [
                ['file_id' => 1, 'tag_id' => 9],
                ['file_id' => 1, 'tag_id' => 10],
            ],
            [
                ['id' => 9, 'name' => 'image'],
                ['id' => 10, 'name' => 'user:катя'],
            ]
        );

        $meta = $this->storage->findByNames(['1q2w3e4r.jpeg', '1q2w3e4r.webm']);

        $this->assertEquals([
            '1q2w3e4r.jpeg' => [
                'size' => 1024,
                'hash' => str_repeat('a', 64),
                // теги отсортированы: системный тег первым
                'tags' => ['image', 'user:катя']
            ],
            '1q2w3e4r.webm' => [
                'size' => 2048,
                'hash' => str_repeat('b', 64),
                'tags' => []
            ]
        ], $meta);
    }
}
