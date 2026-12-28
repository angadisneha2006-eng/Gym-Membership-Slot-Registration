<?php
/**
 * Member Management Tests (Register, Duplicate Check, List, Get, Update, Delete)
 */

echo "\n--- Running test_members.php ---\n";

clearCookies();
loginAsAdmin();

$suffix = time() . rand(100, 999);
$email  = "test_member_{$suffix}@example.com";
$phone  = '+91-98' . substr($suffix, -8);

// 1. Register valid member
$res = apiCall('register_member', 'POST', [
    'full_name' => 'Test Member',
    'email'     => $email,
    'phone'     => $phone,
    'address'   => '101 Test Street',
]);
assertTest('Register new member returns 201', $res['status'] === 201 && !empty($res['json']['data']['id']));
$memberId = (int) ($res['json']['data']['id'] ?? 0);

// 2. Duplicate email rejected
$res = apiCall('register_member', 'POST', [
    'full_name' => 'Duplicate Member',
    'email'     => $email,
    'phone'     => '+91-99' . substr($suffix, -8),
    'address'   => '102 Test Street',
]);
assertTest('Duplicate member email returns 409', $res['status'] === 409);

// 3. Invalid email rejected
$res = apiCall('register_member', 'POST', [
    'full_name' => 'Bad Email',
    'email'     => 'not-an-email',
    'phone'     => '+91-97' . substr($suffix, -8),
    'address'   => '103 Test Street',
]);
assertTest('Invalid email format returns 422', $res['status'] === 422);

// 4. List & Get member
$res = apiCall('list_members', 'GET', null, ['search' => $email]);
assertTest('Search members finds registered member', $res['status'] === 200 && ($res['json']['data']['count'] ?? 0) === 1);

$res = apiCall('get_member', 'GET', null, ['id' => $memberId]);
assertTest('Get single member returns 200', $res['status'] === 200 && ($res['json']['data']['email'] ?? '') === $email);

// 5. Update member
$res = apiCall('update_member', 'PUT', [
    'full_name' => 'Test Member Updated',
    'address'   => '202 Updated Road',
], ['id' => $memberId]);
assertTest('Update member returns 200', $res['status'] === 200 && ($res['json']['data']['full_name'] ?? '') === 'Test Member Updated');

// 6. Delete member (cleanup)
$res = apiCall('delete_member', 'DELETE', null, ['id' => $memberId]);
assertTest('Delete member returns 200', $res['status'] === 200 && !empty($res['json']['success']));
