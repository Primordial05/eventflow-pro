<?php
header('Content-Type: application/json; charset=utf-8');

session_start();

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../models/Registration.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
        exit;
    }

    if (!isLoggedIn()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Authentication required']);
        exit;
    }

    $role = $_SESSION['role'] ?? 'attendee';
    if (!in_array($role, ['admin', 'organizer'], true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Insufficient permissions']);
        exit;
    }

    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!validateCSRFToken($csrfToken)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
        exit;
    }

    $registrationId = isset($_POST['registration_id']) ? (int) $_POST['registration_id'] : 0;
    $attended = isset($_POST['attended']) ? (int) $_POST['attended'] : -1;

    if ($registrationId <= 0 || !in_array($attended, [0, 1], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
        exit;
    }

    $updated = Registration::toggleAttendance($registrationId, $attended);
    if (!$updated) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to update attendance']);
        exit;
    }

    $db = getDB();
    $auditSql = 'INSERT INTO audit_logs (user_id, action, target_type, target_id, metadata, created_at) VALUES (?, ?, ?, ?, ?, NOW())';
    $stmt = $db->prepare($auditSql);
    $stmt->execute([
        $_SESSION['user_id'] ?? null,
        'attendance.toggled',
        'registration',
        $registrationId,
        json_encode(['attended' => $attended]),
    ]);

    echo json_encode(['success' => true, 'message' => 'Attendance updated']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}

