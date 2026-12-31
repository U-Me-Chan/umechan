<?php

namespace IH\Enums;

/**
 * Рейтинг контента. Отдельный enum — для расширения будущими рейтингами.
 */
enum Rating: string
{
    case nsfw = 'nsfw';
    case sfw  = 'sfw';
}
