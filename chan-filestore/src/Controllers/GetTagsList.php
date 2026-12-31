<?php

namespace IH\Controllers;

use Symfony\Component\HttpFoundation\Request;
use Rweb\IController;
use IH\Http\Response;
use IH\DTO\TagList as DTOtagList;
use IH\Services\Files;

class GetTagsList implements IController
{
    public function __construct(
        private Files $files
    ) {
    }

    public function __invoke(Request $req, array $vars = []): Response
    {
        return new Response(new DTOtagList($this->files->getTagList()));
    }
}