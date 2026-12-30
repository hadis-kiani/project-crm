<?php
namespace App\Controllers;

use App\Core\Database;
use App\Core\DomainException;
use App\Core\Settings;
use App\Core\Validator;

class DoctorController extends Controller
{
    public function index(): void
    {
        $this->requireRoles('admin', 'doctor', 'reception');
        $doctors = Database::pdo()->query(
            'SELECT d.*, u.full_name, u.mobile, u.is_active AS user_active
             FROM doctors d JOIN users u ON u.id = d.user_id ORDER BY u.full_name'
        )->fetchAll();
        $this->view('doctors/index', ['title' => 'پزشکان', 'doctors' => $doctors]);
    }

    public function store(): void
    {
        $user = $this->requireRoles('admin');
        $this->verifyCsrfOrBack($_POST);
        $ok = $this->guard(function () use ($user) {
            $mobile = Validator::mobile($_POST['mobile'] ?? '');
            $name = trim((string)($_POST['full_name'] ?? ''));
            $pass = (string)($_POST['password'] ?? '');
            if ($name === '') throw new DomainException('نام پزشک را وارد کنید.');
            if (mb_strlen($pass) < 6) throw new DomainException('رمز عبور باید دست‌کم ۶ کاراکتر باشد.');
            return Database::transaction(function (\PDO $pdo) use ($mobile, $name, $pass) {
                $exists = $pdo->prepare('SELECT COUNT(*) FROM users WHERE mobile = ?');
                $exists->execute([$mobile]);
                if ((int)$exists->fetchColumn() > 0) throw new DomainException('با این شماره موبایل حساب وجود دارد.');
                $u = $pdo->prepare("INSERT INTO users (role, full_name, mobile, password_hash) VALUES ('doctor', ?, ?, ?)");
                $u->execute([$name, $mobile, password_hash($pass, PASSWORD_DEFAULT)]);
                $uid = (int)$pdo->lastInsertId();
                $buffer = trim((string)($_POST['buffer_after_minutes'] ?? ''));
                $d = $pdo->prepare('INSERT INTO doctors (user_id, specialty, default_visit_minutes, buffer_after_minutes) VALUES (?, ?, ?, ?)');
                $d->execute([
                    $uid,
                    trim((string)($_POST['specialty'] ?? '')) ?: null,
                    Validator::intRange($_POST['default_visit_minutes'] ?? Settings::getInt('default_visit_minutes', 30), 5, 240, 'مدت ویزیت'),
                    $buffer === '' ? null : Validator::intRange($buffer, 0, 120, 'بافر'),
                ]);
                return true;
            });
        }, $_POST);
        if ($ok === null) return;
        clear_old();
        flash('success', 'پزشک ساخته شد.');
        $this->redirect('/doctors');
    }
}
