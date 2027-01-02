<?php

namespace IH;

use Medoo\Medoo;
use IH\Exceptions\FileMetaNotFound;

/**
 * Хранилище метаданных файлов: размер, хеш содержимого, теги (системные и пользовательские).
 *
 * Счётчик file_count в таблице tags поддерживается вручную: инкремент при создании
 * новой связи файл-тег, декремент при удалении связи; тег удаляется, когда файлов
 * по нему остаётся ноль.
 */
class FileMetaRepository
{
    // Сайдбар тегов показывает не более 25 тегов — самые используемые
    private const TAGS_LIST_LIMIT = 25;

    public function __construct(
        private Medoo $db
    ) {
    }

    public function hasMeta(string $name): bool
    {
        return $this->findFileIdByName($name) !== null;
    }

    /**
     * Есть ли в базе файл с таким хешем содержимого (sha256)?
     */
    public function hasHash(string $hash): bool
    {
        /** @var array<int, int|string> $file_id */
        $file_id = $this->db->select('files', 'id', ['hash' => $hash]);

        return !empty($file_id);
    }

    /**
     * @param string[] $tags
     */
    public function saveMeta(string $name, int $size, string $hash, array $tags): void
    {
        $file_id = $this->findFileIdByName($name);

        if ($file_id === null) {
            $this->db->insert('files', ['name' => $name, 'size' => $size, 'hash' => $hash]);
            $id = (int) $this->db->id();
        } else {
            $this->db->update('files', ['size' => $size, 'hash' => $hash], ['id' => $file_id]);
            $id = $file_id;
        }

        foreach ($tags as $tag) {
            $this->linkTag($id, $tag);
        }
    }

    /**
     * @param string[] $names
     * @return array<string, array{size: int, hash: string, tags: string[]}>
     */
    public function findMetaForNames(array $names): array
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

    public function addTagLink(string $name, string $tag): void
    {
        $this->linkTag($this->requiredFileId($name), $tag);
    }

    public function removeTagLink(string $name, string $tag): void
    {
        $file_id = $this->requiredFileId($name);

        $tag_id = $this->findTagId($tag);

        if ($tag_id === null) {
            return;
        }

        /** @var array<int, int|string> $link */
        $link = $this->db->select(
            'files_tags',
            'tag_id',
            ['file_id' => $file_id, 'tag_id' => $tag_id]
        );

        if (empty($link)) {
            return;
        }

        $this->db->delete(
            'files_tags',
            ['file_id' => $file_id, 'tag_id' => $tag_id]
        );

        $this->decrementOrDeleteTag($tag_id);
    }

    public function deleteMeta(string $name): void
    {
        $file_id = $this->findFileIdByName($name);

        if ($file_id === null) {
            return;
        }

        /** @var list<array{tag_id: int|string}> $links */
        $links = $this->db->select('files_tags', ['tag_id'], ['file_id' => $file_id]);

        $this->db->delete('files', ['id' => $file_id]);

        foreach ($links as $link) {
            $this->decrementOrDeleteTag((int) $link['tag_id']);
        }
    }

    /**
     * Список тегов с количеством файлов, отсортированный по убыванию counts,
     * не более TAGS_LIST_LIMIT (25) записей — для сайдбара фильтров.
     * При равных счётчиках сортировка по имени — стабильный порядок для UI.
     *
     * $search — подстрока имени тега (LIKE, регистр не учитывается): поиск идёт
     * по всем тегам, а не только по лимитированной выдаче без фильтра. При
     * пустой строке — топ-25 без фильтра.
     *
     * @return list<array{name: string, file_count: int}>
     */
    public function getTagsList(string $search = ''): array
    {
        /** @var array<string, mixed> $options */
        $options = [
            'ORDER' => ['file_count' => 'DESC', 'name' => 'ASC'],
            'LIMIT' => self::TAGS_LIST_LIMIT
        ];

        if ($search !== '') {
            // Wildcards экранируются — ищем подстроку буквально; значение
            // уходит bind-параметром, инъекция невозможна.
            // Синтаксис — оператор '~' (LIKE) из column[operator]: опция
            // 'LIKE' в where-массиве Medoo 2.x не поддерживает и молча
            // игнорируется, поэтому юнит-тесты с моками этого не ловили
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $options['name[~]'] = '%' . $escaped . '%';
        }

        /** @var list<array{name: string, file_count: int|string}> $rows */
        $rows = $this->db->select(
            'tags',
            ['name', 'file_count'],
            $options
        );

        if (empty($rows)) {
            return [];
        }

        /** @var list<array{name: string, file_count: int}> $tags */
        $tags = [];

        foreach ($rows as $row) {
            $tags[] = [
                'name'       => $row['name'],
                'file_count' => (int) $row['file_count']
            ];
        }

        return $tags;
    }

    /**
     * @return string[] Отсортированный список тегов файла (системные и пользовательские)
     */
    public function getTags(string $name): array
    {
        $file_id = $this->findFileIdByName($name);

        if ($file_id === null) {
            return [];
        }

        /** @var list<array{tag_id: int|string}> $links */
        $links = $this->db->select('files_tags', ['tag_id'], ['file_id' => $file_id]);

        if (empty($links)) {
            return [];
        }

        $tag_ids = array_map(static fn(array $row): int => (int) $row['tag_id'], $links);

        /** @var list<array{name: string}> $tags_rows */
        $tags_rows = $this->db->select('tags', ['name'], ['id' => $tag_ids]);

        /** @var string[] $names */
        $names = array_map(static fn(array $row): string => $row['name'], $tags_rows);

        sort($names);

        return $names;
    }

    /**
     * id файла по имени; null, если файла нет.
     */
    private function findFileIdByName(string $name): int|null
    {
        /** @var array<int, int|string> $file_id */
        $file_id = $this->db->select('files', 'id', ['name' => $name]);

        if (empty($file_id)) {
            return null;
        }

        return (int) $file_id[0];
    }

    /**
     * То же, что findFileIdByName, но с гарантией существования файла.
     *
     * @throws FileMetaNotFound
     */
    private function requiredFileId(string $name): int
    {
        $file_id = $this->findFileIdByName($name);

        if ($file_id === null) {
            throw new FileMetaNotFound();
        }

        return $file_id;
    }

    /**
     * id тега по имени; null, если тега в базе нет.
     */
    private function findTagId(string $tag): int|null
    {
        /** @var array<int, int|string> $tag_id */
        $tag_id = $this->db->select('tags', 'id', ['name' => $tag]);

        if (empty($tag_id)) {
            return null;
        }

        return (int) $tag_id[0];
    }

    private function linkTag(int $file_id, string $tag): void
    {
        $tag_id = $this->findTagId($tag);

        if ($tag_id === null) {
            // Тега ещё нет в базе — создаём в момент привязки к файлу
            $this->db->insert('tags', ['name' => $tag, 'file_count' => 0]);
            $tag_id = (int) $this->db->id();
        }

        /** @var array<int, int|string> $link */
        $link = $this->db->select(
            'files_tags',
            'tag_id',
            ['file_id' => $file_id, 'tag_id' => $tag_id]
        );

        if (empty($link)) {
            $this->db->insert('files_tags', ['file_id' => $file_id, 'tag_id' => $tag_id]);
            $this->db->update('tags', ['file_count[+]' => 1], ['id' => $tag_id]);
        }
    }

    private function decrementOrDeleteTag(int $tag_id): void
    {
        /** @var array<int, int|string> $file_count */
        $file_count = $this->db->select('tags', 'file_count', ['id' => $tag_id]);

        if ((int) ($file_count[0] ?? 0) <= 1) {
            $this->db->delete('tags', ['id' => $tag_id]);
        } else {
            $this->db->update('tags', ['file_count[-]' => 1], ['id' => $tag_id]);
        }
    }
}
