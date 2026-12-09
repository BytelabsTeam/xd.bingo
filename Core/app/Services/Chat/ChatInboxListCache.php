<?php

namespace App\Services\Chat;

use Illuminate\Support\Facades\Cache;

class ChatInboxListCache
{
    public function key(int $userId, int $perPage): string
    {
        return "chat:inbox:{$userId}:page1:{$perPage}";
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(int $userId, int $perPage): ?array
    {
        $value = $this->store()->get($this->key($userId, $perPage));

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function put(int $userId, int $perPage, array $payload): void
    {
        $ttl = (int) config('nahsenas.chat_inbox_list_cache_ttl', 15);

        $this->store()->put($this->key($userId, $perPage), $payload, $ttl);
    }

    public function forget(int $userId, int $perPage): void
    {
        $this->store()->forget($this->key($userId, $perPage));
    }

    public function invalidateForUser(int $userId, int ...$perPageSizes): void
    {
        $sizes = $perPageSizes !== [] ? $perPageSizes : [30, 50];

        foreach (array_unique($sizes) as $perPage) {
            $this->forget($userId, (int) $perPage);
        }
    }

    public function invalidateForUsers(int ...$userIds): void
    {
        foreach (array_unique($userIds) as $userId) {
            $this->invalidateForUser((int) $userId);
        }
    }

    /**
     * @param  array<string, mixed>  $updatedItem
     */
    public function patchSessionItem(int $userId, int $perPage, array $updatedItem): bool
    {
        $payload = $this->get($userId, $perPage);
        if ($payload === null) {
            return true;
        }

        $items = $payload['data'] ?? null;
        if (! is_array($items)) {
            return false;
        }

        $sessionId = (int) ($updatedItem['session_id'] ?? 0);
        if ($sessionId <= 0) {
            return false;
        }

        $found = false;
        $patched = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                return false;
            }

            if ((int) ($item['session_id'] ?? 0) === $sessionId) {
                $patched[] = $updatedItem;
                $found = true;
            } else {
                $patched[] = $item;
            }
        }

        if (! $found) {
            $patched[] = $updatedItem;
        }

        $patched = ChatInboxListCachePatcher::sortInboxItems($patched);
        $limit = (int) ($payload['meta']['per_page'] ?? $perPage);

        if ($limit > 0 && count($patched) > $limit) {
            $patched = array_slice($patched, 0, $limit);
        }

        $payload['data'] = $patched;
        $this->put($userId, $perPage, $payload);

        return true;
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
