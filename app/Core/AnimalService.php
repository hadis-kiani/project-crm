<?php
namespace App\Core;

/**
 * Animal domain logic (Phase 2):
 * - visit status: visited iff a completed visit by a doctor exists (see docs/01-database.md)
 * - per-customer cap on UNVISITED animals (default 3, 0 = unlimited), enforced server-side
 *   inside a transaction with a row lock on the customer (MySQL; serialized writes on SQLite).
 */
class AnimalService
{
    public const SPECIES = ['dog' => 'سگ', 'cat' => 'گربه', 'bird' => 'پرنده', 'rabbit' => 'خرگوش', 'reptile' => 'خزنده', 'fish' => 'ماهی', 'other' => 'سایر'];
    public const GENDERS = ['male' => 'نر', 'female' => 'ماده', 'unknown' => 'نامشخص'];

    public static function countUnvisited(int $customerId): int
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM animals WHERE customer_id = ? AND has_completed_visit = 0 AND is_active = 1'
        );
        $stmt->execute([$customerId]);
        return (int)$stmt->fetchColumn();
    }

    /** @return array{cap:int, used:int, remaining:?int, unlimited:bool} */
    public static function quota(int $customerId): array
    {
        $cap = Settings::getInt('max_unvisited_animals_per_customer', 3);
        $used = self::countUnvisited($customerId);
        return [
            'cap' => $cap,
            'used' => $used,
            'unlimited' => $cap <= 0,
            'remaining' => $cap <= 0 ? null : max(0, $cap - $used),
        ];
    }

    /**
     * Create an animal. $data keys mirror the animals table (photo_path optional).
     * @throws DomainException when the unvisited cap is reached (unless $overrideCap).
     */
    public static function create(array $data, int $customerId, string $registeredBy, ?int $actorUserId = null, bool $overrideCap = false): int
    {
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') throw new DomainException('نام حیوان را وارد کنید.');
        $species = Validator::inList($data['species'] ?? 'other', array_keys(self::SPECIES), 'گونه');
        $gender = Validator::inList($data['gender'] ?? 'unknown', array_keys(self::GENDERS), 'جنسیت');

        return Database::transaction(function (\PDO $pdo) use ($data, $customerId, $registeredBy, $actorUserId, $overrideCap, $name, $species, $gender) {
            // Lock the customer row (MySQL FOR UPDATE; SQLite serializes writers).
            if (Database::driver() === 'mysql') {
                $lock = $pdo->prepare('SELECT id FROM customers WHERE id = ? FOR UPDATE');
                $lock->execute([$customerId]);
                if ($lock->fetch() === false) throw new DomainException('مشتری یافت نشد.');
            } else {
                $chk = $pdo->prepare('SELECT id FROM customers WHERE id = ?');
                $chk->execute([$customerId]);
                if ($chk->fetch() === false) throw new DomainException('مشتری یافت نشد.');
            }

            $cap = Settings::getInt('max_unvisited_animals_per_customer', 3);
            if ($cap > 0 && !$overrideCap) {
                $used = self::countUnvisited($customerId);
                if ($used >= $cap) {
                    throw new DomainException(
                        'سقف مجاز حیوانِ ویزیت‌نشده برای این مشتری تکمیل است (' . fa_num($used) . ' از ' . fa_num($cap) . '). ' .
                        'ابتدا برای یکی از حیوان‌ها ویزیت ثبت کنید تا امکان ثبت حیوان جدید ویزیت‌نشده فراهم شود.'
                    );
                }
            }

            $stmt = $pdo->prepare(
                'INSERT INTO animals
                 (customer_id, name, species, breed, gender, birth_date, weight_kg, color, microchip, is_neutered,
                  allergies, chronic_conditions, current_medications, notes, photo_path, registered_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $customerId,
                $name,
                $species,
                self::blankToNull($data['breed'] ?? null),
                $gender,
                self::blankToNull($data['birth_date'] ?? null),
                isset($data['weight_kg']) ? Validator::nullableFloat($data['weight_kg']) : null,
                self::blankToNull($data['color'] ?? null),
                self::blankToNull($data['microchip'] ?? null),
                !empty($data['is_neutered']) ? 1 : 0,
                self::blankToNull($data['allergies'] ?? null),
                self::blankToNull($data['chronic_conditions'] ?? null),
                self::blankToNull($data['current_medications'] ?? null),
                self::blankToNull($data['notes'] ?? null),
                self::blankToNull($data['photo_path'] ?? null),
                $registeredBy === 'customer' ? 'customer' : 'staff',
            ]);
            $id = (int)$pdo->lastInsertId();
            if ($overrideCap && $cap > 0) {
                Audit::log('animal.cap_override', 'animal', $id, ['customer_id' => $customerId, 'cap' => $cap], $actorUserId);
            }
            Audit::log('animal.create', 'animal', $id, ['customer_id' => $customerId, 'by' => $registeredBy], $actorUserId);
            return $id;
        });
    }

    public static function update(int $animalId, array $data, ?int $actorUserId = null): void
    {
        $existing = self::getById($animalId);
        if (!$existing) throw new DomainException('حیوان یافت نشد.');
        $fields = [];
        $values = [];
        $map = [
            'name' => trim((string)($data['name'] ?? $existing['name'])),
        ];
        if ($map['name'] === '') throw new DomainException('نام حیوان را وارد کنید.');
        $allowed = ['name','species','breed','gender','birth_date','weight_kg','color','microchip','is_neutered',
                    'allergies','chronic_conditions','current_medications','notes','photo_path','is_active'];
        foreach ($allowed as $f) {
            if (!array_key_exists($f, $data)) continue;
            if ($f === 'species') $data[$f] = Validator::inList($data[$f], array_keys(self::SPECIES), 'گونه');
            if ($f === 'gender') $data[$f] = Validator::inList($data[$f], array_keys(self::GENDERS), 'جنسیت');
            if ($f === 'weight_kg') $data[$f] = Validator::nullableFloat($data[$f]);
            if ($f === 'is_neutered' || $f === 'is_active') $data[$f] = !empty($data[$f]) ? 1 : 0;
            if (in_array($f, ['breed','color','microchip','allergies','chronic_conditions','current_medications','notes','photo_path','birth_date'], true)) {
                $data[$f] = self::blankToNull($data[$f]);
            }
            $fields[] = $f . ' = ?';
            $values[] = $data[$f];
        }
        if (!$fields) return;
        $values[] = $animalId;
        $stmt = Database::pdo()->prepare('UPDATE animals SET ' . implode(', ', $fields) . ' WHERE id = ?');
        $stmt->execute($values);
        Audit::log('animal.update', 'animal', $animalId, null, $actorUserId);
    }

    public static function getById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT a.*, c.full_name AS customer_name, c.mobile AS customer_mobile
             FROM animals a JOIN customers c ON c.id = a.customer_id WHERE a.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * List animals. $filter: all|unvisited|visited. $customerId null = all customers (staff).
     */
    public static function listAnimals(?int $customerId, string $filter = 'all', string $search = '', int $limit = 100, int $offset = 0): array
    {
        $where = ['1=1'];
        $params = [];
        if ($customerId !== null) { $where[] = 'a.customer_id = ?'; $params[] = $customerId; }
        if ($filter === 'unvisited') $where[] = 'a.has_completed_visit = 0';
        elseif ($filter === 'visited') $where[] = 'a.has_completed_visit = 1';
        if (trim($search) !== '') {
            $where[] = '(a.name LIKE ? OR a.breed LIKE ? OR c.full_name LIKE ? OR a.microchip LIKE ?)';
            $like = '%' . trim($search) . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $params[] = $limit; $params[] = $offset;
        $stmt = Database::pdo()->prepare(
            'SELECT a.*, c.full_name AS customer_name, c.mobile AS customer_mobile
             FROM animals a JOIN customers c ON c.id = a.customer_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY a.has_completed_visit ASC, a.created_at DESC
             LIMIT ? OFFSET ?'
        );
        // LIMIT placeholders need ints on some drivers; bind explicitly.
        foreach ($params as $i => $v) {
            $stmt->bindValue($i + 1, $v, is_int($v) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function isVisited(array $animal): bool
    {
        return !empty($animal['has_completed_visit']);
    }

    /**
     * Recompute the stored flag from the source of truth (visits).
     * Called by VisitService after a completion; also used by nightly recheck.
     */
    public static function refreshVisitFlag(int $animalId): bool
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS cnt, MIN(visit_date) AS first_at FROM visits WHERE animal_id = ? AND doctor_id IS NOT NULL AND status = 'completed'"
        );
        $stmt->execute([$animalId]);
        $row = $stmt->fetch();
        $count = (int)($row['cnt'] ?? 0);
        $first = $row['first_at'] ?? null;
        $visited = $count > 0 ? 1 : 0;
        $upd = $pdo->prepare('UPDATE animals SET has_completed_visit = ?, first_visit_at = COALESCE(first_visit_at, ?) WHERE id = ?');
        $upd->execute([$visited, $visited ? $first : null, $animalId]);
        return (bool)$visited;
    }

    public static function recheckAllFlags(): int
    {
        $ids = Database::pdo()->query('SELECT id FROM animals')->fetchAll(\PDO::FETCH_COLUMN);
        $changed = 0;
        foreach ($ids as $id) {
            $before = self::getById((int)$id);
            $now = self::refreshVisitFlag((int)$id);
            if ($before && (bool)$before['has_completed_visit'] !== $now) $changed++;
        }
        return $changed;
    }

    private static function blankToNull($v): ?string
    {
        if ($v === null) return null;
        $v = trim((string)$v);
        return $v === '' ? null : $v;
    }
}
