<?php

namespace IH\Controllers;

use Symfony\Component\HttpFoundation\Request;
use Rweb\IController;
use IH\Http\Response;
use IH\DTO\FileTags as DTOFileTags;
use IH\Services\Files;

class GetTagsList implements IController
{
    public function __construct(
        private Files $files
    ) {
    }

    public function __invoke(Request $req, array $vars = []): Response
    {
        // Поиск по имени тега: пустая строка или не-строка — топ-25 без фильтра
        $search = $req->query->get('search');

        /** @var string $search_query */
        $search_query = is_string($search) ? trim($search) : '';

        return new Response(new DTOFileTags($this->files->getTagList($search_query)));
    }
}