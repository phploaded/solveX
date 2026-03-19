<?php
declare(strict_types=1);

require_once __DIR__ . '/captcha_lib.php';

captcha_send_no_cache_headers();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'message' => 'Method not allowed.',
    ]);
    exit;
}

$ipCheck = captcha_ip_bucket_allow(captcha_client_ip());
if (!$ipCheck['allowed']) {
    http_response_code(429);
    header('Retry-After: ' . (string) $ipCheck['retry_after']);
    echo json_encode([
        'ok' => false,
        'message' => 'Too many requests from this IP.',
        'retry_after' => $ipCheck['retry_after'],
    ]);
    exit;
}

$mode = isset($_POST['mode']) ? strtolower(trim((string) $_POST['mode'])) : 'refresh';

if ($mode === 'init') {
    $existing = captcha_current_challenge_payload();
    if (is_array($existing)) {
        echo json_encode($existing);
        exit;
    }
    $issue = captcha_issue_challenge(false);
} else {
    $issue = captcha_issue_challenge(true);
}

if (!$issue['ok']) {
    http_response_code(429);
    $retry = (int) ($issue['retry_after'] ?? 1);
    header('Retry-After: ' . (string) $retry);
    echo json_encode([
        'ok' => false,
        'message' => $issue['error'],
        'retry_after' => $retry,
    ]);
    exit;
}

echo json_encode([
    'ok' => true,
    'token' => $issue['token'],
    'image_url' => $issue['image_url'],
    'expires_in' => $issue['expires_in'],
    'size' => $issue['size'],
    'width' => $issue['width'],
    'height' => $issue['height'],
]);
