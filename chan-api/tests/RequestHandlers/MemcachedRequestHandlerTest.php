<?php

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use PK\Cache;
use PK\Http\Request;
use PK\Http\Response;
use PK\Http\Responses\JsonResponse;
use PK\RequestHandler;
use PK\RequestHandlers\MemcachedRequestHandler;

class MemcachedRequestHandlerTest extends TestCase
{
    private const CACHE_HEADER = 'X-Pissykaka-Cache-Response: yes';

    private FakeCache $cache;
    private StubSuccessor $successor;
    private MemcachedRequestHandler $handler;

    protected function setUp(): void
    {
        $this->cache     = new FakeCache();
        $this->successor = new StubSuccessor();
        $this->handler   = new MemcachedRequestHandler(sucessor: $this->successor, cache: $this->cache);
    }

    #[Test]
    public function getResponsesAreCachedAndServedFromCache(): void
    {
        $this->get('/api/v2/post/42');

        $second = $this->get('/api/v2/post/42');

        $this->assertSame(1, $this->successor->calls_per_path['/api/v2/post/42']);
        $this->assertContains(self::CACHE_HEADER, $second->getHeaders());
    }

    #[Test]
    public function queryVariantsAreCachedSeparately(): void
    {
        $this->get('/api/v2/board/b?limit=5');
        $this->get('/api/v2/board/b?offset=10');
        $this->get('/api/v2/board/b?limit=5');
        $this->get('/api/v2/board/b?offset=10');

        // Оба варианта запроса закешены раздельно: по одному промаху на каждый путь
        $this->assertSame(2, $this->successor->calls_per_path['/api/v2/board/b']);
    }

    #[Test]
    public function patchRequestInvalidatesThreadBoardAndConcatenatedBoardsCaches(): void
    {
        $uris = [
            '/api/v2/post/42',
            '/api/v2/board/b?limit=5',
            '/api/v2/board/a+b',
            '/api/v2/board/b+a?offset=10&limit=3',
            '/api/v2/post/42/files',
            '/api/board/all?limit=7',
        ];

        foreach ($uris as $uri) {
            $this->get($uri);
            $this->get($uri); // второй запрос каждого пути должен быть отдан из кеша
        }

        $this->handler->handle(new Request(['REQUEST_METHOD' => 'PATCH', 'REQUEST_URI' => '/api/v2/post/42']));

        foreach ($uris as $uri) {
            $res = $this->get($uri);

            // После обновления поста ни одна копия пост-зависимого ответа не отдаётся из кеша,
            // включая контент нити, доски, конкатенированные списки досок и все варианты с limit/offset
            $this->assertNotContains(self::CACHE_HEADER, $res->getHeaders());
        }

        $expected_calls = [
            '/api/v2/post/42'       => 3, // промах + PATCH + промах после инвалидации
            '/api/v2/board/b'       => 2,
            '/api/v2/board/a+b'     => 2,
            '/api/v2/board/b+a'     => 2,
            '/api/v2/post/42/files' => 2,
            '/api/board/all'        => 2,
        ];

        foreach ($expected_calls as $path => $calls) {
            $this->assertSame($calls, $this->successor->calls_per_path[$path] ?? 0);
        }
    }

    #[Test]
    public function putRequestInvalidatesPostContentCaches(): void
    {
        $this->get('/api/v2/board/b');
        $this->get('/api/v2/post/7');
        $this->get('/api/v2/board/b'); // из кеша
        $this->get('/api/v2/post/7');  // из кеша

        $this->handler->handle(new Request(['REQUEST_METHOD' => 'PUT', 'REQUEST_URI' => '/api/v2/post/7']));

        foreach (['/api/v2/board/b', '/api/v2/post/7'] as $uri) {
            $res = $this->get($uri);

            $this->assertNotContains(self::CACHE_HEADER, $res->getHeaders());
        }
    }

    #[Test]
    public function deleteRequestInvalidatesCaches(): void
    {
        // Инвалидация по PATCH/PUT/DELETE; для GET устаревание покрывается TTL (5 минут)
        $this->get('/api/v2/board/b');
        $this->get('/api/v2/post/7');
        $this->get('/api/v2/board/b'); // закешен
        $this->get('/api/v2/post/7');  // закешен

        $this->handler->handle(new Request(['REQUEST_METHOD' => 'DELETE', 'REQUEST_URI' => '/api/v2/post/7']));

        foreach (['/api/v2/board/b', '/api/v2/post/7'] as $uri) {
            $res = $this->get($uri);

            // После удаления поста кеш пост-зависимых ответов сброшен
            $this->assertNotContains(self::CACHE_HEADER, $res->getHeaders());
        }
    }

    #[Test]
    public function failedDeleteRequestDoesNotInvalidateCaches(): void
    {
        $this->successor->not_found_paths[] = '/api/v2/post/404';

        $this->get('/api/v2/board/b');
        $this->get('/api/v2/board/b'); // закешен

        // DELETE с неуспешным ответом (404) контент не меняет — кеш остаётся валидным
        $this->handler->handle(new Request(['REQUEST_METHOD' => 'DELETE', 'REQUEST_URI' => '/api/v2/post/404']));

        $res = $this->get('/api/v2/board/b');

        $this->assertContains(self::CACHE_HEADER, $res->getHeaders());
    }

    #[Test]
    public function failedWriteRequestDoesNotInvalidateCaches(): void
    {
        $this->successor->not_found_paths[] = '/api/v2/post/404';

        $this->get('/api/v2/board/b');
        $this->get('/api/v2/board/b'); // закешен

        // PATCH с неуспешным ответом (404) контент не меняет — кеш остаётся валидным
        $this->handler->handle(new Request(['REQUEST_METHOD' => 'PATCH', 'REQUEST_URI' => '/api/v2/post/404']));

        $res = $this->get('/api/v2/board/b');

        $this->assertContains(self::CACHE_HEADER, $res->getHeaders());
    }

    #[Test]
    public function patchRequestDoesNotInvalidateUnrelatedCaches(): void
    {
        // Эндпоинты, не зависящие от контента постов, инвалидируются только по TTL
        $this->get('/api/v2/passport');
        $this->get('/api/v2/passport'); // закешен

        $this->handler->handle(new Request(['REQUEST_METHOD' => 'PATCH', 'REQUEST_URI' => '/api/v2/post/42']));

        $res = $this->get('/api/v2/passport');

        $this->assertContains(self::CACHE_HEADER, $res->getHeaders());
    }

    #[Test]
    public function unsuccessfulResponsesAreNotCached(): void
    {
        $this->successor->not_found_paths[] = '/api/v2/post/1';

        $first  = $this->get('/api/v2/post/1');
        $second = $this->get('/api/v2/post/1');

        $this->assertSame(404, $second->getCode());
        $this->assertNotContains(self::CACHE_HEADER, $second->getHeaders());
        $this->assertSame(2, $this->successor->calls_per_path['/api/v2/post/1']);
    }

    private function get(string $uri): Response
    {
        /** @var Response */
        $res = $this->handler->handle(new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri]));

        return $res;
    }
}

/**
 * In-memory реализация кеша для тестов декоратора
 */
class FakeCache implements Cache
{
    /** @var array<string, mixed> */
    private array $store = [];

    public function get(string $key, mixed $default_value = null): mixed
    {
        return array_key_exists($key, $this->store) ? $this->store[$key] : $default_value;
    }

    public function set(string $key, mixed $value, int $expiration_time = 0): void
    {
        $this->store[$key] = $value;
    }

    public function delete(string $key): void
    {
        unset($this->store[$key]);
    }

    public function increment(string $key): int
    {
        $current = array_key_exists($key, $this->store) ? (int) $this->store[$key] : 0;

        return $this->store[$key] = $current + 1;
    }
}

/**
 * Заглушка процессора запросов: считает обращения по путям и умеет отдавать 404
 */
class StubSuccessor extends RequestHandler
{
    /** @var array<string, int> */
    public array $calls_per_path = [];

    /** @var string[] Пути, для которых заглушка вернёт 404 */
    public array $not_found_paths = [];

    protected function processing(Request $req): ?Response
    {
        $path = $req->getPath();

        $this->calls_per_path[$path] = ($this->calls_per_path[$path] ?? 0) + 1;

        if (in_array($path, $this->not_found_paths)) {
            return new JsonResponse([], 404);
        }

        return new JsonResponse(['path' => $path], 200);
    }
}
