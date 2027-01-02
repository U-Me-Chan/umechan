<?php

namespace IH;

use InvalidArgumentException;
use Medoo\Medoo;
use IH\Utils\FilePath;

class FileRepository
{
    public function __construct(
        private Medoo $db,
        private string $static_url,
        private FileMetaRepository $file_meta_repository
    ) {
    }

    /**
     * Список файлов с пагинацией: вся таблица files, отсортированная по имени.
     *
     * @param array $filters offset и limit из запроса
     */
    public function findMany(array $filters = []): FileCollection
    {
        $offset = isset($filters['offset']) ? (int) $filters['offset'] : 0;
        $limit  = isset($filters['limit']) ? (int) $filters['limit'] : 20;

        $this->assertLimit($limit);

        $count = (int) $this->db->count('files');

        if ($count === 0) {
            return new FileCollection([], $count, $filters);
        }

        /**
         * @var string[] $names
         */
        $names = $this->db->select('files', 'name', [
            'ORDER' => ['name' => 'ASC'],
            'LIMIT' => [$offset, $limit],
        ]);

        return $this->buildCollection($names, $count, $filters);
    }

    /**
     * Поиск файлов по тегам: файл подходит, если имеет все теги из
     * $tags_include (пересечение) и не имеет ни одного тега из $tags_exclude.
     *
     * @param string[] $tags_include
     * @param string[] $tags_exclude
     * @throws InvalidArgumentException Если limit превышает 20
     */
    public function searchByTags(array $tags_include, array $tags_exclude, int $offset = 0, int $limit = 20): FileCollection
    {
        $this->assertLimit($limit);

        if ($tags_include === [] && $tags_exclude === []) {
            throw new InvalidArgumentException('Не указан ни один тег поиска');
        }

        /** @var array<string, mixed> $where */
        $where = [];

        if ($tags_include !== []) {
            // Файл подходит, если имеет все include-теги: подзапрос считает
            // совпавшие теги на файл и сверяется с их количеством
            [, $params] = $this->bindTags($tags_include, ':include_');
            $params[':include_count'] = count($tags_include);

            $where['files.id'] = [Medoo::raw($this->includeSubquery($tags_include), $params)];
        }

        if ($tags_exclude !== []) {
            // Файл не подходит, если имеет хотя бы один exclude-тег
            [, $params] = $this->bindTags($tags_exclude, ':exclude_');

            $where['files.id[!]'] = [Medoo::raw($this->excludeSubquery($tags_exclude), $params)];
        }

        $count = (int) $this->db->count('files', $where);

        if ($count === 0) {
            return new FileCollection([], 0);
        }

        /** @var string[] $names */
        $names = $this->db->select('files', 'name', $where + [
            'ORDER' => ['name' => 'ASC'],
            'LIMIT' => [$offset, $limit],
        ]);

        return $this->buildCollection($names, $count);
    }

    /**
     * Посты, ссылающиеся на файл (по имени файла в сообщении), вместе с их досками.
     *
     * Источник данных для консольных утилит: связь файл-пост ищется по базе.
     * HTTP API связи из тегов post:<id> не использует.
     *
     * Имя файла уходит значением условия [~] (LIKE) — Medoo привязывает
     * его bind-параметром, интерполяция в SQL невозможна.
     *
     * @return list<array{id: int|string, tag: string, is_public: string}>
     */
    public function findPostsForFile(string $filename): array
    {
        /** @var list<array{id: int|string, tag: string, is_public: string}> $posts */
        $posts = $this->db->select(
            'posts',
            ['[><]boards' => ['posts.board_id' => 'id']],
            ['posts.id', 'boards.tag', 'boards.is_public'],
            [
                'posts.message[~]' => '%' . $filename . '%',
                'ORDER' => ['posts.id' => 'ASC'],
            ]
        );

        return $posts;
    }

    /**
     * Подзапрос «файл имеет все теги» (AND-пересечение): tags.name уникален,
     * а (file_id, tag_id) в files_tags тоже уникальны, поэтому
     * COUNT(DISTINCT tags.name) на file_id — надёжная проверка.
     *
     * Обёртку IN добавляет условие Medoo (files.id => [Raw]) — здесь
     * только тело подзапроса.
     */
    private function includeSubquery(array $tags): string
    {
        [$placeholders] = $this->bindTags($tags, ':include_');

        return 'SELECT files_tags.file_id FROM files_tags '
            . 'JOIN tags ON tags.id = files_tags.tag_id '
            . 'WHERE tags.name IN (' . implode(', ', $placeholders) . ') '
            . 'GROUP BY files_tags.file_id '
            . 'HAVING COUNT(DISTINCT tags.name) = :include_count';
    }

    /**
     * Подзапрос «файл имеет хотя бы один из тегов» — для исключения.
     * Обёртку NOT IN добавляет условие Medoo (files.id[!] => [Raw]).
     */
    private function excludeSubquery(array $tags): string
    {
        [$placeholders] = $this->bindTags($tags, ':exclude_');

        return 'SELECT files_tags.file_id FROM files_tags '
            . 'JOIN tags ON tags.id = files_tags.tag_id '
            . 'WHERE tags.name IN (' . implode(', ', $placeholders) . ')';
    }

    /**
     * Плейсхолдеры и bind-параметры для списка тегов. Medoo сам оборачивает
     * значения в bind-типы (typeMap) — передаём скаляры.
     *
     * @return array{0: string[], 1: array<string, string|int>}
     */
    private function bindTags(array $tags, string $prefix): array
    {
        /** @var string[] $placeholders */
        $placeholders = [];
        /** @var array<string, string|int> $map */
        $map = [];

        foreach ($tags as $index => $tag) {
            $key = $prefix . $index;
            $placeholders[] = $key;
            $map[$key] = $tag;
        }

        return [$placeholders, $map];
    }

    /**
     * Общая часть списковых запросов (findMany и searchByTags): подтягивает
     * метаданные по именам и собирает FileCollection.
     *
     * @param string[]              $names
     * @param array<string, mixed>  $filters фильтры запроса, пробрасываются в ответ
     */
    private function buildCollection(array $names, int $count, array $filters = []): FileCollection
    {
        /** @var array<string, array{size: int, hash: string, tags: string[]}> $file_meta */
        $file_meta = $this->file_meta_repository->findMetaForNames($names);

        return new FileCollection($this->buildFiles($names, $file_meta), $count, $filters);
    }

    /**
     * Лимит на количество файлов в ответе — страница больше него не допускается
     * ни у списка, ни у поиска.
     */
    private function assertLimit(int $limit): void
    {
        if ($limit > 20) {
            throw new InvalidArgumentException('Количество файлов в ответе не должно превышать 20');
        }
    }

    /**
     * Собирает объекты File по именам.
     *
     * Идентификаторы постов берутся из тегов post:<id> — связь файла
     * с постом хранится в тегах, а не выводится поиском по базе.
     *
     * @param string[]                                          $names
     * @param array<string, array{size: int, hash: string, tags: string[]}> $file_meta
     * @return File[]
     */
    private function buildFiles(array $names, array $file_meta): array
    {
        if ($names === []) {
            return [];
        }

        /** @var File[] $files */
        $files = [];

        foreach ($names as $name) {
            $tags = $file_meta[$name]['tags'] ?? [];

            $files[] = new File(
                $name,
                FilePath::url($this->static_url, $name),
                FilePath::url($this->static_url, FilePath::thumbnailName($name)),
                $this->postIdsFromTags($tags),
                $file_meta[$name]['size'] ?? null,
                $file_meta[$name]['hash'] ?? null,
                $tags
            );
        }

        return $files;
    }

    /**
     * Идентификаторы постов из тегов post:<id>: файл связывает пост
     * тегом вида post:1234567890123456.
     *
     * @param string[] $tags
     * @return int[] Отсортированные по возрастанию id постов
     */
    private function postIdsFromTags(array $tags): array
    {
        /** @var int[] $post_ids */
        $post_ids = [];

        foreach ($tags as $tag) {
            if (preg_match('/^post:([0-9]+)$/', $tag, $matches)) {
                $post_ids[] = (int) $matches[1];
            }
        }

        sort($post_ids);

        return $post_ids;
    }
}
