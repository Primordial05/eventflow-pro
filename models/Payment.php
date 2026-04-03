<?php

require_once __DIR__ . '/../includes/db.php';

class Payment {

    public static function create(int $registrationId, float $amount, string $currency, string $method): int {
        $db = getDB();
        $stmt = $db->prepare('INSERT INTO payments (registration_id, amount, currency, method, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
        $status = 'pending';

        if (!$stmt->execute([$registrationId, $amount, $currency, $method, $status])) {
            return 0;
        }

        return (int) $db->lastInsertId();
    }

    public static function updateStatus(int $paymentId, string $status): bool {
        $db = getDB();
        $stmt = $db->prepare('UPDATE payments SET status = ?, paid_at = NOW() WHERE id = ?');
        return $stmt->execute([$status, $paymentId]);
    }

    public static function getByRegistration(int $registrationId): ?array {
        $db = getDB();
        $stmt = $db->prepare('SELECT * FROM payments WHERE registration_id = ? ORDER BY created_at DESC LIMIT 1');
        $stmt->execute([$registrationId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);

        return $payment ?: null;
    }

    public static function getRevenueByEvent(int $eventId): float {
        $db = getDB();
        $stmt = $db->prepare('SELECT COALESCE(SUM(p.amount), 0) AS revenue FROM payments p JOIN registrations r ON r.id = p.registration_id WHERE r.event_id = ? AND p.status = ?');
        $stmt->execute([$eventId, 'paid']);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return (float) ($row['revenue'] ?? 0.0);
    }

    public static function getRevenueByPeriod(string $dateFrom, string $dateTo, int $organizerId = 0): array {
        $db = getDB();

        $sql = 'SELECT e.id AS event_id, e.title AS event_title, COALESCE(SUM(p.amount), 0) AS revenue
                FROM payments p
                JOIN registrations r ON r.id = p.registration_id
                JOIN events e ON e.id = r.event_id
                WHERE p.status = ? AND p.paid_at BETWEEN ? AND ?';

        $params = ['paid', $dateFrom, $dateTo];

        if ($organizerId > 0) {
            $sql .= ' AND e.organizer_id = ?';
            $params[] = $organizerId;
        }

        $sql .= ' GROUP BY e.id, e.title ORDER BY revenue DESC';

        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

