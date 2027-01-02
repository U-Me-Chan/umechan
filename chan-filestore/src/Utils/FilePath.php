<?php

namespace IH\Utils;

/**
 * Единый источник правды для правил именования файлов хранилища:
 * миниатюры (thumb.*) и служебные префиксы. Логика знает и про создание
 * миниатюр (Thumbnailer'ы), и про её предсказание по имени файла
 * (FileRepository), и про фильтрацию обхода директории (Files),
 * поэтому живёт в одном месте.
 */
final class FilePath
{
    private const THUMBNAIL_PREFIX = 'thumb.';
    private const DELETED_PREFIX   = 'deleted.';

    // Расширения видео: миниатюра для них сохраняется в jpeg и потому
    // отличается по имени (суффикс формата)
    private const VIDEO_EXTENSIONS     = ['mp4', 'webm', 'mov', 'gif'];
    private const VIDEO_THUMB_FORMAT   = 'jpeg';

    /**
     * Служебный файл (миниатюра или помеченный на удаление) —
     * не оригинальная загрузка.
     */
    public static function isServiceFile(string $name): bool
    {
        return str_starts_with($name, self::THUMBNAIL_PREFIX)
            || str_starts_with($name, self::DELETED_PREFIX);
    }

    /**
     * Имя миниатюры для файла: для видео с суффиксом формата,
     * для остальных — просто с префиксом.
     */
    public static function thumbnailName(string $filename): string
    {
        $name = self::THUMBNAIL_PREFIX . $filename;

        if (in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), self::VIDEO_EXTENSIONS, true)) {
            $name .= '.' . self::VIDEO_THUMB_FORMAT;
        }

        return $name;
    }

    /**
     * Имя файла без префикса миниатюры: ссылка вида «thumb.<имя>» в сообщении
     * поста даёт то же имя оригинала. Для видео миниатюра хранится в jpeg
     * («thumb.<имя>.jpeg») — суффикс формата тоже снимается. Имя без
     * префикса возвращается как есть.
     */
    public static function withoutThumbnailPrefix(string $name): string
    {
        if (!str_starts_with($name, self::THUMBNAIL_PREFIX)) {
            return $name;
        }

        $name = substr($name, strlen(self::THUMBNAIL_PREFIX));

        // Миниатюра видео: thumb.<имя>.jpeg → <имя>
        $suffix = '.' . self::VIDEO_THUMB_FORMAT;

        if (str_ends_with($name, $suffix)) {
            $base = substr($name, 0, -strlen($suffix));

            if (in_array(strtolower(pathinfo($base, PATHINFO_EXTENSION)), self::VIDEO_EXTENSIONS, true)) {
                return $base;
            }
        }

        return $name;
    }

    /**
     * Публичный URL файла.
     */
    public static function url(string $base_url, string $filename): string
    {
        return $base_url . '/' . $filename;
    }
}