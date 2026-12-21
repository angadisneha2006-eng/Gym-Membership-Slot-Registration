<?php
/**
 * Workout Slot Management Handlers
 * Handles creating workout slots, viewing available slots with capacity,
 * and updating maximum slot capacity.
 */

/**
 * POST /api.php?action=create_slot
 * Create a new workout slot with a maximum capacity.
 */
function handleCreateSlot(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $errors = validateRequiredFields($data, ['slot_name', 'start_time', 'end_time', 'max_capacity']);

    $slotName    = cleanString($data['slot_name'] ?? '');
    $description = cleanString($data['description'] ?? '');
    $startTime   = cleanString($data['start_time'] ?? '');
    $endTime     = cleanString($data['end_time'] ?? '');
    $maxCapacity = filter_var($data['max_capacity'] ?? null, FILTER_VALIDATE_INT);
    $isActive    = isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1;

    if ($startTime !== '' && !isValidTime($startTime)) {
        $errors['start_time'] = 'start_time must be in HH:MM or HH:MM:SS 24-hour format.';
    }
    if ($endTime !== '' && !isValidTime($endTime)) {
        $errors['end_time'] = 'end_time must be in HH:MM or HH:MM:SS 24-hour format.';
    }
    if ($maxCapacity === false || $maxCapacity <= 0) {
        $errors['max_capacity'] = 'max_capacity must be a positive integer.';
    }

    if (empty($errors) && strtotime($endTime) <= strtotime($startTime)) {
        $errors['end_time'] = 'end_time must be later than start_time.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    // Normalize HH:MM to HH:MM:SS for consistent storage
    $startTimeNorm = date('H:i:s', strtotime($startTime));
    $endTimeNorm   = date('H:i:s', strtotime($endTime));

    // Check for duplicate slot name and time window
    $dupStmt = $pdo->prepare(
        'SELECT id FROM workout_slots
         WHERE slot_name = :slot_name AND start_time = :start_time AND end_time = :end_time
         LIMIT 1'
    );
    $dupStmt->execute([
        ':slot_name'  => $slotName,
        ':start_time' => $startTimeNorm,
        ':end_time'   => $endTimeNorm,
    ]);

    if ($dupStmt->fetch()) {
        sendError('A workout slot with the same name and time already exists.', 409);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO workout_slots (slot_name, description, start_time, end_time, max_capacity, is_active)
         VALUES (:slot_name, :description, :start_time, :end_time, :max_capacity, :is_active)'
    );
    $stmt->execute([
        ':slot_name'    => $slotName,
        ':description'  => $description !== '' ? $description : null,
        ':start_time'   => $startTimeNorm,
        ':end_time'     => $endTimeNorm,
        ':max_capacity' => $maxCapacity,
        ':is_active'    => $isActive,
    ]);

    $slotId = (int) $pdo->lastInsertId();
    $fetchStmt = $pdo->prepare('SELECT * FROM workout_slots WHERE id = :id');
    $fetchStmt->execute([':id' => $slotId]);

    sendSuccess('Workout slot created successfully.', $fetchStmt->fetch(), 201);
}

/**
 * GET /api.php?action=list_slots&date=YYYY-MM-DD
 * View available workout slots along with booked count and remaining capacity for a date.
 */
function handleListSlots(PDO $pdo): void
{
    requireAdminAuth();

    $date = cleanString($_GET['date'] ?? date('Y-m-d'));
    if (!isValidDate($date)) {
        sendError('date query parameter must be in YYYY-MM-DD format.', 400);
    }

    $includeInactive = isset($_GET['include_inactive']) && $_GET['include_inactive'] === '1';

    $sql = 'SELECT ws.id, ws.slot_name, ws.description, ws.start_time, ws.end_time,
                   ws.max_capacity, ws.is_active,
                   COUNT(b.id) AS booked_count,
                   GREATEST(0, CAST(ws.max_capacity AS SIGNED) - COUNT(b.id)) AS remaining_capacity,
                   (COUNT(b.id) >= ws.max_capacity) AS is_full
            FROM workout_slots ws
            LEFT JOIN bookings b
                   ON b.slot_id = ws.id
                  AND b.booking_date = :booking_date
                  AND b.status = "confirmed"';

    if (!$includeInactive) {
        $sql .= ' WHERE ws.is_active = 1';
    }

    $sql .= ' GROUP BY ws.id ORDER BY ws.start_time ASC, ws.id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':booking_date' => $date]);
    $slots = $stmt->fetchAll();

    foreach ($slots as &$slot) {
        $slot['booked_count']       = (int) $slot['booked_count'];
        $slot['remaining_capacity'] = (int) $slot['remaining_capacity'];
        $slot['max_capacity']       = (int) $slot['max_capacity'];
        $slot['is_full']            = (bool) $slot['is_full'];
    }
    unset($slot);

    sendSuccess('Workout slots retrieved successfully.', [
        'date'  => $date,
        'count' => count($slots),
        'slots' => $slots,
    ]);
}

/**
 * PUT/POST /api.php?action=update_slot_capacity
 * Set or update the maximum capacity of a workout slot.
 */
function handleUpdateSlotCapacity(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $slotId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$slotId && isset($data['slot_id'])) {
        $slotId = filter_var($data['slot_id'], FILTER_VALIDATE_INT);
    }

    $maxCapacity = filter_var($data['max_capacity'] ?? null, FILTER_VALIDATE_INT);

    $errors = [];
    if (!$slotId || $slotId <= 0) {
        $errors['slot_id'] = 'A valid slot_id is required.';
    }
    if ($maxCapacity === false || $maxCapacity <= 0) {
        $errors['max_capacity'] = 'max_capacity must be a positive integer.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $checkStmt = $pdo->prepare('SELECT id FROM workout_slots WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $slotId]);
    if (!$checkStmt->fetch()) {
        sendError('Workout slot not found.', 404);
    }

    $updateStmt = $pdo->prepare(
        'UPDATE workout_slots SET max_capacity = :max_capacity WHERE id = :id'
    );
    $updateStmt->execute([
        ':max_capacity' => $maxCapacity,
        ':id'           => $slotId,
    ]);

    $fetchStmt = $pdo->prepare('SELECT * FROM workout_slots WHERE id = :id');
    $fetchStmt->execute([':id' => $slotId]);

    sendSuccess('Workout slot capacity updated successfully.', $fetchStmt->fetch());
}

/**
 * PUT/POST /api.php?action=update_slot&id=1
 * Update a workout slot's name, description, times, capacity, or active flag.
 */
function handleUpdateSlot(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $slotId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$slotId && isset($data['id'])) {
        $slotId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$slotId || $slotId <= 0) {
        sendError('A valid slot id is required.', 400);
    }

    $existingStmt = $pdo->prepare('SELECT * FROM workout_slots WHERE id = :id LIMIT 1');
    $existingStmt->execute([':id' => $slotId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        sendError('Workout slot not found.', 404);
    }

    $slotName    = isset($data['slot_name']) ? cleanString($data['slot_name']) : $existing['slot_name'];
    $description = array_key_exists('description', $data) ? cleanString($data['description']) : ($existing['description'] ?? '');
    $startTime   = isset($data['start_time']) ? cleanString($data['start_time']) : $existing['start_time'];
    $endTime     = isset($data['end_time']) ? cleanString($data['end_time']) : $existing['end_time'];
    $maxCapacity = isset($data['max_capacity']) ? filter_var($data['max_capacity'], FILTER_VALIDATE_INT) : (int) $existing['max_capacity'];
    $isActive    = isset($data['is_active']) ? (int) (bool) $data['is_active'] : (int) $existing['is_active'];

    $errors = [];
    if ($slotName === '') {
        $errors['slot_name'] = 'The slot_name field cannot be empty.';
    }
    if (!isValidTime($startTime)) {
        $errors['start_time'] = 'start_time must be in HH:MM or HH:MM:SS 24-hour format.';
    }
    if (!isValidTime($endTime)) {
        $errors['end_time'] = 'end_time must be in HH:MM or HH:MM:SS 24-hour format.';
    }
    if ($maxCapacity === false || $maxCapacity <= 0) {
        $errors['max_capacity'] = 'max_capacity must be a positive integer.';
    }
    if (empty($errors) && strtotime($endTime) <= strtotime($startTime)) {
        $errors['end_time'] = 'end_time must be later than start_time.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $startTimeNorm = date('H:i:s', strtotime($startTime));
    $endTimeNorm   = date('H:i:s', strtotime($endTime));

    $dupStmt = $pdo->prepare(
        'SELECT id FROM workout_slots
         WHERE slot_name = :slot_name AND start_time = :start_time AND end_time = :end_time AND id != :id
         LIMIT 1'
    );
    $dupStmt->execute([
        ':slot_name'  => $slotName,
        ':start_time' => $startTimeNorm,
        ':end_time'   => $endTimeNorm,
        ':id'         => $slotId,
    ]);
    if ($dupStmt->fetch()) {
        sendError('Another workout slot with the same name and time already exists.', 409);
    }

    $stmt = $pdo->prepare(
        'UPDATE workout_slots
         SET slot_name = :slot_name,
             description = :description,
             start_time = :start_time,
             end_time = :end_time,
             max_capacity = :max_capacity,
             is_active = :is_active
         WHERE id = :id'
    );
    $stmt->execute([
        ':slot_name'    => $slotName,
        ':description'  => $description !== '' ? $description : null,
        ':start_time'   => $startTimeNorm,
        ':end_time'     => $endTimeNorm,
        ':max_capacity' => $maxCapacity,
        ':is_active'    => $isActive,
        ':id'           => $slotId,
    ]);

    $fetchStmt = $pdo->prepare('SELECT * FROM workout_slots WHERE id = :id');
    $fetchStmt->execute([':id' => $slotId]);

    sendSuccess('Workout slot updated successfully.', $fetchStmt->fetch());
}

/**
 * DELETE/POST /api.php?action=delete_slot&id=1
 * Delete a workout slot (returns 409 if bookings exist).
 */
function handleDeleteSlot(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $slotId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$slotId && isset($data['id'])) {
        $slotId = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$slotId || $slotId <= 0) {
        sendError('A valid slot id is required.', 400);
    }

    $checkStmt = $pdo->prepare('SELECT id FROM workout_slots WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $slotId]);
    if (!$checkStmt->fetch()) {
        sendError('Workout slot not found.', 404);
    }

    try {
        $delStmt = $pdo->prepare('DELETE FROM workout_slots WHERE id = :id');
        $delStmt->execute([':id' => $slotId]);
        sendSuccess('Workout slot deleted successfully.');
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            sendError('Cannot delete this workout slot because it has existing bookings.', 409);
        }
        throw $e;
    }
}
