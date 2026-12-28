<?php
/**
 * Authentication & Session Enforcement Tests
 */

echo "\n--- Running test_auth.php ---\n";

clearCookies();

// 1. Health endpoint
$res = apiCall('', 'GET');
assertTest('Health endpoint returns 200', $res['status'] === 200 && !empty($res['json']['success']));

// 2. Unauthorized access blocked
$res = apiCall('list_members', 'GET');
assertTest('Unauthenticated list_members returns 401', $res['status'] === 401 && empty($res['json']['success']));

// 3. Wrong password rejected
$res = apiCall('admin_login', 'POST', [
    'username' => 'admin',
    'password' => 'WrongPassword123',
]);
assertTest('Admin login with wrong password returns 401', $res['status'] === 401);

// 4. Wrong HTTP method on login
$res = apiCall('admin_login', 'GET');
assertTest('GET on admin_login returns 405', $res['status'] === 405);

// 5. Valid login & session status
$res = apiCall('admin_login', 'POST', [
    'username' => 'admin',
    'password' => 'Admin@123',
]);
assertTest('Valid admin login returns 200', $res['status'] === 200 && !empty($res['json']['data']['admin']));

$res = apiCall('admin_status', 'GET');
assertTest('Authenticated admin_status returns 200', $res['status'] === 200 && !empty($res['json']['data']['admin']));

// 6. Logout destroys session
$res = apiCall('admin_logout', 'POST');
assertTest('Admin logout returns 200', $res['status'] === 200 && !empty($res['json']['success']));

$res = apiCall('admin_status', 'GET');
assertTest('admin_status after logout returns 401', $res['status'] === 401);
