<?php
declare(strict_types=1);

require_once __DIR__ . '/captcha_lib.php';

captcha_send_no_cache_headers();
header('Content-Type: image/png');

if (function_exists('set_time_limit')) {
    @set_time_limit(3);
}

$token = isset($_GET['token']) ? strtolower(trim((string) $_GET['token'])) : '';
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(400);
    exit;
}

$state = captcha_current_state();
if ($state === [] || ($state['token'] ?? '') !== $token) {
    http_response_code(403);
    exit;
}

if ((int) ($state['expires_at'] ?? 0) < time()) {
    http_response_code(410);
    exit;
}

$dimensions = captcha_state_dimensions($state);

$sessionCheck = captcha_session_request_allow();
if (!$sessionCheck['allowed']) {
    http_response_code(429);
    header('Retry-After: ' . (string) $sessionCheck['retry_after']);
    exit;
}

$ipCheck = captcha_ip_bucket_allow(captcha_client_ip());
if (!$ipCheck['allowed']) {
    http_response_code(429);
    header('Retry-After: ' . (string) $ipCheck['retry_after']);
    exit;
}

$result = captcha_build_or_get_image($token, (int) $dimensions['width'], (int) $dimensions['height']);
if (!$result['ok']) {
    http_response_code((int) $result['code']);
    if (isset($result['retry_after'])) {
        header('Retry-After: ' . (string) $result['retry_after']);
    }
    exit;
}

echo $result['bytes'];
