<?php
/**
 * Payment Management Handlers
 * Handles recording payments, viewing payment records, and tracking/updating payment status.
 */

const ALLOWED_PAYMENT_METHODS  = ['cash', 'card', 'upi', 'bank_transfer'];
const ALLOWED_PAYMENT_STATUSES = ['pending', 'completed', 'failed', 'refunded'];

/**
 * POST /api.php?action=record_payment
 * Record a new payment for a member (and optionally link it to a membership).
 */
function handleRecordPayment(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $errors = validateRequiredFields($data, ['member_id', 'amount']);

    $memberId      = filter_var($data['member_id'] ?? null, FILTER_VALIDATE_INT);
    $membershipId  = isset($data['membership_id']) && $data['membership_id'] !== ''
        ? filter_var($data['membership_id'], FILTER_VALIDATE_INT)
        : null;
    $amount        = filter_var($data['amount'] ?? null, FILTER_VALIDATE_FLOAT);
    $paymentMethod = cleanString($data['payment_method'] ?? 'cash');
    $paymentStatus = cleanString($data['payment_status'] ?? 'completed');
    $txReference   = cleanString($data['transaction_reference'] ?? '');
    $notes         = cleanString($data['notes'] ?? '');
    $paymentDate   = isset($data['payment_date']) && trim((string) $data['payment_date']) !== ''
        ? cleanString($data['payment_date'])
        : date('Y-m-d H:i:s');

    if (!$memberId || $memberId <= 0) {
        $errors['member_id'] = 'A valid member_id is required.';
    }
    if (isset($data['membership_id']) && $data['membership_id'] !== '' && (!$membershipId || $membershipId <= 0)) {
        $errors['membership_id'] = 'membership_id must be a valid positive integer.';
    }
    if ($amount === false || $amount <= 0) {
        $errors['amount'] = 'amount must be a positive number.';
    }
    if (!in_array($paymentMethod, ALLOWED_PAYMENT_METHODS, true)) {
        $errors['payment_method'] = 'payment_method must be one of: ' . implode(', ', ALLOWED_PAYMENT_METHODS) . '.';
    }
    if (!in_array($paymentStatus, ALLOWED_PAYMENT_STATUSES, true)) {
        $errors['payment_status'] = 'payment_status must be one of: ' . implode(', ', ALLOWED_PAYMENT_STATUSES) . '.';
    }
    if (!isValidDate($paymentDate, 'Y-m-d H:i:s') && !isValidDate($paymentDate, 'Y-m-d')) {
        $errors['payment_date'] = 'payment_date must be in YYYY-MM-DD or YYYY-MM-DD HH:MM:SS format.';
    } elseif (isValidDate($paymentDate, 'Y-m-d')) {
        $paymentDate .= ' ' . date('H:i:s');
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    // Verify member exists
    $memberStmt = $pdo->prepare('SELECT id FROM members WHERE id = :id LIMIT 1');
    $memberStmt->execute([':id' => $memberId]);
    if (!$memberStmt->fetch()) {
        sendError('Member not found.', 404);
    }

    // Verify membership exists and belongs to this member if provided
    if ($membershipId !== null) {
        $msStmt = $pdo->prepare(
            'SELECT id FROM memberships WHERE id = :id AND member_id = :member_id LIMIT 1'
        );
        $msStmt->execute([
            ':id'        => $membershipId,
            ':member_id' => $memberId,
        ]);
        if (!$msStmt->fetch()) {
            sendError('Membership not found for this member.', 404);
        }
    }

    $stmt = $pdo->prepare(
        'INSERT INTO payments
         (member_id, membership_id, amount, payment_method, payment_status, transaction_reference, payment_date, notes)
         VALUES
         (:member_id, :membership_id, :amount, :payment_method, :payment_status, :transaction_reference, :payment_date, :notes)'
    );
    $stmt->execute([
        ':member_id'             => $memberId,
        ':membership_id'         => $membershipId,
        ':amount'                => $amount,
        ':payment_method'        => $paymentMethod,
        ':payment_status'        => $paymentStatus,
        ':transaction_reference' => $txReference !== '' ? $txReference : null,
        ':payment_date'          => $paymentDate,
        ':notes'                 => $notes !== '' ? $notes : null,
    ]);

    $paymentId = (int) $pdo->lastInsertId();
    $fetchStmt = $pdo->prepare(
        'SELECT p.*, m.full_name AS member_name
         FROM payments p
         INNER JOIN members m ON m.id = p.member_id
         WHERE p.id = :id'
    );
    $fetchStmt->execute([':id' => $paymentId]);

    sendSuccess('Payment recorded successfully.', $fetchStmt->fetch(), 201);
}

/**
 * GET /api.php?action=list_payments
 * View payment records, optionally filtered by ?member_id= or ?payment_status=.
 */
function handleListPayments(PDO $pdo): void
{
    requireAdminAuth();

    $conditions = [];
    $params     = [];

    $memberId = filter_input(INPUT_GET, 'member_id', FILTER_VALIDATE_INT);
    if ($memberId && $memberId > 0) {
        $conditions[]         = 'p.member_id = :member_id';
        $params[':member_id'] = $memberId;
    }

    $status = cleanString($_GET['payment_status'] ?? '');
    if ($status !== '') {
        if (!in_array($status, ALLOWED_PAYMENT_STATUSES, true)) {
            sendError('Invalid payment_status filter.', 400);
        }
        $conditions[]              = 'p.payment_status = :payment_status';
        $params[':payment_status'] = $status;
    }

    $sql = 'SELECT p.id, p.member_id, m.full_name AS member_name, m.email AS member_email,
                   p.membership_id, mp.plan_name,
                   p.amount, p.payment_method, p.payment_status,
                   p.transaction_reference, p.payment_date, p.notes, p.created_at
            FROM payments p
            INNER JOIN members m ON m.id = p.member_id
            LEFT JOIN memberships ms ON ms.id = p.membership_id
            LEFT JOIN membership_plans mp ON mp.id = ms.plan_id';

    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $sql .= ' ORDER BY p.payment_date DESC, p.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $payments = $stmt->fetchAll();

    sendSuccess('Payments retrieved successfully.', [
        'count'    => count($payments),
        'payments' => $payments,
    ]);
}

/**
 * PUT/POST /api.php?action=update_payment_status
 * Update the status of an existing payment record.
 */
function handleUpdatePaymentStatus(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $paymentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$paymentId && isset($data['payment_id'])) {
        $paymentId = filter_var($data['payment_id'], FILTER_VALIDATE_INT);
    }

    $paymentStatus = cleanString($data['payment_status'] ?? '');

    $errors = [];
    if (!$paymentId || $paymentId <= 0) {
        $errors['payment_id'] = 'A valid payment_id is required.';
    }
    if (!in_array($paymentStatus, ALLOWED_PAYMENT_STATUSES, true)) {
        $errors['payment_status'] = 'payment_status must be one of: ' . implode(', ', ALLOWED_PAYMENT_STATUSES) . '.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $checkStmt = $pdo->prepare('SELECT id FROM payments WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $paymentId]);
    if (!$checkStmt->fetch()) {
        sendError('Payment record not found.', 404);
    }

    $updateStmt = $pdo->prepare(
        'UPDATE payments SET payment_status = :payment_status WHERE id = :id'
    );
    $updateStmt->execute([
        ':payment_status' => $paymentStatus,
        ':id'             => $paymentId,
    ]);

    $fetchStmt = $pdo->prepare(
        'SELECT p.*, m.full_name AS member_name
         FROM payments p
         INNER JOIN members m ON m.id = p.member_id
         WHERE p.id = :id'
    );
    $fetchStmt->execute([':id' => $paymentId]);

    sendSuccess('Payment status updated successfully.', $fetchStmt->fetch());
}

/**
 * PUT/POST /api.php?action=update_payment&id=1
 * Update a payment's amount, method, status, reference, or notes.
 */
function handleUpdatePayment(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $paymentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$paymentId && isset($data['id'])) {
        $paymentId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$paymentId || $paymentId <= 0) {
        sendError('A valid payment id is required.', 400);
    }

    $existingStmt = $pdo->prepare('SELECT * FROM payments WHERE id = :id LIMIT 1');
    $existingStmt->execute([':id' => $paymentId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        sendError('Payment record not found.', 404);
    }

    $amount        = isset($data['amount']) ? filter_var($data['amount'], FILTER_VALIDATE_FLOAT) : (float) $existing['amount'];
    $paymentMethod = isset($data['payment_method']) ? cleanString($data['payment_method']) : $existing['payment_method'];
    $paymentStatus = isset($data['payment_status']) ? cleanString($data['payment_status']) : $existing['payment_status'];
    $txReference   = array_key_exists('transaction_reference', $data) ? cleanString($data['transaction_reference']) : ($existing['transaction_reference'] ?? '');
    $notes         = array_key_exists('notes', $data) ? cleanString($data['notes']) : ($existing['notes'] ?? '');

    $errors = [];
    if ($amount === false || $amount <= 0) {
        $errors['amount'] = 'amount must be a positive number.';
    }
    if (!in_array($paymentMethod, ALLOWED_PAYMENT_METHODS, true)) {
        $errors['payment_method'] = 'payment_method must be one of: ' . implode(', ', ALLOWED_PAYMENT_METHODS) . '.';
    }
    if (!in_array($paymentStatus, ALLOWED_PAYMENT_STATUSES, true)) {
        $errors['payment_status'] = 'payment_status must be one of: ' . implode(', ', ALLOWED_PAYMENT_STATUSES) . '.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $stmt = $pdo->prepare(
        'UPDATE payments
         SET amount = :amount,
             payment_method = :payment_method,
             payment_status = :payment_status,
             transaction_reference = :transaction_reference,
             notes = :notes
         WHERE id = :id'
    );
    $stmt->execute([
        ':amount'                => $amount,
        ':payment_method'        => $paymentMethod,
        ':payment_status'        => $paymentStatus,
        ':transaction_reference' => $txReference !== '' ? $txReference : null,
        ':notes'                 => $notes !== '' ? $notes : null,
        ':id'                    => $paymentId,
    ]);

    $fetchStmt = $pdo->prepare(
        'SELECT p.*, m.full_name AS member_name
         FROM payments p
         INNER JOIN members m ON m.id = p.member_id
         WHERE p.id = :id'
    );
    $fetchStmt->execute([':id' => $paymentId]);

    sendSuccess('Payment updated successfully.', $fetchStmt->fetch());
}

/**
 * DELETE/POST /api.php?action=delete_payment&id=1
 * Delete a payment record.
 */
function handleDeletePayment(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $paymentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$paymentId && isset($data['id'])) {
        $paymentId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$paymentId || $paymentId <= 0) {
        sendError('A valid payment id is required.', 400);
    }

    $checkStmt = $pdo->prepare('SELECT id FROM payments WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $paymentId]);
    if (!$checkStmt->fetch()) {
        sendError('Payment record not found.', 404);
    }

    $delStmt = $pdo->prepare('DELETE FROM payments WHERE id = :id');
    $delStmt->execute([':id' => $paymentId]);

    sendSuccess('Payment deleted successfully.');
}
