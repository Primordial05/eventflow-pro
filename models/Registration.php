<?php

require_once __DIR__ . '/../includes/db.php';

class Registration {

    public static function register(int $eventId, int $userId): array {
        $db = getDB();

        $stmt = $db->prepare('SELECT capacity FROM events WHERE id = ? LIMIT 1');
        $stmt->execute([$eventId]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$event) {
            return ['success' => false, 'message' => 'Event not found.'];
        }

        $capacity = (int) $event['capacity'];

        $stmt = $db->prepare('SELECT COUNT(*) FROM registrations WHERE event_id = ?');
        $stmt->execute([$eventId]);
        $registered = (int) $stmt->fetchColumn();

        if ($registered >= $capacity) {
            return ['success' => false, 'message' => 'Event is fully booked.'];
        }

        $stmt = $db->prepare('SELECT COUNT(*) FROM registrations WHERE event_id = ? AND user_id = ?');
        $stmt->execute([$eventId, $userId]);
        if ((int) $stmt->fetchColumn() > 0) {
            return ['success' => false, 'message' => 'User is already registered for this event.'];
        }

        $qrToken = bin2hex(random_bytes(16));
        $stmt = $db->prepare('SELECT COUNT(*) FROM registrations WHERE qr_token = ?');
        $stmt->execute([$qrToken]);
        if ((int) $stmt->fetchColumn() > 0) {
            $qrToken = bin2hex(random_bytes(16));
        }

        $stmt = $db->prepare('INSERT INTO registrations (event_id, user_id, qr_token, registered_at, attended) VALUES (?, ?, ?, NOW(), 0)');
        $success = $stmt->execute([$eventId, $userId, $qrToken]);

        if (!$success) {
            return ['success' => false, 'message' => 'Failed to register for event.'];
        }

        return ['success' => true, 'message' => 'Registration successful.'];
    }

    public static function getByEvent(int $eventId, array $filters = []): array {
        $db = getDB();

        $sql = 'SELECT r.*, u.name AS user_name, u.email, u.student_id, u.employee_id, u.department, p.status AS payment_status, p.amount AS payment_amount, p.currency AS payment_currency, p.method AS payment_method, p.paid_at, p.created_at AS payment_created_at
                FROM registrations r
                LEFT JOIN users u ON u.id = r.user_id
                LEFT JOIN payments p ON p.registration_id = r.id
                WHERE r.event_id = :event_id';

        $params = [':event_id' => $eventId];

        if (!empty($filters['search'])) {
            $searchVal = '%' . $filters['search'] . '%';
            $sql .= ' AND (u.name LIKE :search OR u.student_id LIKE :search OR u.employee_id LIKE :search OR u.id = :user_id)';
            $params[':search'] = $searchVal;
            $params[':user_id'] = is_numeric($filters['search']) ? (int) $filters['search'] : 0;
        }

        $sql .= ' ORDER BY r.registered_at DESC';

        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getByUser(int $userId): array {
        $db = getDB();

        $stmt = $db->prepare('SELECT r.*, e.title AS event_title, e.slug AS event_slug, e.start_datetime, e.end_datetime, e.status AS event_status
                              FROM registrations r
                              LEFT JOIN events e ON e.id = r.event_id
                              WHERE r.user_id = :user_id
                              ORDER BY r.registered_at DESC');
        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function toggleAttendance(int $registrationId, int $attended): bool {
        $db = getDB();
        $stmt = $db->prepare('UPDATE registrations SET attended = ? WHERE id = ?');
        return $stmt->execute([$attended ? 1 : 0, $registrationId]);
    }

    public static function countByEvent(int $eventId): array {
        $db = getDB();

        $stmt = $db->prepare('SELECT COUNT(*) AS total, SUM(CASE WHEN attended = 1 THEN 1 ELSE 0 END) AS attended, SUM(CASE WHEN attended = 0 THEN 1 ELSE 0 END) AS absent FROM registrations WHERE event_id = ?');
        $stmt->execute([$eventId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'total' => (int) ($row['total'] ?? 0),
            'attended' => (int) ($row['attended'] ?? 0),
            'absent' => (int) ($row['absent'] ?? 0),
        ];
    }

    public static function cancelRegistration(int $registrationId): bool {
        $db = getDB();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare('DELETE FROM payments WHERE registration_id = ?');
            $stmt->execute([$registrationId]);

            $stmt = $db->prepare('DELETE FROM registrations WHERE id = ?');
            $stmt->execute([$registrationId]);

            $db->commit();
            return true;
        } catch (Exception $e) {
            $db->rollBack();
            return false;
        }
    }
}

