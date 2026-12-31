<?php
/**
 * Reports Handlers
 * Provides basic membership, booking, and payment reports in JSON format.
 */

/**
 * GET /api.php?action=report_memberships
 * Display basic membership statistics and plan breakdown.
 */
function handleMembershipReport(PDO $pdo): void
{
    requireAdminAuth();

    $totalMembers = (int) $pdo->query('SELECT COUNT(*) FROM members')->fetchColumn();

    $statusStmt = $pdo->query(
        'SELECT
            SUM(CASE WHEN status = "active" AND expiry_date >= CURDATE() THEN 1 ELSE 0 END) AS active_count,
            SUM(CASE WHEN status = "expired" OR (status = "active" AND expiry_date < CURDATE()) THEN 1 ELSE 0 END) AS expired_count,
            SUM(CASE WHEN status = "cancelled" THEN 1 ELSE 0 END) AS cancelled_count
         FROM memberships'
    );
    $statusCounts = $statusStmt->fetch();

    $byPlanStmt = $pdo->query(
        'SELECT mp.id AS plan_id, mp.plan_name, mp.price,
                COUNT(m.id) AS total_subscriptions,
                SUM(CASE WHEN m.status = "active" AND m.expiry_date >= CURDATE() THEN 1 ELSE 0 END) AS active_subscriptions
         FROM membership_plans mp
         LEFT JOIN memberships m ON m.plan_id = mp.id
         GROUP BY mp.id
         ORDER BY total_subscriptions DESC, mp.id ASC'
    );
    $byPlan = $byPlanStmt->fetchAll();

    $expiringStmt = $pdo->query(
        'SELECT m.id AS membership_id, mem.id AS member_id, mem.full_name AS member_name,
                mem.email, mp.plan_name, m.start_date, m.expiry_date
         FROM memberships m
         INNER JOIN members mem ON mem.id = m.member_id
         INNER JOIN membership_plans mp ON mp.id = m.plan_id
         WHERE m.status = "active"
           AND m.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
         ORDER BY m.expiry_date ASC'
    );
    $expiringSoon = $expiringStmt->fetchAll();

    $activeListStmt = $pdo->query(
        'SELECT m.id AS membership_id, mem.id AS member_id, mem.full_name AS member_name,
                mem.phone, mp.plan_name, m.start_date, m.expiry_date
         FROM memberships m
         INNER JOIN members mem ON mem.id = m.member_id
         INNER JOIN membership_plans mp ON mp.id = m.plan_id
         WHERE m.status = "active" AND m.expiry_date >= CURDATE()
         ORDER BY m.expiry_date ASC'
    );
    $activeList = $activeListStmt->fetchAll();

    $expiredListStmt = $pdo->query(
        'SELECT m.id AS membership_id, mem.id AS member_id, mem.full_name AS member_name,
                mem.phone, mp.plan_name, m.start_date, m.expiry_date
         FROM memberships m
         INNER JOIN members mem ON mem.id = m.member_id
         INNER JOIN membership_plans mp ON mp.id = m.plan_id
         WHERE m.status = "expired" OR (m.status = "active" AND m.expiry_date < CURDATE())
         ORDER BY m.expiry_date DESC'
    );
    $expiredList = $expiredListStmt->fetchAll();

    sendSuccess('Membership report generated successfully.', [
        'total_members'            => $totalMembers,
        'active_memberships'       => (int) ($statusCounts['active_count'] ?? 0),
        'expired_memberships'      => (int) ($statusCounts['expired_count'] ?? 0),
        'cancelled_memberships'    => (int) ($statusCounts['cancelled_count'] ?? 0),
        'memberships_by_plan'      => $byPlan,
        'expiring_in_next_7days'   => $expiringSoon,
        'active_memberships_list'  => $activeList,
        'expired_memberships_list' => $expiredList,
    ]);
}

/**
 * GET /api.php?action=report_bookings
 * Display booking statistics and slot utilization.
 */
function handleBookingReport(PDO $pdo): void
{
    requireAdminAuth();

    $totalsStmt = $pdo->query(
        'SELECT
            COUNT(*) AS total_bookings,
            SUM(CASE WHEN status = "confirmed" THEN 1 ELSE 0 END) AS confirmed_bookings,
            SUM(CASE WHEN status = "cancelled" THEN 1 ELSE 0 END) AS cancelled_bookings,
            SUM(CASE WHEN booking_date = CURDATE() AND status = "confirmed" THEN 1 ELSE 0 END) AS today_confirmed_bookings
         FROM bookings'
    );
    $totals = $totalsStmt->fetch();

    $bySlotStmt = $pdo->query(
        'SELECT ws.id AS slot_id, ws.slot_name, ws.start_time, ws.end_time, ws.max_capacity,
                COUNT(b.id) AS total_bookings,
                SUM(CASE WHEN b.status = "confirmed" THEN 1 ELSE 0 END) AS confirmed_bookings,
                SUM(CASE WHEN b.status = "cancelled" THEN 1 ELSE 0 END) AS cancelled_bookings
         FROM workout_slots ws
         LEFT JOIN bookings b ON b.slot_id = ws.id
         GROUP BY ws.id
         ORDER BY ws.start_time ASC'
    );
    $bySlot = $bySlotStmt->fetchAll();

    sendSuccess('Booking report generated successfully.', [
        'total_bookings'           => (int) ($totals['total_bookings'] ?? 0),
        'confirmed_bookings'       => (int) ($totals['confirmed_bookings'] ?? 0),
        'cancelled_bookings'       => (int) ($totals['cancelled_bookings'] ?? 0),
        'today_confirmed_bookings' => (int) ($totals['today_confirmed_bookings'] ?? 0),
        'bookings_by_slot'         => $bySlot,
    ]);
}

/**
 * GET /api.php?action=report_payments
 * Display payment totals and breakdowns by status and payment method.
 */
function handlePaymentReport(PDO $pdo): void
{
    requireAdminAuth();

    $summaryStmt = $pdo->query(
        'SELECT
            COUNT(*) AS total_transactions,
            COALESCE(SUM(CASE WHEN payment_status = "completed" THEN amount ELSE 0 END), 0) AS total_completed_revenue,
            COALESCE(SUM(CASE WHEN payment_status = "pending" THEN amount ELSE 0 END), 0) AS total_pending_amount,
            COALESCE(SUM(CASE WHEN payment_status = "refunded" THEN amount ELSE 0 END), 0) AS total_refunded_amount
         FROM payments'
    );
    $summary = $summaryStmt->fetch();

    $byStatusStmt = $pdo->query(
        'SELECT payment_status, COUNT(*) AS transaction_count, COALESCE(SUM(amount), 0) AS total_amount
         FROM payments
         GROUP BY payment_status'
    );
    $byStatus = $byStatusStmt->fetchAll();

    $byMethodStmt = $pdo->query(
        'SELECT payment_method, COUNT(*) AS transaction_count, COALESCE(SUM(amount), 0) AS total_amount
         FROM payments
         WHERE payment_status = "completed"
         GROUP BY payment_method'
    );
    $byMethod = $byMethodStmt->fetchAll();

    $pendingListStmt = $pdo->query(
        'SELECT p.id AS payment_id, p.member_id, mem.full_name AS member_name, mem.phone,
                p.amount, p.payment_method, p.payment_date, p.notes
         FROM payments p
         INNER JOIN members mem ON mem.id = p.member_id
         WHERE p.payment_status = "pending"
         ORDER BY p.payment_date DESC'
    );
    $pendingList = $pendingListStmt->fetchAll();

    sendSuccess('Payment report generated successfully.', [
        'total_transactions'      => (int) ($summary['total_transactions'] ?? 0),
        'total_completed_revenue' => (float) ($summary['total_completed_revenue'] ?? 0),
        'total_pending_amount'    => (float) ($summary['total_pending_amount'] ?? 0),
        'total_refunded_amount'   => (float) ($summary['total_refunded_amount'] ?? 0),
        'breakdown_by_status'     => $byStatus,
        'completed_by_method'     => $byMethod,
        'pending_payments_list'   => $pendingList,
    ]);
}
