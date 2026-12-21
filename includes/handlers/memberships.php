<?php
/**
 * Membership Plan & Member Subscription Handlers
 * Handles creating plans, viewing plans, assigning plans to members,
 * tracking start/expiry dates, and checking membership status.
 */

/**
 * POST /api.php?action=create_plan
 * Create a new membership plan.
 */
function handleCreatePlan(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $errors = validateRequiredFields($data, ['plan_name', 'duration_days', 'price']);

    $planName     = cleanString($data['plan_name'] ?? '');
    $description  = cleanString($data['description'] ?? '');
    $durationDays = filter_var($data['duration_days'] ?? null, FILTER_VALIDATE_INT);
    $price        = filter_var($data['price'] ?? null, FILTER_VALIDATE_FLOAT);
    $isActive     = isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1;

    if ($durationDays === false || $durationDays <= 0) {
        $errors['duration_days'] = 'duration_days must be a positive integer.';
    }

    if ($price === false || $price < 0) {
        $errors['price'] = 'price must be a valid non-negative number.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    // Check for duplicate plan name
    $dupStmt = $pdo->prepare('SELECT id FROM membership_plans WHERE plan_name = :plan_name LIMIT 1');
    $dupStmt->execute([':plan_name' => $planName]);
    if ($dupStmt->fetch()) {
        sendError('A membership plan with this name already exists.', 409);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO membership_plans (plan_name, description, duration_days, price, is_active)
         VALUES (:plan_name, :description, :duration_days, :price, :is_active)'
    );
    $stmt->execute([
        ':plan_name'     => $planName,
        ':description'   => $description !== '' ? $description : null,
        ':duration_days' => $durationDays,
        ':price'         => $price,
        ':is_active'     => $isActive,
    ]);

    $planId = (int) $pdo->lastInsertId();
    $fetchStmt = $pdo->prepare('SELECT * FROM membership_plans WHERE id = :id');
    $fetchStmt->execute([':id' => $planId]);

    sendSuccess('Membership plan created successfully.', $fetchStmt->fetch(), 201);
}

/**
 * GET /api.php?action=list_plans
 * View all membership plans (optionally filter ?active_only=1).
 */
function handleListPlans(PDO $pdo): void
{
    requireAdminAuth();

    $activeOnly = isset($_GET['active_only']) && $_GET['active_only'] === '1';

    if ($activeOnly) {
        $stmt = $pdo->query(
            'SELECT * FROM membership_plans WHERE is_active = 1 ORDER BY price ASC, id ASC'
        );
    } else {
        $stmt = $pdo->query('SELECT * FROM membership_plans ORDER BY id DESC');
    }

    $plans = $stmt->fetchAll();

    sendSuccess('Membership plans retrieved successfully.', [
        'count' => count($plans),
        'plans' => $plans,
    ]);
}

/**
 * POST /api.php?action=assign_membership
 * Assign a membership plan to a member and compute start/expiry dates.
 */
function handleAssignMembership(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $errors = validateRequiredFields($data, ['member_id', 'plan_id']);

    $memberId      = filter_var($data['member_id'] ?? null, FILTER_VALIDATE_INT);
    $planId        = filter_var($data['plan_id'] ?? null, FILTER_VALIDATE_INT);
    $startDate     = isset($data['start_date']) && trim((string) $data['start_date']) !== ''
        ? cleanString($data['start_date'])
        : date('Y-m-d');
    $replaceActive = !empty($data['replace_active']);

    if (!$memberId || $memberId <= 0) {
        $errors['member_id'] = 'A valid member_id is required.';
    }
    if (!$planId || $planId <= 0) {
        $errors['plan_id'] = 'A valid plan_id is required.';
    }
    if (!isValidDate($startDate)) {
        $errors['start_date'] = 'start_date must be in YYYY-MM-DD format.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    try {
        $pdo->beginTransaction();

        // Verify member exists
        $memberStmt = $pdo->prepare('SELECT id, full_name FROM members WHERE id = :id LIMIT 1');
        $memberStmt->execute([':id' => $memberId]);
        $member = $memberStmt->fetch();
        if (!$member) {
            $pdo->rollBack();
            sendError('Member not found.', 404);
        }

        // Verify plan exists and is active
        $planStmt = $pdo->prepare(
            'SELECT id, plan_name, duration_days, price, is_active FROM membership_plans WHERE id = :id LIMIT 1'
        );
        $planStmt->execute([':id' => $planId]);
        $plan = $planStmt->fetch();
        if (!$plan) {
            $pdo->rollBack();
            sendError('Membership plan not found.', 404);
        }
        if ((int) $plan['is_active'] !== 1) {
            $pdo->rollBack();
            sendError('Cannot assign an inactive membership plan.', 400);
        }

        // Automatically mark past-due active memberships for this member as expired
        $expireStmt = $pdo->prepare(
            'UPDATE memberships
             SET status = "expired"
             WHERE member_id = :member_id
               AND status = "active"
               AND expiry_date < CURDATE()'
        );
        $expireStmt->execute([':member_id' => $memberId]);

        // Check if member already has a current active membership
        $activeStmt = $pdo->prepare(
            'SELECT id, start_date, expiry_date
             FROM memberships
             WHERE member_id = :member_id
               AND status = "active"
               AND expiry_date >= :start_date
             LIMIT 1'
        );
        $activeStmt->execute([
            ':member_id'  => $memberId,
            ':start_date' => $startDate,
        ]);
        $existingActive = $activeStmt->fetch();

        if ($existingActive) {
            if ($replaceActive) {
                $cancelOldStmt = $pdo->prepare(
                    'UPDATE memberships SET status = "cancelled" WHERE id = :id'
                );
                $cancelOldStmt->execute([':id' => $existingActive['id']]);
            } else {
                $pdo->rollBack();
                sendError(
                    'Member already has an active membership (ID: ' . $existingActive['id'] .
                    ', expires on ' . $existingActive['expiry_date'] .
                    '). Set replace_active to true to replace it.',
                    409
                );
            }
        }

        // Calculate expiry_date based on plan duration_days
        $startDt    = new DateTime($startDate);
        $expiryDt   = (clone $startDt)->modify('+' . ((int) $plan['duration_days'] - 1) . ' days');
        $expiryDate = $expiryDt->format('Y-m-d');

        $status = ($expiryDate < date('Y-m-d')) ? 'expired' : 'active';

        $insertStmt = $pdo->prepare(
            'INSERT INTO memberships (member_id, plan_id, start_date, expiry_date, status)
             VALUES (:member_id, :plan_id, :start_date, :expiry_date, :status)'
        );
        $insertStmt->execute([
            ':member_id'   => $memberId,
            ':plan_id'     => $planId,
            ':start_date'  => $startDate,
            ':expiry_date' => $expiryDate,
            ':status'      => $status,
        ]);

        $membershipId = (int) $pdo->lastInsertId();
        $pdo->commit();

        $fetchStmt = $pdo->prepare(
            'SELECT m.*, mem.full_name AS member_name, mp.plan_name, mp.duration_days, mp.price
             FROM memberships m
             INNER JOIN members mem ON mem.id = m.member_id
             INNER JOIN membership_plans mp ON mp.id = m.plan_id
             WHERE m.id = :id'
        );
        $fetchStmt->execute([':id' => $membershipId]);

        sendSuccess('Membership assigned successfully.', $fetchStmt->fetch(), 201);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * GET /api.php?action=list_memberships
 * Track all member subscriptions with start and expiry dates.
 */
function handleListMemberships(PDO $pdo): void
{
    requireAdminAuth();

    $memberId = filter_input(INPUT_GET, 'member_id', FILTER_VALIDATE_INT);

    $sql = 'SELECT m.id, m.member_id, mem.full_name AS member_name, mem.email AS member_email,
                   m.plan_id, mp.plan_name, mp.duration_days, mp.price,
                   m.start_date, m.expiry_date,
                   CASE
                       WHEN m.status = "active" AND m.expiry_date < CURDATE() THEN "expired"
                       ELSE m.status
                   END AS status,
                   m.created_at
            FROM memberships m
            INNER JOIN members mem ON mem.id = m.member_id
            INNER JOIN membership_plans mp ON mp.id = m.plan_id';

    $params = [];
    if ($memberId && $memberId > 0) {
        $sql .= ' WHERE m.member_id = :member_id';
        $params[':member_id'] = $memberId;
    }

    $sql .= ' ORDER BY m.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $memberships = $stmt->fetchAll();

    sendSuccess('Memberships retrieved successfully.', [
        'count'       => count($memberships),
        'memberships' => $memberships,
    ]);
}

/**
 * GET /api.php?action=check_membership_status&member_id=1
 * Check whether a member currently has an active membership.
 */
function handleCheckMembershipStatus(PDO $pdo): void
{
    requireAdminAuth();

    $memberId = filter_input(INPUT_GET, 'member_id', FILTER_VALIDATE_INT);
    if (!$memberId || $memberId <= 0) {
        sendError('A valid member_id query parameter is required.', 400);
    }

    // Verify member exists
    $memberStmt = $pdo->prepare('SELECT id, full_name, email FROM members WHERE id = :id LIMIT 1');
    $memberStmt->execute([':id' => $memberId]);
    $member = $memberStmt->fetch();

    if (!$member) {
        sendError('Member not found.', 404);
    }

    // Sync any past-due active memberships to expired
    $syncStmt = $pdo->prepare(
        'UPDATE memberships
         SET status = "expired"
         WHERE member_id = :member_id
           AND status = "active"
           AND expiry_date < CURDATE()'
    );
    $syncStmt->execute([':member_id' => $memberId]);

    // Fetch latest membership
    $stmt = $pdo->prepare(
        'SELECT m.id, m.plan_id, mp.plan_name, m.start_date, m.expiry_date, m.status
         FROM memberships m
         INNER JOIN membership_plans mp ON mp.id = m.plan_id
         WHERE m.member_id = :member_id
         ORDER BY (m.status = "active") DESC, m.expiry_date DESC, m.id DESC
         LIMIT 1'
    );
    $stmt->execute([':member_id' => $memberId]);
    $latest = $stmt->fetch();

    $hasActive = $latest
        && $latest['status'] === 'active'
        && $latest['start_date'] <= date('Y-m-d')
        && $latest['expiry_date'] >= date('Y-m-d');

    sendSuccess('Membership status checked successfully.', [
        'member'                => $member,
        'has_active_membership' => $hasActive,
        'current_membership'    => $latest ?: null,
    ]);
}

/**
 * PUT/POST /api.php?action=update_plan&id=1
 * Update an existing membership plan.
 */
function handleUpdatePlan(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $planId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$planId && isset($data['id'])) {
        $planId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$planId || $planId <= 0) {
        sendError('A valid plan id is required.', 400);
    }

    $existingStmt = $pdo->prepare('SELECT * FROM membership_plans WHERE id = :id LIMIT 1');
    $existingStmt->execute([':id' => $planId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        sendError('Membership plan not found.', 404);
    }

    $planName     = isset($data['plan_name']) ? cleanString($data['plan_name']) : $existing['plan_name'];
    $description  = array_key_exists('description', $data) ? cleanString($data['description']) : ($existing['description'] ?? '');
    $durationDays = isset($data['duration_days']) ? filter_var($data['duration_days'], FILTER_VALIDATE_INT) : (int) $existing['duration_days'];
    $price        = isset($data['price']) ? filter_var($data['price'], FILTER_VALIDATE_FLOAT) : (float) $existing['price'];
    $isActive     = isset($data['is_active']) ? (int) (bool) $data['is_active'] : (int) $existing['is_active'];

    $errors = [];
    if ($planName === '') {
        $errors['plan_name'] = 'The plan_name field cannot be empty.';
    }
    if ($durationDays === false || $durationDays <= 0) {
        $errors['duration_days'] = 'duration_days must be a positive integer.';
    }
    if ($price === false || $price < 0) {
        $errors['price'] = 'price must be a valid non-negative number.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $dupStmt = $pdo->prepare('SELECT id FROM membership_plans WHERE plan_name = :plan_name AND id != :id LIMIT 1');
    $dupStmt->execute([':plan_name' => $planName, ':id' => $planId]);
    if ($dupStmt->fetch()) {
        sendError('Another membership plan with this name already exists.', 409);
    }

    $stmt = $pdo->prepare(
        'UPDATE membership_plans
         SET plan_name = :plan_name,
             description = :description,
             duration_days = :duration_days,
             price = :price,
             is_active = :is_active
         WHERE id = :id'
    );
    $stmt->execute([
        ':plan_name'     => $planName,
        ':description'   => $description !== '' ? $description : null,
        ':duration_days' => $durationDays,
        ':price'         => $price,
        ':is_active'     => $isActive,
        ':id'            => $planId,
    ]);

    $fetchStmt = $pdo->prepare('SELECT * FROM membership_plans WHERE id = :id');
    $fetchStmt->execute([':id' => $planId]);

    sendSuccess('Membership plan updated successfully.', $fetchStmt->fetch());
}

/**
 * DELETE/POST /api.php?action=delete_plan&id=1
 * Delete a membership plan (fails with 409 if referenced by memberships).
 */
function handleDeletePlan(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $planId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$planId && isset($data['id'])) {
        $planId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$planId || $planId <= 0) {
        sendError('A valid plan id is required.', 400);
    }

    $checkStmt = $pdo->prepare('SELECT id FROM membership_plans WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $planId]);
    if (!$checkStmt->fetch()) {
        sendError('Membership plan not found.', 404);
    }

    try {
        $delStmt = $pdo->prepare('DELETE FROM membership_plans WHERE id = :id');
        $delStmt->execute([':id' => $planId]);
        sendSuccess('Membership plan deleted successfully.');
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            sendError('Cannot delete this plan because it is assigned to existing memberships.', 409);
        }
        throw $e;
    }
}

/**
 * PUT/POST /api.php?action=update_membership&id=1
 * Update a membership's start_date, expiry_date, or status.
 */
function handleUpdateMembership(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $membershipId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$membershipId && isset($data['id'])) {
        $membershipId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$membershipId || $membershipId <= 0) {
        sendError('A valid membership id is required.', 400);
    }

    $existingStmt = $pdo->prepare('SELECT * FROM memberships WHERE id = :id LIMIT 1');
    $existingStmt->execute([':id' => $membershipId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        sendError('Membership not found.', 404);
    }

    $startDate  = isset($data['start_date']) ? cleanString($data['start_date']) : $existing['start_date'];
    $expiryDate = isset($data['expiry_date']) ? cleanString($data['expiry_date']) : $existing['expiry_date'];
    $status     = isset($data['status']) ? cleanString($data['status']) : $existing['status'];

    $errors = [];
    if (!isValidDate($startDate)) {
        $errors['start_date'] = 'start_date must be in YYYY-MM-DD format.';
    }
    if (!isValidDate($expiryDate)) {
        $errors['expiry_date'] = 'expiry_date must be in YYYY-MM-DD format.';
    }
    if (empty($errors) && $expiryDate < $startDate) {
        $errors['expiry_date'] = 'expiry_date cannot be earlier than start_date.';
    }
    if (!in_array($status, ['active', 'expired', 'cancelled'], true)) {
        $errors['status'] = 'status must be active, expired, or cancelled.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $stmt = $pdo->prepare(
        'UPDATE memberships
         SET start_date = :start_date,
             expiry_date = :expiry_date,
             status = :status
         WHERE id = :id'
    );
    $stmt->execute([
        ':start_date'  => $startDate,
        ':expiry_date' => $expiryDate,
        ':status'      => $status,
        ':id'          => $membershipId,
    ]);

    $fetchStmt = $pdo->prepare(
        'SELECT m.*, mem.full_name AS member_name, mp.plan_name
         FROM memberships m
         INNER JOIN members mem ON mem.id = m.member_id
         INNER JOIN membership_plans mp ON mp.id = m.plan_id
         WHERE m.id = :id'
    );
    $fetchStmt->execute([':id' => $membershipId]);

    sendSuccess('Membership updated successfully.', $fetchStmt->fetch());
}

/**
 * DELETE/POST /api.php?action=delete_membership&id=1
 * Delete a membership record.
 */
function handleDeleteMembership(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $membershipId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$membershipId && isset($data['id'])) {
        $membershipId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$membershipId || $membershipId <= 0) {
        sendError('A valid membership id is required.', 400);
    }

    $checkStmt = $pdo->prepare('SELECT id FROM memberships WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $membershipId]);
    if (!$checkStmt->fetch()) {
        sendError('Membership not found.', 404);
    }

    $delStmt = $pdo->prepare('DELETE FROM memberships WHERE id = :id');
    $delStmt->execute([':id' => $membershipId]);

    sendSuccess('Membership deleted successfully.');
}
