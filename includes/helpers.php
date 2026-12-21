<?php
/**
 * Common Helper Functions for API Responses and Input Validation
 */

/**
 * Send a JSON response and terminate execution.
 *
 * @param array $payload
 * @param int   $statusCode
 * @return void
 */
function sendJson(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send a standardized JSON error response and terminate execution.
 *
 * @param string $message
 * @param int    $statusCode
 * @param array  $errors
 * @return void
 */
function sendError(string $message, int $statusCode = 400, array $errors = []): void
{
    $response = [
        'success' => false,
        'message' => $message,
    ];

    if (!empty($errors)) {
        $response['errors'] = $errors;
    }

    sendJson($response, $statusCode);
}

/**
 * Send a standardized JSON success response and terminate execution.
 *
 * @param string $message
 * @param mixed  $data
 * @param int    $statusCode
 * @return void
 */
function sendSuccess(string $message, $data = null, int $statusCode = 200): void
{
    $response = [
        'success' => true,
        'message' => $message,
    ];

    if ($data !== null) {
        $response['data'] = $data;
    }

    sendJson($response, $statusCode);
}

/**
 * Read request body as JSON, falling back to $_POST if JSON is not provided.
 *
 * @return array
 */
function getRequestData(): array
{
    $rawInput = file_get_contents('php://input');
    if ($rawInput !== false && trim($rawInput) !== '') {
        $decoded = json_decode($rawInput, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }
        sendError('Invalid JSON payload in request body.', 400);
    }

    return $_POST;
}

/**
 * Validate that all required fields are present and non-empty.
 *
 * @param array $data
 * @param array $requiredFields
 * @return array List of validation error messages.
 */
function validateRequiredFields(array $data, array $requiredFields): array
{
    $errors = [];

    foreach ($requiredFields as $field) {
        if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
            $errors[$field] = sprintf('The %s field is required.', $field);
        }
    }

    return $errors;
}

/**
 * Validate email address format.
 *
 * @param string $email
 * @return bool
 */
function isValidEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate phone number (7 to 20 characters: digits, spaces, +, -, parentheses).
 *
 * @param string $phone
 * @return bool
 */
function isValidPhone(string $phone): bool
{
    return preg_match('/^[0-9+\-\s()]{7,20}$/', $phone) === 1;
}

/**
 * Validate date string against a strict format (default: YYYY-MM-DD).
 *
 * @param string $date
 * @param string $format
 * @return bool
 */
function isValidDate(string $date, string $format = 'Y-m-d'): bool
{
    $dt = DateTime::createFromFormat($format, $date);
    return $dt !== false && $dt->format($format) === $date;
}

/**
 * Validate time string in HH:MM or HH:MM:SS 24-hour format.
 *
 * @param string $time
 * @return bool
 */
function isValidTime(string $time): bool
{
    return isValidDate($time, 'H:i') || isValidDate($time, 'H:i:s');
}

/**
 * Trim and normalize a string input.
 *
 * @param mixed $value
 * @return string
 */
function cleanString($value): string
{
    return trim((string) $value);
}
