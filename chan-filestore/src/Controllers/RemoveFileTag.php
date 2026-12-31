<?php

namespace IH\Controllers;

use Rweb\IController;
use Symfony\Component\HttpFoundation\Request;
use IH\Http\Response;
use IH\DTO\Error as DTOError;
use IH\DTO\FileTags as DTOFileTags;
use IH\Exceptions\FileMetaNotFound;
use IH\Exceptions\InvalidTag;
use IH\Services\Files;

class RemoveFileTag implements IController
{
    public function __construct(
        private string $maintenance_key,
        private Files $files
    ) {
    }

    public function __invoke(Request $req, array $vars = []): Response
    {
        if (!$req->headers->get('key')) {
            return new Response(new DTOError('unauthorized'), Response::HTTP_UNAUTHORIZED);
        }

        if ($req->headers->get('key') !== $this->maintenance_key) {
            return new Response(new DTOError('unauthorized'), Response::HTTP_UNAUTHORIZED);
        }

        $body = json_decode($req->getContent(), true);
        $tag  = is_array($body) ? ($body['tag'] ?? null) : null;

        if (!is_string($tag) || $tag === '') {
            return new Response(new DTOError('Некорректные данные тега'), Response::HTTP_BAD_REQUEST);
        }

        try {
            $tags = $this->files->removeUserTag($vars['id'], $tag);
        } catch (InvalidTag) {
            return new Response(new DTOError('Некорректный тег'), Response::HTTP_BAD_REQUEST);
        } catch (FileMetaNotFound) {
            return new Response(new DTOError('Метаданные файла не найдены'), Response::HTTP_NOT_FOUND);
        } catch (\Throwable) {
            return new Response(new DTOError('Не удалось удалить тег'), Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return new Response(new DTOFileTags($tags));
    }
}
