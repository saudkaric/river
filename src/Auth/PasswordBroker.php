<?php

declare(strict_types=1);

namespace River\Core\Auth;

use River\Core\Config\Config;
use River\Core\Database\DB;

class PasswordBroker
{
    private const TABLE = 'password_reset_tokens';

    public function __construct(private Config $config) {}

    private function expireMinutes(): int
    {
        return (int) $this->config->get('auth.reset_expire', 60);
    }

    /** Vraća plain token, ili null ako je za ovaj email token nedavno već izdat. */
    public function createToken(string $email): ?string
    {
        // čišćenje isteklih tokena svih korisnika
        DB::table(self::TABLE)
            ->where('created_at', '<', date('Y-m-d H:i:s', time() - $this->expireMinutes() * 60))
            ->delete();

        $row = DB::table(self::TABLE)->where('email', $email)->first();

        if ($row !== null && strtotime((string) $row['created_at']) > time() - 60) {
            return null;
        }

        DB::table(self::TABLE)->where('email', $email)->delete();

        $token = bin2hex(random_bytes(32));

        DB::table(self::TABLE)->insert([
            'email'      => $email,
            'token'      => hash('sha256', $token),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $token;
    }

    public function validate(string $email, string $token): bool
    {
        $row = DB::table(self::TABLE)->where('email', $email)->first();

        if ($row === null) {
            return false;
        }

        if (strtotime((string) $row['created_at']) < time() - $this->expireMinutes() * 60) {
            return false;
        }

        return hash_equals((string) $row['token'], hash('sha256', $token));
    }

    public function delete(string $email): void
    {
        DB::table(self::TABLE)->where('email', $email)->delete();
    }
}
