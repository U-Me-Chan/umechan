<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class V20261231060539 extends AbstractMigration
{
    /**
     * Change Method.
     *
     * Write your reversible migrations using this method.
     *
     * More information on writing migrations is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-change-method
     *
     * Remember to call "create()" or "update()" and NOT "save()" when working
     * with the Table class.
     */
    public function change(): void
    {
        // Метаданные файлов: размер, хеш содержимого (для будущего детекта копий)
        if (!$this->hasTable('files')) {
            $this->table('files', ['collation' => 'utf8mb4_unicode_ci'])
                ->addColumn('name', 'string', ['limit' => 255])
                ->addColumn('size', 'biginteger', ['signed' => false])
                ->addColumn('hash', 'string', ['limit' => 64])
                ->addIndex(['name'], ['unique' => true])
                ->addIndex(['hash'])
                ->create();
        }

        // Теги: системные (без префикса) и пользовательские (со строковым префиксом 'user:').
        // 255 символов — лимит на содержимое пользовательского тега, префикс не считается,
        // поэтому в имени тега хранится полный вид: 'user:' (5 символов) + до 255 символов
        if (!$this->hasTable('tags')) {
            $this->table('tags', ['collation' => 'utf8mb4_unicode_ci'])
                ->addColumn('name', 'string', ['limit' => 260])
                ->addColumn('file_count', 'integer', ['signed' => false, 'default' => 0])
                ->addIndex(['name'], ['unique' => true])
                ->create();
        }

        // Нормализованная связь файл-тег (многие ко многим) для поиска по тегам
        if (!$this->hasTable('files_tags')) {
            $this->table('files_tags')
                ->addColumn('file_id', 'integer')
                ->addColumn('tag_id', 'integer')
                ->addForeignKey('file_id', 'files', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
                ->addForeignKey('tag_id', 'tags', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
                ->addIndex(['file_id', 'tag_id'], ['unique' => true])
                ->create();
        }
    }
}
