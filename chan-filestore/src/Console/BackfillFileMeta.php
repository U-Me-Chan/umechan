<?php

namespace IH\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Input\InputOption;
use IH\Services\Files;
use IH\FileRepository;
use IH\FileMetaRepository;
use IH\Exceptions\InvalidTag;
use IH\Utils\WorkerShard;

final class BackfillFileMeta extends Command
{
    // Прогресс сообщается не на каждый файл, а через каждые N: вывод
    // каждой строки через docker exec — заметная часть накладных расходов
    // обхода на десятках тысяч файлов
    private const PROGRESS_INTERVAL = 500;

    public function __construct(
        private Files $files_service,
        private FileRepository $file_repository,
        private FileMetaRepository $file_meta_repository
    ) {
        parent::__construct();
    }

    public function configure(): void
    {
        $this
            ->setName('files:backfill-meta')
            ->setDescription('Заполняет метаданные файлов (размер, хеш, системные теги) и проставляет теги постов, досок, рейтингов и ориентации файлов')
            ->addOption('workers', null, InputOption::VALUE_REQUIRED, 'Общее число воркеров обхода', 1)
            ->addOption('worker', null, InputOption::VALUE_REQUIRED, 'Номер воркера, от нуля', 0);
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $workers = max(1, (int) $input->getOption('workers'));
        $worker  = (int) $input->getOption('worker');

        if ($worker < 0 || $worker >= $workers) {
            $io->error(sprintf(
                'Номер воркера %d вне диапазона: воркеры нумеруются от нуля до %d',
                $worker,
                $workers - 1
            ));

            return Command::FAILURE;
        }

        $io->info(sprintf('Заполняю метаданные файлов: воркер %d из %d', $worker + 1, $workers));

        // Источник — директория файлов, а не база: её состояние может
        // расходиться с БД (например, после восстановления из бекапа)
        /** @var string[] $names */
        $names = $this->files_service->getDirectoryFileNames();

        // Доля файлов этого воркера: остальные обрабатывают другие воркеры
        $names = WorkerShard::slice($names, $worker, $workers);

        $count = sizeof($names);

        if ($count === 0) {
            $io->info('Файлов для этого воркера нет');

            return Command::SUCCESS;
        }

        // Карта «имя файла → посты» строится одним проходом по posts:
        // поиск по LIKE «%имя%» для каждого файла — полный скан таблицы
        // posts на каждый файл
        /** @var array<string, list<array{id: int|string, tag: string, is_public: string}>> $posts_map */
        $posts_map = $this->file_repository->findPostsForFiles($names);

        // Файлы, уже описанные в базе, не пересчитываем size/hash: хеширование
        // содержимого — самая дорогая часть обхода, при готовых метаданных
        // повторный расчёт не нужен. Но и такие файлы не игнорируются: задачу
        // можно запускать повторно — например, после добавления нового тега,
        // применяемого ко всем файлам (ориентация, теги постов) — поэтому
        // системные теги проставляются всем файлам без исключения
        /** @var array<string, true> $existing */
        $existing = array_flip($this->file_meta_repository->findExistingNames($names));

        /** @var array<string, array{size: int, hash: string, tags: string[]}> $metas */
        $metas = [];
        $failed = 0;

        foreach ($names as $index => $name) {
            if (isset($existing[$name])) {
                continue;
            }

            try {
                $metas[$name] = $this->files_service->readFileMeta($name);
            } catch (\Throwable $e) {
                ++$failed;
                $io->error("Файл {$name}: ошибка — " . $e::class . ': ' . $e->getMessage());
            }

            if ($index % self::PROGRESS_INTERVAL === 0) {
                $io->info(sprintf('Обработано %d из %d файлов, ошибок: %d', $index + 1, $count, $failed));
            }
        }

        // Пакетная запись: файлы и теги — мультистроковыми запросами пачками,
        // вместо запроса на каждый файл
        if ($metas !== []) {
            try {
                $this->file_meta_repository->saveMetaBatch($metas);
            } catch (\Throwable $e) {
                $io->error('Пакетная запись метаданных: ' . $e::class . ': ' . $e->getMessage());
            }
        }

        // Системный тег ориентации: горизонтальная, вертикальная, универсальная
        // (квадратная или видео с неизвестной ориентацией). Проставляется всем
        // файлам, а не только с готовыми метаданными — тег мог появиться позже
        // метаданных. Размеры читаются из заголовка (getimagesize) — обход
        // остаётся дешёвым
        /** @var array<string, string[]> $name_tags */
        $name_tags = [];

        foreach ($names as $name) {
            // Тег типа: у новых файлов он приходит из readFileMeta (записывается
            // вместе с метаданными), у файлов с готовыми метаданными — считается
            // здесь по сигнатуре заголовка, без хеширования содержимого
            if (isset($existing[$name])) {
                try {
                    $name_tags[$name][] = $this->files_service->typeTag($name);
                } catch (\Throwable $e) {
                    ++$failed;
                    $io->error("Файл {$name}: тег типа — ошибка — " . $e::class . ': ' . $e->getMessage());
                }
            }

            $name_tags[$name][] = $this->files_service->orientationTag($name);
        }

        // Системные теги поста: пост, доска, рейтинг (непубличная доска — nsfw).
        // Проставляются и для файлов с готовыми метаданными — теги постов
        // могли появиться позже метаданных
        foreach ($posts_map as $name => $posts) {
            foreach ($posts as $post) {
                try {
                    $tags = $this->files_service->postTags(
                        (int) $post['id'],
                        $post['tag'],
                        $post['is_public'] === 'yes'
                    );
                } catch (InvalidTag $e) {
                    ++$failed;
                    $io->error("Файл {$name}: теги поста #{$post['id']} отклонены — " . $e::class);

                    continue;
                }

                foreach ($tags as $tag) {
                    $name_tags[$name][] = $tag;
                }
            }
        }

        // Пакетная простановка тегов одной пачкой; addTagLinksBatch сам
        // пропускает пустой список
        try {
            $this->file_meta_repository->addTagLinksBatch($name_tags);
        } catch (\Throwable $e) {
            $io->error('Пакетная простановка тегов: ' . $e::class . ': ' . $e->getMessage());
        }

        if ($failed > 0) {
            $io->warning("Ошибок при обходе: {$failed}");
        }

        $io->success(sprintf(
            'Обход завершён: файлов %d, метаданных записано %d, ошибок %d',
            $count,
            sizeof($metas),
            $failed
        ));

        return Command::SUCCESS;
    }
}
