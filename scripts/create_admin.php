<?php
/**
 * Admin Account Setup Script (CLI Only)
 *
 * Usage:
 *   php scripts/create_admin.php
 *   php scripts/create_admin.php <username> <email> <password> "<full_name>"
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'This script can only be executed from the command line (CLI).',
    ]);
    exit(1);
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

echo "=== Gym Membership System - Create Admin Account ===\n";

$username = $argv[1] ?? '';
$email    = $argv[2] ?? '';
$password = $argv[3] ?? '';
$fullName = $argv[4] ?? '';

if ($username === '') {
    echo 'Enter username: ';
    $username = trim((string) fgets(STDIN));
}
if ($email === '') {
    echo 'Enter email: ';
    $email = trim((string) fgets(STDIN));
}
if ($password === '') {
    echo 'Enter password (min 6 characters): ';
    $password = trim((string) fgets(STDIN));
}
if ($fullName === '') {
    echo 'Enter full name: ';
    $fullName = trim((string) fgets(STDIN));
}

$username = cleanString($username);
$email    = strtolower(cleanString($email));
$fullName = cleanString($fullName);

if ($username === '' || $email === '' || $password === '' || $fullName === '') {
    fwrite(STDERR, "Error: All fields (username, email, password, full_name) are required.\n");
    exit(1);
}

if (!isValidEmail($email)) {
    fwrite(STDERR, "Error: Invalid email format.\n");
    exit(1);
}

if (strlen($password) < 6) {
    fwrite(STDERR, "Error: Password must be at least 6 characters long.\n");
    exit(1);
}

try {
    $pdo = getDatabaseConnection();

    $checkStmt = $pdo->prepare(
        'SELECT id FROM admin_users WHERE username = :username OR email = :email LIMIT 1'
    );
    $checkStmt->execute([
        ':username' => $username,
        ':email'    => $email,
    ]);

    if ($checkStmt->fetch()) {
        fwrite(STDERR, "Error: An admin with that username or email already exists.\n");
        exit(1);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $insertStmt = $pdo->prepare(
        'INSERT INTO admin_users (username, email, password_hash, full_name)
         VALUES (:username, :email, :password_hash, :full_name)'
    );
    $insertStmt->execute([
        ':username'      => $username,
        ':email'         => $email,
        ':password_hash' => $passwordHash,
        ':full_name'     => $fullName,
    ]);

    $adminId = (int) $pdo->lastInsertId();
    echo "Success! Admin account created with ID: {$adminId} (username: {$username}).\n";
} catch (PDOException $e) {
    fwrite(STDERR, "Database error: " . $e->getMessage() . "\n");
    exit(1);
}
