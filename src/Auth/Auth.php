<?php

declare(strict_types=1);

namespace River\Core\Auth;

use River\Core\Database\Model;

/**
 * @method static bool attempt(array $credentials)
 * @method static void login(Model $user)
 * @method static void logout()
 * @method static ?Model user()
 * @method static bool check()
 * @method static bool guest()
 * @method static int|string|null id()
 * @method static ?Model validate(array $credentials)
 */
class Auth
{
    public static function __callStatic(string $name, array $args): mixed
    {
        return app(AuthManager::class)->$name(...$args);
    }
}
