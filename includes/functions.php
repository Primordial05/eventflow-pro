<?php

function slugify(string $text): string
{
    $text = iconv('UTF-8', 'ASCII//TRANSLIT', $text);
    $text = preg_replace('/[^A-Za-z0-9-]+/', '-', $text);
    $text = preg_replace('/-+/', '-', $text);
    $text = trim($text, '-');
    return strtolower($text);
}

function sanitizeOutput(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatDate(string $datetime, string $format = 'd M Y · H:i'): string
{
    $date = date_create($datetime);
    if (!$date) {
        return $datetime;
    }
    return date_format($date, $format);
}

function formatPrice(float $price): string
{
    if ($price <= 0.0) {
        return 'FREE';
    }
    return '$' . number_format($price, 2, '.', ',');
}

function generateUUID(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function getCapacityPercent(int $registered, int $capacity): int
{
    if ($capacity <= 0) {
        return 0;
    }
    $percent = ($registered / $capacity) * 100;
    return (int) min(100, max(0, round($percent)));
}

function truncate(string $text, int $length = 120): string
{
    if (strlen($text) <= $length) {
        return $text;
    }
    return substr($text, 0, $length - 3) . '...';
}

function logAudit(?int $userId, string $action, string $targetType = '', int $targetId = 0): bool
{
    try {
        $db = getDB();
        $stmt = $db->prepare('INSERT INTO audit_logs (user_id, action, target_type, target_id, ip_address, created_at) VALUES (:user_id, :action, :target_type, :target_id, :ip_address, NOW())');
        $stmt->execute([
            ':user_id' => $userId,
            ':action' => $action,
            ':target_type' => $targetType,
            ':target_id' => $targetId,
            ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ]);
        return true;
    } catch (Exception $e) {
        error_log('Audit log failed: ' . $e->getMessage());
        return false;
    }
}
