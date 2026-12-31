<?php

namespace PK\RequestHandlers;

use PK\Cache;
use PK\Http\Request;
use PK\Http\Response;
use PK\RequestHandler;

class MemcachedRequestHandler extends RequestHandler
{
    private const ENTRY_KEY_PREFIX        = 'chan-api-cache:';
    private const CACHE_VERSION_KEY       = 'chan-api-cache-version-key:';
    private const MUTATION_METHODS        = ['PATCH', 'PUT', 'POST', 'DELETE'];
    private const EXPIRATION_TIME_SECONDS = 60 * 5;

    public function __construct(
        private ?RequestHandler $sucessor,
        private Cache $cache
    ) {
        parent::__construct($sucessor);
    }

    protected function processing(Request $req): ?Response
    {
        if (in_array($req->getMethod(), self::MUTATION_METHODS)) {
            $res = $this->sucessor?->handle($req);

            if ($res !== null && $res->getCode() >= 200 && $res->getCode() < 300) {
                $this->cache->increment(self::CACHE_VERSION_KEY);
            }

            return $res;
        }

        if ($req->getMethod() !== 'GET') {
            return null;
        }

        $entry_key = $this->entryKey($req);

        $cached_result = $this->cache->get($entry_key);

        if ($cached_result instanceof Response) {
            $cached_result->setHeader('X-Pissykaka-Cache-Response: yes');

            return $cached_result;
        }

        $res = $this->sucessor?->handle($req);

        if ($res === null || $res->getCode() !== 200) {
            return $res;
        }

        $this->cache->set($entry_key, $res, self::EXPIRATION_TIME_SECONDS);

        return $res;
    }

    private function entryKey(Request $req): string
    {
        $serialized = $req->getSerializedToJson();

        if (!$this->isHotReloadContentPath($req->getPath())) {
            return self::ENTRY_KEY_PREFIX . hash('sha256', $serialized);
        }

        /** @var int */
        $version = (int) $this->cache->get(self::CACHE_VERSION_KEY, 0);

        return self::ENTRY_KEY_PREFIX . hash('sha256', $serialized . ':posts-v' . $version);
    }

    private function isHotReloadContentPath(string $path): bool
    {
        return preg_match('#^/api/v2/post/[0-9]+(/files)?$#', $path) === 1
            || preg_match('#^/api/v2/board/[a-z+]+$#', $path) === 1
            || $path === '/api/board/all';
    }
}
