<?php

namespace IH\Services;

use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile as ReceivedFile;
use IH\Enums\Filetype;
use IH\Enums\Orientation;
use IH\Enums\Rating;
use IH\Exceptions\FileDuplicate;
use IH\Exceptions\FileNotUploaded;
use IH\Exceptions\FileTooLarge;
use IH\Exceptions\FileUnsupportedMimetype;
use IH\Exceptions\InvalidTag;
use IH\File;
use IH\FileCollection;
use IH\FileMetaRepository;
use IH\FileRepository;
use IH\Services\MimetypeExtractor;
use IH\Services\Thumbnailers\ImageThumbnailer;
use IH\Services\VideoProbe;
use IH\Utils\DirectoryIterator;
use IH\Utils\FilePath;
use SplFileInfo;

class Files
{
    private const USER_TAG_PREFIX = 'user:';
    private const MAX_TAG_CONTENT_LENGTH = 255;

    // Имя тега в базе — не длиннее 260 символов (лимит колонки tags.name)
    private const MAX_TAG_NAME_LENGTH = 260;

    // Префиксы системных тегов — проставляются системой, через API пользователя недоступны
    private const TYPE_TAG_PREFIX        = 'type:';
    private const RATING_TAG_PREFIX      = 'rating:';
    private const BOARD_TAG_PREFIX       = 'board:';
    private const POST_TAG_PREFIX        = 'post:';
    private const ORIENTATION_TAG_PREFIX = 'orientation:';

    public function __construct(
        private MimetypeExtractor $mimetype_extractor,
        private VideoProbe $video_probe,
        private ThumbnailCreator $thumbnail_creator,
        private FileRepository $file_repository,
        private FileMetaRepository $file_meta_repository,
        private DirectoryIterator $directory_iterator,
        private string $static_url,
        private string $files_dir
    ) {
    }

    /**
     * Список файлов для HTTP API — из таблицы files базы данных: обход
     * директории на каждый запрос дороги, а метаданные уже хранятся в базе.
     */
    public function getFileList(int $offset = 0, int $limit = 20): FileCollection
    {
        return $this->file_repository->findMany(['offset' => $offset, 'limit' => $limit]);
    }

    /**
     * Имена файлов из директории хранилища — источник для консольных утилит.
     *
     * Состояние директории может расходиться с базой (например, после
     * восстановления из бекапа), поэтому CLI-команды работают с файловой
     * системой, а не с таблицей files. Служебные файлы (миниатюры и файлы,
     * удалённые из директории) исключаются.
     *
     * @return string[] Имена файлов, отсортированные по имени
     */
    public function getDirectoryFileNames(): array
    {
        /** @var SplFileInfo[] $files */
        $files = $this->directory_iterator->getSlice(0, PHP_INT_MAX);

        /** @var string[] $names */
        $names = [];

        foreach ($files as $file) {
            $name = $file->getBasename();

            // Миниатюра или удалённый файл — не оригинальная загрузка
            if (FilePath::isServiceFile($name)) {
                continue;
            }

            $names[] = $name;
        }

        sort($names);

        return $names;
    }

    /**
     * Список тегов с количеством файлов, отсортированный по убыванию counts
     * (не более 25 записей — лимит сайдбара фильтров).
     *
     * $search — подстрока имени тега: поиск по всем тегам, а не только
     * по лимитированной выдаче без фильтра.
     *
     * @return list<array{name: string, file_count: int}>
     */
    public function getTagList(string $search = ''): array
    {
        return $this->file_meta_repository->getTagsList($search);
    }

    /**
     * Поиск файлов по тегам: включаемые теги пересекаются (AND),
     * теги с префиксом '!' исключаются из результатов.
     *
     * Формат строки — теги через запятую: 'user:катя,type:image,!rating:nsfw'.
     * Тег используется точно, как введён (без автодополнения префикса): в базе
     * могут встретиться теги и с префиксами, и без них (legacy-данные),
     * угадывать префикс нельзя.
     *
     * @throws InvalidTag Если один из тегов не прошёл валидацию или список пуст
     */
    public function searchFiles(string $tags_query, int $offset = 0, int $limit = 20): FileCollection
    {
        [$include, $exclude] = $this->parseSearchTags($tags_query);

        if ($include === [] && $exclude === []) {
            throw new InvalidTag();
        }

        return $this->file_repository->searchByTags($include, $exclude, $offset, $limit);
    }

    public function rebuildThumbnailFile(string $filename): void
    {
        $mimetype = $this->extractMimetype($this->files_dir . DIRECTORY_SEPARATOR . $filename);

        $this->thumbnail_creator->execute($mimetype, $filename);
    }

    public function uploadFile(ReceivedFile $file): File
    {
        $mimetype = $this->extractMimetype($file->getRealPath());

        // Изображения с огромными размерами — ресурсная бомба: декодирование
        // такого файла роняет воркер fpm (Imagick выделяет нативную память
        // вне кучи PHP — memory_limit не спасает). Отбиваем до вычисления
        // хеша и переноса файла: на диске не остаётся сироты
        if ($mimetype === Filetype::image) {
            $this->assertImageDimensions($file->getRealPath());
        }

        // Дубликаты отбиваем до переноса файла: хеш считаем с временного
        // файла, при совпадении с базой ничего не сохраняем на диск
        $hash = hash_file('sha256', $file->getRealPath());

        if ($hash === false) {
            throw new FileNotUploaded();
        }

        if ($this->file_meta_repository->hasHash($hash)) {
            throw new FileDuplicate();
        }

        // Расширение — из фактического MIME файла, а не из имени,
        // присланного клиентом: whitelist форматов гарантированно
        // (метасимволы, длинное/пустое расширение, чужие форматы отбиваются)
        $extension = $this->mimetype_extractor->extension($file->getRealPath());
        $name      = uniqid();

        $filename = "{$name}.{$extension}";

        try {
            $file->move($this->files_dir, $filename);
        } catch (FileException) {
            throw new FileNotUploaded();
        }

        list($filename, $thumbname) = $this->thumbnail_creator->execute($mimetype, $filename);

        $filepath = $this->files_dir . $filename;
        $size     = filesize($filepath);

        // Хеш уже посчитан до переноса — содержимое то же самое
        if ($size === false) {
            throw new FileNotUploaded();
        }

        // Системный тег — тип файла, задаётся системой при аплоаде
        $this->file_meta_repository->saveMeta($filename, $size, $hash, [self::TYPE_TAG_PREFIX . $mimetype->value]);

        return new File(
            $filename,
            FilePath::url($this->static_url, $filename),
            FilePath::url($this->static_url, $thumbname)
        );
    }

    /**
     * Добавить пользовательский тег к файлу.
     *
     * Префикс user: проставляется автоматически — пользователь его не вводит.
     *
     * @return string[] Полный список тегов файла после операции
     */
    public function addUserTag(string $filename, string $tag): array
    {
        $tag = $this->normalizeUserTag($tag);

        $this->file_meta_repository->addTagLink($filename, $tag);

        return $this->file_meta_repository->getTags($filename);
    }

    /**
     * Удалить пользовательский тег у файла.
     *
     * Префикс user: опционален: тег всегда обрабатывается в user:-пространстве,
     * поэтому системные теги через API недостижимы.
     *
     * @return string[] Полный список тегов файла после операции
     */
    public function removeUserTag(string $filename, string $tag): array
    {
        $tag = $this->normalizeUserTag($tag);

        $this->file_meta_repository->removeTagLink($filename, $tag);

        return $this->file_meta_repository->getTags($filename);
    }

    /**
     * Системные теги поста: пост, доска, рейтинг (непубличная доска — nsfw,
     * публичная — sfw).
     *
     * Предназначена для CLI-команды и для события от chan-api — конверт события
     * имеет вид {nodeSign, eventName, payload}, где payload содержит идентификатор
     * поста, тег доски и признак публичности.
     *
     * @return string[] Теги для простановки: post:<id>, board:<tag>, rating:<рейтинг>
     *
     * @throws InvalidTag Если тег доски или идентификатор поста не соответствуют маске
     */
    public function postTags(int $post_id, string $board_tag, bool $is_public): array
    {
        if (!preg_match('/^[a-z0-9]{1,255}$/', $board_tag)) {
            throw new InvalidTag();
        }

        if (!preg_match('/^[0-9]+$/', (string) $post_id)) {
            throw new InvalidTag();
        }

        // Непубличная доска — nsfw, публичная — sfw
        $rating = $is_public ? Rating::sfw : Rating::nsfw;

        return [
            self::POST_TAG_PREFIX . $post_id,
            self::BOARD_TAG_PREFIX . $board_tag,
            self::RATING_TAG_PREFIX . $rating->value,
        ];
    }

    /**
     * Проставить файлу системные теги поста: пост, доска, рейтинг.
     *
     * @throws InvalidTag Если тег доски или идентификатор поста не соответствуют маске
     */
    public function tagFileFromPost(string $filename, int $post_id, string $board_tag, bool $is_public): void
    {
        foreach ($this->postTags($post_id, $board_tag, $is_public) as $tag) {
            $this->file_meta_repository->addTagLink($filename, $tag);
        }
    }

    /**
     * Метаданные файла для пакетного заполнения: размер, хеш содержимого
     * и системный тег типа. Расчёт только — запись выполняется отдельно,
     * пачкой (FileMetaRepository::saveMetaBatch): хеширование содержимого —
     * самая дорогая часть обхода, её нельзя прерывать запросом к базе
     * на каждом файле.
     *
     * Форма результата совместима с FileMetaRepository::saveMetaBatch:
     * массив собирается по имени файла и передаётся пачкой.
     *
     * @param string $filename Имя файла в директории хранилища
     *
     * @return array{size: int, hash: string, tags: string[]}
     *
     * @throws FileNotUploaded если файл недоступен для чтения
     * @throws FileUnsupportedMimetype если MIME не поддерживается
     */
    public function readFileMeta(string $filename): array
    {
        $filepath = $this->files_dir . $filename;
        $mimetype = $this->extractMimetype($filepath);

        $size = filesize($filepath);
        $hash = hash_file('sha256', $filepath);

        if ($size === false || $hash === false) {
            throw new FileNotUploaded();
        }

        return [
            'size' => $size,
            'hash' => $hash,
            'tags' => [self::TYPE_TAG_PREFIX . $mimetype->value],
        ];
    }

    /**
     * Системный тег ориентации файла для сортировки медиа-файлов:
     * orientation:horizontal (шире высоты), orientation:vertical (выше ширины),
     * orientation:universal (квадратный или ориентация неизвестна — видео
     * без видеопотока, повреждённый файл).
     *
     * Предназначена для консольных команд (в том числе массового обхода
     * files:backfill-meta): размеры изображений читаются из заголовка
     * (getimagesize), видео — зондируются ffprobe; содержимое файла
     * не читается, обход остаётся дешёвым.
     *
     * @param string $filename Имя файла в директории хранилища
     *
     * @return string Полный тег: orientation:<horizontal|vertical|universal>
     */
    public function orientationTag(string $filename): string
    {
        return self::ORIENTATION_TAG_PREFIX . $this->detectOrientation($this->files_dir . $filename)->value;
    }

    /**
     * Системный тег типа файла (type:<mime>): MIME определяется по
     * сигнатуре заголовка (MimetypeExtractor), содержимое не читается —
     * расчёт дешёвый. Предназначена для массового обхода
     * files:backfill-meta: тег типа проставляется всем файлам, включая
     * уже описанные в базе, — задача может запускаться повторно, например
     * после появления нового тега, применяемого ко всем файлам.
     *
     * @param string $filename Имя файла в директории хранилища
     *
     * @return string Полный тег: type:<image|video>
     *
     * @throws FileUnsupportedMimetype если MIME не поддерживается
     */
    public function typeTag(string $filename): string
    {
        return self::TYPE_TAG_PREFIX . $this->extractMimetype($this->files_dir . $filename)->value;
    }

    public function deleteFile(string $filename): void
    {
        $this->file_meta_repository->deleteMeta($filename);

        $filepath = $this->files_dir . $filename;

        // Файл и его миниатюра (имя миниатюры знает FilePath)
        foreach ([$filepath, $this->files_dir . FilePath::thumbnailName($filename)] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Mimetype файла или исключение, если формат не поддерживается.
     */
    private function extractMimetype(string $filepath): Filetype
    {
        $mimetype = $this->mimetype_extractor->extract($filepath);

        if ($mimetype == Filetype::unsupported) {
            throw new FileUnsupportedMimetype();
        }

        return $mimetype;
    }

    /**
     * Стороны изображения не больше ImageThumbnailer::MAX_SIDE. Проверка
     * до переноса файла на диск: getimagesize читает только заголовок,
     * декодирования нет. Непрочитаемый заголовок (getimagesize === false)
     * здесь не отбивается — файл отклонят последующие стадии обработки
     * (декодирование ImageMagick, обход CLI).
     */
    private function assertImageDimensions(string $filepath): void
    {
        // @ — предупреждение getimagesize о не-изображении подавляется:
        // до этого места доходят только подтверждённые изображения
        $dimensions = @getimagesize($filepath);

        if ($dimensions !== false
            && ((int) $dimensions[0] > ImageThumbnailer::MAX_SIDE
                || (int) $dimensions[1] > ImageThumbnailer::MAX_SIDE)) {
            throw new FileTooLarge();
        }
    }

    /**
     * Нормализовать пользовательский тег: префикс user: опционален —
     * всегда проставляется автоматически; содержимое ограничено 255 символами
     * (префикс в лимит не входит).
     */
    private function normalizeUserTag(string $tag): string
    {
        if (str_starts_with($tag, self::USER_TAG_PREFIX)) {
            $tag = mb_substr($tag, mb_strlen(self::USER_TAG_PREFIX));
        }

        $content = trim($tag);

        if ($content === '' || mb_strlen($content) > self::MAX_TAG_CONTENT_LENGTH) {
            throw new InvalidTag();
        }

        return self::USER_TAG_PREFIX . $content;
    }

    /**
     * Разобрать строку поиска по тегам: 'user:катя,!type:video' → [[user:катя], [type:video]].
     * Пустые элементы пропускаются, дубликаты схлопываются.
     *
     * @return array{0: string[], 1: string[]} Включаемые и исключаемые теги
     *
     * @throws InvalidTag
     */
    private function parseSearchTags(string $tags_query): array
    {
        /** @var string[] $include */
        $include = [];
        /** @var string[] $exclude */
        $exclude = [];

        foreach (explode(',', $tags_query) as $item) {
            $item = trim($item);

            if ($item === '') {
                continue;
            }

            // Исключение — один leading '!'; последующие '!' уже часть тега
            $is_exclude = str_starts_with($item, '!');
            $tag = $is_exclude ? substr($item, 1) : $item;

            $tag = $this->validateSearchTag($tag);

            if ($is_exclude) {
                $exclude[] = $tag;
            } else {
                $include[] = $tag;
            }
        }

        return [
            array_values(array_unique($include)),
            array_values(array_unique($exclude))
        ];
    }

    /**
     * Тег поиска проверяется на пустоту и лимит длины колонки tags.name;
     * содержимое используется как есть.
     *
     * @throws InvalidTag
     */
    private function validateSearchTag(string $tag): string
    {
        if ($tag === '' || mb_strlen($tag) > self::MAX_TAG_NAME_LENGTH) {
            throw new InvalidTag();
        }

        return $tag;
    }

    /**
     * Ориентация по размерам файла. Изображения (включая GIF — они
     * Filetype::video в типологии проекта) — getimagesize читает только
     * заголовок, внешний инструмент не нужен. Видеоформаты (webm, mp4, mov)
     * — зондируются ffprobe. Размеры недоступны (нет видеопотока,
     * повреждённый файл) — universal.
     */
    private function detectOrientation(string $filepath): Orientation
    {
        // @ — предупреждение getimagesize о не-изображении подавляется:
        // это нормальный случай (видеоформат), а не ошибка чтения
        $dimensions = @getimagesize($filepath);

        if ($dimensions !== false) {
            return $this->orientationByDimensions((int) $dimensions[0], (int) $dimensions[1]);
        }

        $dimensions = $this->video_probe->probe($filepath);

        if ($dimensions === false) {
            return Orientation::universal;
        }

        return $this->orientationByDimensions($dimensions[0], $dimensions[1]);
    }

    private function orientationByDimensions(int $width, int $height): Orientation
    {
        return match (true) {
            $width > $height  => Orientation::horizontal,
            $height > $width  => Orientation::vertical,
            default           => Orientation::universal
        };
    }
}
