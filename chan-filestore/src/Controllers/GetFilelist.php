<?php

namespace IH\Controllers;

use Symfony\Component\HttpFoundation\Request;
use Rweb\IController;
use IH\Http\Response;
use IH\DTO\FileList as DTOFileList;
use IH\Services\Files;
use IH\FileCollection;

class GetFilelist implements IController
{
    public function __construct(
        private Files $files
    ) {
    }

    public function __invoke(Request $req, array $vars = []): Response
    {
        // Значения из query — строки: каст и клампинг на границе,
        // сервис получает строго int (мусор → 0/1, завышенный limit → 20)
        $offset = max(0, (int) $req->query->get('offset', 0));
        $limit  = min(20, max(1, (int) $req->query->get('limit', 20)));

        /** @var FileCollection */
        $collection = $this->files->getFileList($offset, $limit);

        return new Response(new DTOFileList($collection->files, $collection->count));
    }
}
