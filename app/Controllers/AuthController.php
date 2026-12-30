<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\DomainException;
use App\Core\Validator;

class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Auth::check()) { $this->redirect('/dashboard'); }
        $this->view('auth/login', ['title' => 'ورود'], false);
    }

    public function login(): void
    {
        $this->verifyCsrfOrBack($_POST);
        $user = $this->guard(function () {
            return Auth::attempt((string)($_POST['mobile'] ?? ''), (string)($_POST['password'] ?? ''));
        }, $_POST);
        if ($user === null) return;
        clear_old();
        flash('success', 'خوش آمدید، ' . $user['full_name']);
        $this->redirect('/dashboard');
    }

    public function logout(): void
    {
        Auth::logout();
        $this->redirect('/login');
    }

    public function showRegister(): void
    {
        if (Auth::check()) { $this->redirect('/dashboard'); }
        $this->view('auth/register', ['title' => 'ثبت‌نام مشتری'], false);
    }

    public function register(): void
    {
        $this->verifyCsrfOrBack($_POST);
        $created = $this->guard(function () {
            $mobile = Validator::mobile($_POST['mobile'] ?? '');
            $name = trim((string)($_POST['full_name'] ?? ''));
            if ($name === '') throw new DomainException('نام و نام خانوادگی را وارد کنید.');
            $pass = (string)($_POST['password'] ?? '');
            if (mb_strlen($pass) < 6) throw new DomainException('رمز عبور باید دست‌کم ۶ کاراکتر باشد.');
            if ($pass !== (string)($_POST['password_confirmation'] ?? '')) throw new DomainException('تکرار رمز عبور یکسان نیست.');

            return Database::transaction(function (\PDO $pdo) use ($mobile, $name, $pass) {
                $exists = $pdo->prepare('SELECT COUNT(*) FROM users WHERE mobile = ?');
                $exists->execute([$mobile]);
                if ((int)$exists->fetchColumn() > 0) throw new DomainException('با این شماره موبایل قبلاً حساب ساخته شده است. وارد شوید.');

                $u = $pdo->prepare("INSERT INTO users (role, full_name, mobile, email, password_hash) VALUES ('customer', ?, ?, ?, ?)");
                $u->execute([$name, $mobile, trim((string)($_POST['email'] ?? '')) ?: null, password_hash($pass, PASSWORD_DEFAULT)]);
                $userId = (int)$pdo->lastInsertId();

                $c = $pdo->prepare('INSERT INTO customers (user_id, full_name, mobile, email) VALUES (?, ?, ?, ?)');
                $c->execute([$userId, $name, $mobile, trim((string)($_POST['email'] ?? '')) ?: null]);
                return $userId;
            });
        }, $_POST);
        if ($created === null) return;

        $user = $this->guard(fn() => Auth::attempt((string)($_POST['mobile'] ?? ''), (string)($_POST['password'] ?? '')));
        if ($user === null) return;
        clear_old();
        flash('success', 'ثبت‌نام انجام شد. حالا می‌توانید حیوان‌هایتان را اضافه کنید.');
        $this->redirect('/my-animals');
    }
}
