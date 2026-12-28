# Test Cases — Gym Membership and Slot Registration System

Total Test Cases: **100** (`TC_001` – `TC_100`)  
Excel Sheet: [Gym_Membership_Test_Cases.xlsx](../Gym_Membership_Test_Cases.xlsx)

| Test ID | Module | Test Scenario | Test Description | Expected Output | Status |
| :--- | :--- | :--- | :--- | :--- | :---: |
| TC_001 | Admin | Admin Login with Username | Send POST to api.php?action=admin_login with valid username 'admin' and password 'Admin@123'. | 200 OK; JSON returns success: true, 'Admin logged in successfully.' and sets PHPSESSID cookie. | **Pass** |
| TC_002 | Admin | Admin Login with Email | Send POST to api.php?action=admin_login using email 'admin@gym.com' in username field and valid password. | 200 OK; JSON returns success: true and admin session is created. | **Pass** |
| TC_003 | Admin | Admin Login Wrong Password | Send POST to api.php?action=admin_login with valid username 'admin' and wrong password. | 401 Unauthorized; JSON returns 'Invalid username/email or password.' | **Fail** |
| TC_004 | Admin | Admin Login Unknown Username | Send POST to api.php?action=admin_login with non-existent username 'unknown_admin'. | 401 Unauthorized; JSON returns 'Invalid username/email or password.' | **Fail** |
| TC_005 | Admin | Admin Login Missing Username | Send POST to api.php?action=admin_login with empty username and valid password. | 422 Validation Error; JSON returns 'The username field is required.' | **Fail** |
| TC_006 | Admin | Admin Login Missing Password | Send POST to api.php?action=admin_login with valid username and empty password. | 422 Validation Error; JSON returns 'The password field is required.' | **Fail** |
| TC_007 | Admin | Admin Login Invalid JSON Body | Send POST to api.php?action=admin_login with malformed JSON syntax. | 400 Bad Request; JSON returns 'Invalid JSON payload in request body.' | **Fail** |
| TC_008 | Admin | Admin Login Wrong HTTP Method | Send GET request to api.php?action=admin_login instead of POST. | 405 Method Not Allowed; JSON returns 'Method not allowed. Expected: POST.' | **Fail** |
| TC_009 | Admin | Check Admin Status Without Login | Send GET to api.php?action=admin_status without an active session cookie. | 401 Unauthorized; JSON returns 'Unauthorized. Please log in as an admin first.' | **Fail** |
| TC_010 | Admin | Check Admin Status After Login | Send GET to api.php?action=admin_status with valid PHPSESSID cookie. | 200 OK; JSON returns 'Admin is authenticated.' with admin details. | **Pass** |
| TC_011 | Admin | Admin Logout Without Session | Send POST to api.php?action=admin_logout without being logged in. | 401 Unauthorized; JSON returns 'Unauthorized. Please log in as an admin first.' | **Fail** |
| TC_012 | Admin | Admin Logout With Active Session | Send POST to api.php?action=admin_logout after logging in, then check admin_status. | 200 OK; Returns 'Admin logged out successfully.' and subsequent admin_status returns 401. | **Pass** |
| TC_013 | Members | Register Member (Valid) | Send POST to api.php?action=register_member with unique full_name, email, phone, and address. | 201 Created; Member inserted into members table and returned in JSON. | **Pass** |
| TC_014 | Members | Register Member Missing Name | Send POST to api.php?action=register_member with empty full_name. | 422 Validation Error; JSON returns 'The full_name field is required.' | **Fail** |
| TC_015 | Members | Register Member Missing Email | Send POST to api.php?action=register_member with empty email. | 422 Validation Error; JSON returns 'The email field is required.' | **Fail** |
| TC_016 | Members | Register Member Missing Phone | Send POST to api.php?action=register_member with empty phone. | 422 Validation Error; JSON returns 'The phone field is required.' | **Fail** |
| TC_017 | Members | Register Member Missing Address | Send POST to api.php?action=register_member with empty address. | 422 Validation Error; JSON returns 'The address field is required.' | **Fail** |
| TC_018 | Members | Register Member Invalid Email | Send POST to api.php?action=register_member with invalid email 'rahul.com'. | 422 Validation Error; JSON returns 'Please provide a valid email address.' | **Fail** |
| TC_019 | Members | Register Member Short Phone | Send POST to api.php?action=register_member with phone '12345' (under 7 chars). | 422 Validation Error; JSON returns 'Please provide a valid phone number.' | **Fail** |
| TC_020 | Members | Register Member Alphabetic Phone | Send POST to api.php?action=register_member with phone 'abcdefghij'. | 422 Validation Error; JSON returns 'Please provide a valid phone number.' | **Fail** |
| TC_021 | Members | Register Member Duplicate Email | Send POST to api.php?action=register_member with an email already registered. | 409 Conflict; JSON returns 'A member with this email address already exists.' | **Fail** |
| TC_022 | Members | Register Member Duplicate Phone | Send POST to api.php?action=register_member with a new email but existing phone. | 409 Conflict; JSON returns 'A member with this phone number already exists.' | **Fail** |
| TC_023 | Members | List All Members | Send GET to api.php?action=list_members while authenticated. | 200 OK; Returns count and array of all registered members. | **Pass** |
| TC_024 | Members | Search Members by Name | Send GET to api.php?action=list_members&search=Rahul. | 200 OK; Returns only members matching 'Rahul'. | **Pass** |
| TC_025 | Members | Search Members No Match | Send GET to api.php?action=list_members&search=NonExistentXYZ. | 200 OK; Returns count: 0 and empty members array. | **Pass** |
| TC_026 | Members | Get Single Member (Valid ID) | Send GET to api.php?action=get_member&id=1. | 200 OK; Returns member profile along with their memberships array. | **Pass** |
| TC_027 | Members | Get Single Member (Invalid ID) | Send GET to api.php?action=get_member&id=0 or non-numeric id. | 400 Bad Request; JSON returns 'A valid member id query parameter is required.' | **Fail** |
| TC_028 | Members | Get Single Member (Not Found) | Send GET to api.php?action=get_member&id=99999. | 404 Not Found; JSON returns 'Member not found.' | **Fail** |
| TC_029 | Members | Update Member (Valid) | Send PUT to api.php?action=update_member&id=1 with updated full_name and address. | 200 OK; Member details updated in database and returned. | **Pass** |
| TC_030 | Members | Update Member Duplicate Email | Send PUT to api.php?action=update_member&id=1 using another member's email. | 409 Conflict; JSON returns 'Another member with this email address already exists.' | **Fail** |
| TC_031 | Memberships | Create Plan (Valid) | Send POST to api.php?action=create_plan with plan_name, duration_days (30), price (1500). | 201 Created; Plan saved in membership_plans table. | **Pass** |
| TC_032 | Memberships | Create Plan Missing Name | Send POST to api.php?action=create_plan with empty plan_name. | 422 Validation Error; JSON returns 'The plan_name field is required.' | **Fail** |
| TC_033 | Memberships | Create Plan Zero Duration | Send POST to api.php?action=create_plan with duration_days: 0. | 422 Validation Error; JSON returns 'duration_days must be a positive integer.' | **Fail** |
| TC_034 | Memberships | Create Plan Negative Duration | Send POST to api.php?action=create_plan with duration_days: -10. | 422 Validation Error; JSON returns 'duration_days must be a positive integer.' | **Fail** |
| TC_035 | Memberships | Create Plan Negative Price | Send POST to api.php?action=create_plan with price: -500. | 422 Validation Error; JSON returns 'price must be a valid non-negative number.' | **Fail** |
| TC_036 | Memberships | Create Plan Duplicate Name | Send POST to api.php?action=create_plan with an existing plan_name. | 409 Conflict; JSON returns 'A membership plan with this name already exists.' | **Fail** |
| TC_037 | Memberships | List All Plans | Send GET to api.php?action=list_plans. | 200 OK; Returns all membership plans. | **Pass** |
| TC_038 | Memberships | List Active Plans Only | Send GET to api.php?action=list_plans&active_only=1. | 200 OK; Returns only plans where is_active = 1. | **Pass** |
| TC_039 | Memberships | Assign Membership (Default Date) | Send POST to api.php?action=assign_membership with valid member_id and plan_id (no start_date). | 201 Created; Uses today as start_date and calculates expiry_date. | **Pass** |
| TC_040 | Memberships | Assign Membership (Custom Date) | Send POST to api.php?action=assign_membership with start_date '2026-12-18'. | 201 Created; Calculates expiry_date = start_date + (duration_days - 1). | **Pass** |
| TC_041 | Memberships | Assign Membership Invalid Member | Send POST to api.php?action=assign_membership with non-existent member_id 99999. | 404 Not Found; JSON returns 'Member not found.' | **Fail** |
| TC_042 | Memberships | Assign Membership Invalid Plan | Send POST to api.php?action=assign_membership with non-existent plan_id 99999. | 404 Not Found; JSON returns 'Membership plan not found.' | **Fail** |
| TC_043 | Memberships | Assign Inactive Plan | Send POST to api.php?action=assign_membership for a plan with is_active = 0. | 400 Bad Request; JSON returns 'Cannot assign an inactive membership plan.' | **Fail** |
| TC_044 | Memberships | Assign Membership Bad Date Format | Send POST to api.php?action=assign_membership with start_date '18-12-2026'. | 422 Validation Error; JSON returns 'start_date must be in YYYY-MM-DD format.' | **Fail** |
| TC_045 | Memberships | Assign Duplicate Active Membership | Assign a second plan to a member who already has an active membership without replace_active. | 409 Conflict; JSON returns 'Member already has an active membership...' | **Fail** |
| TC_046 | Memberships | Replace Active Membership | Send POST to api.php?action=assign_membership with replace_active: true. | 201 Created; Previous active membership marked 'cancelled' and new one 'active'. | **Pass** |
| TC_047 | Memberships | List All Memberships | Send GET to api.php?action=list_memberships. | 200 OK; Returns all memberships with member name, plan name, and status. | **Pass** |
| TC_048 | Memberships | List Memberships by Member | Send GET to api.php?action=list_memberships&member_id=1. | 200 OK; Returns memberships only for member_id 1. | **Pass** |
| TC_049 | Memberships | Check Membership Status (Active) | Send GET to api.php?action=check_membership_status&member_id=1 for an active member. | 200 OK; Returns has_active_membership: true and current_membership details. | **Pass** |
| TC_050 | Memberships | Check Membership Status (No Member) | Send GET to api.php?action=check_membership_status&member_id=99999. | 404 Not Found; JSON returns 'Member not found.' | **Fail** |
| TC_051 | Workout Slots | Create Slot (HH:MM Format) | Send POST to api.php?action=create_slot with slot_name, start_time '06:00', end_time '07:00', max_capacity 15. | 201 Created; Slot saved in workout_slots table. | **Pass** |
| TC_052 | Workout Slots | Create Slot (HH:MM:SS Format) | Send POST to api.php?action=create_slot with start_time '08:00:00', end_time '09:00:00', max_capacity 10. | 201 Created; Slot saved in workout_slots table. | **Pass** |
| TC_053 | Workout Slots | Create Slot Missing Name | Send POST to api.php?action=create_slot with empty slot_name. | 422 Validation Error; JSON returns 'The slot_name field is required.' | **Fail** |
| TC_054 | Workout Slots | Create Slot Invalid Start Time | Send POST to api.php?action=create_slot with start_time '25:99'. | 422 Validation Error; JSON returns 'start_time must be in HH:MM or HH:MM:SS 24-hour format.' | **Fail** |
| TC_055 | Workout Slots | Create Slot Invalid End Time | Send POST to api.php?action=create_slot with end_time 'invalid'. | 422 Validation Error; JSON returns 'end_time must be in HH:MM or HH:MM:SS 24-hour format.' | **Fail** |
| TC_056 | Workout Slots | Create Slot End Before Start | Send POST to api.php?action=create_slot with start_time '10:00' and end_time '09:00'. | 422 Validation Error; JSON returns 'end_time must be later than start_time.' | **Fail** |
| TC_057 | Workout Slots | Create Slot Zero Capacity | Send POST to api.php?action=create_slot with max_capacity: 0. | 422 Validation Error; JSON returns 'max_capacity must be a positive integer.' | **Fail** |
| TC_058 | Workout Slots | Create Slot Negative Capacity | Send POST to api.php?action=create_slot with max_capacity: -5. | 422 Validation Error; JSON returns 'max_capacity must be a positive integer.' | **Fail** |
| TC_059 | Workout Slots | Create Duplicate Slot | Send POST to api.php?action=create_slot with same slot_name, start_time, and end_time. | 409 Conflict; JSON returns 'A workout slot with the same name and time already exists.' | **Fail** |
| TC_060 | Workout Slots | List Slots (Default Today) | Send GET to api.php?action=list_slots without date parameter. | 200 OK; Returns active slots with booked_count and remaining_capacity for today. | **Pass** |
| TC_061 | Workout Slots | List Slots (Specific Date) | Send GET to api.php?action=list_slots&date=2026-12-18. | 200 OK; Returns capacity counts specifically for 2026-12-18. | **Pass** |
| TC_062 | Workout Slots | List Slots Invalid Date | Send GET to api.php?action=list_slots&date=18-12-2026. | 400 Bad Request; JSON returns 'date query parameter must be in YYYY-MM-DD format.' | **Fail** |
| TC_063 | Workout Slots | Update Slot Capacity (Valid) | Send PUT to api.php?action=update_slot_capacity with slot_id: 1 and max_capacity: 25. | 200 OK; max_capacity updated to 25 in workout_slots. | **Pass** |
| TC_064 | Workout Slots | Update Slot Capacity (Not Found) | Send PUT to api.php?action=update_slot_capacity with slot_id: 99999 and max_capacity: 20. | 404 Not Found; JSON returns 'Workout slot not found.' | **Fail** |
| TC_065 | Bookings | Book Slot (Valid Active Member) | Send POST to api.php?action=book_slot with active member_id, active slot_id, and valid booking_date. | 201 Created; Booking created inside transaction with status 'confirmed'. | **Pass** |
| TC_066 | Bookings | Book Slot Missing Member ID | Send POST to api.php?action=book_slot without member_id. | 422 Validation Error; JSON returns 'The member_id field is required.' | **Fail** |
| TC_067 | Bookings | Book Slot Missing Slot ID | Send POST to api.php?action=book_slot without slot_id. | 422 Validation Error; JSON returns 'The slot_id field is required.' | **Fail** |
| TC_068 | Bookings | Book Slot Missing Date | Send POST to api.php?action=book_slot without booking_date. | 422 Validation Error; JSON returns 'The booking_date field is required.' | **Fail** |
| TC_069 | Bookings | Book Slot Invalid Date Format | Send POST to api.php?action=book_slot with booking_date '2026/12/18'. | 422 Validation Error; JSON returns 'booking_date must be in YYYY-MM-DD format.' | **Fail** |
| TC_070 | Bookings | Book Slot Non-Existent Member | Send POST to api.php?action=book_slot with member_id: 99999. | 404 Not Found; JSON returns 'Member not found.' | **Fail** |
| TC_071 | Bookings | Book Slot Non-Existent Slot | Send POST to api.php?action=book_slot with slot_id: 99999 for an active member. | 404 Not Found; JSON returns 'Workout slot not found.' | **Fail** |
| TC_072 | Bookings | Book Inactive Slot | Send POST to api.php?action=book_slot for a slot where is_active = 0. | 400 Bad Request; JSON returns 'This workout slot is currently inactive.' | **Fail** |
| TC_073 | Bookings | Book Without Any Membership | Send POST to api.php?action=book_slot for a member who has never been assigned a plan. | 403 Forbidden; JSON returns 'Member does not have an active membership valid for <date>.' | **Fail** |
| TC_074 | Bookings | Book With Expired Membership | Send POST to api.php?action=book_slot for a member whose expiry_date has passed. | 403 Forbidden; Membership synced to 'expired' and booking rejected. | **Fail** |
| TC_075 | Bookings | Book Duplicate Confirmed Slot | Send POST to api.php?action=book_slot for the same member, slot, and date twice. | 409 Conflict; JSON returns 'Duplicate booking: member already has a confirmed booking...' | **Fail** |
| TC_076 | Bookings | Book When Slot Is Full | Fill a slot to max_capacity, then send another book_slot request for that date. | 409 Conflict; JSON returns 'This workout slot is full for <date>.' | **Fail** |
| TC_077 | Bookings | List All Bookings | Send GET to api.php?action=list_bookings. | 200 OK; Returns all bookings with member and slot details. | **Pass** |
| TC_078 | Bookings | Filter Bookings by Status | Send GET to api.php?action=list_bookings&status=confirmed. | 200 OK; Returns only confirmed bookings. | **Pass** |
| TC_079 | Bookings | Filter Bookings Invalid Status | Send GET to api.php?action=list_bookings&status=pending. | 400 Bad Request; JSON returns 'status must be either confirmed or cancelled.' | **Fail** |
| TC_080 | Bookings | Cancel Booking (Valid) | Send POST to api.php?action=cancel_booking with valid confirmed booking_id. | 200 OK; Booking status updated to 'cancelled' and slot seat freed. | **Pass** |
| TC_081 | Bookings | Cancel Already Cancelled Booking | Send POST to api.php?action=cancel_booking on a booking already marked 'cancelled'. | 409 Conflict; JSON returns 'This booking is already cancelled.' | **Fail** |
| TC_082 | Bookings | Re-Book After Cancellation | Send POST to api.php?action=book_slot for the same member, slot, and date after cancelling. | 201 Created; New confirmed booking created cleanly. | **Pass** |
| TC_083 | Payments | Record Cash Payment | Send POST to api.php?action=record_payment with member_id, amount 1500, payment_method 'cash'. | 201 Created; Payment saved in payments table. | **Pass** |
| TC_084 | Payments | Record UPI Payment With Membership | Send POST to api.php?action=record_payment with member_id, membership_id, amount, method 'upi'. | 201 Created; Payment linked to membership_id and saved. | **Pass** |
| TC_085 | Payments | Record Payment Zero Amount | Send POST to api.php?action=record_payment with amount: 0. | 422 Validation Error; JSON returns 'amount must be a positive number.' | **Fail** |
| TC_086 | Payments | Record Payment Negative Amount | Send POST to api.php?action=record_payment with amount: -100. | 422 Validation Error; JSON returns 'amount must be a positive number.' | **Fail** |
| TC_087 | Payments | Record Payment Invalid Method | Send POST to api.php?action=record_payment with payment_method 'crypto'. | 422 Validation Error; JSON returns 'payment_method must be one of: cash, card, upi, bank_transfer.' | **Fail** |
| TC_088 | Payments | Record Payment Invalid Status | Send POST to api.php?action=record_payment with payment_status 'paid'. | 422 Validation Error; JSON returns 'payment_status must be one of: pending, completed, failed, refunded.' | **Fail** |
| TC_089 | Payments | Record Payment Unknown Member | Send POST to api.php?action=record_payment with member_id: 99999. | 404 Not Found; JSON returns 'Member not found.' | **Fail** |
| TC_090 | Payments | Record Payment Mismatched Membership | Send POST to api.php?action=record_payment with membership_id belonging to another member. | 404 Not Found; JSON returns 'Membership not found for this member.' | **Fail** |
| TC_091 | Payments | List All Payments | Send GET to api.php?action=list_payments. | 200 OK; Returns all payment records with member and plan info. | **Pass** |
| TC_092 | Payments | Filter Payments by Status | Send GET to api.php?action=list_payments&payment_status=completed. | 200 OK; Returns only completed payments. | **Pass** |
| TC_093 | Payments | Update Payment Status (Valid) | Send PUT to api.php?action=update_payment_status with payment_id: 1 and payment_status: 'refunded'. | 200 OK; Payment status updated to 'refunded'. | **Pass** |
| TC_094 | Payments | Update Payment Status (Not Found) | Send PUT to api.php?action=update_payment_status with payment_id: 99999 and status 'completed'. | 404 Not Found; JSON returns 'Payment record not found.' | **Fail** |
| TC_095 | Reports | Membership Report | Send GET to api.php?action=report_memberships. | 200 OK; Returns total_members, active/expired/cancelled counts, by_plan, expiring_in_next_7days. | **Pass** |
| TC_096 | Reports | Booking Report | Send GET to api.php?action=report_bookings. | 200 OK; Returns total_bookings, confirmed/cancelled counts, today count, and bookings_by_slot. | **Pass** |
| TC_097 | Reports | Payment Report | Send GET to api.php?action=report_payments. | 200 OK; Returns total_transactions, completed revenue, pending/refunded totals, and breakdowns. | **Pass** |
| TC_098 | System API | API Root Health Check | Send GET to api.php without any action parameter. | 200 OK; Returns 'Gym Membership and Slot Registration System API is running.' and action list. | **Pass** |
| TC_099 | System API | Unknown API Action | Send GET to api.php?action=invalid_action_name. | 404 Not Found; JSON returns 'Unknown API action: invalid_action_name'. | **Fail** |
| TC_100 | System API | Wrong HTTP Method on Report | Send POST to api.php?action=report_memberships instead of GET. | 405 Method Not Allowed; JSON returns 'Method not allowed. Expected: GET.' | **Fail** |
| A | B | C | D | E | **F** |
