<?php
/**
 * Reports Endpoints Tests
 */

echo "\n--- Running test_reports.php ---\n";

clearCookies();
loginAsAdmin();

$r1 = apiCall('report_memberships', 'GET');
assertTest('report_memberships returns 200 with totals', $r1['status'] === 200 && isset($r1['json']['data']['total_members']));

$r2 = apiCall('report_bookings', 'GET');
assertTest('report_bookings returns 200 with totals', $r2['status'] === 200 && isset($r2['json']['data']['total_bookings']));

$r3 = apiCall('report_payments', 'GET');
assertTest('report_payments returns 200 with totals', $r3['status'] === 200 && isset($r3['json']['data']['total_completed_revenue']));
