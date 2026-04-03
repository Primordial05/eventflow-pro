<?php

class User {
    
    public static function getById(int $id): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            unset($user['password_hash']);
            return $user;
        }
        return null;
    }

    public static function getByEmail(string $email): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $user ?: null;
    }

    public static function create(array $data): int {
        $db = getDB();
        $fields = [];
        $placeholders = [];
        $values = [];
        
        foreach ($data as $key => $val) {
            if ($key === 'password') {
                $fields[] = 'password_hash';
                $placeholders[] = '?';
                $values[] = password_hash($val, PASSWORD_BCRYPT);
            } else {
                $fields[] = $key;
                $placeholders[] = '?';
                $values[] = $val;
            }
        }
        
        $sql = "INSERT INTO users (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $db->prepare($sql);
        $stmt->execute($values);
        
        return (int)$db->lastInsertId();
    }

    public static function update(int $id, array $data): bool {
        $db = getDB();
        
        // Never update password_hash through this method
        if (isset($data['password_hash'])) unset($data['password_hash']);
        if (isset($data['password'])) unset($data['password']);
        
        if (empty($data)) return false;
        
        $setClauses = [];
        $values = [];
        
        foreach ($data as $key => $val) {
            $setClauses[] = "$key = ?";
            $values[] = $val;
        }
        $values[] = $id;
        
        $sql = "UPDATE users SET " . implode(', ', $setClauses) . " WHERE id = ?";
        $stmt = $db->prepare($sql);
        
        return $stmt->execute($values);
    }

    public static function updatePassword(int $id, string $newPassword): bool {
        $db = getDB();
        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        return $stmt->execute([$hash, $id]);
    }

    public static function updateAvatar(int $id, string $path): bool {
        $db = getDB();
        $stmt = $db->prepare("UPDATE users SET avatar_path = ? WHERE id = ?");
        return $stmt->execute([$path, $id]);
    }

    public static function getAll(array $filters = []): array {
        $db = getDB();
        $sql = "SELECT * FROM users";
        $whereConditions = [];
        $params = [];
        
        if (!empty($filters['role'])) {
            $whereConditions[] = "role = ?";
            $params[] = $filters['role'];
        }
        
        if (!empty($filters['search'])) {
            $whereConditions[] = "(name LIKE ? OR email LIKE ?)";
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        if (!empty($whereConditions)) {
            $sql .= " WHERE " . implode(" AND ", $whereConditions);
        }
        
        $sql .= " ORDER BY created_at DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($users as &$user) {
            unset($user['password_hash']);
        }
        
        return $users;
    }

    public static function delete(int $id): bool {
        $db = getDB();
        try {
            $db->beginTransaction();
            
            // remove their registrations and payments
            $db->prepare("DELETE FROM payments WHERE user_id = ?")->execute([$id]);
            $db->prepare("DELETE FROM registrations WHERE user_id = ?")->execute([$id]);
            
            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
            $result = $stmt->execute([$id]);
            
            $db->commit();
            return $result;
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return false;
        }
    }

    public static function getActivityLog(int $userId, int $limit = 10): array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM audit_logs WHERE user_id = :user_id ORDER BY created_at DESC LIMIT :limit");
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function emailExists(string $email, int $excludeId = 0): bool {
        $db = getDB();
        $sql = "SELECT COUNT(id) FROM users WHERE email = ?";
        $params = [$email];
        
        if ($excludeId > 0) {
            $sql .= " AND id != ?";
            $params[] = $excludeId;
        }
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        
        return (int)$stmt->fetchColumn() > 0;
    }
}
