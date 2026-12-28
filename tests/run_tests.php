<?php
/**
 * Automated Test Runner for Gym Membership & Slot Registration System
 *
 * Usage:
 *   C:\xampp\php\php.exe tests/run_tests.php
 */

require_once __DIR__ . '/test_helper.php';
require_once __DIR__ . '/test_auth.php';
require_once __DIR__ . '/test_members.php';
require_once __DIR__ . '/test_memberships.php';
require_once __DIR__ . '/test_slots.php';
require_once __DIR__ . '/test_bookings_payments.php';
require_once __DIR__ . '/test_reports.php';

echo "\n========================================\n";
echo "Test Summary: {$TESTS_PASS} passed, {$TESTS_FAIL} failed\n";
echo "========================================\n";

exit($TESTS_FAIL > 0 ? 1 : 0);
