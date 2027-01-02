<?php

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use IH\Enums\Filetype;
use IH\Exceptions\FileDuplicate;
use IH\Exceptions\FileMetaNotFound;
use IH\Exceptions\FileUnsupportedMimetype;
use IH\Exceptions\InvalidTag;
use IH\File;
use IH\FileCollection;
use IH\FileMetaRepository;
use IH\FileRepository;
use IH\Services\Files;
use IH\Services\MimetypeExtractors\FinfoMimetypeExtractor;
use IH\Services\ThumbnailCreator;
use IH\Utils\DirectoryIterator;
use IH\Utils\FilePath;

class FilesTest extends TestCase
{
    private const STATIC_URL = 'https://domain.tld/files';

    private MockObject|FinfoMimetypeExtractor $finfo_mimetype_extractor;
    private MockObject|ThumbnailCreator $thumbnail_creator;
    private MockObject|FileRepository $file_repository;
    private MockObject|FileMetaRepository $file_meta_repository;
    private MockObject|DirectoryIterator $directory_iterator;

    private Files $files_service;

    public function setUp(): void
    {
        /** @var MockObject|FinfoMimetypeExtractor */
        $this->finfo_mimetype_extractor = $this->createMock(FinfoMimetypeExtractor::class);

        /** @var MockObject|ThumbnailCreator */
        $this->thumbnail_creator = $this->createMock(ThumbnailCreator::class);

        /** @var MockObject|FileRepository */
        $this->file_repository = $this->createMock(FileRepository::class);

        /** @var MockObject|FileMetaRepository */
        $this->file_meta_repository = $this->createMock(FileMetaRepository::class);

        /** @var MockObject|DirectoryIterator */
        $this->directory_iterator = $this->createMock(DirectoryIterator::class);

        $this->files_service = new Files(
            $this->finfo_mimetype_extractor,
            $this->thumbnail_creator,
            $this->file_repository,
            $this->file_meta_repository,
            $this->directory_iterator,
            self::STATIC_URL,
            '/tmp/'
        );
    }

    public function testGetFileList(): void
    {
        $this->file_repository->method('findMany')->willReturn(new FileCollection([], 0));

        $this->assertInstanceOf(FileCollection::class, $this->files_service->getFileList());
    }

    public function testGetDirectoryFileNames(): void
    {
        /** @var MockObject|\SplFileInfo */
        $file_jpeg = $this->createMock(\SplFileInfo::class);
        $file_jpeg->method('getBasename')->willReturn('1q2w3e4r.jpeg');

        /** @var MockObject|\SplFileInfo */
        $file_webm = $this->createMock(\SplFileInfo::class);
        $file_webm->method('getBasename')->willReturn('a1q2w3e4r.webm');

        /** @var MockObject|\SplFileInfo */
        $thumb = $this->createMock(\SplFileInfo::class);
        $thumb->method('getBasename')->willReturn('thumb.1q2w3e4r.jpeg');

        /** @var MockObject|\SplFileInfo */
        $deleted = $this->createMock(\SplFileInfo::class);
        $deleted->method('getBasename')->willReturn('deleted.x.jpeg');

        $this->directory_iterator->method('getSlice')
            ->with(0, PHP_INT_MAX)
            ->willReturn([$file_jpeg, $thumb, $deleted, $file_webm]);

        // Служебные файлы (миниатюры и удалённые) исключены, имена отсортированы
        $this->assertSame(['1q2w3e4r.jpeg', 'a1q2w3e4r.webm'], $this->files_service->getDirectoryFileNames());
    }

    public function testUploadUnsupportedFile(): void
    {
        $this->finfo_mimetype_extractor->method('extract')->willReturn(Filetype::unsupported);

        /** @var MockObject|UploadedFile */
        $file = $this->createMock(UploadedFile::class);

        $this->expectException(FileUnsupportedMimetype::class);

        $this->files_service->uploadFile($file);
    }

    public function testUploadFileWithDuplicateHashIsRejected(): void
    {
        $this->finfo_mimetype_extractor->method('extract')->willReturn(Filetype::image);

        /** @var MockObject|UploadedFile */
        $file = $this->createMock(UploadedFile::class);
        $file->method('getRealPath')->willReturn('/dev/null');

        // Файл с таким содержимым уже есть в базе
        $this->file_meta_repository->method('hasHash')->with(hash('sha256', ''))->willReturn(true);

        // Отбито до переноса: на диск ничего не пишем, метаданные не сохраняем
        $file->expects($this->never())->method('move');
        $this->thumbnail_creator->expects($this->never())->method('execute');
        $this->file_meta_repository->expects($this->never())->method('saveMeta');

        $this->expectException(FileDuplicate::class);

        $this->files_service->uploadFile($file);
    }

    public function testUploadFileSavesMeta(): void
    {
        $this->finfo_mimetype_extractor->method('extract')->willReturn(Filetype::image);

        /** @var MockObject|UploadedFile */
        $file = $this->createMock(UploadedFile::class);

        // Временный файл с содержимым: move() переносит именно его,
        // поэтому хеш до и после переноса одинаковый
        $content = 'test content';
        $temp_path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($temp_path, $content);

        $file->method('getRealPath')->willReturn($temp_path);
        $file->method('getClientOriginalExtension')->willReturn('jpeg');

        $uploaded_path = null;

        $file->method('move')->willReturnCallback(function (string $dir, string $name) use (&$uploaded_path, $temp_path): void {
            $uploaded_path = $dir . $name;
            rename($temp_path, $uploaded_path);
        });

        $this->thumbnail_creator->method('execute')->willReturnCallback(
            static fn(Filetype $mimetype, string $filename): array => [$filename, 'thumb.' . $filename]
        );

        $this->file_meta_repository->expects($this->once())
            ->method('saveMeta')
            ->willReturnCallback(function (string $name, int $size, string $hash, array $tags) use ($content) {
                $this->assertMatchesRegularExpression('/^[0-9a-z]+\.jpeg$/', $name);
                $this->assertEquals(strlen($content), $size);
                $this->assertEquals(hash('sha256', $content), $hash);
                $this->assertEquals(['type:image'], $tags);
            });

        try {
            $file_result = $this->files_service->uploadFile($file);

            $this->assertEquals(self::STATIC_URL . '/' . $file_result->name, $file_result->original);
        } finally {
            if ($uploaded_path !== null) {
                unlink($uploaded_path);
            }

            if (is_file($temp_path)) {
                unlink($temp_path);
            }
        }
    }

    public function testAddUserTagWithWhitespaceContent(): void
    {
        $this->expectException(InvalidTag::class);

        $this->files_service->addUserTag('1q2w.jpeg', '   ');
    }

    public function testAddUserTagWithoutPrefixAddsIt(): void
    {
        $this->file_meta_repository->expects($this->once())
            ->method('addTagLink')
            ->with('1q2w.jpeg', 'user:катя');

        $this->file_meta_repository->method('getTags')->willReturn(['type:image', 'user:катя']);

        $tags = $this->files_service->addUserTag('1q2w.jpeg', 'катя');

        $this->assertEquals(['type:image', 'user:катя'], $tags);
    }

    public function testAddUserTagWithEmptyContent(): void
    {
        $this->expectException(InvalidTag::class);

        $this->files_service->addUserTag('1q2w.jpeg', 'user:');
    }

    public function testAddUserTagWithTooLongContent(): void
    {
        $this->expectException(InvalidTag::class);

        // 255 символов — лимит на содержимое, префикс не считается; 256 — уже перебор
        $this->files_service->addUserTag('1q2w.jpeg', 'user:' . str_repeat('я', 256));
    }

    public function testAddUserTagNormalizesAndReturnsTags(): void
    {
        $this->file_meta_repository->expects($this->once())
            ->method('addTagLink')
            ->with('1q2w.jpeg', 'user:катя');

        $this->file_meta_repository->method('getTags')->willReturn(['type:image', 'user:катя']);

        $tags = $this->files_service->addUserTag('1q2w.jpeg', 'user:  катя  ');

        $this->assertEquals(['type:image', 'user:катя'], $tags);
    }

    public function testAddUserTagOnFileWithoutMeta(): void
    {
        $this->file_meta_repository->method('addTagLink')->willThrowException(new FileMetaNotFound());

        $this->expectException(FileMetaNotFound::class);

        $this->files_service->addUserTag('1q2w.jpeg', 'user:катя');
    }

    public function testRemoveUserTag(): void
    {
        $this->file_meta_repository->expects($this->once())
            ->method('removeTagLink')
            ->with('1q2w.jpeg', 'user:катя');

        $this->file_meta_repository->method('getTags')->willReturn(['type:image']);

        $tags = $this->files_service->removeUserTag('1q2w.jpeg', 'user:катя');

        $this->assertEquals(['type:image'], $tags);
    }

    public function testRemoveTagWithoutPrefixTargetsUserNamespace(): void
    {
        // Системные теги через API недостижимы: любой тег уходит в user:-пространство
        $this->file_meta_repository->expects($this->once())
            ->method('removeTagLink')
            ->with('1q2w.jpeg', 'user:image');

        $this->file_meta_repository->method('getTags')->willReturn(['type:image']);

        $tags = $this->files_service->removeUserTag('1q2w.jpeg', 'image');

        $this->assertEquals(['type:image'], $tags);
    }

    public function testTagFileFromPostAppliesPostBoardAndRatingTags(): void
    {
        $linked = [];

        $this->file_meta_repository->expects($this->exactly(3))
            ->method('addTagLink')
            ->willReturnCallback(function (string $name, string $tag) use (&$linked): void {
                $this->assertSame('1q2w.jpeg', $name);

                $linked[] = $tag;
            });

        // Непубличная доска — nsfw
        $this->files_service->tagFileFromPost('1q2w.jpeg', 1234567890123456, 'gdn', false);

        $this->assertSame(['post:1234567890123456', 'board:gdn', 'rating:nsfw'], $linked);
    }

    public function testTagFileFromPostWithPublicBoardAddsSfwRating(): void
    {
        $linked = [];

        $this->file_meta_repository->method('addTagLink')
            ->willReturnCallback(function (string $name, string $tag) use (&$linked): void {
                $linked[] = $tag;
            });

        $this->files_service->tagFileFromPost('1q2w.jpeg', 42, 'rnd', true);

        $this->assertContains('rating:sfw', $linked);
    }

    public function testTagFileFromPostWithInvalidBoardTag(): void
    {
        $this->file_meta_repository->expects($this->exactly(0))->method('addTagLink');

        $this->expectException(InvalidTag::class);

        $this->files_service->tagFileFromPost('1q2w.jpeg', 42, 'катя', false);
    }

    public function testTagFileFromPostWithNegativePostId(): void
    {
        $this->file_meta_repository->expects($this->exactly(0))->method('addTagLink');

        $this->expectException(InvalidTag::class);

        $this->files_service->tagFileFromPost('1q2w.jpeg', -1, 'gdn', false);
    }

    public function testBackfillSkipsExistingMeta(): void
    {
        $this->file_meta_repository->method('hasMeta')->willReturn(true);
        $this->file_meta_repository->expects($this->exactly(0))->method('saveMeta');

        $this->assertFalse($this->files_service->backfillFileMeta('1q2w3e4r.jpeg'));
    }

    public function testBackfillWritesMeta(): void
    {
        $filepath = '/tmp/1q2w3e4r.jpeg';
        $content = 'test content';
        file_put_contents($filepath, $content);

        try {
            $this->file_meta_repository->method('hasMeta')->willReturn(false);
            $this->finfo_mimetype_extractor->method('extract')->willReturn(Filetype::video);

            $this->file_meta_repository->expects($this->once())
                ->method('saveMeta')
                ->with(
                    '1q2w3e4r.jpeg',
                    strlen($content),
                    hash('sha256', $content),
                    ['type:video']
                );

            $this->assertTrue($this->files_service->backfillFileMeta('1q2w3e4r.jpeg'));
        } finally {
            unlink($filepath);
        }
    }

    public function testBackfillUnsupportedFile(): void
    {
        $filepath = '/tmp/1q2w3e4r.jpeg';
        file_put_contents($filepath, 'test content');

        try {
            $this->file_meta_repository->method('hasMeta')->willReturn(false);
            $this->finfo_mimetype_extractor->method('extract')->willReturn(Filetype::unsupported);

            $this->file_meta_repository->expects($this->exactly(0))->method('saveMeta');

            $this->expectException(FileUnsupportedMimetype::class);

            $this->files_service->backfillFileMeta('1q2w3e4r.jpeg');
        } finally {
            unlink($filepath);
        }
    }

    public function testDeleteFileRemovesMeta(): void
    {
        $this->file_meta_repository->expects($this->once())
            ->method('deleteMeta')
            ->with('1q2w3e4r.jpeg');

        // Файл и миниатюра удаляются с диска самим сервисом;
        // файла на диске нет — проверка, что несуществующие пути не мешают удалению метаданных
        $this->files_service->deleteFile('1q2w3e4r.jpeg');
    }

    public function testDeleteFileRemovesFileAndThumbnailFromDisk(): void
    {
        $filename = 'delete-me-' . uniqid() . '.webm';

        // Файл и миниатюра видео (thumb.*.jpeg) созданы на диске
        $filepath  = '/tmp/' . $filename;
        $thumbpath = FilePath::thumbnailName($filename);
        $full_thumbpath = '/tmp/' . $thumbpath;

        file_put_contents($filepath, 'x');
        file_put_contents($full_thumbpath, 'y');

        $this->file_meta_repository->method('deleteMeta');

        $this->files_service->deleteFile($filename);

        $this->assertFileDoesNotExist($filepath);
        $this->assertFileDoesNotExist($full_thumbpath);
    }

    public function testGetTagList(): void
    {
        $this->file_meta_repository->expects($this->once())
            ->method('getTagsList')
            ->with('')
            ->willReturn([['name' => 'type:image', 'file_count' => 10]]);

        $tags = $this->files_service->getTagList();

        $this->assertEquals([['name' => 'type:image', 'file_count' => 10]], $tags);
    }

    public function testGetTagListPassesSearchToRepository(): void
    {
        $this->file_meta_repository->expects($this->once())
            ->method('getTagsList')
            ->with('видео')
            ->willReturn([['name' => 'type:video', 'file_count' => 7]]);

        $tags = $this->files_service->getTagList('видео');

        $this->assertEquals([['name' => 'type:video', 'file_count' => 7]], $tags);
    }

    public function testSearchFilesParsesIncludeAndExclude(): void
    {
        // Теги используются как есть, пробелы вокруг элементов съедаются
        $this->file_repository->expects($this->once())
            ->method('searchByTags')
            ->with(['user:катя', 'type:image'], ['rating:nsfw'], 0, 20)
            ->willReturn(new FileCollection([], 0));

        $this->files_service->searchFiles('user:катя, type:image , !rating:nsfw');
    }

    public function testSearchFilesKeepsTagsAsIs(): void
    {
        // Системные префиксы и legacy-теги без префикса — без трансформаций
        $this->file_repository->expects($this->once())
            ->method('searchByTags')
            ->with(['type:image', 'board:gdn', 'post:42', 'rating:sfw', 'video'], [])
            ->willReturn(new FileCollection([], 0));

        $this->files_service->searchFiles('type:image,board:gdn,post:42,rating:sfw,video');
    }

    public function testSearchFilesDeduplicatesTags(): void
    {
        $this->file_repository->expects($this->once())
            ->method('searchByTags')
            ->with(['user:катя'], [])
            ->willReturn(new FileCollection([], 0));

        $this->files_service->searchFiles('user:катя,user:катя');
    }

    public function testSearchFilesWithExclusionOnly(): void
    {
        $this->file_repository->expects($this->once())
            ->method('searchByTags')
            ->with([], ['type:video'])
            ->willReturn(new FileCollection([], 0));

        $this->files_service->searchFiles('!type:video');
    }

    public function testSearchFilesPassesOffsetAndLimit(): void
    {
        $this->file_repository->expects($this->once())
            ->method('searchByTags')
            ->with(['user:катя'], [], 10, 5)
            ->willReturn(new FileCollection([], 0));

        $this->files_service->searchFiles('user:катя', 10, 5);
    }

    public function testSearchFilesWithoutTags(): void
    {
        $this->expectException(InvalidTag::class);

        $this->files_service->searchFiles('');
    }

    public function testSearchFilesWithEmptyItems(): void
    {
        $this->expectException(InvalidTag::class);

        $this->files_service->searchFiles(' , , ');
    }

    public function testSearchFilesWithTooLongTag(): void
    {
        $this->expectException(InvalidTag::class);

        // 261 символ — больше лимита колонки tags.name (260)
        $this->files_service->searchFiles(str_repeat('я', 261));
    }
}
