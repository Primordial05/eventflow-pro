<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

class Event {

    public static function getAll(array $filters = [], int $page = 1, int $perPage = 12): array {
        $db = getDB();
        $offset = max(0, ($page - 1) * $perPage);

        $where = ['1=1'];
        $params = [];

        if (!empty($filters['category'])) {
            $where[] = 'e.category = :category';
            $params[':category'] = $filters['category'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'e.status = :status';
            $params[':status'] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $where[] = 'e.title LIKE :search';
            $params[':search'] = '%' . $filters['search'] . '%';
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'e.start_datetime >= :date_from';
            $params[':date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'e.end_datetime <= :date_to';
            $params[':date_to'] = $filters['date_to'];
        }

        $roleWhere = 'e.status = "published"';

        $currentRole = $_SESSION['role'] ?? 'attendee';
        $currentUserId = $_SESSION['user_id'] ?? 0;

        if ($currentRole === 'admin') {
            $roleWhere = '1=1';
        } elseif ($currentRole === 'organizer') {
            $roleWhere = '(e.organizer_id = :organizer_id OR e.status = "published")';
            $params[':organizer_id'] = $currentUserId;
        } else {
            $roleWhere = 'e.status = "published"';
        }

        $sql = "SELECT e.*, u.name AS organizer_name, c.name AS category_name,\n            (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) as registered_count\n            FROM events e\n            LEFT JOIN users u ON u.id = e.organizer_id\n            LEFT JOIN categories c ON c.name = e.category\n            WHERE " . implode(' AND ', $where) . " AND " . $roleWhere . "\n            ORDER BY e.start_datetime DESC\n            LIMIT :perPage OFFSET :offset";

        $stmt = $db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':perPage', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getById(int $id): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT e.*, u.name AS organizer_name, c.name AS category_name, \n            (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) as registered_count\n            FROM events e\n            LEFT JOIN users u ON u.id = e.organizer_id\n            LEFT JOIN categories c ON c.name = e.category\n            WHERE e.id = ? LIMIT 1");
        $stmt->execute([$id]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);
        return $event ?: null;
    }

    public static function create(array $data): int {
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO events (organizer_id, title, slug, description, category, venue, start_datetime, end_datetime, capacity, ticket_price, cover_image, status, is_public, created_at) VALUES (:organizer_id, :title, :slug, :description, :category, :venue, :start_datetime, :end_datetime, :capacity, :ticket_price, :cover_image, :status, :is_public, NOW())");
        $stmt->execute([
            ':organizer_id' => $data['organizer_id'] ?? 0,
            ':title' => $data['title'] ?? '',
            ':slug' => $data['slug'] ?? '',
            ':description' => $data['description'] ?? '',
            ':category' => $data['category'] ?? '',
            ':venue' => $data['venue'] ?? '',
            ':start_datetime' => $data['start_datetime'] ?? null,
            ':end_datetime' => $data['end_datetime'] ?? null,
            ':capacity' => $data['capacity'] ?? null,
            ':ticket_price' => $data['ticket_price'] ?? 0.00,
            ':cover_image' => $data['cover_image'] ?? null,
            ':status' => $data['status'] ?? 'draft',
            ':is_public' => $data['is_public'] ?? 1,
        ]);
        return (int) $db->lastInsertId();
    }

    public static function update(int $id, array $data): bool {
        $db = getDB();
        $fields = [];
        $params = [':id' => $id];

        $allowed = ['title', 'slug', 'description', 'category', 'venue', 'start_datetime', 'end_datetime', 'capacity', 'ticket_price', 'cover_image', 'status', 'is_public'];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $fields[] = "{$field} = :{$field}";
                $params[":{$field}"] = $data[$field];
            }
        }

        if (empty($fields)) {
            return false;
        }

        $sql = "UPDATE events SET " . implode(', ', $fields) . " WHERE id = :id";
        $stmt = $db->prepare($sql);
        return $stmt->execute($params);
    }

    public static function delete(int $id): bool {
        $db = getDB();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('DELETE FROM payments WHERE registration_id IN (SELECT id FROM registrations WHERE event_id = ?)');
            $stmt->execute([$id]);

            $stmt = $db->prepare('DELETE FROM registrations WHERE event_id = ?');
            $stmt->execute([$id]);

            $stmt = $db->prepare('DELETE FROM events WHERE id = ?');
            $stmt->execute([$id]);

            $db->commit();
            return true;
        } catch (Exception $e) {
            $db->rollBack();
            return false;
        }
    }

    public static function countAll(array $filters = []): int {
        $db = getDB();

        $where = ['1=1'];
        $params = [];

        if (!empty($filters['category'])) {
            $where[] = 'category = :category';
            $params[':category'] = $filters['category'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'status = :status';
            $params[':status'] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $where[] = 'title LIKE :search';
            $params[':search'] = '%' . $filters['search'] . '%';
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'start_datetime >= :date_from';
            $params[':date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'end_datetime <= :date_to';
            $params[':date_to'] = $filters['date_to'];
        }

        $roleWhere = 'status = "published"';
        $currentRole = $_SESSION['role'] ?? 'attendee';
        $currentUserId = $_SESSION['user_id'] ?? 0;

        if ($currentRole === 'admin') {
            $roleWhere = '1=1';
        } elseif ($currentRole === 'organizer') {
            $roleWhere = '(organizer_id = :organizer_id OR status = "published")';
            $params[':organizer_id'] = $currentUserId;
        }

        $sql = "SELECT COUNT(*) FROM events WHERE " . implode(' AND ', $where) . " AND " . $roleWhere;
        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public static function getCategories(): array {
        $db = getDB();
        $stmt = $db->query('SELECT * FROM categories ORDER BY name ASC');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function generateUniqueSlug(string $title, int $excludeId = 0): string {
        $baseSlug = slugify($title);
        $slug = $baseSlug;
        $counter = 1;
        $db = getDB();

        do {
            $sql = 'SELECT COUNT(*) FROM events WHERE slug = :slug' . ($excludeId ? ' AND id != :excludeId' : '');
            $stmt = $db->prepare($sql);
            $params = [':slug' => $slug];
            if ($excludeId) {
                $params[':excludeId'] = $excludeId;
            }
            $stmt->execute($params);
            $exists = (int) $stmt->fetchColumn() > 0;

            if ($exists) {
                $counter++;
                $slug = $baseSlug . '-' . $counter;
            }
        } while ($exists);

        return $slug;
    }

    public static function getByOrganizer(int $organizerId): array {
        $db = getDB();
        $stmt = $db->prepare('SELECT e.*, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) as registered_count FROM events e WHERE e.organizer_id = ? ORDER BY e.start_datetime DESC');
        $stmt->execute([$organizerId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

