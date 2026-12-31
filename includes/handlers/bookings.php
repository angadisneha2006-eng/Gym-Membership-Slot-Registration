<?php
/**
 * Slot Booking Management Handlers
 * Handles booking workout slots (with transactions & membership/capacity checks),
 * viewing bookings, and cancelling bookings.
 */

/**
 * POST /api.php?action=book_slot
 * Book a workout slot for a member on a specific date.
 * Uses a database transaction to prevent overbooking and duplicate bookings.
 */
function handleBookSlot(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $errors = validateRequiredFields($data, ['member_id', 'slot_id', 'booking_date']);

    $memberId    = filter_var($data['member_id'] ?? null, FILTER_VALIDATE_INT);
    $slotId      = filter_var($data['slot_id'] ?? null, FILTER_VALIDATE_INT);
    $bookingDate = cleanString($data['booking_date'] ?? '');

    if (!$memberId || $memberId <= 0) {
        $errors['member_id'] = 'A valid member_id is required.';
    }
    if (!$slotId || $slotId <= 0) {
        $errors['slot_id'] = 'A valid slot_id is required.';
    }
    if ($bookingDate !== '' && !isValidDate($bookingDate)) {
        $errors['booking_date'] = 'booking_date must be in YYYY-MM-DD format.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    try {
        $pdo->beginTransaction();

        // 1. Verify member exists
        $memberStmt = $pdo->prepare('SELECT id, full_name FROM members WHERE id = :id LIMIT 1');
        $memberStmt->execute([':id' => $memberId]);
        $member = $memberStmt->fetch();

        if (!$member) {
            $pdo->rollBack();
            sendError('Member not found.', 404);
        }

        // 2. Sync any expired memberships for this member, then check for an active membership
        $expireStmt = $pdo->prepare(
            'UPDATE memberships
             SET status = "expired"
             WHERE member_id = :member_id
               AND status = "active"
               AND expiry_date < CURDATE()'
        );
        $expireStmt->execute([':member_id' => $memberId]);

        $membershipStmt = $pdo->prepare(
            'SELECT id, start_date, expiry_date
             FROM memberships
             WHERE member_id = :member_id
               AND status = "active"
               AND start_date <= :booking_date_start
               AND expiry_date >= :booking_date_end
             LIMIT 1'
        );
        $membershipStmt->execute([
            ':member_id'          => $memberId,
            ':booking_date_start' => $bookingDate,
            ':booking_date_end'   => $bookingDate,
        ]);

        if (!$membershipStmt->fetch()) {
            $pdo->rollBack();
            sendError(
                'Member does not have an active membership valid for ' . $bookingDate . '.',
                403
            );
        }

        // 3. Lock the workout slot row for update so concurrent bookings cannot exceed capacity
        $slotStmt = $pdo->prepare(
            'SELECT id, slot_name, start_time, end_time, max_capacity, is_active
             FROM workout_slots
             WHERE id = :id
             FOR UPDATE'
        );
        $slotStmt->execute([':id' => $slotId]);
        $slot = $slotStmt->fetch();

        if (!$slot) {
            $pdo->rollBack();
            sendError('Workout slot not found.', 404);
        }

        if ((int) $slot['is_active'] !== 1) {
            $pdo->rollBack();
            sendError('This workout slot is currently inactive.', 400);
        }

        // 4. Prevent duplicate confirmed booking for the same member, slot, and date
        $dupStmt = $pdo->prepare(
            'SELECT id FROM bookings
             WHERE member_id = :member_id
               AND slot_id = :slot_id
               AND booking_date = :booking_date
               AND status = "confirmed"
             LIMIT 1'
        );
        $dupStmt->execute([
            ':member_id'    => $memberId,
            ':slot_id'      => $slotId,
            ':booking_date' => $bookingDate,
        ]);

        if ($dupStmt->fetch()) {
            $pdo->rollBack();
            sendError(
                'Duplicate booking: member already has a confirmed booking for this slot on ' . $bookingDate . '.',
                409
            );
        }

        // 5. Check slot capacity for the requested booking date
        $countStmt = $pdo->prepare(
            'SELECT COUNT(*) AS booked_count
             FROM bookings
             WHERE slot_id = :slot_id
               AND booking_date = :booking_date
               AND status = "confirmed"'
        );
        $countStmt->execute([
            ':slot_id'      => $slotId,
            ':booking_date' => $bookingDate,
        ]);
        $bookedCount = (int) $countStmt->fetchColumn();

        if ($bookedCount >= (int) $slot['max_capacity']) {
            $pdo->rollBack();
            sendError(
                'This workout slot is full for ' . $bookingDate . ' (capacity: ' . $slot['max_capacity'] . ').',
                409
            );
        }

        // 6. Create the booking
        $insertStmt = $pdo->prepare(
            'INSERT INTO bookings (member_id, slot_id, booking_date, status)
             VALUES (:member_id, :slot_id, :booking_date, "confirmed")'
        );
        $insertStmt->execute([
            ':member_id'    => $memberId,
            ':slot_id'      => $slotId,
            ':booking_date' => $bookingDate,
        ]);

        $bookingId = (int) $pdo->lastInsertId();
        $pdo->commit();

        $fetchStmt = $pdo->prepare(
            'SELECT b.id, b.member_id, m.full_name AS member_name,
                    b.slot_id, ws.slot_name, ws.start_time, ws.end_time,
                    b.booking_date, b.status, b.created_at
             FROM bookings b
             INNER JOIN members m ON m.id = b.member_id
             INNER JOIN workout_slots ws ON ws.id = b.slot_id
             WHERE b.id = :id'
        );
        $fetchStmt->execute([':id' => $bookingId]);

        sendSuccess('Workout slot booked successfully.', $fetchStmt->fetch(), 201);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * GET /api.php?action=list_bookings
 * View bookings, optionally filtered by member_id, slot_id, booking_date, or status.
 */
function handleListBookings(PDO $pdo): void
{
    requireAdminAuth();

    $conditions = [];
    $params     = [];

    $memberId = filter_input(INPUT_GET, 'member_id', FILTER_VALIDATE_INT);
    if ($memberId && $memberId > 0) {
        $conditions[]         = 'b.member_id = :member_id';
        $params[':member_id'] = $memberId;
    }

    $slotId = filter_input(INPUT_GET, 'slot_id', FILTER_VALIDATE_INT);
    if ($slotId && $slotId > 0) {
        $conditions[]       = 'b.slot_id = :slot_id';
        $params[':slot_id'] = $slotId;
    }

    $bookingDate = cleanString($_GET['booking_date'] ?? '');
    if ($bookingDate !== '') {
        if (!isValidDate($bookingDate)) {
            sendError('booking_date must be in YYYY-MM-DD format.', 400);
        }
        $conditions[]            = 'b.booking_date = :booking_date';
        $params[':booking_date'] = $bookingDate;
    }

    $status = cleanString($_GET['status'] ?? '');
    if ($status !== '') {
        if (!in_array($status, ['confirmed', 'cancelled'], true)) {
            sendError('status must be either confirmed or cancelled.', 400);
        }
        $conditions[]      = 'b.status = :status';
        $params[':status'] = $status;
    }

    $sql = 'SELECT b.id, b.member_id, m.full_name AS member_name, m.email AS member_email,
                   b.slot_id, ws.slot_name, ws.start_time, ws.end_time,
                   b.booking_date, b.status, b.created_at, b.updated_at,
                   (SELECT ms.start_date
                    FROM memberships ms
                    WHERE ms.member_id = b.member_id
                    ORDER BY (ms.status = "active") DESC, ms.expiry_date DESC, ms.id DESC
                    LIMIT 1) AS membership_start_date,
                   (SELECT ms.expiry_date
                    FROM memberships ms
                    WHERE ms.member_id = b.member_id
                    ORDER BY (ms.status = "active") DESC, ms.expiry_date DESC, ms.id DESC
                    LIMIT 1) AS membership_expiry_date
            FROM bookings b
            INNER JOIN members m ON m.id = b.member_id
            INNER JOIN workout_slots ws ON ws.id = b.slot_id';

    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $sql .= ' ORDER BY b.booking_date DESC, ws.start_time ASC, b.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $bookings = $stmt->fetchAll();

    sendSuccess('Bookings retrieved successfully.', [
        'count'    => count($bookings),
        'bookings' => $bookings,
    ]);
}

/**
 * POST/PUT /api.php?action=cancel_booking
 * Cancel an existing confirmed booking.
 */
function handleCancelBooking(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$bookingId && isset($data['booking_id'])) {
        $bookingId = filter_var($data['booking_id'], FILTER_VALIDATE_INT);
    }

    if (!$bookingId || $bookingId <= 0) {
        sendError('A valid booking_id is required.', 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM bookings WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $bookingId]);
    $booking = $stmt->fetch();

    if (!$booking) {
        sendError('Booking not found.', 404);
    }

    if ($booking['status'] === 'cancelled') {
        sendError('This booking is already cancelled.', 409);
    }

    $updateStmt = $pdo->prepare(
        'UPDATE bookings SET status = "cancelled" WHERE id = :id'
    );
    $updateStmt->execute([':id' => $bookingId]);

    $fetchStmt = $pdo->prepare(
        'SELECT b.id, b.member_id, m.full_name AS member_name,
                b.slot_id, ws.slot_name, b.booking_date, b.status, b.updated_at
         FROM bookings b
         INNER JOIN members m ON m.id = b.member_id
         INNER JOIN workout_slots ws ON ws.id = b.slot_id
         WHERE b.id = :id'
    );
    $fetchStmt->execute([':id' => $bookingId]);

    sendSuccess('Booking cancelled successfully.', $fetchStmt->fetch());
}

/**
 * PUT/POST /api.php?action=update_booking&id=1
 * Update a booking's slot_id, booking_date, or status (with transaction checks).
 */
function handleUpdateBooking(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$bookingId && isset($data['id'])) {
        $bookingId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$bookingId || $bookingId <= 0) {
        sendError('A valid booking id is required.', 400);
    }

    $existingStmt = $pdo->prepare('SELECT * FROM bookings WHERE id = :id LIMIT 1');
    $existingStmt->execute([':id' => $bookingId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        sendError('Booking not found.', 404);
    }

    $slotId      = isset($data['slot_id']) ? filter_var($data['slot_id'], FILTER_VALIDATE_INT) : (int) $existing['slot_id'];
    $bookingDate = isset($data['booking_date']) ? cleanString($data['booking_date']) : $existing['booking_date'];
    $status      = isset($data['status']) ? cleanString($data['status']) : $existing['status'];

    $errors = [];
    if (!$slotId || $slotId <= 0) {
        $errors['slot_id'] = 'A valid slot_id is required.';
    }
    if (!isValidDate($bookingDate)) {
        $errors['booking_date'] = 'booking_date must be in YYYY-MM-DD format.';
    }
    if (!in_array($status, ['confirmed', 'cancelled'], true)) {
        $errors['status'] = 'status must be confirmed or cancelled.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    try {
        $pdo->beginTransaction();

        if ($status === 'confirmed') {
            $msStmt = $pdo->prepare(
                'SELECT id FROM memberships
                 WHERE member_id = :member_id
                   AND status = "active"
                   AND start_date <= :booking_date_start
                   AND expiry_date >= :booking_date_end
                 LIMIT 1'
            );
            $msStmt->execute([
                ':member_id'          => (int) $existing['member_id'],
                ':booking_date_start' => $bookingDate,
                ':booking_date_end'   => $bookingDate,
            ]);
            if (!$msStmt->fetch()) {
                $pdo->rollBack();
                sendError('Member does not have an active membership valid for ' . $bookingDate . '.', 403);
            }

            $slotStmt = $pdo->prepare('SELECT id, max_capacity, is_active FROM workout_slots WHERE id = :id FOR UPDATE');
            $slotStmt->execute([':id' => $slotId]);
            $slot = $slotStmt->fetch();
            if (!$slot || (int) $slot['is_active'] !== 1) {
                $pdo->rollBack();
                sendError('Selected workout slot is unavailable.', 400);
            }

            $dupStmt = $pdo->prepare(
                'SELECT id FROM bookings
                 WHERE member_id = :member_id AND slot_id = :slot_id AND booking_date = :booking_date
                   AND status = "confirmed" AND id != :id
                 LIMIT 1'
            );
            $dupStmt->execute([
                ':member_id'    => (int) $existing['member_id'],
                ':slot_id'      => $slotId,
                ':booking_date' => $bookingDate,
                ':id'           => $bookingId,
            ]);
            if ($dupStmt->fetch()) {
                $pdo->rollBack();
                sendError('Duplicate booking for this member, slot, and date.', 409);
            }

            $countStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM bookings
                 WHERE slot_id = :slot_id AND booking_date = :booking_date AND status = "confirmed" AND id != :id'
            );
            $countStmt->execute([
                ':slot_id'      => $slotId,
                ':booking_date' => $bookingDate,
                ':id'           => $bookingId,
            ]);
            if ((int) $countStmt->fetchColumn() >= (int) $slot['max_capacity']) {
                $pdo->rollBack();
                sendError('This workout slot is full for ' . $bookingDate . '.', 409);
            }
        }

        $updStmt = $pdo->prepare(
            'UPDATE bookings SET slot_id = :slot_id, booking_date = :booking_date, status = :status WHERE id = :id'
        );
        $updStmt->execute([
            ':slot_id'      => $slotId,
            ':booking_date' => $bookingDate,
            ':status'       => $status,
            ':id'           => $bookingId,
        ]);

        $pdo->commit();

        $fetchStmt = $pdo->prepare(
            'SELECT b.id, b.member_id, m.full_name AS member_name,
                    b.slot_id, ws.slot_name, ws.start_time, ws.end_time,
                    b.booking_date, b.status, b.updated_at
             FROM bookings b
             INNER JOIN members m ON m.id = b.member_id
             INNER JOIN workout_slots ws ON ws.id = b.slot_id
             WHERE b.id = :id'
        );
        $fetchStmt->execute([':id' => $bookingId]);

        sendSuccess('Booking updated successfully.', $fetchStmt->fetch());
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * DELETE/POST /api.php?action=delete_booking&id=1
 * Permanently delete a booking record.
 */
function handleDeleteBooking(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$bookingId && isset($data['id'])) {
        $bookingId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$bookingId || $bookingId <= 0) {
        sendError('A valid booking id is required.', 400);
    }

    $checkStmt = $pdo->prepare('SELECT id FROM bookings WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $bookingId]);
    if (!$checkStmt->fetch()) {
        sendError('Booking not found.', 404);
    }

    $delStmt = $pdo->prepare('DELETE FROM bookings WHERE id = :id');
    $delStmt->execute([':id' => $bookingId]);

    sendSuccess('Booking deleted successfully.');
}
