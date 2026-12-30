<?php
namespace App\Core;

/**
 * Appointments with rest-buffer conflict control (Phase 3).
 * Effective interval of an appointment = [starts_at, ends_at + buffer_minutes).
 * Two appointments of the same doctor must not overlap effectively.
 * Cancelled appointments do not block. Buffer snapshot is taken at booking time
 * (doctor-specific buffer overrides the clinic setting).
 */
class AppointmentService
{
    private const BLOCKING = ['pending', 'confirmed', 'completed'];

    public static function effectiveBuffer(int $doctorId): int
    {
        $stmt = Database::pdo()->prepare('SELECT buffer_after_minutes FROM doctors WHERE id = ?');
        $stmt->execute([$doctorId]);
        $v = $stmt->fetchColumn();
        if ($v !== false && $v !== null && $v !== '') return (int)$v;
        return Settings::getInt('buffer_after_appointment_minutes', 10);
    }

    public static function create(array $data, ?int $actorUserId = null): int
    {
        $animalId = (int)($data['animal_id'] ?? 0);
        $doctorId = (int)($data['doctor_id'] ?? 0);
        $startsAt = trim((string)($data['starts_at'] ?? ''));
        if ($animalId <= 0 || $doctorId <= 0) throw new DomainException('حیوان و پزشک را انتخاب کنید.');
        if (!strtotime($startsAt)) throw new DomainException('زمان شروع نوبت معتبر نیست.');

        $duration = isset($data['duration_minutes']) && (int)$data['duration_minutes'] > 0
            ? (int)$data['duration_minutes']
            : self::defaultDuration($doctorId);

        $startTs = strtotime($startsAt);
        $endTs = $startTs + $duration * 60;
        $buffer = self::effectiveBuffer($doctorId);
        $source = Validator::inList($data['source'] ?? 'staff', ['customer', 'staff'], 'منبع ثبت نوبت');

        return Database::transaction(function (\PDO $pdo) use ($data, $animalId, $doctorId, $startTs, $endTs, $duration, $buffer, $source, $actorUserId) {
            $aStmt = $pdo->prepare('SELECT customer_id FROM animals WHERE id = ?');
            $aStmt->execute([$animalId]);
            $customerId = $aStmt->fetchColumn();
            if ($customerId === false) throw new DomainException('حیوان یافت نشد.');

            $placeholders = implode(',', array_fill(0, count(self::BLOCKING), '?'));
            $stmt = $pdo->prepare(
                "SELECT * FROM appointments WHERE doctor_id = ? AND status IN ({$placeholders})"
            );
            $stmt->execute(array_merge([$doctorId], self::BLOCKING));
            $newEffEnd = $endTs + $buffer * 60;
            foreach ($stmt->fetchAll() as $ex) {
                $exStart = strtotime((string)$ex['starts_at']);
                $exEffEnd = strtotime((string)$ex['ends_at']) + ((int)$ex['buffer_minutes']) * 60;
                if ($startTs < $exEffEnd && $exStart < $newEffEnd) {
                    throw new DomainException(
                        'این بازه با نوبت دیگری برای همین پزشک تداخل دارد (با احتساب بافر ' . fa_num((int)$ex['buffer_minutes']) . ' دقیقه‌ای). ' .
                        'نوبت متداخل: ' . Jalali::formatFa((string)$ex['starts_at']) . ' ساعت ' . fa_num(date('H:i', $exStart)) . '.'
                    );
                }
            }

            $ins = $pdo->prepare(
                'INSERT INTO appointments
                 (animal_id, customer_id, doctor_id, service_id, starts_at, ends_at, duration_minutes, buffer_minutes, status, source, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $animalId,
                (int)$customerId,
                $doctorId,
                !empty($data['service_id']) ? (int)$data['service_id'] : null,
                date('Y-m-d H:i:s', $startTs),
                date('Y-m-d H:i:s', $endTs),
                $duration,
                $buffer,
                Validator::inList($data['status'] ?? 'pending', ['pending','confirmed','completed','cancelled','no_show'], 'وضعیت نوبت'),
                $source,
                isset($data['notes']) ? (trim((string)$data['notes']) === '' ? null : trim((string)$data['notes'])) : null,
            ]);
            $id = (int)$pdo->lastInsertId();
            Audit::log('appointment.create', 'appointment', $id, ['doctor_id' => $doctorId, 'animal_id' => $animalId], $actorUserId);
            return $id;
        });
    }

    private static function defaultDuration(int $doctorId): int
    {
        $stmt = Database::pdo()->prepare('SELECT default_visit_minutes FROM doctors WHERE id = ?');
        $stmt->execute([$doctorId]);
        $v = $stmt->fetchColumn();
        if ($v !== false && (int)$v > 0) return (int)$v;
        return Settings::getInt('default_visit_minutes', 30);
    }

    public static function setStatus(int $id, string $status, ?int $actorUserId = null): void
    {
        $status = Validator::inList($status, ['pending','confirmed','completed','cancelled','no_show'], 'وضعیت نوبت');
        $stmt = Database::pdo()->prepare('UPDATE appointments SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
        Audit::log('appointment.status', 'appointment', $id, ['status' => $status], $actorUserId);
    }

    public static function listUpcoming(?int $doctorProfileId, ?int $customerId, int $limit = 100): array
    {
        $where = ["a.starts_at >= ?", "a.status <> 'cancelled'"];
        $params = [date('Y-m-d 00:00:00')];
        if ($doctorProfileId) { $where[] = 'a.doctor_id = ?'; $params[] = $doctorProfileId; }
        if ($customerId) { $where[] = 'a.customer_id = ?'; $params[] = $customerId; }
        $params[] = $limit;
        $stmt = Database::pdo()->prepare(
            'SELECT a.*, an.name AS animal_name, c.full_name AS customer_name, u.full_name AS doctor_name
             FROM appointments a
             JOIN animals an ON an.id = a.animal_id
             JOIN customers c ON c.id = a.customer_id
             JOIN doctors d ON d.id = a.doctor_id
             JOIN users u ON u.id = d.user_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY a.starts_at ASC LIMIT ?'
        );
        foreach ($params as $i => $v) $stmt->bindValue($i + 1, $v, is_int($v) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
