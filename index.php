<?php
session_start();

if (isset($_SESSION['user_id'])) {
    header('Location: events.php');
    exit;
}

header('Location: login.php');
exit;
