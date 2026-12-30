<?php
namespace App\Controllers;

use App\Core\AnimalService;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DomainException;
use App\Core\Jalali;
use App\Core\UploadService;
use App\Core\Validator;
use App\Core\View;

/**
 * Animals (Phase 2):
 * - staff list + detail
 * - customer "my animals" with the add/edit modal (full form incl. allergies + photo)
 * - server-side cap enforcement via AnimalService (default 3 unvisited per customer)
 */
class AnimalController extends Controller
{
    private function customersForSelect(): array
    {
        return Database::pdo()->query('SELECT id, full_name, mobile FROM customers ORDER BY full_name LIMIT 500')->fetchAll();
    }

    public function index(): void
    {
        $this->requireRoles('admin', 'doctor', 'reception');
        $filter = in_array($_GET['filter'] ?? 'all', ['all', 'unvisited', 'visited'], true) ? ($_GET['filter'] ?? 'all') : 'all';
        $search = trim((string)($_GET['q'] ?? ''));
        $animals = AnimalService::listAnimals(null, $filter, $search);
        $this->view('animals/index', [
            'title' => 'حیوانات', 'animals' => $animals, 'filter' => $filter, 'q' => $search,
            'customers' => $this->customersForSelect(),
        ]);
    }

    public function mine(): void
    {
        $user = $this->requireRoles('customer');
        $cid = Auth::customerId();
        if ($cid === null) throw new DomainException('برای حساب شما پروفایل مشتری یافت نشد.');
        $filter = in_array($_GET['filter'] ?? 'all', ['all', 'unvisited', 'visited'], true) ? ($_GET['filter'] ?? 'all') : 'all';
        $animals = AnimalService::listAnimals($cid, $filter);
        $this->view('animals/mine', [
            'title' => 'حیوان‌های من', 'animals' => $animals, 'filter' => $filter,
            'quota' => AnimalService::quota($cid), 'customerId' => $cid,
        ]);
    }

    public function show(array $params): void
    {
        $user = $this->requireRoles('admin', 'doctor', 'reception', 'customer');
        $id = (int)($params['id'] ?? 0);
        $animal = AnimalService::getById($id);
        if (!$animal) throw new DomainException('حیوان یافت نشد.');
        if ($user['role'] === 'customer' && (int)$animal['customer_id'] !== (int)Auth::customerId()) {
            throw new DomainException('دسترسی مجاز نیست.');
        }
        $visits = \App\Core\VisitService::listForAnimal($id);
        $stmt = Database::pdo()->prepare('SELECT * FROM vaccinations WHERE animal_id = ? ORDER BY administered_date DESC');
        $stmt->execute([$id]);
        $this->view('animals/show', [
            'title' => 'حیوان: ' . $animal['name'],
            'animal' => $animal, 'visits' => $visits, 'vaccinations' => $stmt->fetchAll(),
            'quota' => AnimalService::quota((int)$animal['customer_id']),
            'customers' => Auth::isStaff() ? $this->customersForSelect() : [],
        ]);
    }

    /** Shared create: customer (own) or staff (on behalf). Photo handled before service call. */
    public function store(): void
    {
        $user = $this->requireRoles('admin', 'doctor', 'reception', 'customer');
        $this->verifyCsrfOrBack($_POST);

        $isCustomer = ($user['role'] === 'customer');
        $customerId = $isCustomer ? (int)Auth::customerId() : (int)($_POST['customer_id'] ?? 0);
        if ($customerId <= 0) { $this->backWithError('مشتری را انتخاب کنید.', $_POST); return; }

        $photoRel = null;
        $id = $this->guard(function () use (&$photoRel, $customerId, $isCustomer, $user) {
            $photoRel = UploadService::handle($_FILES['photo'] ?? []);
            $birthDate = $this->birthDateFromPost();
            $override = !$isCustomer && Auth::isStaff() && !empty($_POST['override_cap'])
                && \App\Core\Settings::getBool('allow_admin_override_cap', true) && ($user['role'] === 'admin');
            return AnimalService::create([
                'name' => $_POST['name'] ?? '',
                'species' => $_POST['species'] ?? 'other',
                'breed' => $_POST['breed'] ?? null,
                'gender' => $_POST['gender'] ?? 'unknown',
                'birth_date' => $birthDate,
                'weight_kg' => $_POST['weight_kg'] ?? null,
                'color' => $_POST['color'] ?? null,
                'microchip' => $_POST['microchip'] ?? null,
                'is_neutered' => isset($_POST['is_neutered']),
                'allergies' => $_POST['allergies'] ?? null,
                'chronic_conditions' => $_POST['chronic_conditions'] ?? null,
                'current_medications' => $_POST['current_medications'] ?? null,
                'notes' => $_POST['notes'] ?? null,
                'photo_path' => $photoRel,
            ], $customerId, $isCustomer ? 'customer' : 'staff', (int)$user['id'], $override);
        }, $_POST);

        if ($id === null) {
            if ($photoRel) UploadService::deleteRel($photoRel);
            return;
        }
        clear_old();
        flash('success', 'حیوان «' . ($_POST['name'] ?? '') . '» ثبت شد و تا زمان اولین ویزیت پزشک، وضعیت آن «ویزیت‌نشده» است.');
        $this->redirect($isCustomer ? '/my-animals' : '/animals/' . $id);
    }

    public function update(array $params): void
    {
        $user = $this->requireRoles('admin', 'doctor', 'reception', 'customer');
        $id = (int)($params['id'] ?? 0);
        $animal = AnimalService::getById($id);
        if (!$animal) throw new DomainException('حیوان یافت نشد.');
        if ($user['role'] === 'customer' && (int)$animal['customer_id'] !== (int)Auth::customerId()) {
            throw new DomainException('دسترسی مجاز نیست.');
        }
        $this->verifyCsrfOrBack($_POST);

        $photoRel = null;
        $ok = $this->guard(function () use ($id, $animal, &$photoRel, $user) {
            $photoRel = UploadService::handle($_FILES['photo'] ?? []);
            $data = [
                'name' => $_POST['name'] ?? $animal['name'],
                'species' => $_POST['species'] ?? $animal['species'],
                'breed' => $_POST['breed'] ?? null,
                'gender' => $_POST['gender'] ?? 'unknown',
                'birth_date' => $this->birthDateFromPost($animal['birth_date'] ?? null),
                'weight_kg' => $_POST['weight_kg'] ?? null,
                'color' => $_POST['color'] ?? null,
                'microchip' => $_POST['microchip'] ?? null,
                'is_neutered' => isset($_POST['is_neutered']),
                'allergies' => $_POST['allergies'] ?? null,
                'chronic_conditions' => $_POST['chronic_conditions'] ?? null,
                'current_medications' => $_POST['current_medications'] ?? null,
                'notes' => $_POST['notes'] ?? null,
            ];
            if ($photoRel) {
                $data['photo_path'] = $photoRel;
                AnimalService::update($id, $data, (int)$user['id']);
                UploadService::deleteRel($animal['photo_path'] ?? null);
            } else {
                AnimalService::update($id, $data, (int)$user['id']);
            }
            return true;
        }, $_POST);

        if ($ok === null) { if ($photoRel) UploadService::deleteRel($photoRel); return; }
        clear_old();
        flash('success', 'تغییرات حیوان ذخیره شد.');
        $this->redirect('/animals/' . $id);
    }

    /** Birth date: Jalali selects (b_y,b_m,b_d) when provided, else Gregorian fallback input. */
    private function birthDateFromPost(?string $fallback = null): ?string
    {
        if (!empty($_POST['b_y']) && !empty($_POST['b_m']) && !empty($_POST['b_d'])) {
            return Jalali::parseInput($_POST['b_y'], $_POST['b_m'], $_POST['b_d']);
        }
        if (!empty($_POST['birth_date_gregorian'])) {
            $v = trim((string)$_POST['birth_date_gregorian']);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) throw new DomainException('تاریخ تولد معتبر نیست.');
            return $v;
        }
        return $fallback;
    }

    public static function speciesLabel(string $key): string
    {
        return AnimalService::SPECIES[$key] ?? 'سایر';
    }
}
