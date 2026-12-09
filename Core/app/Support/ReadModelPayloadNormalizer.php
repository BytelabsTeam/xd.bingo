<?php

namespace App\Support;

final class ReadModelPayloadNormalizer
{
    /**
     * Cached read models must be plain arrays. Nested PHP objects (resources,
     * models, collections) do not survive Redis round-trips reliably.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function toPlainArray(array $payload): array
    {
        return json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }
}
