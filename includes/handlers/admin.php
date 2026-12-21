<?php
/**
 * Admin Management Handlers
 * Handles admin login, authentication check, and logout.
 */

/**
 * POST /api.php?action=admin_login
 * Authenticates an admin user and starts a PHP session.
 */
function handleAdminLogin(PDO $pdo): void
{
    $data = getRequestData();
    $errors = validateRequiredFields($data, ['username', 'password']);

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $identifier = cleanString($data['username']);
    $password   = (string) $data['password'];

    $admin = authenticateAdmin($pdo, $identifier, $password);

    if ($admin === null) {
        sendError('Invalid username/email or password.', 401);
    }

    sendSuccess('Admin logged in successfully.', [
        'admin' => $admin,
    ]);
}

/**
 * GET /api.php?action=admin_status
 * Verifies whether the current session is authenticated as an admin.
 */
function handleAdminStatus(): void
{
    $admin = requireAdminAuth();

    sendSuccess('Admin is authenticated.', [
        'admin' => $admin,
    ]);
}

/**
 * POST /api.php?action=admin_logout
 * Logs out the authenticated admin and destroys the session.
 */
function handleAdminLogout(): void
{
    requireAdminAuth();
    logoutAdmin();

    sendSuccess('Admin logged out successfully.');
}
