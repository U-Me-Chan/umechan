<?php

namespace IH;

use PDO;
use InvalidArgumentException;
use SplFileInfo;
use Medoo\Medoo;
use IH\Utils\DirectoryIterator;

class FileRepository
{
    public function __construct(
        private Medoo $db,
        private DirectoryIterator $directory_iterator,
        private string $static_url,
        private FileMetaRepository $file_meta_repository
    ) {
    }

    public function findMany(array $filters = []): FileCollection
    {
        $offset = isset($filters['offset']) ? $filters['offset'] : 0;
        $limit  = isset($filters['limit']) ? $filters['limit'] : 20;

        if ($limit > 20) {
            throw new InvalidArgumentException('Количество файлов в ответе не должно превышать 20');
        }

        $files = $this->directory_iterator->getSlice($offset, $limit);
        $count = $this->directory_iterator->count();

        if (sizeof($files) == 0) {
            return new FileCollection([], $count, $filters);
        }

        /** @var string[] */
        $files_names = array_map(fn(SplFileInfo $file) => $file->getBasename(), $files);

        /** @var array<string, array{size: int, hash: string, tags: string[]}> $file_meta */
        $file_meta = $this->file_meta_repository->findMetaForNames($files_names);

        return new FileCollection($this->buildFiles($files_names, $file_meta), $count, $filters);
    }

    /**
     * Поиск файлов по тегам: файл подходит, если имеет все теги из
     * $tags_include (пересечение) и не имеет ни одного тега из $tags_exclude.
     *
     * @param string[] $tags_include
     * @param string[] $tags_exclude
     * @throws InvalidArgumentException Если не указан ни один тег или limit превышает 20
     */
    public function searchByTags(array $tags_include, array $tags_exclude, int $offset = 0, int $limit = 20): FileCollection
    {
        if ($limit > 20) {
            throw new InvalidArgumentException('Количество файлов в ответе не должно превышать 20');
        }

        if ($tags_include === [] && $tags_exclude === []) {
            throw new InvalidArgumentException('Не указан ни один тег поиска');
        }

        /** @var string[] $conditions */
        $conditions = [];
        // Medoo сам оборачивает значения в bind-типы (typeMap) — передаём скаляры
        /** @var array<string, string|int> $map */
        $map = [];

        if ($tags_include !== []) {
            $placeholders = [];

            foreach ($tags_include as $index => $tag) {
                $key = ':include_' . $index;
                $placeholders[] = $key;
                $map[$key] = $tag;
            }

            // AND-пересечение: файл подходит, только если совпал каждый include-тег.
            // tags.name уникален, а (file_id, tag_id) в files_tags тоже уникальны,
            // поэтому COUNT(DISTINCT tags.name) на file_id — надёжная проверка.
            $conditions[] = 'files.id IN ('
                . 'SELECT files_tags.file_id FROM files_tags '
                . 'JOIN tags ON tags.id = files_tags.tag_id '
                . 'WHERE tags.name IN (' . implode(', ', $placeholders) . ') '
                . 'GROUP BY files_tags.file_id '
                . 'HAVING COUNT(DISTINCT tags.name) = :include_count'
                . ')';

            $map[':include_count'] = count($tags_include);
        }

        if ($tags_exclude !== []) {
            $placeholders = [];

            foreach ($tags_exclude as $index => $tag) {
                $key = ':exclude_' . $index;
                $placeholders[] = $key;
                $map[$key] = $tag;
            }

            $conditions[] = 'files.id NOT IN ('
                . 'SELECT files_tags.file_id FROM files_tags '
                . 'JOIN tags ON tags.id = files_tags.tag_id '
                . 'WHERE tags.name IN (' . implode(', ', $placeholders) . ')'
                . ')';
        }

        $where = implode(' AND ', $conditions);

        /** @var array{cnt: int|string}|null $count_row */
        $count_row = $this->db->query('SELECT COUNT(*) AS cnt FROM files WHERE ' . $where, $map)->fetch(PDO::FETCH_ASSOC);

        $count = (int) ($count_row['cnt'] ?? 0);

        if ($count === 0) {
            return new FileCollection([], 0);
        }

        /** @var list<array{name: string}> $rows */
        $rows = $this->db->query(
            'SELECT files.name FROM files WHERE ' . $where . ' ORDER BY files.name LIMIT ' . $limit . ' OFFSET ' . $offset,
            $map
        )->fetchAll(PDO::FETCH_ASSOC);

        /** @var string[] $names */
        $names = array_map(static fn(array $row): string => $row['name'], $rows);

        /** @var array<string, array{size: int, hash: string, tags: string[]}> $file_meta */
        $file_meta = $this->file_meta_repository->findMetaForNames($names);

        return new FileCollection($this->buildFiles($names, $file_meta), $count);
    }

    /**
     * Собирает объекты File по именам: подтягивает id постов, ссылающихся на файл.
     *
     * TODO: однажды весь этот CTE следует заменить хранением ссылок на посты в хранилище
     *
     * @param string[]                                          $files_names
     * @param array<string, array{size: int, hash: string, tags: string[]}> $file_meta
     * @return File[]
     */
    private function buildFiles(array $files_names, array $file_meta): array
    {
        if ($files_names === []) {
            return [];
        }

        // TODO: однажды всё это должно переехать в какое-то хранилище
        $cte_first_query = sprintf("WITH search_names AS( SELECT %s AS name ", $this->db->quote($files_names[0]));

        if (sizeof($files_names) !== 1) {
            foreach (array_slice($files_names, 1) as $name) {
                $cte_first_query .= sprintf("UNION ALL SELECT %s ", $this->db->quote($name));
            }
        }

        $query = $cte_first_query . "), matched_posts AS (
        SELECT
            search_names.name AS file_name,
            posts.id AS post_id
        FROM search_names
        LEFT JOIN posts ON posts.message LIKE CONCAT('%', search_names.name, '%')
        )
        SELECT
            file_name,
            GROUP_CONCAT(post_id ORDER BY post_id SEPARATOR ',') AS post_ids
        FROM matched_posts
        GROUP BY file_name;";

        /** @var list<array{file_name: string, post_ids: string|null}> $result */
        $result = $this->db->query($query)->fetchAll($this->db->pdo::FETCH_ASSOC);

        return array_map(function (array $file_data) use ($file_meta): File {
            $file_name = $file_data['file_name'];

            // TODO: однажды всё это должно переехать в какое-то хранилище
            if (
                substr($file_name, -3) == 'mp4' ||
                substr($file_name, -4) == 'webm' ||
                substr($file_name, -3) == 'mov' ||
                substr($file_name, -3) == 'gif'
            ) {
                $thumbnail = $this->static_url . '/thumb.' . $file_name . '.' . 'jpeg';
            } else {
                $thumbnail = $this->static_url . '/thumb.' . $file_name;
            }

            $original = $this->static_url . '/' . $file_name;

            $post_ids = $file_data['post_ids'] === null ? [] : explode(',', $file_data['post_ids']);

            $meta = $file_meta[$file_name] ?? null;

            return new File(
                $file_name,
                $original,
                $thumbnail,
                $post_ids,
                $meta['size'] ?? null,
                $meta['hash'] ?? null,
                $meta['tags'] ?? []
            );
        }, $result);
    }

    /**
     * Посты, ссылающиеся на файл (по имени файла в сообщении), вместе с их досками.
     *
     * @return list<array{id: int|string, tag: string, is_public: string}>
     */
    public function findPostsForFile(string $filename): array
    {
        // Не sprintf: в литеральных '%' коллизируют со спецификаторами формата
        $query = 'SELECT posts.id, boards.tag, boards.is_public FROM posts '
            . 'JOIN boards ON posts.board_id = boards.id '
            . 'WHERE posts.message LIKE CONCAT(\'%\', ' . $this->db->quote($filename) . ', \'%\')';

        /** @var list<array{id: int|string, tag: string, is_public: string}> $posts */
        $posts = $this->db->query($query)->fetchAll($this->db->pdo::FETCH_ASSOC);

        return $posts;
    }

    public function deleteFile(string $filename): void
    {
        $filepath  = $filename;
        $thumbpath = 'thumb.' . $filename;

        if (is_file($filepath)) {
            unlink($filepath);
        }

        if (is_file($thumbpath)) {
            unlink($thumbpath);
        }
    }
}
