<?php

namespace IH\Console;

use IH\File;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use IH\Services\Files;
use IH\FileCollection;
use IH\FileRepository;

final class BackfillFileMeta extends Command
{
    public function __construct(
        private Files $files_service,
        private FileRepository $file_repository
    ) {
        parent::__construct();
    }

    public function configure(): void
    {
        $this
            ->setName('files:backfill-meta')
            ->setDescription('Заполняет метаданные файлов (размер, хеш, системные теги) и проставляет теги постов, досок и рейтингов');
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->info('Пройдусь по всем файлам и заполню для них метаданные');

        /** @var FileCollection */
        $files_collection = $this->files_service->getFileList(0, 1);

        $count = $files_collection->count;
        $failed = 0;

        for ($i = 0; $i < $count; $i++) {
            $files_collection = $this->files_service->getFileList($i, 1);

            /** @var File */
            $file = current($files_collection->files);

            try {
                if ($this->files_service->backfillFileMeta($file)) {
                    $io->info("Файл {$file->name}: метаданные записаны");
                } else {
                    $io->info("Файл {$file->name}: метаданные уже существуют");
                }

                // Системные теги поста: пост, доска, рейтинг (непубличная доска — nsfw)
                foreach ($this->file_repository->findPostsForFile($file->name) as $post) {
                    $this->files_service->tagFileFromPost(
                        $file->name,
                        (int) $post['id'],
                        $post['tag'],
                        $post['is_public'] === 'yes'
                    );

                    $io->info("Файл {$file->name}: применены теги поста #{$post['id']} с доски {$post['tag']}");
                }
            } catch (\Throwable $e) {
                ++$failed;
                $io->error("Файл {$file->name}: ошибка — " . $e::class . ': ' . $e->getMessage());
            }

            $io->info('Осталось ' . ($count - ($i + 1)));
        }

        if ($failed > 0) {
            $io->warning("Ошибок при заполнении метаданных: {$failed}");
        }

        $io->success('Обход файлов завершён');

        return Command::SUCCESS;
    }
}
