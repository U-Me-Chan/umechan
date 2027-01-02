<?php

namespace IH\Utils;

use FilesystemIterator;
use GlobIterator;
use LimitIterator;
use SplFileInfo;

/**
 * Ленивый обход директории: glob() всего каталога выполняется при первом
 * обращении, а не при создании. Конструктор сохраняет только паттерн и
 * дёшев — объект можно безопасно создавать на каждый HTTP-запрос
 * (index.php создаёт его до разделения SAPI), хотя обход директории
 * нужен только консольным утилитам (Files::getDirectoryFileNames).
 */
class DirectoryIterator
{
    private string $pattern;
    private ?GlobIterator $iterator = null;

    public function __construct(
        string $pattern
    ) {
        $this->pattern = $pattern;
    }

    public function getSlice(int $offset, int $limit): array
    {
        $files = [];

        /** @var SplFileInfo  $file */
        foreach (new LimitIterator($this->iterator(), $offset, $limit) as $file) {
            $files[] = $file;
        }

        return $files;
    }

    public function rewind(): void
    {
        $this->iterator()->rewind();
    }

    public function count(): int
    {
        return $this->iterator()->count();
    }

    public function current(): SplFileInfo
    {
        return $this->iterator()->current();
    }

    public function next(): void
    {
        $this->iterator()->next();
    }

    /**
     * Создание GlobIterator — отдельный метод, чтобы тест мог
     * подсчитать количество обходов через наследование.
     */
    protected function createIterator(string $pattern): GlobIterator
    {
        return new GlobIterator(
            $pattern,
            FilesystemIterator::CURRENT_AS_FILEINFO | FilesystemIterator::SKIP_DOTS
        );
    }

    private function iterator(): GlobIterator
    {
        return $this->iterator ??= $this->createIterator($this->pattern);
    }
}
