<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;

class DashboardController extends Controller
{
    public function index(): void
    {
        $user = $this->requireRoles('admin', 'doctor', 'reception', 'customer');
        $pdo = Database::pdo();
        $data = ['title' => 'داشبورد', 'user' => $user];

        if ($user['role'] === 'customer') {
            $cid = Auth::customerId();
            $data['customerId'] = $cid;
            $data['stats'] = [
                'my_animals' => $cid ? (int)$pdo->query("SELECT COUNT(*) FROM animals WHERE customer_id = {$cid} AND is_active = 1")->fetchColumn() : 0,
                'my_unvisited' => $cid ? (int)$pdo->query("SELECT COUNT(*) FROM animals WHERE customer_id = {$cid} AND is_active = 1 AND has_completed_visit = 0")->fetchColumn() : 0,
            ];
        } else {
            $data['stats'] = [
                'customers' => (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn(),
                'animals' => (int)$pdo->query('SELECT COUNT(*) FROM animals WHERE is_active = 1')->fetchColumn(),
                'unvisited' => (int)$pdo->query('SELECT COUNT(*) FROM animals WHERE is_active = 1 AND has_completed_visit = 0')->fetchColumn(),
                'visited' => (int)$pdo->query('SELECT COUNT(*) FROM animals WHERE is_active = 1 AND has_completed_visit = 1')->fetchColumn(),
                'today_appointments' => (int)(function () use ($pdo) {
                    $s = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE date(starts_at) = ? AND status <> 'cancelled'");
                    $s->execute([date('Y-m-d')]);
                    return $s->fetchColumn();
                })(),
            ];
            $stmt = $pdo->query(
                'SELECT a.*, c.full_name AS customer_name FROM animals a JOIN customers c ON c.id = a.customer_id
                 WHERE a.is_active = 1 ORDER BY a.has_completed_visit ASC, a.created_at DESC LIMIT 6'
            );
            $data['recentAnimals'] = $stmt->fetchAll();
            $stmt = $pdo->query(
                "SELECT a.*, an.name AS animal_name, c.full_name AS customer_name, u.full_name AS doctor_name
                 FROM appointments a JOIN animals an ON an.id = a.animal_id JOIN customers c ON c.id = a.customer_id
                 JOIN doctors d ON d.id = a.doctor_id JOIN users u ON u.id = d.user_id
                 WHERE a.starts_at >= '" . date('Y-m-d') . "' AND a.status <> 'cancelled'
                 ORDER BY a.starts_at ASC LIMIT 6"
            );
            $data['upcomingAppointments'] = $stmt->fetchAll();
        }
        $this->view('dashboard', $data);
    }
}
