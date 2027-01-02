<?php

namespace IH\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use IH\Services\Files;
use Symfony\Component\Console\Input\InputArgument;

final class RebuildThumbnails extends Command
{
    public function __construct(
        private Files $files_service
    ) {
        parent::__construct();
    }

    public function configure(): void
    {
        $this
            ->setName('files:rebuild-thumbnails')
            ->setDescription('Регенирирует миниатюры файлов')
            ->addArgument('latest_number', InputArgument::OPTIONAL, 'Смещение в списке для повторных запусков');
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->info('Пройдусь по всем файлам и регенирирую для них миниатюры');

        // Источник — директория файлов, а не база: её состояние может
        // расходиться с БД (например, после восстановления из бекапа)
        /** @var string[] $names */
        $names = $this->files_service->getDirectoryFileNames();

        $count = sizeof($names);

        // Смещение в списке для повторных запусков: обрабатываем последние N файлов
        $latest_number = (int) $input->getArgument('latest_number');
        $from_offset   = $latest_number > 0 ? max(0, $count - $latest_number) : 0;

        for ($i = $from_offset; $i < $count; ++$i) {
            $name = $names[$i];

            $io->info('Получен файл: ' . $name);

            try {
                $this->files_service->rebuildThumbnailFile($name);

                $io->info('Миниатюра успешно регенерирована');
            } catch (\Throwable $e) {
                $io->error('Ошибка при регенерации миниатюры: ' . $e::class . ': ' . $e->getMessage());

                return Command::FAILURE;
            }

            $io->info('Осталось ' . ($count - ($i + 1)));
        }

        $io->success('Все миниатюры успешно регенерированы');

        return Command::SUCCESS;
    }
}
