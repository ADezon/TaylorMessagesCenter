<?php

namespace App\Services\Dashboard;

use Closure;
use Illuminate\Support\Facades\Cache;

class OperatorPresence
{
    private const int FOCUS_TIMEOUT = 60;

    public function report(int $userId, string $sessionId, string $tabId, bool $focused): void
    {
        $now = now()->timestamp;
        $sessionKey = hash('sha256', $sessionId);

        $this->update($userId, function (array $sessions) use ($sessionKey, $tabId, $focused, $now): array {
            $tabs = array_filter($sessions[$sessionKey]['tabs'] ?? [], fn (int $until): bool => $until > $now);

            if ($focused || isset($tabs[$tabId])) {
                $tabs[$tabId] = $now + self::FOCUS_TIMEOUT;
            }

            $sessions[$sessionKey] = [
                'expires' => $now + ((int) config('session.lifetime') * 60),
                'tabs' => $tabs,
            ];

            return $sessions;
        });
    }

    public function disconnect(int $userId, string $sessionId): void
    {
        $this->update($userId, function (array $sessions) use ($sessionId): array {
            unset($sessions[hash('sha256', $sessionId)]);

            return $sessions;
        });
    }

    /** @param list<int> $userIds
     * @return array<int, array{connected: bool, active: bool}>
     */
    public function forUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $now = now()->timestamp;
        $keys = array_map(fn (int $userId): string => $this->key($userId), $userIds);
        $records = Cache::many($keys);
        $result = [];

        foreach ($userIds as $userId) {
            $sessions = $this->unexpired($records[$this->key($userId)] ?? []);
            $active = collect($sessions)->contains(fn (array $session): bool => collect($session['tabs'])
                ->contains(fn (int $until): bool => $until > $now));
            $result[$userId] = ['connected' => $sessions !== [], 'active' => $active];
        }

        return $result;
    }

    private function update(int $userId, Closure $change): void
    {
        $key = $this->key($userId);

        Cache::lock($key.':lock', 5)->block(2, function () use ($key, $change): void {
            $sessions = $change($this->unexpired(Cache::get($key, [])));

            if ($sessions === []) {
                Cache::forget($key);

                return;
            }

            Cache::put($key, $sessions, max(array_column($sessions, 'expires')) - now()->timestamp);
        });
    }

    private function unexpired(array $sessions): array
    {
        $now = now()->timestamp;

        return array_filter($sessions, fn (array $session): bool => $session['expires'] > $now);
    }

    private function key(int $userId): string
    {
        return "dashboard:presence:{$userId}";
    }
}
