<?php
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'admin';

$_SERVER['REQUEST_METHOD'] = 'POST';

require_once 'includes/csrf.php';
$_POST = [
    'csrf_token' => generateCSRFToken(),
    'title' => 'Test Event',
    'category' => 'Test',
    'venue' => 'Test Venue',
    'start_datetime' => '2027-01-01T10:00',
    'end_datetime' => '2027-01-01T12:00',
    'capacity' => 10,
    'ticket_price' => 0,
];

ob_start();
include 'event_create.php';
$out = ob_get_clean();

if (strpos($out, 'alert-error') !== false) {
    preg_match('/<div class="alert-error".*?>(.*?)<\/div>/s', $out, $m);
    echo "ERROR RENDERED:\n" . trim(strip_tags($m[1]));
} else {
    echo "NO ERROR DIV.\nHeaders:\n";
    print_r(headers_list());
    echo "\nFlash:\n";
    print_r($_SESSION['flash'] ?? []);
}
