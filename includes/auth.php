<?php
/**
 * Admin Session Authentication Helpers
 */

/**
 * Initialize a secure PHP session if one is not already active.
 *
 * @return void
 */
function initSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Attempt to authenticate an admin user by username or email and password.
 *
 * @param PDO    $pdo
 * @param string $identifier Username or email address.
 * @param string $password   Plain-text password to verify against stored hash.
 * @return array|null Admin record (without password_hash) on success, or null on failure.
 */
function authenticateAdmin(PDO $pdo, string $identifier, string $password): ?array
{
    $sql = 'SELECT id, username, email, password_hash, full_name
            FROM admin_users
            WHERE username = :username OR email = :email
            LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':username' => $identifier,
        ':email'    => $identifier,
    ]);

    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        return null;
    }

    initSession();
    session_regenerate_id(true);

    $_SESSION['admin_id']        = (int) $admin['id'];
    $_SESSION['admin_username']  = $admin['username'];
    $_SESSION['admin_email']     = $admin['email'];
    $_SESSION['admin_full_name'] = $admin['full_name'];
    $_SESSION['logged_in_at']    = date('Y-m-d H:i:s');

    unset($admin['password_hash']);

    return $admin;
}

/**
 * Return currently authenticated admin session details, or null if not logged in.
 *
 * @return array|null
 */
function getAuthenticatedAdmin(): ?array
{
    initSession();

    if (empty($_SESSION['admin_id'])) {
        return null;
    }

    return [
        'id'           => (int) $_SESSION['admin_id'],
        'username'     => $_SESSION['admin_username'] ?? '',
        'email'        => $_SESSION['admin_email'] ?? '',
        'full_name'    => $_SESSION['admin_full_name'] ?? '',
        'logged_in_at' => $_SESSION['logged_in_at'] ?? null,
    ];
}

/**
 * Require an authenticated admin session. Sends 401 JSON and exits if unauthenticated.
 *
 * @return array Authenticated admin session data.
 */
function requireAdminAuth(): array
{
    $admin = getAuthenticatedAdmin();

    if ($admin === null) {
        sendError('Unauthorized. Please log in as an admin first.', 401);
    }

    return $admin;
}

/**
 * Destroy the current admin session and log the admin out.
 *
 * @return void
 */
function logoutAdmin(): void
{
    initSession();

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
}
