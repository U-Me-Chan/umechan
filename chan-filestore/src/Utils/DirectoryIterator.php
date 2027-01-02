<?php

namespace IH\Utils;

use FilesystemIterator;
use GlobIterator;
use LimitIterator;
use RuntimeException;

/**
 * Ленивый обход директории: glob() всего каталога выполняется при первом
 * обращении, а не при создании. Конструктор сохраняет только паттерн и
 * дёшев — объект можно безопасно создавать на каждый HTTP-запрос
 * (index.php создаёт его до разделения SAPI), хотя обход директории
 * нужен только консольным утилитам (Files::getDirectoryFileNames).
 *
 * Итератор отдаёт пути строк, а не SplFileInfo: объекты этого класса
 * в PHP 8.4+ занимают килобайты памяти каждый, и список обхода из них
 * на больших хранилищах выедает memory_limit ещё до всякой обработки.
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

    /**
     * Срез обхода: пути файлов строками (CURRENT_AS_PATHNAME).
     *
     * @return string[]
     */
    public function getSlice(int $offset, int $limit): array
    {
        $paths = [];

        /** @var string $path */
        foreach (new LimitIterator($this->iterator(), $offset, $limit) as $path) {
            $paths[] = $path;
        }

        return $paths;
    }

    public function rewind(): void
    {
        $this->iterator()->rewind();
    }

    public function count(): int
    {
        return $this->iterator()->count();
    }

    /**
     * Текущий путь; за концом обхода — RuntimeException (явный контракт
     * вместо внутренней прихоти итератора).
     */
    public function current(): string
    {
        $iterator = $this->iterator();

        if (!$iterator->valid()) {
            throw new RuntimeException('Итератор исчерпан');
        }

        return $iterator->current();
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
            FilesystemIterator::CURRENT_AS_PATHNAME | FilesystemIterator::SKIP_DOTS
        );
    }

    private function iterator(): GlobIterator
    {
        return $this->iterator ??= $this->createIterator($this->pattern);
    }
}
