<?php

namespace IH\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * Проверка maintenance-ключа в заголовке запроса —
 * общий guard для административных эндпоинтов.
 */
final class RequestGuard
{
    /**
     * Заголовок с maintenance-ключом, либо null, если ключ не передан
     * или не совпадает с ожидаемым.
     */
    public static function maintenanceKey(Request $request, string $expected): string|null
    {
        $key = $request->headers->get('key');

        return is_string($key) && $key === $expected ? $key : null;
    }
}