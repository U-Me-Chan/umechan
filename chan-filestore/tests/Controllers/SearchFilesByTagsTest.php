<?php

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use IH\Controllers\SearchFilesByTags;
use IH\FileCollection;
use IH\Services\Files;

class SearchFilesByTagsTest extends TestCase
{
    public function testClampsGarbagePagination(): void
    {
        // Отрицательный offset и завышенный limit — клампинг,
        // а не LIMIT -5, 100 и ошибка SQL
        /** @var PHPUnit\Framework\MockObject\MockObject|Files */
        $files = $this->createMock(Files::class);

        $files->expects($this->once())
            ->method('searchFiles')
            ->with('user:катя', 0, 20)
            ->willReturn(new FileCollection([], 0));

        $response = (new SearchFilesByTags($files))(
            new Request(['tags' => 'user:катя', 'offset' => '-5', 'limit' => '100'])
        );

        $this->assertSame(200, $response->getStatusCode());
    }
}
