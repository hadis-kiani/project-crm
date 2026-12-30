<?php
namespace App\Core;

class Csrf
{
    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            // CLI/tests: a process-local token still allows function-level checks.
            static $t = null;
            if ($t === null) $t = bin2hex(random_bytes(32));
            return $t;
        }
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(self::token()) . '">';
    }

    public static function verify(?string $token): bool
    {
        if ($token === null || $token === '') return false;
        return hash_equals(self::token(), $token);
    }

    /** Verifies the current request token; throws DomainException on failure. */
    public static function verifyRequest(): void
    {
        if (!self::verify($_POST['_token'] ?? null)) {
            throw new DomainException('نشست امنیتی منقضی شده است. صفحه را تازه‌سازی و دوباره تلاش کنید.');
        }
    }
}
