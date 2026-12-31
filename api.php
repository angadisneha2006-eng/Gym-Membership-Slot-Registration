<?php
/**
 * Gym Membership and Slot Registration System - Backend API Router
 *
 * All API requests enter through this file using the `action` query parameter,
 * e.g.: POST /api.php?action=admin_login
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

require_once __DIR__ . '/includes/handlers/admin.php';
require_once __DIR__ . '/includes/handlers/members.php';
require_once __DIR__ . '/includes/handlers/memberships.php';
require_once __DIR__ . '/includes/handlers/slots.php';
require_once __DIR__ . '/includes/handlers/bookings.php';
require_once __DIR__ . '/includes/handlers/payments.php';
require_once __DIR__ . '/includes/handlers/reports.php';
require_once __DIR__ . '/includes/handlers/fitness.php';
require_once __DIR__ . '/includes/handlers/user_auth.php';

header('Content-Type: application/json; charset=utf-8');

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = cleanString($_GET['action'] ?? '');

if ($action === '') {
    sendSuccess('Gym Membership and Slot Registration System API is running.', [
        'available_actions' => [
            'Admin'       => ['admin_login', 'admin_status', 'admin_logout'],
            'Members'     => ['register_member', 'list_members', 'get_member', 'update_member'],
            'Memberships' => ['create_plan', 'list_plans', 'assign_membership', 'list_memberships', 'check_membership_status'],
            'Slots'       => ['create_slot', 'list_slots', 'update_slot_capacity'],
            'Bookings'    => ['book_slot', 'list_bookings', 'cancel_booking'],
            'Payments'    => ['record_payment', 'list_payments', 'update_payment_status'],
            'Reports'     => ['report_memberships', 'report_bookings', 'report_payments'],
        ],
    ]);
}

/**
 * Enforce expected HTTP method(s) for an action.
 */
function requireMethod(string $currentMethod, array $allowedMethods): void
{
    if (!in_array($currentMethod, $allowedMethods, true)) {
        sendError(
            'Method not allowed. Expected: ' . implode(' or ', $allowedMethods) . '.',
            405
        );
    }
}

try {
    $pdo = getDatabaseConnection();

    switch ($action) {
        // Admin Management
        case 'admin_login':
            requireMethod($method, ['POST']);
            handleAdminLogin($pdo);
            break;

        case 'admin_status':
            requireMethod($method, ['GET']);
            handleAdminStatus();
            break;

        case 'admin_logout':
            requireMethod($method, ['POST']);
            handleAdminLogout();
            break;

        // Member Management
        case 'register_member':
            requireMethod($method, ['POST']);
            handleRegisterMember($pdo);
            break;

        case 'list_members':
            requireMethod($method, ['GET']);
            handleListMembers($pdo);
            break;

        case 'get_member':
            requireMethod($method, ['GET']);
            handleGetMember($pdo);
            break;

        case 'update_member':
            requireMethod($method, ['PUT', 'POST']);
            handleUpdateMember($pdo);
            break;

        case 'delete_member':
            requireMethod($method, ['DELETE', 'POST']);
            handleDeleteMember($pdo);
            break;

        // Membership Management
        case 'create_plan':
            requireMethod($method, ['POST']);
            handleCreatePlan($pdo);
            break;

        case 'list_plans':
            requireMethod($method, ['GET']);
            handleListPlans($pdo);
            break;

        case 'update_plan':
            requireMethod($method, ['PUT', 'POST']);
            handleUpdatePlan($pdo);
            break;

        case 'delete_plan':
            requireMethod($method, ['DELETE', 'POST']);
            handleDeletePlan($pdo);
            break;

        case 'assign_membership':
            requireMethod($method, ['POST']);
            handleAssignMembership($pdo);
            break;

        case 'list_memberships':
            requireMethod($method, ['GET']);
            handleListMemberships($pdo);
            break;

        case 'update_membership':
            requireMethod($method, ['PUT', 'POST']);
            handleUpdateMembership($pdo);
            break;

        case 'delete_membership':
            requireMethod($method, ['DELETE', 'POST']);
            handleDeleteMembership($pdo);
            break;

        case 'check_membership_status':
            requireMethod($method, ['GET']);
            handleCheckMembershipStatus($pdo);
            break;

        // Workout Slot Management
        case 'create_slot':
            requireMethod($method, ['POST']);
            handleCreateSlot($pdo);
            break;

        case 'list_slots':
            requireMethod($method, ['GET']);
            handleListSlots($pdo);
            break;

        case 'update_slot':
            requireMethod($method, ['PUT', 'POST']);
            handleUpdateSlot($pdo);
            break;

        case 'delete_slot':
            requireMethod($method, ['DELETE', 'POST']);
            handleDeleteSlot($pdo);
            break;

        case 'update_slot_capacity':
            requireMethod($method, ['PUT', 'POST']);
            handleUpdateSlotCapacity($pdo);
            break;

        // Slot Booking Management
        case 'book_slot':
            requireMethod($method, ['POST']);
            handleBookSlot($pdo);
            break;

        case 'list_bookings':
            requireMethod($method, ['GET']);
            handleListBookings($pdo);
            break;

        case 'update_booking':
            requireMethod($method, ['PUT', 'POST']);
            handleUpdateBooking($pdo);
            break;

        case 'cancel_booking':
            requireMethod($method, ['POST', 'PUT']);
            handleCancelBooking($pdo);
            break;

        case 'delete_booking':
            requireMethod($method, ['DELETE', 'POST']);
            handleDeleteBooking($pdo);
            break;

        // Payment Management
        case 'record_payment':
            requireMethod($method, ['POST']);
            handleRecordPayment($pdo);
            break;

        case 'list_payments':
            requireMethod($method, ['GET']);
            handleListPayments($pdo);
            break;

        case 'update_payment':
            requireMethod($method, ['PUT', 'POST']);
            handleUpdatePayment($pdo);
            break;

        case 'update_payment_status':
            requireMethod($method, ['PUT', 'POST']);
            handleUpdatePaymentStatus($pdo);
            break;

        case 'delete_payment':
            requireMethod($method, ['DELETE', 'POST']);
            handleDeletePayment($pdo);
            break;

        // Reports
        case 'report_memberships':
            requireMethod($method, ['GET']);
            handleMembershipReport($pdo);
            break;

        case 'report_bookings':
            requireMethod($method, ['GET']);
            handleBookingReport($pdo);
            break;

        case 'report_payments':
            requireMethod($method, ['GET']);
            handlePaymentReport($pdo);
            break;

        // User Interface: Availability, Tools & Fitness Selections
        case 'public_availability':
            requireMethod($method, ['GET']);
            handlePublicAvailability($pdo);
            break;

        case 'submit_fitness_selection':
            requireMethod($method, ['POST']);
            handleSubmitFitnessSelection($pdo);
            break;

        case 'list_fitness_selections':
            requireMethod($method, ['GET']);
            handleListFitnessSelections($pdo);
            break;

        case 'categorize_fitness_selection':
            requireMethod($method, ['PUT', 'POST']);
            handleCategorizeFitnessSelection($pdo);
            break;

        case 'approve_fitness_selection':
            requireMethod($method, ['POST']);
            handleApproveFitnessSelection($pdo);
            break;

        case 'delete_fitness_selection':
            requireMethod($method, ['DELETE', 'POST']);
            handleDeleteFitnessSelection($pdo);
            break;

        // Independent User Auth & History
        case 'user_register':
            requireMethod($method, ['POST']);
            handleUserRegister($pdo);
            break;

        case 'user_login':
            requireMethod($method, ['POST']);
            handleUserLogin($pdo);
            break;

        case 'user_status':
            requireMethod($method, ['GET']);
            handleUserStatus();
            break;

        case 'user_logout':
            requireMethod($method, ['POST']);
            handleUserLogout();
            break;

        case 'my_fitness_selections':
            requireMethod($method, ['GET']);
            handleMyFitnessSelections($pdo);
            break;

        default:
            sendError('Unknown API action: ' . $action, 404);
    }
} catch (PDOException $e) {
    error_log('Database error [' . $action . ']: ' . $e->getMessage());
    sendError('A database error occurred. Please check server logs or database configuration.', 500);
} catch (Throwable $e) {
    error_log('Server error [' . $action . ']: ' . $e->getMessage());
    sendError('An unexpected server error occurred.', 500);
}
