<?php
/**
 * Slot Booking (Transactions, Capacity, Duplicates) & Payment Tests
 */

echo "\n--- Running test_bookings_payments.php ---\n";

clearCookies();
loginAsAdmin();

$suffix = time() . rand(100, 999);
$today  = date('Y-m-d');

// Setup: 2 members, 1 plan, 1 slot (capacity = 1)
$m1 = apiCall('register_member', 'POST', [
    'full_name' => 'Booking User 1',
    'email'     => "bk1_{$suffix}@example.com",
    'phone'     => '+91-71' . substr($suffix, -8),
    'address'   => '1 Gym Way',
]);
$m1Id = (int) ($m1['json']['data']['id'] ?? 0);

$m2 = apiCall('register_member', 'POST', [
    'full_name' => 'Booking User 2',
    'email'     => "bk2_{$suffix}@example.com",
    'phone'     => '+91-72' . substr($suffix, -8),
    'address'   => '2 Gym Way',
]);
$m2Id = (int) ($m2['json']['data']['id'] ?? 0);

$p = apiCall('create_plan', 'POST', [
    'plan_name'     => "BK Plan {$suffix}",
    'duration_days' => 30,
    'price'         => 1000,
]);
$planId = (int) ($p['json']['data']['id'] ?? 0);

$ms1 = apiCall('assign_membership', 'POST', ['member_id' => $m1Id, 'plan_id' => $planId, 'start_date' => $today]);
$ms1Id = (int) ($ms1['json']['data']['id'] ?? 0);
apiCall('assign_membership', 'POST', ['member_id' => $m2Id, 'plan_id' => $planId, 'start_date' => $today]);

$slot = apiCall('create_slot', 'POST', [
    'slot_name'    => "Cap1 Slot {$suffix}",
    'start_time'   => '17:00',
    'end_time'     => '18:00',
    'max_capacity' => 1,
]);
$slotId = (int) ($slot['json']['data']['id'] ?? 0);

// 1. Valid booking
$b1 = apiCall('book_slot', 'POST', [
    'member_id'    => $m1Id,
    'slot_id'      => $slotId,
    'booking_date' => $today,
]);
assertTest('Valid slot booking returns 201', $b1['status'] === 201 && ($b1['json']['data']['status'] ?? '') === 'confirmed');
$bookingId = (int) ($b1['json']['data']['id'] ?? 0);

// 2. Duplicate booking blocked
$dup = apiCall('book_slot', 'POST', [
    'member_id'    => $m1Id,
    'slot_id'      => $slotId,
    'booking_date' => $today,
]);
assertTest('Duplicate booking returns 409', $dup['status'] === 409);

// 3. Full slot blocked
$full = apiCall('book_slot', 'POST', [
    'member_id'    => $m2Id,
    'slot_id'      => $slotId,
    'booking_date' => $today,
]);
assertTest('Booking when slot is full returns 409', $full['status'] === 409);

// 4. Cancel booking
$can = apiCall('cancel_booking', 'POST', ['booking_id' => $bookingId]);
assertTest('Cancel booking returns 200', $can['status'] === 200 && ($can['json']['data']['status'] ?? '') === 'cancelled');

// 5. Record & update payment
$pay = apiCall('record_payment', 'POST', [
    'member_id'             => $m1Id,
    'membership_id'         => $ms1Id,
    'amount'                => 1000,
    'payment_method'        => 'upi',
    'payment_status'        => 'completed',
    'transaction_reference' => "REF-{$suffix}",
]);
assertTest('Record payment returns 201', $pay['status'] === 201 && !empty($pay['json']['data']['id']));
$paymentId = (int) ($pay['json']['data']['id'] ?? 0);

$payUpd = apiCall('update_payment_status', 'PUT', [
    'payment_id'     => $paymentId,
    'payment_status' => 'refunded',
]);
assertTest('Update payment status returns 200', $payUpd['status'] === 200 && ($payUpd['json']['data']['payment_status'] ?? '') === 'refunded');

// Cleanup
apiCall('delete_member', 'DELETE', null, ['id' => $m1Id]);
apiCall('delete_member', 'DELETE', null, ['id' => $m2Id]);
apiCall('delete_slot', 'DELETE', null, ['id' => $slotId]);
apiCall('delete_plan', 'DELETE', null, ['id' => $planId]);
