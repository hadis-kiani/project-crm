<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\DomainException;
use App\Core\Jalali;
use App\Core\VisitService;

class VisitController extends Controller
{
    public function index(): void
    {
        $user = $this->requireRoles('admin', 'doctor', 'reception');
        $doctorId = $user['role'] === 'doctor' ? Auth::doctorId() : null;
        $visits = VisitService::listRecent($doctorId);
        $animals = Database::pdo()->query(
            'SELECT a.id, a.name, c.full_name AS customer_name FROM animals a JOIN customers c ON c.id = a.customer_id WHERE a.is_active = 1 ORDER BY c.full_name, a.name LIMIT 500'
        )->fetchAll();
        $doctors = Database::pdo()->query(
            'SELECT d.id, u.full_name FROM doctors d JOIN users u ON u.id = d.user_id ORDER BY u.full_name'
        )->fetchAll();
        $this->view('visits/index', [
            'title' => 'ویزیت‌ها',
            'visits' => $visits, 'animals' => $animals, 'doctors' => $doctors,
            'myDoctorId' => $doctorId,
        ]);
    }

    public function store(): void
    {
        $user = $this->requireRoles('admin', 'doctor');
        $this->verifyCsrfOrBack($_POST);
        $statusUsed = 'draft';
        $id = $this->guard(function () use ($user, &$statusUsed) {
            $doctorId = $user['role'] === 'doctor' ? (int)Auth::doctorId() : (int)($_POST['doctor_id'] ?? 0);
            if ($doctorId <= 0) throw new DomainException('پزشک را انتخاب کنید.');
            $date = Jalali::parseInput($_POST['v_y'] ?? 0, $_POST['v_m'] ?? 0, $_POST['v_d'] ?? 0);
            $time = trim((string)($_POST['v_time'] ?? date('H:i')));
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) $time = date('H:i');
            $next = null;
            if (!empty($_POST['n_y']) && !empty($_POST['n_m']) && !empty($_POST['n_d'])) {
                $next = Jalali::parseInput($_POST['n_y'], $_POST['n_m'], $_POST['n_d']);
            }
            $status = (string)($_POST['status'] ?? 'draft');
            $statusUsed = $status;
            return VisitService::create([
                'animal_id' => (int)($_POST['animal_id'] ?? 0),
                'doctor_id' => $doctorId,
                'visit_date' => $date . ' ' . $time . ':00',
                'chief_complaint' => $_POST['chief_complaint'] ?? null,
                'examination' => $_POST['examination'] ?? null,
                'diagnosis' => $_POST['diagnosis'] ?? null,
                'treatment' => $_POST['treatment'] ?? null,
                'prescription' => $_POST['prescription'] ?? null,
                'weight_kg' => $_POST['weight_kg'] ?? null,
                'temperature_c' => $_POST['temperature_c'] ?? null,
                'next_visit_date' => $next,
                'status' => $status,
            ], (int)$user['id']);
        }, $_POST);
        if ($id === null) return;
        clear_old();
        flash('success', (($GLOBALS['_visit_status'] ?? '') === 'completed') ? 'ویزیت تکمیل شد؛ وضعیت حیوان «ویزیت‌شده» شد.' : 'ویزیت ثبت شد.');
        $this->redirect('/visits');
    }

    public function complete(array $params): void
    {
        $user = $this->requireRoles('admin', 'doctor');
        $this->verifyCsrfOrBack($_POST);
        $ok = $this->guard(function () use ($params, $user) {
            VisitService::complete((int)($params['id'] ?? 0), (int)$user['id']);
            return true;
        }, $_POST);
        if ($ok === null) return;
        flash('success', 'ویزیت تکمیل شد؛ وضعیت حیوان به‌روز شد.');
        $ref = $_SERVER['HTTP_REFERER'] ?? '/visits';
        $path = parse_url((string)$ref, PHP_URL_PATH) ?: '/visits';
        $this->redirect(internal_path($path));
    }
}
