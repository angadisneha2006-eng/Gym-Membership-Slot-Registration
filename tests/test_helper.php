<?php
/**
 * Lightweight PHP CLI Test Helper for Gym Membership & Slot Registration API
 */

$BASE_URL   = getenv('GYM_API_URL') ?: 'http://127.0.0.1:8000/api.php';
$COOKIE_JAR = [];
$TESTS_PASS = 0;
$TESTS_FAIL = 0;

/**
 * Send an HTTP request to api.php and return [status, body, json].
 */
function apiCall(string $action = '', string $method = 'GET', ?array $payload = null, array $query = []): array
{
    global $BASE_URL, $COOKIE_JAR;

    $params = $query;
    if ($action !== '') {
        $params = array_merge(['action' => $action], $params);
    }

    $url = $BASE_URL . (!empty($params) ? '?' . http_build_query($params) : '');

    $headers = [
        'Accept: application/json',
        'Connection: close',
    ];
    if (!empty($COOKIE_JAR)) {
        $pairs = [];
        foreach ($COOKIE_JAR as $k => $v) {
            $pairs[] = "$k=$v";
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }

    $content = '';
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        $content   = json_encode($payload);
    }

    $context = stream_context_create([
        'http' => [
            'protocol_version' => 1.0,
            'method'           => strtoupper($method),
            'header'           => implode("\r\n", $headers),
            'content'          => $content,
            'ignore_errors'    => true,
            'timeout'          => 10,
        ],
    ]);

    $rawBody = @file_get_contents($url, false, $context);
    $respHeaders = $http_response_header ?? [];

    $status = 0;
    foreach ($respHeaders as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $status = (int) $m[1];
        }
        if (preg_match('#^Set-Cookie:\s*([^=;]+)=([^;]+)#i', $h, $m)) {
            if ($m[2] === 'deleted' || $m[2] === '') {
                unset($COOKIE_JAR[$m[1]]);
            } else {
                $COOKIE_JAR[$m[1]] = $m[2];
            }
        }
    }

    $decoded = is_string($rawBody) ? json_decode($rawBody, true) : null;

    return [
        'status' => $status,
        'body'   => $rawBody,
        'json'   => is_array($decoded) ? $decoded : [],
    ];
}

function clearCookies(): void
{
    global $COOKIE_JAR;
    $COOKIE_JAR = [];
}

function assertTest(string $name, bool $condition, string $details = ''): void
{
    global $TESTS_PASS, $TESTS_FAIL;
    if ($condition) {
        $TESTS_PASS++;
        echo "  [PASS] {$name}\n";
    } else {
        $TESTS_FAIL++;
        echo "  [FAIL] {$name}" . ($details !== '' ? " -> {$details}" : '') . "\n";
    }
}

function loginAsAdmin(): void
{
    $res = apiCall('admin_login', 'POST', [
        'username' => 'admin',
        'password' => 'Admin@123',
    ]);
    assertTest('Helper: login as admin', $res['status'] === 200 && !empty($res['json']['success']));
}
