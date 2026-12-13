<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class V20251013201153 extends AbstractMigration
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
        if (!$this->hasTable('boards')) {
            $this->table('boards', ['collation' => 'utf8mb4_unicode_ci'])
                ->addColumn('tag', 'string', ['limit' => 100])
                ->addColumn('name', 'string', ['limit' => 255])
                ->addColumn('new_posts_count', 'integer', ['signed' => false, 'default' => 0])
                ->addColumn('threads_count', 'integer', ['signed' => false, 'default' => 0])
                ->create();
        }
    }
}
