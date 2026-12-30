<?php
namespace App\Core;

/**
 * Authentication & role guards.
 * Login identifier everywhere is the normalized mobile number.
 */
class Auth
{
    private static ?array $userCache = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (self::$loaded) return self::$userCache;
        self::$loaded = true;
        self::$userCache = null;
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['user_id'])) {
            $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = ? AND is_active = 1');
            $stmt->execute([(int)$_SESSION['user_id']]);
            $row = $stmt->fetch();
            self::$userCache = $row ?: null;
        }
        return self::$userCache;
    }

    /** Test/CLI helper: pretend the given user is logged in. */
    public static function setUserForTest(array $user): void
    {
        self::$userCache = $user;
        self::$loaded = true;
    }

    public static function reset(): void
    {
        self::$userCache = null;
        self::$loaded = false;
    }

    public static function check(): bool { return self::user() !== null; }

    public static function hasRole(string ...$roles): bool
    {
        $u = self::user();
        return $u !== null && in_array($u['role'] ?? '', $roles, true);
    }

    public static function isAdmin(): bool { return self::hasRole('admin'); }
    public static function isStaff(): bool { return self::hasRole('admin', 'doctor', 'reception'); }

    /** The customer profile id belonging to the logged-in customer, or null. */
    public static function customerId(): ?int
    {
        $u = self::user();
        if ($u === null || ($u['role'] ?? '') !== 'customer') return null;
        $stmt = Database::pdo()->prepare('SELECT id FROM customers WHERE user_id = ?');
        $stmt->execute([(int)$u['id']]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    /** Doctor profile id for a doctor-role user (null otherwise). */
    public static function doctorId(): ?int
    {
        $u = self::user();
        if ($u === null || ($u['role'] ?? '') !== 'doctor') return null;
        $stmt = Database::pdo()->prepare('SELECT id FROM doctors WHERE user_id = ?');
        $stmt->execute([(int)$u['id']]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    public static function tooManyAttempts(string $mobile): bool
    {
        $mobile = normalize_mobile($mobile);
        // Portable window check in PHP (avoids dialect-specific datetime SQL):
        $stmt = Database::pdo()->prepare(
            'SELECT created_at FROM login_attempts WHERE mobile = ? AND success = 0 ORDER BY created_at DESC LIMIT 5'
        );
        $stmt->execute([$mobile]);
        $rows = $stmt->fetchAll();
        if (count($rows) < 5) return false;
        $last5th = strtotime((string)$rows[4]['created_at']);
        return $last5th !== false && (time() - $last5th) < 15 * 60;
    }

    public static function recordAttempt(string $mobile, bool $success): void
    {
        try {
            $stmt = Database::pdo()->prepare('INSERT INTO login_attempts (mobile, ip, success) VALUES (?, ?, ?)');
            $stmt->execute([normalize_mobile($mobile), $_SERVER['REMOTE_ADDR'] ?? null, $success ? 1 : 0]);
        } catch (\Throwable $e) { /* table may not exist pre-install */ }
    }

    /**
     * @throws DomainException with user-facing message
     */
    public static function attempt(string $mobile, string $password): array
    {
        $mobile = normalize_mobile($mobile);
        if (!is_valid_mobile($mobile)) {
            throw new DomainException('شماره موبایل معتبر نیست.');
        }
        if (self::tooManyAttempts($mobile)) {
            throw new DomainException('تلاش‌های ورود بیش از حد مجاز است. ۱۵ دقیقه صبر کنید و دوباره تلاش کنید.');
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE mobile = ? AND is_active = 1');
        $stmt->execute([$mobile]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, (string)$user['password_hash'])) {
            self::recordAttempt($mobile, false);
            throw new DomainException('شماره موبایل یا رمز عبور درست نیست.');
        }
        self::recordAttempt($mobile, true);
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        $upd = Database::pdo()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?');
        $upd->execute([date('Y-m-d H:i:s'), (int)$user['id']]);
        self::$userCache = $user;
        self::$loaded = true;
        Audit::log('auth.login', 'user', (int)$user['id'], ['mobile' => $mobile], (int)$user['id']);
        return $user;
    }

    public static function logout(): void
    {
        $u = self::user();
        if ($u) Audit::log('auth.logout', 'user', (int)$u['id']);
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
            }
            session_destroy();
        }
        self::reset();
    }

    /** Guard for controllers. Redirects guests / rejects wrong roles. */
    public static function requireRoles(string ...$roles): array
    {
        $u = self::user();
        if ($u === null) {
            if (PHP_SAPI === 'cli' || (defined('APP_TEST_MODE') && APP_TEST_MODE)) throw new DomainException('ابتدا وارد شوید.');
            if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? '/';
            header('Location: ' . url('/login'));
            exit;
        }
        if ($roles && !in_array($u['role'] ?? '', $roles, true)) {
            throw new DomainException('دسترسی شما به این بخش مجاز نیست.');
        }
        return $u;
    }
}
