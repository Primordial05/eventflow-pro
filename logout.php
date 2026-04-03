<?php
session_start();

if (isset($_COOKIE['remember_me'])) {
    setcookie('remember_me', '', time() - 3600, '/');
}

session_unset();
session_destroy();

header('Location: login.php?msg=logged_out');
exit;

