<?php
/**
 * Independent User (Member) Registration, Login, Session & Profile Handlers
 */

/**
 * Require an authenticated user session.
 */
function requireUserAuth(): array
{
    initSession();
    if (empty($_SESSION['user_id'])) {
        sendError('Unauthorized. Please log in as a user first.', 401);
    }

    return [
        'id'        => (int) $_SESSION['user_id'],
        'full_name' => $_SESSION['user_name'] ?? '',
        'email'     => $_SESSION['user_email'] ?? '',
        'phone'     => $_SESSION['user_phone'] ?? '',
    ];
}

/**
 * POST /api.php?action=user_register
 * Register a new independent user account in the members table.
 */
function handleUserRegister(PDO $pdo): void
{
    $data = getRequestData();
    $errors = validateRequiredFields($data, ['full_name', 'email', 'phone', 'password']);

    $fullName = cleanString($data['full_name'] ?? '');
    $email    = strtolower(cleanString($data['email'] ?? ''));
    $phone    = cleanString($data['phone'] ?? '');
    $address  = cleanString($data['address'] ?? 'Not provided');
    $password = (string) ($data['password'] ?? '');

    if ($email !== '' && !isValidEmail($email)) {
        $errors['email'] = 'Please provide a valid email address.';
    }
    if ($phone !== '' && !isValidPhone($phone)) {
        $errors['phone'] = 'Please provide a valid phone number.';
    }
    if ($password !== '' && strlen($password) < 6) {
        $errors['password'] = 'Password must be at least 6 characters long.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $dupStmt = $pdo->prepare('SELECT id, email, phone FROM members WHERE email = :email OR phone = :phone LIMIT 1');
    $dupStmt->execute([':email' => $email, ':phone' => $phone]);
    $existing = $dupStmt->fetch();

    if ($existing) {
        if ($existing['email'] === $email) {
            sendError('An account with this email already exists.', 409);
        }
        sendError('An account with this phone number already exists.', 409);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        'INSERT INTO members (full_name, email, phone, address, password_hash)
         VALUES (:full_name, :email, :phone, :address, :password_hash)'
    );
    $stmt->execute([
        ':full_name'     => $fullName,
        ':email'         => $email,
        ':phone'         => $phone,
        ':address'       => $address !== '' ? $address : 'Not provided',
        ':password_hash' => $hash,
    ]);

    $userId = (int) $pdo->lastInsertId();

    initSession();
    session_regenerate_id(true);
    $_SESSION['user_id']    = $userId;
    $_SESSION['user_name']  = $fullName;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_phone'] = $phone;

    sendSuccess('User account registered successfully.', [
        'user' => [
            'id'        => $userId,
            'full_name' => $fullName,
            'email'     => $email,
            'phone'     => $phone,
        ],
    ], 201);
}

/**
 * POST /api.php?action=user_login
 * Authenticate an independent user by email and password.
 */
function handleUserLogin(PDO $pdo): void
{
    $data = getRequestData();
    $errors = validateRequiredFields($data, ['email', 'password']);

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $email    = strtolower(cleanString($data['email']));
    $password = (string) $data['password'];

    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, phone, password_hash FROM members WHERE email = :email LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user || empty($user['password_hash']) || !password_verify($password, $user['password_hash'])) {
        sendError('Invalid email or password.', 401);
    }

    initSession();
    session_regenerate_id(true);
    $_SESSION['user_id']    = (int) $user['id'];
    $_SESSION['user_name']  = $user['full_name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_phone'] = $user['phone'];

    sendSuccess('User logged in successfully.', [
        'user' => [
            'id'        => (int) $user['id'],
            'full_name' => $user['full_name'],
            'email'     => $user['email'],
            'phone'     => $user['phone'],
        ],
    ]);
}

/**
 * GET /api.php?action=user_status
 * Check whether a user is logged in.
 */
function handleUserStatus(): void
{
    $user = requireUserAuth();
    sendSuccess('User is authenticated.', ['user' => $user]);
}

/**
 * POST /api.php?action=user_logout
 * Log out the current user session.
 */
function handleUserLogout(): void
{
    initSession();
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email'], $_SESSION['user_phone']);
    sendSuccess('User logged out successfully.');
}

/**
 * GET /api.php?action=my_fitness_selections
 * Return all fitness selections, active membership expiry, and slot bookings for the logged-in user.
 */
function handleMyFitnessSelections(PDO $pdo): void
{
    $user = requireUserAuth();

    $stmt = $pdo->prepare(
        'SELECT ufs.*,
                DATE_FORMAT(DATE_ADD(DATE(ufs.created_at), INTERVAL (ufs.duration_months * 30 - 1) DAY), "%Y-%m-%d") AS estimated_expiry_date
         FROM user_fitness_selections ufs
         WHERE ufs.email = :email
         ORDER BY ufs.id DESC'
    );
    $stmt->execute([':email' => $user['email']]);
    $selections = $stmt->fetchAll();

    // Fetch current/latest membership for this member
    $msStmt = $pdo->prepare(
        'SELECT m.id, mp.plan_name, m.start_date, m.expiry_date,
                CASE
                    WHEN m.status = "active" AND m.expiry_date < CURDATE() THEN "expired"
                    ELSE m.status
                END AS status
         FROM memberships m
         INNER JOIN membership_plans mp ON mp.id = m.plan_id
         WHERE m.member_id = :member_id
         ORDER BY (m.status = "active") DESC, m.expiry_date DESC, m.id DESC
         LIMIT 1'
    );
    $msStmt->execute([':member_id' => $user['id']]);
    $membership = $msStmt->fetch();

    // Fetch member's slot bookings
    $bkStmt = $pdo->prepare(
        'SELECT b.id, ws.slot_name, ws.start_time, ws.end_time, b.booking_date, b.status
         FROM bookings b
         INNER JOIN workout_slots ws ON ws.id = b.slot_id
         WHERE b.member_id = :member_id
         ORDER BY b.booking_date DESC, b.id DESC'
    );
    $bkStmt->execute([':member_id' => $user['id']]);
    $bookings = $bkStmt->fetchAll();

    sendSuccess('Your fitness selections retrieved successfully.', [
        'selections' => $selections,
        'membership' => $membership ?: null,
        'bookings'   => $bookings,
    ]);
}
