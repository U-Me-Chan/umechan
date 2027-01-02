<?php

use IH\Utils\DirectoryIterator;
use PHPUnit\Framework\TestCase;

class DirectoryIteratorTest extends TestCase
{
    private DirectoryIterator $iterator;

    public function setUp(): void
    {
        $this->iterator = new DirectoryIterator(__DIR__ . DIRECTORY_SEPARATOR . '[{DirectoryIteratorTest}]*', GLOB_BRACE);
    }

    public function testCount(): void
    {
        $this->assertEquals(1, $this->iterator->count());
    }

    public function testCurrent(): void
    {
        $this->assertInstanceOf(SplFileInfo::class, $this->iterator->current());
        $this->assertEquals(__FILE__, $this->iterator->current()->getPathname());
    }

    public function testNext(): void
    {
        $this->iterator->next();

        $this->expectException(RuntimeException::class);

        $this->iterator->current();
    }

    /**
     * Конструктор не сканирует директорию: glob() откладывается до первого
     * обращения. Доказательство — анонимный наследник считает создания
     * GlobIterator: после создания обходов нет, после первого чтения — ровно один.
     */
    public function testConstructionDoesNotScanDirectory(): void
    {
        $dir = $this->tempDirWithFiles(2000);

        try {
            $iterator = new class($dir . '/*') extends DirectoryIterator {
                public int $creations = 0;

                protected function createIterator(string $pattern): GlobIterator
                {
                    $this->creations++;

                    return parent::createIterator($pattern);
                }
            };

            // Создание на каждый HTTP-запрос не делает glob() всего каталога
            $this->assertSame(0, $iterator->creations);

            $files = $iterator->getSlice(0, PHP_INT_MAX);

            // Обход состоялся и отдал все файлы — ленивость не меняет результат
            $this->assertSame(1, $iterator->creations);
            $this->assertCount(2000, $files);
        } finally {
            $this->removeTempDir($dir);
        }
    }

    /**
     * Замер полезности: создание обёртки (то, что index.php делал на каждый
     * HTTP-запрос) должно быть на порядок дешевле жадного glob() того же
     * каталога — old-реализация платила полную стоимость скана на запрос.
     */
    public function testConstructionIsCheaperThanEagerScan(): void
    {
        $dir = $this->tempDirWithFiles(2000);
        $pattern = $dir . '/*';

        try {
            // Прогрев: загрузка классов не должна попадать в замер
            new DirectoryIterator($pattern);
            new GlobIterator($pattern, FilesystemIterator::CURRENT_AS_FILEINFO | FilesystemIterator::SKIP_DOTS);

            $t0 = hrtime(true);
            new GlobIterator($pattern, FilesystemIterator::CURRENT_AS_FILEINFO | FilesystemIterator::SKIP_DOTS);
            $eager_ns = hrtime(true) - $t0;

            $t0 = hrtime(true);
            new DirectoryIterator($pattern);
            $lazy_ns = hrtime(true) - $t0;

            // Жадный скан 2000 файлов — миллисекунды; ленивый конструктор
            // (сохранение паттерна) — микросекунды. Девятикратный запас
            // покрывает шум машины; фактическая разница — сотни раз
            $this->assertLessThan($eager_ns / 10, $lazy_ns);
        } finally {
            $this->removeTempDir($dir);
        }
    }

    /**
     * Временная директория с $count пустыми файлами.
     */
    private function tempDirWithFiles(int $count): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dir-iterator-test-' . uniqid();
        mkdir($dir);

        for ($i = 0; $i < $count; $i++) {
            touch(sprintf('%s/file-%04d.dat', $dir, $i));
        }

        return $dir;
    }

    private function removeTempDir(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($dir);
    }
}
