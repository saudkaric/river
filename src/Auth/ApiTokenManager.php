<?php

declare(strict_types=1);

namespace River\Core\Auth;

use River\Core\Config\Config;
use River\Core\Database\DB;
use River\Core\Database\Model;

class ApiTokenManager
{
    private const TABLE = 'api_tokens';

    public function __construct(private Config $config) {}

    /** @return array{0: string, 1: ?string} [plain token (vidi se samo jednom), expires_at] */
    public function create(Model $user, string $name = 'api'): array
    {
        $now = date('Y-m-d H:i:s');

        // usput čisti istekle tokene
        DB::table(self::TABLE)->where('expires_at', '<', $now)->delete();

        $plain = bin2hex(random_bytes(32));
        $ttl = $this->config->get('auth.token_expire');
        $expires = $ttl ? date('Y-m-d H:i:s', time() + (int) $ttl * 60) : null;

        DB::table(self::TABLE)->insert([
            'user_id'    => $user->getRouteKey(),
            'name'       => $name,
            'token'      => hash('sha256', $plain),
            'expires_at' => $expires,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [$plain, $expires];
    }

    public function userFor(string $plain): ?Model
    {
        $row = DB::table(self::TABLE)->where('token', hash('sha256', $plain))->first();

        if ($row === null) {
            return null;
        }

        if ($row['expires_at'] !== null && strtotime((string) $row['expires_at']) < time()) {
            return null;
        }

        // last_used_at se osvježava najviše jednom u minuti (štedi upise)
        if ($row['last_used_at'] === null || strtotime((string) $row['last_used_at']) < time() - 60) {
            DB::table(self::TABLE)->where('id', $row['id'])->update(['last_used_at' => date('Y-m-d H:i:s')]);
        }

        $model = $this->config->get('auth.model');

        return $model::find($row['user_id']);
    }

    public function revoke(string $plain): int
    {
        return DB::table(self::TABLE)->where('token', hash('sha256', $plain))->delete();
    }

    public function revokeAll(int|string $userId): int
    {
        return DB::table(self::TABLE)->where('user_id', $userId)->delete();
    }
}
