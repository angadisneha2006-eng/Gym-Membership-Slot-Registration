<?php
/**
 * Workout Slot Management Tests
 */

echo "\n--- Running test_slots.php ---\n";

clearCookies();
loginAsAdmin();

$suffix   = time() . rand(100, 999);
$slotName = "Test Slot {$suffix}";

// 1. Invalid time range rejected
$bad = apiCall('create_slot', 'POST', [
    'slot_name'    => $slotName,
    'start_time'   => '10:00',
    'end_time'     => '09:00',
    'max_capacity' => 10,
]);
assertTest('Slot with end_time <= start_time returns 422', $bad['status'] === 422);

// 2. Create valid slot
$res = apiCall('create_slot', 'POST', [
    'slot_name'    => $slotName,
    'description'  => 'Test slot',
    'start_time'   => '07:00',
    'end_time'     => '08:00',
    'max_capacity' => 5,
]);
assertTest('Create workout slot returns 201', $res['status'] === 201 && !empty($res['json']['data']['id']));
$slotId = (int) ($res['json']['data']['id'] ?? 0);

// 3. List slots
$list = apiCall('list_slots', 'GET', null, ['date' => date('Y-m-d')]);
assertTest('List slots returns 200', $list['status'] === 200 && isset($list['json']['data']['slots']));

// 4. Update capacity
$upd = apiCall('update_slot_capacity', 'PUT', [
    'slot_id'      => $slotId,
    'max_capacity' => 12,
]);
assertTest('Update slot capacity returns 200', $upd['status'] === 200 && (int) ($upd['json']['data']['max_capacity'] ?? 0) === 12);

// 5. Delete slot (cleanup)
$del = apiCall('delete_slot', 'DELETE', null, ['id' => $slotId]);
assertTest('Delete workout slot returns 200', $del['status'] === 200);
