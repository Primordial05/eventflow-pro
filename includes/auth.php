<?php

function ensureSessionStarted(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'lifetime' => 86400,
            'path' => '/',
            'secure' => $isSecure,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
        session_start();
        
        // Security headers
        header("X-Frame-Options: DENY");
        header("X-XSS-Protection: 1; mode=block");
        header("X-Content-Type-Options: nosniff");
        header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net;");
    }
}

function isLoggedIn(): bool {
    ensureSessionStarted();
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function currentUser(): array {
    ensureSessionStarted();
    return [
        'user_id' => $_SESSION['user_id'] ?? null,
        'role' => $_SESSION['role'] ?? null,
        'name' => $_SESSION['name'] ?? null,
        'email' => $_SESSION['email'] ?? null,
    ];
}

function hasRole(string $role): bool {
    ensureSessionStarted();
    if (!isset($_SESSION['role'])) {
        return false;
    }
    if ($_SESSION['role'] === 'admin') {
        return true;
    }
    return $_SESSION['role'] === $role;
}

function checkAuth(string $requiredRole = ''): void {
    ensureSessionStarted();

    if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
        header('Location: /login.php');
        exit;
    }

    if ($requiredRole !== '') {
        $userRole = $_SESSION['role'] ?? '';
        if ($userRole !== $requiredRole && $userRole !== 'admin') {
            http_response_code(403);
            echo 'Access denied';
            exit;
        }
    }
}

function logout(): void {
    ensureSessionStarted();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
    header('Location: /login.php');
    exit;
}
