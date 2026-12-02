
<?php

require_once __DIR__ . "/../config/db.php";

// Start secure session
if (session_status() === PHP_SESSION_NONE) {

    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS'])
                    && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax'
    ]);

    session_start();
}


// Check whether user is logged in
function isLoggedIn() {

    return isset($_SESSION['user']['id']);

}


// Redirect if user is not logged in
function requireLogin() {

    if (!isLoggedIn()) {

        header("Location: ../login.php");
        exit;

    }

}


// Check user role
function requireRole($role) {

    requireLogin();

    if ($_SESSION['user']['role'] !== $role) {

        http_response_code(403);
        exit("Access Denied: You are not authorized.");

    }

}


// Redirect user according to role
function redirectByRole($role) {

    if ($role === 'admin') {

        header("Location: admin/dashboard.php");

    } elseif ($role === 'doctor') {

        header("Location: doctor/dashboard.php");

    } elseif ($role === 'patient') {

        header("Location: patient/dashboard.php");

    } else {

        header("Location: login.php");

    }

    exit;

}


// Generate CSRF token
function csrfToken() {

    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );

    }

    return $_SESSION['csrf_token'];

}


// Validate CSRF token
function verifyCsrfToken($token) {

    return isset($_SESSION['csrf_token'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);

}

?>
