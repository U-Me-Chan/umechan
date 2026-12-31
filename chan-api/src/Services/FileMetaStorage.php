<?php

namespace PK\Services;

use Medoo\Medoo;

/**
 * Чтение метаданных файлов (размер, хеш, теги) из базы.
 *
 * Метаданные записывает chan-filestore при загрузке файла; chan-api только читает их,
 * чтобы дополнить список файлов, прикреплённых к постам.
 */
class FileMetaStorage
{
    public function __construct(
        private Medoo $db
    ) {
    }

    /**
     * @param string[] $names Имена файлов на диске
     * @return array<string, array{size: int, hash: string, tags: string[]}>
     */
    public function findByNames(array $names): array
    {
        if (empty($names)) {
            return [];
        }

        /** @var list<array{id: int|string, name: string, size: int|string, hash: string}> $files_rows */
        $files_rows = $this->db->select('files', ['id', 'name', 'size', 'hash'], ['name' => $names]);

        if (empty($files_rows)) {
            return [];
        }

        /** @var array<string, array{size: int, hash: string, tags: string[]}> $meta */
        $meta = [];
        /** @var array<int, string> $id_to_name */
        $id_to_name = [];

        foreach ($files_rows as $row) {
            $id_to_name[(int) $row['id']] = $row['name'];
            $meta[$row['name']] = [
                'size' => (int) $row['size'],
                'hash' => $row['hash'],
                'tags' => []
            ];
        }

        /** @var list<array{file_id: int|string, tag_id: int|string}> $links */
        $links = $this->db->select('files_tags', ['file_id', 'tag_id'], ['file_id' => array_keys($id_to_name)]);

        if (empty($links)) {
            return $meta;
        }

        $tag_ids = array_values(array_unique(array_map(static fn(array $row): int => (int) $row['tag_id'], $links)));

        /** @var list<array{id: int|string, name: string}> $tags_rows */
        $tags_rows = $this->db->select('tags', ['id', 'name'], ['id' => $tag_ids]);

        /** @var array<int, string> $tag_names */
        $tag_names = [];

        foreach ($tags_rows as $row) {
            $tag_names[(int) $row['id']] = $row['name'];
        }

        foreach ($links as $link) {
            $tag_name = $tag_names[(int) $link['tag_id']] ?? null;

            if ($tag_name !== null) {
                $meta[$id_to_name[(int) $link['file_id']]]['tags'][] = $tag_name;
            }
        }

        foreach ($meta as $name => $file_meta) {
            sort($meta[$name]['tags']);
        }

        return $meta;
    }
}
