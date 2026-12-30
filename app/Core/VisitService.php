<?php
namespace App\Core;

/**
 * Visit records. Completing a visit (by a doctor) is the ONLY event that
 * flips an animal from «ویزیت‌نشده» to «ویزیت‌شده» (Phase 2/3 contract).
 */
class VisitService
{
    public static function create(array $data, ?int $actorUserId = null): int
    {
        $animalId = (int)($data['animal_id'] ?? 0);
        $doctorId = (int)($data['doctor_id'] ?? 0);
        if ($animalId <= 0 || $doctorId <= 0) throw new DomainException('حیوان و پزشک را انتخاب کنید.');

        $animalStmt = Database::pdo()->prepare('SELECT customer_id FROM animals WHERE id = ?');
        $animalStmt->execute([$animalId]);
        $customerId = $animalStmt->fetchColumn();
        if ($customerId === false) throw new DomainException('حیوان یافت نشد.');

        $status = Validator::inList($data['status'] ?? 'draft', ['draft', 'completed', 'cancelled'], 'وضعیت ویزیت');
        $visitDate = trim((string)($data['visit_date'] ?? date('Y-m-d H:i:s')));
        if (!strtotime($visitDate)) throw new DomainException('تاریخ ویزیت معتبر نیست.');

        return Database::transaction(function (\PDO $pdo) use ($data, $animalId, $doctorId, $customerId, $status, $visitDate, $actorUserId) {
            $stmt = $pdo->prepare(
                'INSERT INTO visits
                 (animal_id, customer_id, doctor_id, appointment_id, visit_date, chief_complaint, examination,
                  diagnosis, treatment, prescription, weight_kg, temperature_c, next_visit_date, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $animalId,
                (int)$customerId,
                $doctorId,
                !empty($data['appointment_id']) ? (int)$data['appointment_id'] : null,
                $visitDate,
                self::blankToNull($data['chief_complaint'] ?? null),
                self::blankToNull($data['examination'] ?? null),
                self::blankToNull($data['diagnosis'] ?? null),
                self::blankToNull($data['treatment'] ?? null),
                self::blankToNull($data['prescription'] ?? null),
                isset($data['weight_kg']) ? Validator::nullableFloat($data['weight_kg']) : null,
                isset($data['temperature_c']) ? Validator::nullableFloat($data['temperature_c']) : null,
                self::blankToNull($data['next_visit_date'] ?? null),
                $status,
                $actorUserId,
            ]);
            $id = (int)$pdo->lastInsertId();
            if ($status === 'completed') {
                AnimalService::refreshVisitFlag($animalId);
            }
            Audit::log('visit.create', 'visit', $id, ['animal_id' => $animalId, 'status' => $status], $actorUserId);
            return $id;
        });
    }

    public static function complete(int $visitId, ?int $actorUserId = null): void
    {
        Database::transaction(function (\PDO $pdo) use ($visitId, $actorUserId) {
            $sql = Database::driver() === 'mysql'
                ? 'SELECT * FROM visits WHERE id = ? FOR UPDATE'
                : 'SELECT * FROM visits WHERE id = ?';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$visitId]);
            $visit = $stmt->fetch();
            if (!$visit) throw new DomainException('ویزیت یافت نشد.');
            if ($visit['status'] === 'completed') return; // idempotent
            if ($visit['status'] === 'cancelled') throw new DomainException('ویزیت لغوشده قابل تکمیل نیست.');
            $upd = $pdo->prepare("UPDATE visits SET status = 'completed', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $upd->execute([$visitId]);
            AnimalService::refreshVisitFlag((int)$visit['animal_id']);
            Audit::log('visit.complete', 'visit', $visitId, ['animal_id' => (int)$visit['animal_id']], $actorUserId);
        });
    }

    public static function listForAnimal(int $animalId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT v.*, d.specialty AS doctor_specialty, u.full_name AS doctor_name
             FROM visits v
             JOIN doctors d ON d.id = v.doctor_id
             JOIN users u ON u.id = d.user_id
             WHERE v.animal_id = ? ORDER BY v.visit_date DESC, v.id DESC'
        );
        $stmt->execute([$animalId]);
        return $stmt->fetchAll();
    }

    public static function listRecent(?int $doctorProfileId, int $limit = 50): array
    {
        $pdo = Database::pdo();
        if ($doctorProfileId) {
            $stmt = $pdo->prepare(
                'SELECT v.*, a.name AS animal_name, c.full_name AS customer_name
                 FROM visits v JOIN animals a ON a.id = v.animal_id JOIN customers c ON c.id = v.customer_id
                 WHERE v.doctor_id = ? ORDER BY v.visit_date DESC LIMIT ?'
            );
            $stmt->bindValue(1, $doctorProfileId, \PDO::PARAM_INT);
            $stmt->bindValue(2, $limit, \PDO::PARAM_INT);
        } else {
            $stmt = $pdo->prepare(
                'SELECT v.*, a.name AS animal_name, c.full_name AS customer_name
                 FROM visits v JOIN animals a ON a.id = v.animal_id JOIN customers c ON c.id = v.customer_id
                 ORDER BY v.visit_date DESC LIMIT ?'
            );
            $stmt->bindValue(1, $limit, \PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private static function blankToNull($v): ?string
    {
        if ($v === null) return null;
        $v = trim((string)$v);
        return $v === '' ? null : $v;
    }
}
