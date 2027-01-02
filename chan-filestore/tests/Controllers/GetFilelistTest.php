<?php

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use IH\Controllers\GetFilelist;
use IH\FileCollection;
use IH\Services\Files;

class GetFilelistTest extends TestCase
{
    public function testClampsGarbagePagination(): void
    {
        // Мусор из query не роняет запрос: 'abc' → offset 0, '-5' → limit 1
        /** @var PHPUnit\Framework\MockObject\MockObject|Files */
        $files = $this->createMock(Files::class);

        $files->expects($this->once())
            ->method('getFileList')
            ->with(0, 1)
            ->willReturn(new FileCollection([], 0));

        $response = (new GetFilelist($files))(
            new Request(['offset' => 'abc', 'limit' => '-5'])
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testCapsLimit(): void
    {
        // Завышенный limit срезан лимитом страницы, offset сохранён
        /** @var PHPUnit\Framework\MockObject\MockObject|Files */
        $files = $this->createMock(Files::class);

        $files->expects($this->once())
            ->method('getFileList')
            ->with(30, 20)
            ->willReturn(new FileCollection([], 0));

        $response = (new GetFilelist($files))(
            new Request(['offset' => '30', 'limit' => '500'])
        );

        $this->assertSame(200, $response->getStatusCode());
    }
}
