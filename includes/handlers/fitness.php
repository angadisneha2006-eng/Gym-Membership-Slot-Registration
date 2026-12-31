<?php
/**
 * User Fitness Selections, Availability, Equipment Tools & Admin Approval Handlers
 */

const ALLOWED_FITNESS_CATEGORIES = ['Only Gym', 'Only Zumba', 'Gym + Zumba', 'Yoga', 'Cardio'];
const ALLOWED_FITNESS_STATUSES   = ['pending', 'categorized', 'approved'];
const MONTHLY_BASE_PRICE         = 1000;

/**
 * GET /api.php?action=public_availability&category=Only+Gym&date=YYYY-MM-DD
 * Public endpoint for the User Interface to view slot availability, plans, and tools.
 */
function handlePublicAvailability(PDO $pdo): void
{
    $category = cleanString($_GET['category'] ?? 'Only Gym');
    if (!in_array($category, ALLOWED_FITNESS_CATEGORIES, true)) {
        $category = 'Only Gym';
    }

    $date = cleanString($_GET['date'] ?? date('Y-m-d'));
    if (!isValidDate($date)) {
        sendError('date query parameter must be in YYYY-MM-DD format.', 400);
    }

    if ($category === 'Gym + Zumba' || $category === 'Yoga') {
        $ruleText = $category . ' is available ONLY at Morning (06:00 AM - 09:00 AM).';
        $windows  = [
            ['label' => 'Morning', 'hours' => '06:00 AM - 09:00 AM', 'available' => true],
            ['label' => 'Afternoon', 'hours' => '12:00 PM - 04:00 PM', 'available' => false],
            ['label' => 'Evening', 'hours' => '05:00 PM - 08:00 PM', 'available' => false],
        ];
    } elseif ($category === 'Only Zumba') {
        $ruleText = 'Only Zumba is available in Morning (06:00 AM - 09:00 AM) and Evening (05:00 PM - 08:00 PM) only.';
        $windows  = [
            ['label' => 'Morning', 'hours' => '06:00 AM - 09:00 AM', 'available' => true],
            ['label' => 'Afternoon', 'hours' => '12:00 PM - 04:00 PM', 'available' => false],
            ['label' => 'Evening', 'hours' => '05:00 PM - 08:00 PM', 'available' => true],
        ];
    } else {
        $ruleText = $category . ', General Fitness & Fat Loss are ALWAYS available (Morning, Afternoon, and Evening).';
        $windows  = [
            ['label' => 'Morning', 'hours' => '06:00 AM - 11:00 AM', 'available' => true],
            ['label' => 'Afternoon', 'hours' => '11:00 AM - 04:00 PM', 'available' => true],
            ['label' => 'Evening', 'hours' => '04:00 PM - 10:00 PM', 'available' => true],
        ];
    }

    // Fetch live workout slots from database
    $stmt = $pdo->prepare(
        'SELECT ws.id, ws.slot_name, ws.description, ws.start_time, ws.end_time,
                ws.max_capacity,
                COUNT(b.id) AS booked_count,
                GREATEST(0, CAST(ws.max_capacity AS SIGNED) - COUNT(b.id)) AS remaining_capacity
         FROM workout_slots ws
         LEFT JOIN bookings b
                ON b.slot_id = ws.id
               AND b.booking_date = :booking_date
               AND b.status = "confirmed"
         WHERE ws.is_active = 1
         GROUP BY ws.id
         ORDER BY ws.start_time ASC'
    );
    $stmt->execute([':booking_date' => $date]);
    $allSlots = $stmt->fetchAll();

    $filteredSlots = [];
    foreach ($allSlots as $slot) {
        $hour = (int) substr($slot['start_time'], 0, 2);
        $isMorning = ($hour >= 5 && $hour < 12);
        $isEvening = ($hour >= 16 && $hour <= 21);

        if (($category === 'Gym + Zumba' || $category === 'Yoga') && !$isMorning) {
            continue;
        }
        if ($category === 'Only Zumba' && !$isMorning && !$isEvening) {
            continue;
        }

        $slot['booked_count']       = (int) $slot['booked_count'];
        $slot['remaining_capacity'] = (int) $slot['remaining_capacity'];
        $slot['max_capacity']       = (int) $slot['max_capacity'];
        $slot['is_full']            = $slot['remaining_capacity'] <= 0;
        $filteredSlots[]            = $slot;
    }

    // Fetch active membership plans
    $plans = $pdo->query(
        'SELECT id, plan_name, duration_days, price FROM membership_plans WHERE is_active = 1 ORDER BY duration_days ASC'
    )->fetchAll();

    $tools = [
        ['tool' => 'Dumbbells & Weight Racks', 'category' => 'Only Gym / General Fitness', 'available' => '12 Sets Available', 'status' => 'Available'],
        ['tool' => 'Barbells & Squat Racks', 'category' => 'Training Style / Strength', 'available' => '4 Racks Available', 'status' => 'Available'],
        ['tool' => 'Treadmills & Ellipticals', 'category' => 'Cardio / Fat Loss', 'available' => '6 Machines Available', 'status' => 'Available'],
        ['tool' => 'Kettlebells & Battle Ropes', 'category' => 'Fat Loss / HIIT', 'available' => '8 Sets Available', 'status' => 'Available'],
        ['tool' => 'Yoga Mats & Blocks', 'category' => 'Yoga (Morning Only)', 'available' => '20 Mats Available', 'status' => 'Available'],
        ['tool' => 'Zumba Studio & Audio', 'category' => 'Gym + Zumba (Morning) / Zumba', 'available' => 'Studio Ready', 'status' => 'Available'],
    ];

    sendSuccess('Availability retrieved successfully.', [
        'date'              => $date,
        'category'          => $category,
        'availability_rule' => $ruleText,
        'time_windows'      => $windows,
        'slots'             => $filteredSlots,
        'plans'             => $plans,
        'tools'             => $tools,
        'rate_per_month'    => MONTHLY_BASE_PRICE,
    ]);
}

/**
 * POST /api.php?action=submit_fitness_selection
 * User submits their fitness requirement, month plan, and booking slot preference.
 */
function handleSubmitFitnessSelection(PDO $pdo): void
{
    $data = getRequestData();
    $errors = validateRequiredFields($data, [
        'member_name',
        'email',
        'phone',
        'category',
        'duration_months',
        'preferred_slot_time',
    ]);

    $memberName        = cleanString($data['member_name'] ?? '');
    $email             = strtolower(cleanString($data['email'] ?? ''));
    $phone             = cleanString($data['phone'] ?? '');
    $category          = cleanString($data['category'] ?? '');
    $trainingStyle     = cleanString($data['training_style'] ?? 'General Fitness');
    $durationMonths    = filter_var($data['duration_months'] ?? null, FILTER_VALIDATE_INT);
    $preferredSlotTime = cleanString($data['preferred_slot_time'] ?? '');
    $slotId            = isset($data['slot_id']) && $data['slot_id'] !== '' ? filter_var($data['slot_id'], FILTER_VALIDATE_INT) : null;
    $bookingDate       = isset($data['booking_date']) && trim((string) $data['booking_date']) !== '' ? cleanString($data['booking_date']) : null;

    if ($email !== '' && !isValidEmail($email)) {
        $errors['email'] = 'Please provide a valid email address.';
    }
    if ($phone !== '' && !isValidPhone($phone)) {
        $errors['phone'] = 'Please provide a valid phone number.';
    }
    if ($category !== '' && !in_array($category, ALLOWED_FITNESS_CATEGORIES, true)) {
        $errors['category'] = 'Invalid fitness category.';
    }
    if ($durationMonths === false || $durationMonths < 1 || $durationMonths > 60) {
        $errors['duration_months'] = 'duration_months must be between 1 and 60 months.';
    }
    if (($category === 'Gym + Zumba' || $category === 'Yoga') && stripos($preferredSlotTime, 'Morning') === false) {
        $errors['preferred_slot_time'] = $category . ' is available ONLY in the Morning.';
    }
    if ($category === 'Only Zumba' && stripos($preferredSlotTime, 'Afternoon') !== false) {
        $errors['preferred_slot_time'] = 'Only Zumba is available in Morning and Evening only.';
    }
    if ($bookingDate !== null && !isValidDate($bookingDate)) {
        $errors['booking_date'] = 'booking_date must be in YYYY-MM-DD format.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $calculatedPrice = $durationMonths * MONTHLY_BASE_PRICE;

    $stmt = $pdo->prepare(
        'INSERT INTO user_fitness_selections
         (member_name, email, phone, category, training_style, muscle_groups,
          duration_months, calculated_price, preferred_slot_time, slot_id, booking_date,
          admin_category_tag, status)
         VALUES
         (:member_name, :email, :phone, :category, :training_style, NULL,
          :duration_months, :calculated_price, :preferred_slot_time, :slot_id, :booking_date,
          :admin_category_tag, "pending")'
    );
    $stmt->execute([
        ':member_name'         => $memberName,
        ':email'               => $email,
        ':phone'               => $phone,
        ':category'            => $category,
        ':training_style'      => $trainingStyle !== '' ? $trainingStyle : 'General Fitness',
        ':duration_months'     => $durationMonths,
        ':calculated_price'    => $calculatedPrice,
        ':preferred_slot_time' => $preferredSlotTime,
        ':slot_id'             => $slotId ?: null,
        ':booking_date'        => $bookingDate,
        ':admin_category_tag'  => $category,
    ]);

    $id = (int) $pdo->lastInsertId();
    $fetch = $pdo->prepare('SELECT * FROM user_fitness_selections WHERE id = :id');
    $fetch->execute([':id' => $id]);

    sendSuccess('Fitness requirement submitted for admin approval.', $fetch->fetch(), 201);
}

/**
 * GET /api.php?action=list_fitness_selections
 * Admin endpoint to view and filter user fitness selections by category.
 */
function handleListFitnessSelections(PDO $pdo): void
{
    requireAdminAuth();

    $category = cleanString($_GET['category'] ?? '');
    $sql = 'SELECT ufs.*, ws.slot_name, ws.start_time, ws.end_time
            FROM user_fitness_selections ufs
            LEFT JOIN workout_slots ws ON ws.id = ufs.slot_id';
    $params = [];

    if ($category !== '' && in_array($category, ALLOWED_FITNESS_CATEGORIES, true)) {
        $sql .= ' WHERE ufs.category = :category';
        $params[':category'] = $category;
    }

    $sql .= ' ORDER BY ufs.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    sendSuccess('User fitness selections retrieved successfully.', [
        'count'      => count($items),
        'selections' => $items,
    ]);
}

/**
 * PUT/POST /api.php?action=categorize_fitness_selection&id=1
 * Admin endpoint to categorize/update a user's fitness selection.
 */
function handleCategorizeFitnessSelection(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$id && isset($data['id'])) {
        $id = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$id || $id <= 0) {
        sendError('A valid selection id is required.', 400);
    }

    $existingStmt = $pdo->prepare('SELECT * FROM user_fitness_selections WHERE id = :id LIMIT 1');
    $existingStmt->execute([':id' => $id]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        sendError('Fitness selection not found.', 404);
    }

    $category = isset($data['category']) ? cleanString($data['category']) : $existing['category'];
    $tag      = array_key_exists('admin_category_tag', $data) ? cleanString($data['admin_category_tag']) : ($existing['admin_category_tag'] ?? '');
    $status   = isset($data['status']) ? cleanString($data['status']) : $existing['status'];

    $errors = [];
    if (!in_array($category, ALLOWED_FITNESS_CATEGORIES, true)) {
        $errors['category'] = 'Invalid category.';
    }
    if (!in_array($status, ALLOWED_FITNESS_STATUSES, true)) {
        $errors['status'] = 'status must be pending, categorized, or approved.';
    }

    if (!empty($errors)) {
        sendError('Validation failed.', 422, $errors);
    }

    $upd = $pdo->prepare(
        'UPDATE user_fitness_selections
         SET category = :category,
             admin_category_tag = :admin_category_tag,
             status = :status
         WHERE id = :id'
    );
    $upd->execute([
        ':category'           => $category,
        ':admin_category_tag' => $tag !== '' ? $tag : $category,
        ':status'             => $status,
        ':id'                 => $id,
    ]);

    $fetch = $pdo->prepare('SELECT * FROM user_fitness_selections WHERE id = :id');
    $fetch->execute([':id' => $id]);

    sendSuccess('User selection categorized successfully.', $fetch->fetch());
}

/**
 * POST /api.php?action=approve_fitness_selection&id=1
 * Admin one-click approval: assigns membership, books selected slot (if any),
 * confirms payment, and marks the requirement as approved.
 */
function handleApproveFitnessSelection(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$id && isset($data['id'])) {
        $id = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$id || $id <= 0) {
        sendError('A valid selection id is required.', 400);
    }

    $paymentMethod = cleanString($data['payment_method'] ?? 'upi');
    if (!in_array($paymentMethod, ['cash', 'card', 'upi', 'bank_transfer'], true)) {
        $paymentMethod = 'upi';
    }

    try {
        $pdo->beginTransaction();

        $selStmt = $pdo->prepare('SELECT * FROM user_fitness_selections WHERE id = :id FOR UPDATE');
        $selStmt->execute([':id' => $id]);
        $sel = $selStmt->fetch();

        if (!$sel) {
            $pdo->rollBack();
            sendError('Fitness selection not found.', 404);
        }
        if ($sel['status'] === 'approved') {
            $pdo->rollBack();
            sendError('This user requirement is already approved.', 409);
        }

        // 1. Find member by email (or create if missing)
        $mStmt = $pdo->prepare('SELECT id FROM members WHERE email = :email LIMIT 1');
        $mStmt->execute([':email' => $sel['email']]);
        $memberId = $mStmt->fetchColumn();

        if (!$memberId) {
            $insM = $pdo->prepare(
                'INSERT INTO members (full_name, email, phone, address) VALUES (:n, :e, :p, "Registered via User Portal")'
            );
            $insM->execute([
                ':n' => $sel['member_name'],
                ':e' => $sel['email'],
                ':p' => $sel['phone'],
            ]);
            $memberId = (int) $pdo->lastInsertId();
        } else {
            $memberId = (int) $memberId;
        }

        // 2. Find or create matching plan for duration_months & calculated_price
        $months       = (int) $sel['duration_months'];
        $durationDays = $months * 30;
        $planName     = $sel['category'] . ' - ' . $months . ' Month' . ($months > 1 ? 's' : '');

        $pStmt = $pdo->prepare('SELECT id FROM membership_plans WHERE plan_name = :pn LIMIT 1');
        $pStmt->execute([':pn' => $planName]);
        $planId = $pStmt->fetchColumn();

        if (!$planId) {
            $insP = $pdo->prepare(
                'INSERT INTO membership_plans (plan_name, description, duration_days, price, is_active)
                 VALUES (:pn, :desc, :days, :price, 1)'
            );
            $insP->execute([
                ':pn'    => $planName,
                ':desc'  => $sel['category'] . ' (' . ($sel['training_style'] ?: 'General Fitness') . ')',
                ':days'  => $durationDays,
                ':price' => $sel['calculated_price'],
            ]);
            $planId = (int) $pdo->lastInsertId();
        } else {
            $planId = (int) $planId;
        }

        // 3. Assign active membership
        $startDate  = date('Y-m-d');
        $expiryDate = (new DateTime($startDate))->modify('+' . ($durationDays - 1) . ' days')->format('Y-m-d');

        $insMs = $pdo->prepare(
            'INSERT INTO memberships (member_id, plan_id, start_date, expiry_date, status)
             VALUES (:mid, :pid, :sd, :ed, "active")'
        );
        $insMs->execute([
            ':mid' => $memberId,
            ':pid' => $planId,
            ':sd'  => $startDate,
            ':ed'  => $expiryDate,
        ]);
        $membershipId = (int) $pdo->lastInsertId();

        // 4. Book selected workout slot if user picked one
        if (!empty($sel['slot_id']) && !empty($sel['booking_date'])) {
            $slotId = (int) $sel['slot_id'];
            $bDate  = $sel['booking_date'];

            $slotStmt = $pdo->prepare('SELECT max_capacity, is_active FROM workout_slots WHERE id = :id FOR UPDATE');
            $slotStmt->execute([':id' => $slotId]);
            $slot = $slotStmt->fetch();

            if ($slot && (int) $slot['is_active'] === 1) {
                $cntStmt = $pdo->prepare(
                    'SELECT COUNT(*) FROM bookings WHERE slot_id = :sid AND booking_date = :bd AND status = "confirmed"'
                );
                $cntStmt->execute([':sid' => $slotId, ':bd' => $bDate]);
                if ((int) $cntStmt->fetchColumn() < (int) $slot['max_capacity']) {
                    $dupBk = $pdo->prepare(
                        'SELECT id FROM bookings WHERE member_id = :mid AND slot_id = :sid AND booking_date = :bd AND status = "confirmed"'
                    );
                    $dupBk->execute([':mid' => $memberId, ':sid' => $slotId, ':bd' => $bDate]);
                    if (!$dupBk->fetch()) {
                        $insBk = $pdo->prepare(
                            'INSERT INTO bookings (member_id, slot_id, booking_date, status) VALUES (:mid, :sid, :bd, "confirmed")'
                        );
                        $insBk->execute([':mid' => $memberId, ':sid' => $slotId, ':bd' => $bDate]);
                    }
                }
            }
        }

        // 5. Record & confirm payment
        $insPay = $pdo->prepare(
            'INSERT INTO payments (member_id, membership_id, amount, payment_method, payment_status, notes)
             VALUES (:mid, :msid, :amt, :pm, "completed", :notes)'
        );
        $insPay->execute([
            ':mid'   => $memberId,
            ':msid'  => $membershipId,
            ':amt'   => $sel['calculated_price'],
            ':pm'    => $paymentMethod,
            ':notes' => 'Approved from User Requirement #' . $id . ' (' . $sel['category'] . ')',
        ]);

        // 6. Mark selection as approved
        $updSel = $pdo->prepare('UPDATE user_fitness_selections SET status = "approved" WHERE id = :id');
        $updSel->execute([':id' => $id]);

        $pdo->commit();

        sendSuccess('User requirement approved, membership assigned, and payment confirmed.', [
            'selection_id'  => $id,
            'member_id'     => $memberId,
            'membership_id' => $membershipId,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * DELETE/POST /api.php?action=delete_fitness_selection&id=1
 * Admin endpoint to delete a user fitness selection.
 */
function handleDeleteFitnessSelection(PDO $pdo): void
{
    requireAdminAuth();

    $data = getRequestData();
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$id && isset($data['id'])) {
        $id = filter_var($data['id'], FILTER_VALIDATE_INT);
    }

    if (!$id || $id <= 0) {
        sendError('A valid selection id is required.', 400);
    }

    $check = $pdo->prepare('SELECT id FROM user_fitness_selections WHERE id = :id LIMIT 1');
    $check->execute([':id' => $id]);
    if (!$check->fetch()) {
        sendError('Fitness selection not found.', 404);
    }

    $del = $pdo->prepare('DELETE FROM user_fitness_selections WHERE id = :id');
    $del->execute([':id' => $id]);

    sendSuccess('Fitness selection deleted successfully.');
}
