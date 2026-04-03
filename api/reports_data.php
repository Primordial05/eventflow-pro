<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

try {
    if (!isLoggedIn()) {
        throw new Exception('Unauthorized');
    }

    $userId = $_SESSION['user_id'] ?? 0;
    $userRole = $_SESSION['role'] ?? 'user';

    if ($userRole !== 'admin' && $userRole !== 'organizer') {
        throw new Exception('Forbidden');
    }

    $type = $_GET['type'] ?? '';
    $date_from = $_GET['date_from'] ?? null;
    $date_to = $_GET['date_to'] ?? null;

    $isOrganizer = ($userRole === 'organizer');

    $whereParams = [];
    $whereClauses = [];

    if ($isOrganizer) {
        $whereClauses[] = "e.organizer_id = ?";
        $whereParams[] = $userId;
    }

    if (!empty($date_from) && !empty($date_to)) {
        $whereClauses[] = "DATE(e.event_date) BETWEEN ? AND ?";
        $whereParams[] = $date_from;
        $whereParams[] = $date_to;
    }

    $whereSql = "";
    if (count($whereClauses) > 0) {
        $whereSql = "WHERE " . implode(" AND ", $whereClauses);
    }

    switch ($type) {
        case 'attendance_by_event':
            $sql = "SELECT e.title, 
                           COUNT(r.id) as registered, 
                           SUM(CASE WHEN r.status = 'attended' THEN 1 ELSE 0 END) as attended 
                    FROM events e 
                    LEFT JOIN registrations r ON e.id = r.event_id 
                    $whereSql 
                    GROUP BY e.id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($whereParams);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            break;

        case 'revenue_breakdown':
            $sql = "SELECT 
                        SUM(CASE WHEN p.status = 'paid' THEN p.amount ELSE 0 END) as paid,
                        SUM(CASE WHEN p.status = 'pending' THEN p.amount ELSE 0 END) as pending,
                        SUM(CASE WHEN p.status = 'refunded' THEN p.amount ELSE 0 END) as refunded,
                        SUM(p.amount) as total
                    FROM registrations r
                    JOIN events e ON r.event_id = e.id
                    LEFT JOIN payments p ON r.id = p.registration_id
                    $whereSql";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($whereParams);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode([
                'paid' => (float)($row['paid'] ?? 0),
                'pending' => (float)($row['pending'] ?? 0),
                'refunded' => (float)($row['refunded'] ?? 0),
                'total' => (float)($row['total'] ?? 0)
            ]);
            break;

        case 'event_performance':
            $sql = "SELECT e.title, 
                           e.capacity, 
                           COUNT(r.id) as registered,
                           IFNULL(ROUND((COUNT(r.id) / NULLIF(e.capacity, 0)) * 100, 2), 0) as utilization_percent
                    FROM events e
                    LEFT JOIN registrations r ON e.id = r.event_id
                    $whereSql
                    GROUP BY e.id
                    ORDER BY utilization_percent DESC
                    LIMIT 10";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($whereParams);
            $results = array_map(function ($row) {
                return [
                    'title' => $row['title'],
                    'capacity' => (int)$row['capacity'],
                    'registered' => (int)$row['registered'],
                    'utilization_percent' => (float)$row['utilization_percent']
                ];
            }, $stmt->fetchAll(PDO::FETCH_ASSOC));
            echo json_encode($results);
            break;

        case 'registration_trend':
            $trendParams = [];
            $trendClauses = [];
            if ($isOrganizer) {
                $trendClauses[] = "e.organizer_id = ?";
                $trendParams[] = $userId;
            }
            if (!empty($date_from) && !empty($date_to)) {
                $trendClauses[] = "DATE(r.registered_at) BETWEEN ? AND ?";
                $trendParams[] = $date_from;
                $trendParams[] = $date_to;
            }
            $trendWhereSql = count($trendClauses) > 0 ? "WHERE " . implode(" AND ", $trendClauses) : "";

            $sql = "SELECT DATE(r.registered_at) as date, COUNT(r.id) as count
                    FROM registrations r
                    JOIN events e ON r.event_id = e.id
                    $trendWhereSql
                    GROUP BY DATE(r.registered_at)
                    ORDER BY date ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($trendParams);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            break;

        case 'events_by_status':
            $sql = "SELECT status, COUNT(id) as count
                    FROM events e
                    $whereSql
                    GROUP BY status";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($whereParams);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            break;

        case 'top_events':
            $sql = "SELECT e.title, COUNT(r.id) as registered
                    FROM events e
                    LEFT JOIN registrations r ON e.id = r.event_id
                    $whereSql
                    GROUP BY e.id
                    ORDER BY registered DESC
                    LIMIT 5";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($whereParams);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            break;

        default:
            throw new Exception("Invalid dataset type requested.");
    }
} catch (PDOException $e) {
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
