<?php

namespace IH\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use IH\Services\Files;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use IH\Utils\WorkerShard;

final class RebuildThumbnails extends Command
{
    // Прогресс сообщается не на каждый файл, а через каждые N: вывод
    // каждой строки через docker exec — заметная часть накладных расходов
    // обхода на десятках тысяч файлов
    private const PROGRESS_INTERVAL = 500;

    public function __construct(
        private Files $files_service
    ) {
        parent::__construct();
    }

    public function configure(): void
    {
        $this
            ->setName('files:rebuild-thumbnails')
            ->setDescription('Регенерирует миниатюры файлов')
            ->addArgument('latest_number', InputArgument::OPTIONAL, 'Смещение в списке для повторных запусков')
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

        $io->info(sprintf('Регенерирую миниатюры файлов: воркер %d из %d', $worker + 1, $workers));

        // Источник — директория файлов, а не база: её состояние может
        // расходиться с БД (например, после восстановления из бекапа)
        /** @var string[] $names */
        $names = $this->files_service->getDirectoryFileNames();

        // Смещение в списке для повторных запусков: обрабатываем последние N файлов
        $latest_number = (int) $input->getArgument('latest_number');

        if ($latest_number > 0) {
            $names = array_slice($names, max(0, sizeof($names) - $latest_number));
        }

        // Доля файлов этого воркера: остальные обрабатывают другие воркеры.
        // Пропуска существующих миниатюр нет — задача может запускаться
        // для обновления миниатюр всех файлов
        $names = WorkerShard::slice($names, $worker, $workers);

        $count = sizeof($names);

        if ($count === 0) {
            $io->info('Файлов для этого воркера нет');

            return Command::SUCCESS;
        }

        // Ошибка одного файла больше не обрывает весь обход: остальные
        // файлы воркера обрабатываются, а код возврата всё равно
        // остаётся FAILURE при наличии ошибок
        $failed = 0;

        foreach ($names as $index => $name) {
            try {
                $this->files_service->rebuildThumbnailFile($name);
            } catch (\Throwable $e) {
                ++$failed;
                $io->error("Файл {$name}: ошибка — " . $e::class . ': ' . $e->getMessage());
            }

            if ($index % self::PROGRESS_INTERVAL === 0) {
                $io->info(sprintf('Обработано %d из %d файлов, ошибок: %d', $index + 1, $count, $failed));
            }
        }

        if ($failed > 0) {
            $io->warning(sprintf('Ошибок при регенерации миниатюр: %d', $failed));

            return Command::FAILURE;
        }

        $io->success(sprintf('Все миниатюры регенерированы: файлов %d', $count));

        return Command::SUCCESS;
    }
}
