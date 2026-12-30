<?php
namespace App\Controllers;

use App\Core\AnimalService;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DomainException;
use App\Core\Validator;

class CustomerController extends Controller
{
    public function index(): void
    {
        $this->requireRoles('admin', 'doctor', 'reception');
        $search = trim((string)($_GET['q'] ?? ''));
        $pdo = Database::pdo();
        if ($search !== '') {
            $stmt = $pdo->prepare(
                'SELECT c.*, COUNT(a.id) AS animals_count FROM customers c LEFT JOIN animals a ON a.customer_id = c.id
                 WHERE c.full_name LIKE ? OR c.mobile LIKE ? GROUP BY c.id ORDER BY c.full_name LIMIT 100'
            );
            $stmt->execute(['%' . $search . '%', '%' . $search . '%']);
        } else {
            $stmt = $pdo->query(
                'SELECT c.*, COUNT(a.id) AS animals_count FROM customers c LEFT JOIN animals a ON a.customer_id = c.id
                 GROUP BY c.id ORDER BY c.created_at DESC LIMIT 100'
            );
        }
        $this->view('customers/index', ['title' => 'مشتریان', 'customers' => $stmt->fetchAll(), 'q' => $search]);
    }

    public function store(): void
    {
        $user = $this->requireRoles('admin', 'reception');
        $this->verifyCsrfOrBack($_POST);
        $id = $this->guard(function () use ($user) {
            $mobile = Validator::mobile($_POST['mobile'] ?? '');
            $name = trim((string)($_POST['full_name'] ?? ''));
            if ($name === '') throw new DomainException('نام مشتری را وارد کنید.');
            $stmt = Database::pdo()->prepare('INSERT INTO customers (full_name, mobile, email, address, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$name, $mobile, trim((string)($_POST['email'] ?? '')) ?: null, trim((string)($_POST['address'] ?? '')) ?: null, trim((string)($_POST['notes'] ?? '')) ?: null, (int)$user['id']]);
            return (int)Database::pdo()->lastInsertId();
        }, $_POST);
        if ($id === null) return;
        flash('success', 'مشتری ثبت شد.');
        $this->redirect('/customers/' . $id);
    }

    public function show(array $params): void
    {
        $user = $this->requireRoles('admin', 'doctor', 'reception', 'customer');
        $id = (int)($params['id'] ?? 0);
        if ($user['role'] === 'customer') {
            $own = Auth::customerId();
            if ($own === null || $own !== $id) throw new DomainException('دسترسی مجاز نیست.');
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM customers WHERE id = ?');
        $stmt->execute([$id]);
        $customer = $stmt->fetch();
        if (!$customer) throw new DomainException('مشتری یافت نشد.');
        $animals = AnimalService::listAnimals($id, 'all');
        $this->view('customers/show', [
            'title' => 'مشتری: ' . $customer['full_name'],
            'customer' => $customer,
            'animals' => $animals,
            'quota' => AnimalService::quota($id),
            'canAddAnimal' => Auth::isStaff() || $user['role'] === 'customer',
        ]);
    }
}
