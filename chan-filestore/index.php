<?php

use IH\Console\RebuildThumbnails;
use IH\Console\BackfillFileMeta;
use Symfony\Component\Console\Application;
use Medoo\Medoo;
use Rweb\App;
use Rweb\Middlewares\Router;
use Symfony\Component\HttpFoundation\Request;
use IH\Controllers\UploadFile;
use IH\Controllers\GetFilelist;
use IH\Controllers\DeleteFile;
use IH\Controllers\AddFileTag;
use IH\Controllers\RemoveFileTag;
use IH\Controllers\GetSupportedMimetypes;
use IH\Controllers\GetTagsList;
use IH\Controllers\SearchFilesByTags;
use IH\FileRepository;
use IH\FileMetaRepository;
use IH\Services\Files;
use IH\Services\MimetypeExtractors\FinfoMimetypeExtractor;
use IH\Services\ThumbnailCreator;
use IH\Services\Thumbnailers\ImageThumbnailer;
use IH\Services\Thumbnailers\VideoThumbnailer;
use IH\Services\VideoProbes\FFprobeVideoProbe;
use IH\Utils\DirectoryIterator;

require "vendor/autoload.php";

$app = App::create();

$db = new Medoo([
    'database_type' => 'mysql',
    'database_name' => $_ENV['MYSQL_DATABASE'],
    'server'        => $_ENV['MYSQL_HOSTNAME'],
    'username'      => $_ENV['MYSQL_USERNAME'],
    'password'      => $_ENV['MYSQL_PASSWORD'],
    'charset'       => 'utf8mb4',
    'collation'     => 'utf8mb4_unicode_ci'
]);

$files_path = __DIR__ . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR;

$thumbnail_creator = new ThumbnailCreator();
$thumbnail_creator->register(new ImageThumbnailer($files_path));
$thumbnail_creator->register(new VideoThumbnailer($files_path));

$finfo_mimetype_extractor = new FinfoMimetypeExtractor();
// ffprobe добавлен в образ контейнера (images/chan-filestore/Dockerfile):
// размеры видео для тега ориентации
$video_probe = new FFprobeVideoProbe();
$file_meta_repository = new FileMetaRepository($db);

$file_repo = new FileRepository($db, $_ENV['STATIC_URL'], $file_meta_repository);

// Директория обходится только консольными утилитами: её состояние может
// расходиться с базой (например, после восстановления из бекапа). Служебные
// файлы (миниатюры thumb.*, удалённые deleted.*) исключает Files::getDirectoryFileNames.
// Обход ленивый: glob() выполняется при первом обращении, а не при создании,
// поэтому создание на каждый HTTP-запрос бесплатно
$directory_iterator = new DirectoryIterator($files_path . '*');

$files_service = new Files(
    $finfo_mimetype_extractor,
    $video_probe,
    $thumbnail_creator,
    $file_repo,
    $file_meta_repository,
    $directory_iterator,
    $_ENV['STATIC_URL'],
    $files_path
);

if (PHP_SAPI == 'cli') {
    // Фатальные ошибки CLI (например, исчерпание памяти при обходе
    // большого хранилища) должны быть видимы: в production-образе
    // display_errors глобально Off (закрыт для HTTP, см. историю),
    // и без него падение молчит — остаётся только ненулевой код возврата
    ini_set('display_errors', '1');

    $app = new Application('ChanFilestore');
    $app->addCommands([new RebuildThumbnails($files_service), new BackfillFileMeta($files_service, $file_repo, $file_meta_repository)]);

    exit($app->run());
}

/** @var Router */
$r = new Router();

$r->addRoute('GET', '/filestore/mimetypes', new GetSupportedMimetypes());
$r->addRoute('GET', '/filestore/tags', new GetTagsList($files_service));
$r->addRoute('GET', '/filestore/files/search', new SearchFilesByTags($files_service));
$r->addRoute('GET', '/filestore/files', new GetFilelist($files_service));
$r->addRoute('POST', '/filestore', new UploadFile($files_service));
$r->addRoute('DELETE', '/filestore/files/{id:[0-9a-z\.]+}', new DeleteFile($_ENV['ADMINISTRATOR_KEY'], $files_service));
$r->addRoute('POST', '/filestore/files/{id:[0-9a-z\.]+}/tags', new AddFileTag($files_service));
$r->addRoute('DELETE', '/filestore/files/{id:[0-9a-z\.]+}/tags', new RemoveFileTag($_ENV['ADMINISTRATOR_KEY'], $files_service));

$app->addMiddleware($r);

$app->run(Request::createFromGlobals());
