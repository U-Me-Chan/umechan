<?php

namespace IH\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use IH\Services\Files;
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

        // Источник — директория файлов, а не база: её состояние может
        // расходиться с БД (например, после восстановления из бекапа)
        /** @var string[] $names */
        $names = $this->files_service->getDirectoryFileNames();

        $count  = sizeof($names);
        $failed = 0;

        for ($i = 0; $i < $count; ++$i) {
            $name = $names[$i];

            try {
                if ($this->files_service->backfillFileMeta($name)) {
                    $io->info("Файл {$name}: метаданные записаны");
                } else {
                    $io->info("Файл {$name}: метаданные уже существуют");
                }

                // Системные теги поста: пост, доска, рейтинг (непубличная доска — nsfw)
                foreach ($this->file_repository->findPostsForFile($name) as $post) {
                    $this->files_service->tagFileFromPost(
                        $name,
                        (int) $post['id'],
                        $post['tag'],
                        $post['is_public'] === 'yes'
                    );

                    $io->info("Файл {$name}: применены теги поста #{$post['id']} с доски {$post['tag']}");
                }
            } catch (\Throwable $e) {
                ++$failed;
                $io->error("Файл {$name}: ошибка — " . $e::class . ': ' . $e->getMessage());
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
