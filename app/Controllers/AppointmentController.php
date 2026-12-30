<?php
namespace App\Controllers;

use App\Core\AppointmentService;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DomainException;
use App\Core\Jalali;

class AppointmentController extends Controller
{
    private function doctors(): array
    {
        return Database::pdo()->query(
            'SELECT d.id, u.full_name, d.specialty FROM doctors d JOIN users u ON u.id = d.user_id WHERE d.is_available = 1 ORDER BY u.full_name'
        )->fetchAll();
    }

    private function animalsForForm(?int $customerId): array
    {
        if ($customerId) {
            $s = Database::pdo()->prepare('SELECT id, name FROM animals WHERE customer_id = ? AND is_active = 1 ORDER BY name');
            $s->execute([$customerId]);
            return $s->fetchAll();
        }
        return Database::pdo()->query('SELECT a.id, a.name, c.full_name AS customer_name FROM animals a JOIN customers c ON c.id = a.customer_id WHERE a.is_active = 1 ORDER BY c.full_name, a.name LIMIT 500')->fetchAll();
    }

    public function index(): void
    {
        $user = $this->requireRoles('admin', 'doctor', 'reception', 'customer');
        $isCustomer = $user['role'] === 'customer';
        $doctorId = ($user['role'] === 'doctor') ? Auth::doctorId() : null;
        $customerId = $isCustomer ? Auth::customerId() : null;
        $upcoming = AppointmentService::listUpcoming($doctorId, $customerId);
        $this->view('appointments/index', [
            'title' => 'نوبت‌ها',
            'appointments' => $upcoming,
            'doctors' => $this->doctors(),
            'animals' => $this->animalsForForm($customerId),
            'isCustomer' => $isCustomer,
        ]);
    }

    public function store(): void
    {
        $user = $this->requireRoles('admin', 'doctor', 'reception', 'customer');
        $this->verifyCsrfOrBack($_POST);
        $id = $this->guard(function () use ($user) {
            $animalId = (int)($_POST['animal_id'] ?? 0);
            if ($animalId <= 0) throw new DomainException('حیوان را انتخاب کنید.');
            if ($user['role'] === 'customer') {
                $s = Database::pdo()->prepare('SELECT customer_id FROM animals WHERE id = ?');
                $s->execute([$animalId]);
                if ((int)$s->fetchColumn() !== (int)Auth::customerId()) throw new DomainException('این حیوان متعلق به شما نیست.');
            }
            $doctorId = (int)($_POST['doctor_id'] ?? 0);
            if ($doctorId <= 0) throw new DomainException('پزشک را انتخاب کنید.');

            // Jalali selects -> Gregorian datetime (+ time HH:MM)
            $date = Jalali::parseInput($_POST['a_y'] ?? 0, $_POST['a_m'] ?? 0, $_POST['a_d'] ?? 0);
            $time = trim((string)($_POST['a_time'] ?? '10:00'));
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) throw new DomainException('ساعت نوبت معتبر نیست.');

            $isCustomer = $user['role'] === 'customer';
            return AppointmentService::create([
                'animal_id' => $animalId,
                'doctor_id' => $doctorId,
                'starts_at' => $date . ' ' . $time . ':00',
                'duration_minutes' => (int)($_POST['duration_minutes'] ?? 0) ?: null,
                'status' => $isCustomer ? 'pending' : 'confirmed',
                'source' => $isCustomer ? 'customer' : 'staff',
                'notes' => $_POST['notes'] ?? null,
            ], (int)$user['id']);
        }, $_POST);
        if ($id === null) return;
        clear_old();
        flash('success', 'نوبت ثبت شد.');
        $this->redirect('/appointments');
    }

    public function updateStatus(array $params): void
    {
        $this->requireRoles('admin', 'doctor', 'reception');
        $this->verifyCsrfOrBack($_POST);
        $user = Auth::user();
        $ok = $this->guard(function () use ($params, $user) {
            AppointmentService::setStatus((int)($params['id'] ?? 0), (string)($_POST['status'] ?? ''), (int)$user['id']);
            return true;
        }, $_POST);
        if ($ok === null) return;
        flash('success', 'وضعیت نوبت به‌روزرسانی شد.');
        $this->redirect('/appointments');
    }
}
