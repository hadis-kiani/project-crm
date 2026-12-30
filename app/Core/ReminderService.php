<?php
namespace App\Core;

/**
 * Reminder generation + dispatch (Phase 5, runs from cron):
 * - tomorrow's appointments
 * - completed visits whose next_visit_date falls in the next 7 days
 * - vaccinations due within the next 7 days
 * Deduplication: a pending reminder with same animal+type+due date is not recreated.
 */
class ReminderService
{
    public static function generate(): int
    {
        $created = 0;
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $weekAhead = date('Y-m-d', strtotime('+7 days'));

        // Appointments tomorrow
        $stmt = Database::pdo()->prepare(
            "SELECT * FROM appointments WHERE date(starts_at) = ? AND status IN ('pending','confirmed')"
        );
        $stmt->execute([$tomorrow]);
        foreach ($stmt->fetchAll() as $a) {
            if (self::createIfNew('appointment', (int)$a['animal_id'], (int)$a['customer_id'], (int)$a['id'], (string)$a['starts_at'],
                'یادآوری نوبت فردا — حیوان شماره ' . (int)$a['animal_id'])) $created++;
        }

        // Next visit dates within a week
        $stmt = Database::pdo()->prepare(
            "SELECT * FROM visits WHERE status='completed' AND next_visit_date IS NOT NULL AND next_visit_date BETWEEN ? AND ?"
        );
        $stmt->execute([date('Y-m-d'), $weekAhead]);
        foreach ($stmt->fetchAll() as $v) {
            if (self::createIfNew('next_visit', (int)$v['animal_id'], (int)$v['customer_id'], null, (string)$v['next_visit_date'] . ' 09:00:00',
                'زمان ویزیت بعدی حیوان نزدیک است.')) $created++;
        }

        // Vaccinations due within a week
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM vaccinations WHERE next_due_date IS NOT NULL AND next_due_date BETWEEN ? AND ?'
        );
        $stmt->execute([date('Y-m-d'), $weekAhead]);
        foreach ($stmt->fetchAll() as $vac) {
            $aStmt = Database::pdo()->prepare('SELECT customer_id FROM animals WHERE id = ?');
            $aStmt->execute([(int)$vac['animal_id']]);
            $cid = $aStmt->fetchColumn();
            if (self::createIfNew('vaccination', (int)$vac['animal_id'], $cid !== false ? (int)$cid : null, null, (string)$vac['next_due_date'] . ' 09:00:00',
                'موعد واکسن «' . $vac['vaccine_name'] . '» نزدیک است.')) $created++;
        }
        return $created;
    }

    private static function createIfNew(string $type, int $animalId, ?int $customerId, ?int $appointmentId, string $dueAt, string $message): bool
    {
        $stmt = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM reminders WHERE animal_id = ? AND type = ? AND status = 'pending' AND date(due_at) = date(?)"
        );
        $stmt->execute([$animalId, $type, $dueAt]);
        if ((int)$stmt->fetchColumn() > 0) return false;
        $ins = Database::pdo()->prepare(
            'INSERT INTO reminders (animal_id, customer_id, appointment_id, type, due_at, channel, status, message)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([$animalId, $customerId, $appointmentId, $type, $dueAt, 'internal', 'pending', $message]);
        return true;
    }

    /** Send pending reminders due by now; internal channel always succeeds (in-app queue). */
    public static function dispatchPending(): int
    {
        $stmt = Database::pdo()->query("SELECT * FROM reminders WHERE status='pending' AND due_at <= '" . date('Y-m-d H:i:s') . "' ORDER BY due_at ASC LIMIT 100");
        $sent = 0;
        foreach ($stmt->fetchAll() as $r) {
            $ok = true;
            if (Settings::getBool('reminder_telegram_enabled')) {
                $ok = BackupService::sendMessage('telegram', (string)$r['message']);
            }
            $upd = Database::pdo()->prepare('UPDATE reminders SET status = ?, sent_at = ? WHERE id = ?');
            $upd->execute([$ok ? 'sent' : 'failed', $ok ? date('Y-m-d H:i:s') : null, (int)$r['id']]);
            if ($ok) $sent++;
        }
        return $sent;
    }

    public static function run(): array
    {
        $created = self::generate();
        $sent = self::dispatchPending();
        Audit::log('reminder.run', 'reminder', null, ['created' => $created, 'sent' => $sent]);
        return ['created' => $created, 'sent' => $sent];
    }
}
