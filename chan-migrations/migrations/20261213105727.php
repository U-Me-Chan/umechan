<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class V20261213105727 extends AbstractMigration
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
        // Эмодзи требуют utf8mb4; таблица могла быть создана с кодировкой по умолчанию (utf8mb3)
        $this->execute(
            'ALTER TABLE boards CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );

        $icons = [
            11 => '🗝️', // Hidden Place
            1  => '🌸', // Garden
            9  => '💋', // Fap-Fap
            2  => '📼', // Video Entertaiment
            3  => '💻', // Technica
            8  => '🎧', // Music Entertaiment
            7  => '📔', // Text Entertaiment
        ];

        foreach ($icons as $id => $icon) {
            $this->execute(
                "UPDATE boards SET icon = '{$icon}' WHERE id = {$id}"
            );
        }
    }
}