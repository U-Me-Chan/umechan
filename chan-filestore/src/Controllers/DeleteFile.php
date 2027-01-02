<?php

namespace IH\Controllers;

use Rweb\IController;
use Symfony\Component\HttpFoundation\Request;
use IH\Http\Response;
use IH\Http\RequestGuard;
use IH\DTO\Error as DTOError;
use IH\DTO\FileDeleted as DTOFileDeleted;
use IH\Services\Files;

class DeleteFile implements IController
{
    public function __construct(
        private string $maintenance_key,
        private Files $files
    ) {
    }

    public function __invoke(Request $req, array $vars = []): Response
    {
        if (RequestGuard::maintenanceKey($req, $this->maintenance_key) === null) {
            return new Response(new DTOError('unauthorized'), Response::HTTP_UNAUTHORIZED);
        }

        $this->files->deleteFile($vars['id']);

        return new Response(new DTOFileDeleted());
    }
}
