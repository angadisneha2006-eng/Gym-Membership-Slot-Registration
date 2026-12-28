<?php
/**
 * Membership Plan & Assignment Tests
 */

echo "\n--- Running test_memberships.php ---\n";

clearCookies();
loginAsAdmin();

$suffix   = time() . rand(100, 999);
$planName = "Test Plan {$suffix}";

// Create temporary member
$mRes = apiCall('register_member', 'POST', [
    'full_name' => 'Plan Test User',
    'email'     => "plan_user_{$suffix}@example.com",
    'phone'     => '+91-88' . substr($suffix, -8),
    'address'   => '10 Plan Lane',
]);
$memberId = (int) ($mRes['json']['data']['id'] ?? 0);

// 1. Create plan
$pRes = apiCall('create_plan', 'POST', [
    'plan_name'     => $planName,
    'description'   => 'Automated test plan',
    'duration_days' => 30,
    'price'         => 1200,
]);
assertTest('Create membership plan returns 201', $pRes['status'] === 201 && !empty($pRes['json']['data']['id']));
$planId = (int) ($pRes['json']['data']['id'] ?? 0);

// 2. Duplicate plan rejected
$dupRes = apiCall('create_plan', 'POST', [
    'plan_name'     => $planName,
    'duration_days' => 30,
    'price'         => 1200,
]);
assertTest('Duplicate plan name returns 409', $dupRes['status'] === 409);

// 3. Assign membership
$today = date('Y-m-d');
$aRes = apiCall('assign_membership', 'POST', [
    'member_id'  => $memberId,
    'plan_id'    => $planId,
    'start_date' => $today,
]);
assertTest('Assign membership returns 201', $aRes['status'] === 201 && ($aRes['json']['data']['status'] ?? '') === 'active');

// 4. Check membership status
$sRes = apiCall('check_membership_status', 'GET', null, ['member_id' => $memberId]);
assertTest('Member has active membership', $sRes['status'] === 200 && !empty($sRes['json']['data']['has_active_membership']));

// Cleanup
apiCall('delete_member', 'DELETE', null, ['id' => $memberId]);
$delPlan = apiCall('delete_plan', 'DELETE', null, ['id' => $planId]);
assertTest('Delete test plan returns 200', $delPlan['status'] === 200);
