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

        try {
            /** @var \IH\FileCollection */
            $collection = $this->files->searchFiles(
                $tags_query,
                (int) $req->query->get('offset', 0),
                (int) $req->query->get('limit', 20)
            );
        } catch (InvalidTag) {
            return new Response(new DTOError('Некорректный тег поиска'), Response::HTTP_BAD_REQUEST);
        } catch (\InvalidArgumentException) {
            return new Response(new DTOError('Некорректные параметры поиска'), Response::HTTP_BAD_REQUEST);
        } catch (\Throwable) {
            return new Response(new DTOError('Не удалось выполнить поиск'), Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return new Response(new DTOFileList($collection->files, $collection->count));
    }
}