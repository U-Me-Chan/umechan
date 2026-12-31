<?php

namespace IH\DTO;

use IH\DTO\DTO;

final class TagList implements DTO
{
    public function __construct(
        private array $tags
    ) {
    }

    public function toArray(): array
    {
        return [
            'tags' => $this->tags
        ];
    }
}