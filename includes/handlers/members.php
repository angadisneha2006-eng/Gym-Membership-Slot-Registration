<?php
/**
 * Member Management Handlers
 * Handles registering, viewing, updating, and listing gym members.
 */

/**
 * POST /api.php?action=register_member
 * Register a new gym member after validating inputs and checking for duplicates.
 */
function handleRegisterMember(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $errors = validateRequiredFields($data, ['full_name', 'email', 'phone', 'address']);

    $fullName = cleanString($data['full_name'] ?? '');
    $email    = strtolower(cleanString($data['email'] ?? ''));
    $phone    = cleanString($data['phone'] ?? '');
    $address  = cleanString($data['address'] ?? '');

    if ($email !== '' && !isValidEmail($email)) {
        $errors['email'] = 'Please provide a valid email address.';
    }

    if ($phone !== '' && !isValidPhone($phone)) {
        $errors['phone'] = 'Please provide a valid phone number (7-20 digits/symbols).';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    // Prevent duplicate member records by email or phone
    $checkStmt = $pdo->prepare(
        'SELECT id, email, phone FROM members WHERE email = :email OR phone = :phone LIMIT 1'
    );
    $checkStmt->execute([
        ':email' => $email,
        ':phone' => $phone,
    ]);
    $existing = $checkStmt->fetch();

    if ($existing) {
        if ($existing['email'] === $email) {
            sendError('A member with this email address already exists.', 409);
        }
        sendError('A member with this phone number already exists.', 409);
    }

    $insertStmt = $pdo->prepare(
        'INSERT INTO members (full_name, email, phone, address)
         VALUES (:full_name, :email, :phone, :address)'
    );
    $insertStmt->execute([
        ':full_name' => $fullName,
        ':email'     => $email,
        ':phone'     => $phone,
        ':address'   => $address,
    ]);

    $memberId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare('SELECT * FROM members WHERE id = :id');
    $stmt->execute([':id' => $memberId]);
    $member = $stmt->fetch();

    sendSuccess('Member registered successfully.', $member, 201);
}

/**
 * GET /api.php?action=list_members
 * Retrieve all member records, with optional ?search= filter.
 */
function handleListMembers(PDO $pdo): void
{
    requireAdminAuth();

    $search = cleanString($_GET['search'] ?? '');

    if ($search !== '') {
        $like = '%' . $search . '%';
        $exactId = ctype_digit($search) ? (int) $search : 0;
        $stmt = $pdo->prepare(
            'SELECT id, full_name, email, phone, address, created_at, updated_at
             FROM members
             WHERE id = :exact_id
                OR full_name LIKE :search_name
                OR email LIKE :search_email
                OR phone LIKE :search_phone
             ORDER BY id DESC'
        );
        $stmt->execute([
            ':exact_id'     => $exactId,
            ':search_name'  => $like,
            ':search_email' => $like,
            ':search_phone' => $like,
        ]);
    } else {
        $stmt = $pdo->query(
            'SELECT id, full_name, email, phone, address, created_at, updated_at
             FROM members
             ORDER BY id DESC'
        );
    }

    $members = $stmt->fetchAll();

    sendSuccess('Members retrieved successfully.', [
        'count'   => count($members),
        'members' => $members,
    ]);
}

/**
 * GET /api.php?action=get_member&id=1
 * View detailed information for a single member, including their memberships.
 */
function handleGetMember(PDO $pdo): void
{
    requireAdminAuth();

    $memberId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$memberId || $memberId <= 0) {
        sendError('A valid member id query parameter is required.', 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM members WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $memberId]);
    $member = $stmt->fetch();

    if (!$member) {
        sendError('Member not found.', 404);
    }

    // Fetch member's memberships along with plan details
    $membershipStmt = $pdo->prepare(
        'SELECT m.id, m.plan_id, mp.plan_name, mp.duration_days, mp.price,
                m.start_date, m.expiry_date,
                CASE
                    WHEN m.status = "active" AND m.expiry_date < CURDATE() THEN "expired"
                    ELSE m.status
                END AS status,
                m.created_at
         FROM memberships m
         INNER JOIN membership_plans mp ON mp.id = m.plan_id
         WHERE m.member_id = :member_id
         ORDER BY m.id DESC'
    );
    $membershipStmt->execute([':member_id' => $memberId]);
    $member['memberships'] = $membershipStmt->fetchAll();

    sendSuccess('Member details retrieved successfully.', $member);
}

/**
 * PUT/POST /api.php?action=update_member&id=1
 * Update an existing member's details.
 */
function handleUpdateMember(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $memberId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$memberId && isset($data['id'])) {
        $memberId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$memberId || $memberId <= 0) {
        sendError('A valid member id is required.', 400);
    }

    $existingStmt = $pdo->prepare('SELECT * FROM members WHERE id = :id LIMIT 1');
    $existingStmt->execute([':id' => $memberId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        sendError('Member not found.', 404);
    }

    $fullName = isset($data['full_name']) ? cleanString($data['full_name']) : $existing['full_name'];
    $email    = isset($data['email']) ? strtolower(cleanString($data['email'])) : $existing['email'];
    $phone    = isset($data['phone']) ? cleanString($data['phone']) : $existing['phone'];
    $address  = isset($data['address']) ? cleanString($data['address']) : $existing['address'];

    $errors = [];
    if ($fullName === '') {
        $errors['full_name'] = 'The full_name field cannot be empty.';
    }
    if (!isValidEmail($email)) {
        $errors['email'] = 'Please provide a valid email address.';
    }
    if (!isValidPhone($phone)) {
        $errors['phone'] = 'Please provide a valid phone number.';
    }
    if ($address === '') {
        $errors['address'] = 'The address field cannot be empty.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    // Check for duplicate email or phone belonging to a different member
    $dupStmt = $pdo->prepare(
        'SELECT id, email, phone FROM members
         WHERE (email = :email OR phone = :phone) AND id != :id
         LIMIT 1'
    );
    $dupStmt->execute([
        ':email' => $email,
        ':phone' => $phone,
        ':id'    => $memberId,
    ]);
    $duplicate = $dupStmt->fetch();

    if ($duplicate) {
        if ($duplicate['email'] === $email) {
            sendError('Another member with this email address already exists.', 409);
        }
        sendError('Another member with this phone number already exists.', 409);
    }

    $updateStmt = $pdo->prepare(
        'UPDATE members
         SET full_name = :full_name,
             email = :email,
             phone = :phone,
             address = :address
         WHERE id = :id'
    );
    $updateStmt->execute([
        ':full_name' => $fullName,
        ':email'     => $email,
        ':phone'     => $phone,
        ':address'   => $address,
        ':id'        => $memberId,
    ]);

    $stmt = $pdo->prepare('SELECT * FROM members WHERE id = :id');
    $stmt->execute([':id' => $memberId]);
    $updated = $stmt->fetch();

    sendSuccess('Member updated successfully.', $updated);
}

/**
 * DELETE/POST /api.php?action=delete_member&id=1
 * Delete a member record (cascades to their memberships, bookings, and payments).
 */
function handleDeleteMember(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $memberId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$memberId && isset($data['id'])) {
        $memberId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$memberId || $memberId <= 0) {
        sendError('A valid member id is required.', 400);
    }

    $checkStmt = $pdo->prepare('SELECT id FROM members WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $memberId]);
    if (!$checkStmt->fetch()) {
        sendError('Member not found.', 404);
    }

    $delStmt = $pdo->prepare('DELETE FROM members WHERE id = :id');
    $delStmt->execute([':id' => $memberId]);

    sendSuccess('Member deleted successfully.');
}
