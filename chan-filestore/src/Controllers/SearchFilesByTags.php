<?php

namespace IH\Controllers;

use Symfony\Component\HttpFoundation\Request;
use Rweb\IController;
use IH\Http\Response;
use IH\DTO\Error as DTOError;
use IH\DTO\FileList as DTOFileList;
use IH\Exceptions\InvalidTag;
use IH\Services\Files;

class SearchFilesByTags implements IController
{
    public function __construct(
        private Files $files
    ) {
    }

    public function __invoke(Request $req, array $vars = []): Response
    {
        $tags_query = $req->query->get('tags');

        if (!is_string($tags_query) || trim($tags_query) === '') {
            return new Response(new DTOError('Не указан ни один тег поиска'), Response::HTTP_BAD_REQUEST);
        }

        // Значения из query — строки: каст и клампинг на границе,
        // сервис получает строго int (отрицательные → 0/1, limit → не более 20)
        $offset = max(0, (int) $req->query->get('offset', 0));
        $limit  = min(20, max(1, (int) $req->query->get('limit', 20)));

        try {
            /** @var \IH\FileCollection */
            $collection = $this->files->searchFiles(
                $tags_query,
                $offset,
                $limit
            );
        } catch (InvalidTag) {
            return new Response(new DTOError('Некорректный тег поиска'), Response::HTTP_BAD_REQUEST);
        } catch (\Throwable) {
            return new Response(new DTOError('Не удалось выполнить поиск'), Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return new Response(new DTOFileList($collection->files, $collection->count));
    }
}