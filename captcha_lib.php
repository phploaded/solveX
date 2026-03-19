<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

const CAPTCHA_TTL_SECONDS = 180;
const CAPTCHA_LENGTH = 5;
const CAPTCHA_CHARSET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
const CAPTCHA_DEFAULT_SIZE_KEY = '300x100';
const CAPTCHA_ALLOWED_SIZES = [
    '300x100' => ['width' => 300, 'height' => 100],
];
const CAPTCHA_MAX_ATTEMPTS = 5;
const CAPTCHA_LOCK_SECONDS = 30;
const CAPTCHA_REFRESH_COOLDOWN_SECONDS = 8;
const CAPTCHA_REFRESH_WINDOW_SECONDS = 600;
const CAPTCHA_REFRESH_MAX_IN_WINDOW = 12;

const CAPTCHA_IP_BUCKET_CAPACITY = 6.0;
const CAPTCHA_IP_BUCKET_REFILL_PER_SECOND = 0.2; // 1 token / 5 seconds

const CAPTCHA_SESSION_REQ_WINDOW_SECONDS = 60;
const CAPTCHA_SESSION_REQ_MAX = 30;

const CAPTCHA_GLOBAL_CONCURRENCY_LIMIT = 10;
const CAPTCHA_GLOBAL_SLOT_TTL_SECONDS = 15;

const CAPTCHA_SECRET = 'replace-this-with-a-long-random-secret-for-production';

function captcha_storage_dir(): string
{
    $base = __DIR__ . DIRECTORY_SEPARATOR . 'storage';
    $paths = [
        $base,
        $base . DIRECTORY_SEPARATOR . 'captcha_cache',
        $base . DIRECTORY_SEPARATOR . 'captcha_limits',
    ];

    foreach ($paths as $path) {
        if (!is_dir($path)) {
            mkdir($path, 0775, true);
        }
    }

    return $base;
}

function captcha_client_ip(): string
{
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '',
        $_SERVER['REMOTE_ADDR'] ?? '',
    ];

    foreach ($candidates as $candidate) {
        if ($candidate === '') {
            continue;
        }

        $parts = explode(',', $candidate);
        $ip = trim($parts[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }
    }

    return '0.0.0.0';
}

function captcha_random_token(): string
{
    return hash('sha256', random_bytes(32));
}

function captcha_expected_text_from_token(string $token): string
{
    $alphabet = CAPTCHA_CHARSET;
    $alphabetLength = strlen($alphabet);
    $digest = hash_hmac('sha256', $token, CAPTCHA_SECRET, true);
    $result = '';

    for ($i = 0; $i < CAPTCHA_LENGTH; $i++) {
        $byte = ord($digest[$i]);
        $result .= $alphabet[$byte % $alphabetLength];
    }

    return $result;
}

function captcha_hash_answer(string $value): string
{
    return hash('sha256', strtoupper(trim($value)));
}

function captcha_current_state(): array
{
    if (!isset($_SESSION['captcha']) || !is_array($_SESSION['captcha'])) {
        return [];
    }

    return $_SESSION['captcha'];
}

function captcha_save_state(array $state): void
{
    $_SESSION['captcha'] = $state;
}

function captcha_clear_state(): void
{
    unset($_SESSION['captcha']);
}

function captcha_issue_limits_check(bool $increment = true): array
{
    $now = time();
    $meta = $_SESSION['captcha_issue_meta'] ?? [
        'last_issue' => 0,
        'window_start' => $now,
        'window_count' => 0,
    ];

    if (($now - (int) $meta['window_start']) > CAPTCHA_REFRESH_WINDOW_SECONDS) {
        $meta['window_start'] = $now;
        $meta['window_count'] = 0;
    }

    $sinceLastIssue = $now - (int) $meta['last_issue'];
    if ($meta['last_issue'] > 0 && $sinceLastIssue < CAPTCHA_REFRESH_COOLDOWN_SECONDS) {
        return [
            'allowed' => false,
            'code' => 429,
            'message' => 'Please wait before requesting a new CAPTCHA.',
            'retry_after' => CAPTCHA_REFRESH_COOLDOWN_SECONDS - $sinceLastIssue,
        ];
    }

    if ((int) $meta['window_count'] >= CAPTCHA_REFRESH_MAX_IN_WINDOW) {
        $retryAfter = CAPTCHA_REFRESH_WINDOW_SECONDS - ($now - (int) $meta['window_start']);
        return [
            'allowed' => false,
            'code' => 429,
            'message' => 'Too many CAPTCHA refreshes. Try again later.',
            'retry_after' => max(1, $retryAfter),
        ];
    }

    if ($increment) {
        $meta['last_issue'] = $now;
        $meta['window_count'] = (int) $meta['window_count'] + 1;
        $_SESSION['captcha_issue_meta'] = $meta;
    }

    return [
        'allowed' => true,
        'code' => 200,
        'message' => 'ok',
        'retry_after' => 0,
    ];
}

function captcha_size_options(): array
{
    return CAPTCHA_ALLOWED_SIZES;
}

function captcha_normalize_size(?string $sizeKey): array
{
    $requested = strtolower(trim((string) $sizeKey));
    $options = captcha_size_options();

    if ($requested !== '' && isset($options[$requested])) {
        return [
            'key' => $requested,
            'width' => (int) $options[$requested]['width'],
            'height' => (int) $options[$requested]['height'],
        ];
    }

    $default = CAPTCHA_DEFAULT_SIZE_KEY;
    return [
        'key' => $default,
        'width' => (int) $options[$default]['width'],
        'height' => (int) $options[$default]['height'],
    ];
}

function captcha_state_dimensions(array $state): array
{
    if (isset($state['size_key'])) {
        return captcha_normalize_size((string) $state['size_key']);
    }

    if (isset($state['width'], $state['height'])) {
        $legacyKey = (int) $state['width'] . 'x' . (int) $state['height'];
        return captcha_normalize_size($legacyKey);
    }

    return captcha_normalize_size(null);
}

function captcha_issue_challenge(bool $respectIssueLimits = true): array
{
    if ($respectIssueLimits) {
        $limit = captcha_issue_limits_check(true);
        if (!$limit['allowed']) {
            return [
                'ok' => false,
                'error' => $limit['message'],
                'retry_after' => $limit['retry_after'],
            ];
        }
    } else {
        // Set baseline metadata for the initial issue without triggering cooldown checks.
        if (!isset($_SESSION['captcha_issue_meta'])) {
            $_SESSION['captcha_issue_meta'] = [
                'last_issue' => 0,
                'window_start' => time(),
                'window_count' => 0,
            ];
        }
    }

    $state = captcha_current_state();
    $size = captcha_normalize_size(null);

    $token = captcha_random_token();
    $text = captcha_expected_text_from_token($token);
    $attempts = isset($state['attempts']) ? (int) $state['attempts'] : 0;

    captcha_save_state([
        'token' => $token,
        'hash' => captcha_hash_answer($text),
        'expires_at' => time() + CAPTCHA_TTL_SECONDS,
        'attempts' => $attempts,
        'blocked_until' => isset($state['blocked_until']) ? (int) $state['blocked_until'] : 0,
        'size_key' => $size['key'],
        'width' => $size['width'],
        'height' => $size['height'],
    ]);

    return [
        'ok' => true,
        'token' => $token,
        'image_url' => 'captcha.php?token=' . rawurlencode($token),
        'expires_in' => CAPTCHA_TTL_SECONDS,
        'size' => $size['key'],
        'width' => $size['width'],
        'height' => $size['height'],
    ];
}

function captcha_challenge_payload_from_state(array $state): ?array
{
    $token = isset($state['token']) ? strtolower(trim((string) $state['token'])) : '';
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }

    $expiresAt = (int) ($state['expires_at'] ?? 0);
    $now = time();
    if ($expiresAt <= $now) {
        return null;
    }

    $size = captcha_state_dimensions($state);

    return [
        'ok' => true,
        'token' => $token,
        'image_url' => 'captcha.php?token=' . rawurlencode($token),
        'expires_in' => $expiresAt - $now,
        'size' => $size['key'],
        'width' => $size['width'],
        'height' => $size['height'],
    ];
}

function captcha_current_challenge_payload(): ?array
{
    $state = captcha_current_state();
    if ($state === []) {
        return null;
    }

    return captcha_challenge_payload_from_state($state);
}

function captcha_cache_file(string $token, int $width, int $height): string
{
    $safeToken = preg_replace('/[^a-f0-9]/', '', strtolower($token));
    $sizePart = $width . 'x' . $height;
    return captcha_storage_dir() . DIRECTORY_SEPARATOR . 'captcha_cache' . DIRECTORY_SEPARATOR . $safeToken . '_' . $sizePart . '.png';
}

function captcha_limit_file(string $name): string
{
    return captcha_storage_dir() . DIRECTORY_SEPARATOR . 'captcha_limits' . DIRECTORY_SEPARATOR . $name . '.json';
}

function captcha_read_json_locked(string $filePath, array $default): array
{
    $dir = dirname($filePath);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $fp = fopen($filePath, 'c+');
    if ($fp === false) {
        return [null, $default];
    }

    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $data = $default;
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }

    return [$fp, $data];
}

function captcha_write_json_unlock($fp, array $data): void
{
    if (!is_resource($fp)) {
        return;
    }

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

function captcha_ip_bucket_allow(string $ip): array
{
    $key = 'ip_' . hash('sha256', $ip);
    $file = captcha_limit_file($key);
    $now = microtime(true);

    [$fp, $data] = captcha_read_json_locked($file, [
        'tokens' => CAPTCHA_IP_BUCKET_CAPACITY,
        'last' => $now,
    ]);

    $tokens = (float) ($data['tokens'] ?? CAPTCHA_IP_BUCKET_CAPACITY);
    $last = (float) ($data['last'] ?? $now);
    $elapsed = max(0.0, $now - $last);
    $tokens = min(CAPTCHA_IP_BUCKET_CAPACITY, $tokens + ($elapsed * CAPTCHA_IP_BUCKET_REFILL_PER_SECOND));
    $allowed = $tokens >= 1.0;
    $retryAfter = 0;

    if ($allowed) {
        $tokens -= 1.0;
    } else {
        $need = 1.0 - $tokens;
        $retryAfter = (int) ceil($need / CAPTCHA_IP_BUCKET_REFILL_PER_SECOND);
    }

    captcha_write_json_unlock($fp, [
        'tokens' => $tokens,
        'last' => $now,
    ]);

    return [
        'allowed' => $allowed,
        'retry_after' => $allowed ? 0 : max(1, $retryAfter),
    ];
}

function captcha_session_request_allow(): array
{
    $now = time();
    $meta = $_SESSION['captcha_request_meta'] ?? [
        'window_start' => $now,
        'count' => 0,
    ];

    if (($now - (int) $meta['window_start']) > CAPTCHA_SESSION_REQ_WINDOW_SECONDS) {
        $meta['window_start'] = $now;
        $meta['count'] = 0;
    }

    if ((int) $meta['count'] >= CAPTCHA_SESSION_REQ_MAX) {
        $retryAfter = CAPTCHA_SESSION_REQ_WINDOW_SECONDS - ($now - (int) $meta['window_start']);
        return [
            'allowed' => false,
            'retry_after' => max(1, $retryAfter),
        ];
    }

    $meta['count'] = (int) $meta['count'] + 1;
    $_SESSION['captcha_request_meta'] = $meta;

    return [
        'allowed' => true,
        'retry_after' => 0,
    ];
}

function captcha_acquire_generation_slot(): array
{
    $file = captcha_limit_file('global_generation_slots');
    $now = time();
    $slotId = bin2hex(random_bytes(8));

    [$fp, $data] = captcha_read_json_locked($file, ['slots' => []]);
    $slots = [];
    foreach (($data['slots'] ?? []) as $id => $startedAt) {
        if (($now - (int) $startedAt) <= CAPTCHA_GLOBAL_SLOT_TTL_SECONDS) {
            $slots[$id] = (int) $startedAt;
        }
    }

    if (count($slots) >= CAPTCHA_GLOBAL_CONCURRENCY_LIMIT) {
        captcha_write_json_unlock($fp, ['slots' => $slots]);
        return [
            'allowed' => false,
            'slot_id' => '',
            'retry_after' => 1,
        ];
    }

    $slots[$slotId] = $now;
    captcha_write_json_unlock($fp, ['slots' => $slots]);

    return [
        'allowed' => true,
        'slot_id' => $slotId,
        'retry_after' => 0,
    ];
}

function captcha_release_generation_slot(string $slotId): void
{
    if ($slotId === '') {
        return;
    }

    $file = captcha_limit_file('global_generation_slots');
    [$fp, $data] = captcha_read_json_locked($file, ['slots' => []]);
    $slots = $data['slots'] ?? [];
    unset($slots[$slotId]);
    captcha_write_json_unlock($fp, ['slots' => $slots]);
}

function captcha_image_from_cache(string $token, int $width, int $height): ?string
{
    $file = captcha_cache_file($token, $width, $height);
    if (!is_file($file)) {
        return null;
    }

    if ((time() - (int) filemtime($file)) > CAPTCHA_TTL_SECONDS) {
        @unlink($file);
        return null;
    }

    $bytes = file_get_contents($file);
    if (!is_string($bytes) || $bytes === '') {
        return null;
    }

    return $bytes;
}

function captcha_render_png_bytes(string $text, int $width, int $height): string
{
    $img = imagecreatetruecolor($width, $height);
    if ($img === false) {
        return '';
    }

    $bg = imagecolorallocate($img, 248, 250, 252);
    imagefilledrectangle($img, 0, 0, $width, $height, $bg);

    $noiseColors = [];
    $noisePaletteSize = rand(6, 10);
    for ($i = 0; $i < $noisePaletteSize; $i++) {
        $noiseColors[] = imagecolorallocate($img, rand(90, 220), rand(90, 220), rand(90, 220));
    }

    $areaFactor = max(1.0, ($width * $height) / (180.0 * 60.0));
    $dotCount = (int) round(rand(120, 200) * min(2.8, $areaFactor));
    for ($i = 0; $i < $dotCount; $i++) {
        $dotColor = $noiseColors[array_rand($noiseColors)];
        imagesetpixel($img, rand(0, $width - 1), rand(0, $height - 1), $dotColor);
    }

    $lineCount = max(4, (int) round(rand(3, 6) * min(2.0, sqrt($areaFactor))));
    for ($i = 0; $i < $lineCount; $i++) {
        imagesetthickness($img, rand(1, 2));
        $lineColor = $noiseColors[array_rand($noiseColors)];
        imageline(
            $img,
            rand(0, $width / 3),
            rand(0, $height),
            rand((int) ($width * 0.6), $width),
            rand(0, $height),
            $lineColor
        );
    }
    imagesetthickness($img, 1);

    $arcCount = max(3, (int) round(rand(2, 4) * min(2.0, sqrt($areaFactor))));
    for ($i = 0; $i < $arcCount; $i++) {
        $arcColor = $noiseColors[array_rand($noiseColors)];
        imagearc(
            $img,
            rand(0, $width),
            rand(0, $height),
            rand((int) ($width * 0.35), (int) ($width * 0.9)),
            rand((int) ($height * 0.3), (int) ($height * 0.9)),
            rand(0, 180),
            rand(181, 360),
            $arcColor
        );
    }

    $fontFiles = captcha_list_fonts();
    $noiseAlphabet = CAPTCHA_CHARSET;
    $noiseAlphabetLength = strlen($noiseAlphabet);
    $noiseGlyphPalette = [
        [161, 196, 158], // #A1C49E
        [161, 197, 185], // #A1C5B9
        [185, 187, 176], // #B9BBB0
        [153, 178, 180], // #99B2B4
    ];
    $noiseGlyphCount = max(10, (int) round(rand(7, 12) * min(3.0, sqrt($areaFactor) + 0.5)));

    for ($i = 0; $i < $noiseGlyphCount; $i++) {
        $glyph = $noiseAlphabet[rand(0, $noiseAlphabetLength - 1)];
        $baseRgb = $noiseGlyphPalette[array_rand($noiseGlyphPalette)];
        $lightColor = imagecolorallocatealpha(
            $img,
            max(0, min(255, $baseRgb[0] + rand(-12, 4))),
            max(0, min(255, $baseRgb[1] + rand(-12, 4))),
            max(0, min(255, $baseRgb[2] + rand(-12, 4))),
            0
        );

        $useTtf = $fontFiles !== [] && rand(0, 100) < 80;
        if ($useTtf) {
            $fontFile = $fontFiles[array_rand($fontFiles)];
            $fontSize = rand(max(12, (int) floor($height * 0.14)), max(18, (int) floor($height * 0.28)));
            $angle = rand(-45, 45);
            $x = rand(2, max(2, $width - 28));
            $y = rand(max(14, (int) floor($height * 0.22)), max(16, $height - 6));
            $ok = @imagettftext($img, $fontSize, $angle, $x, $y, $lightColor, $fontFile, $glyph);
            if ($ok !== false) {
                continue;
            }
        }

        imagestring(
            $img,
            rand(2, 4),
            rand(0, max(0, $width - 10)),
            rand(0, max(0, $height - 18)),
            $glyph,
            $lightColor
        );
    }

    $chars = str_split($text);
    $textColors = [];
    $lastRgb = null;
    $charCount = count($chars);

    for ($i = 0; $i < $charCount; $i++) {
        $rgb = null;
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $candidate = [rand(20, 140), rand(20, 140), rand(20, 140)];
            if ($lastRgb === null) {
                $rgb = $candidate;
                break;
            }

            $distance = abs($candidate[0] - $lastRgb[0]) + abs($candidate[1] - $lastRgb[1]) + abs($candidate[2] - $lastRgb[2]);
            if ($distance >= 90) {
                $rgb = $candidate;
                break;
            }
        }

        if ($rgb === null) {
            $rgb = [rand(20, 120), rand(20, 120), rand(20, 120)];
        }

        $textColors[] = [
            'index' => imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]),
            'rgb' => $rgb,
        ];
        $lastRgb = $rgb;
    }

    $blurIndexes = [];
    if ($charCount > 0) {
        $allIndexes = range(0, $charCount - 1);
        shuffle($allIndexes);
        $blurIndexes = array_slice($allIndexes, 0, min($charCount, rand(1, 2)));
    }

    $leftPad = max(20, (int) floor($width * 0.09));
    $rightPad = $leftPad;
    $usableWidth = max(60, $width - $leftPad - $rightPad);
    $slotWidth = $usableWidth / max(1, $charCount);
    $fontSizeMin = max(22, (int) floor($height * 0.46));
    $fontSizeMax = max($fontSizeMin + 2, (int) floor($height * 0.62));
    $baselineMin = max((int) floor($height * 0.62), $fontSizeMin + 8);
    $baselineMax = max($baselineMin + 2, (int) floor($height * 0.82));

    foreach ($chars as $charIndex => $char) {
        $angle = rand(-18, 18);
        $fontSize = rand($fontSizeMin, $fontSizeMax);
        if (!ctype_upper($char)) {
            $fontSize += max(2, (int) round($height * 0.04));
        }
        $y = rand($baselineMin, $baselineMax);
        $charColor = $textColors[$charIndex]['index'];
        $charRgb = $textColors[$charIndex]['rgb'];
        $isBlurred = in_array($charIndex, $blurIndexes, true);

        $slotStart = $leftPad + ($charIndex * $slotWidth);
        $slotEnd = $slotStart + $slotWidth;
        $slotCenter = (int) round(($slotStart + $slotEnd) / 2);

        $drawn = false;
        if ($fontFiles !== []) {
            $fontIndexes = array_keys($fontFiles);
            shuffle($fontIndexes);

            foreach ($fontIndexes as $index) {
                $fontFile = $fontFiles[$index];
                $box = @imagettfbbox($fontSize, $angle, $fontFile, $char);
                if (!is_array($box)) {
                    continue;
                }

                $charWidth = max($box[2], $box[4]) - min($box[0], $box[6]);
                if ($charWidth <= 0) {
                    $charWidth = (int) floor($slotWidth * 0.65);
                }

                $x = (int) round($slotCenter - ($charWidth / 2));
                $xMin = max(2, $leftPad - 6);
                $xMax = max($xMin, $width - $rightPad - $charWidth - 2);
                $x = max($xMin, min($x, $xMax));

                if ($isBlurred) {
                    captcha_draw_ttf_blur($img, $fontSize, $angle, $x, $y, $fontFile, $char, $charRgb);
                }
                $result = @imagettftext($img, $fontSize, $angle, $x, $y, $charColor, $fontFile, $char);
                if ($result !== false) {
                    $drawn = true;
                    break;
                }
            }
        }

        if (!$drawn) {
            $charWidth = imagefontwidth(5);
            $x = (int) round($slotCenter - ($charWidth / 2));
            $xMin = max(2, $leftPad - 6);
            $xMax = max($xMin, $width - $rightPad - $charWidth - 2);
            $x = max($xMin, min($x, $xMax));
            $yFallback = max(12, (int) floor($height * 0.3));

            if ($isBlurred) {
                for ($i = 0; $i < 4; $i++) {
                    $shadow = imagecolorallocate($img, min(255, $charRgb[0] + 30), min(255, $charRgb[1] + 30), min(255, $charRgb[2] + 30));
                    imagestring($img, 5, $x + rand(-1, 1), $yFallback + rand(-1, 1), $char, $shadow);
                }
            }
            imagestring($img, 5, $x, $yFallback, $char, $charColor);
        }
    }

    ob_start();
    imagepng($img);
    $bytes = (string) ob_get_clean();
    imagedestroy($img);

    return $bytes;
}

function captcha_draw_ttf_blur($img, int $fontSize, int $angle, int $x, int $y, string $fontFile, string $char, array $rgb): void
{
    $blurRadius = max(4, (int) round($fontSize * 0.12));
    $midRadius = max(3, (int) round($blurRadius * 0.6));

    // Medium blur halo: inner + mid + selective outer offsets.
    $offsets = [
        [-2, 0], [2, 0], [0, -2], [0, 2], [-1, -1], [1, 1], [-1, 1], [1, -1],
        [-$midRadius, 0], [$midRadius, 0], [0, -$midRadius], [0, $midRadius],
        [-$midRadius, -$midRadius], [$midRadius, $midRadius], [-$midRadius, $midRadius], [$midRadius, -$midRadius],
        [-$blurRadius, 0], [$blurRadius, 0], [0, -$blurRadius], [0, $blurRadius],
        [-$blurRadius, -$midRadius], [$blurRadius, $midRadius],
    ];

    for ($pass = 0; $pass < 1; $pass++) {
        foreach ($offsets as $offset) {
            $distance = sqrt(($offset[0] * $offset[0]) + ($offset[1] * $offset[1]));
            $isOuter = $distance >= ($blurRadius * 0.9);
            $alpha = $isOuter ? rand(104, 120) : rand(86, 104);

            $blurColor = imagecolorallocatealpha(
                $img,
                max(0, min(255, (int) $rgb[0] + rand(-18, 18))),
                max(0, min(255, (int) $rgb[1] + rand(-18, 18))),
                max(0, min(255, (int) $rgb[2] + rand(-18, 18))),
                $alpha
            );
            @imagettftext(
                $img,
                $fontSize,
                $angle,
                $x + $offset[0],
                $y + $offset[1],
                $blurColor,
                $fontFile,
                $char
            );
        }
    }
}

function captcha_list_fonts(): array
{
    $fontDir = __DIR__ . DIRECTORY_SEPARATOR . 'fonts';
    if (!is_dir($fontDir)) {
        return [];
    }

    $entries = scandir($fontDir);
    if (!is_array($entries)) {
        return [];
    }

    $fonts = [];
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $path = $fontDir . DIRECTORY_SEPARATOR . $entry;
        if (!is_file($path) || !is_readable($path)) {
            continue;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($ext, ['ttf', 'otf', 'ttc'], true)) {
            $fonts[] = $path;
        }
    }

    return $fonts;
}

function captcha_build_or_get_image(string $token, int $width, int $height): array
{
    if ($width < 120 || $width > 360 || $height < 45 || $height > 120) {
        return [
            'ok' => false,
            'bytes' => '',
            'from_cache' => false,
            'code' => 400,
            'error' => 'Invalid CAPTCHA dimensions.',
        ];
    }

    $cached = captcha_image_from_cache($token, $width, $height);
    if ($cached !== null) {
        return [
            'ok' => true,
            'bytes' => $cached,
            'from_cache' => true,
            'code' => 200,
            'error' => '',
        ];
    }

    $slot = captcha_acquire_generation_slot();
    if (!$slot['allowed']) {
        return [
            'ok' => false,
            'bytes' => '',
            'from_cache' => false,
            'code' => 503,
            'error' => 'CAPTCHA generation is busy. Please retry shortly.',
            'retry_after' => $slot['retry_after'],
        ];
    }

    $slotId = $slot['slot_id'];
    try {
        $text = captcha_expected_text_from_token($token);
        $bytes = captcha_render_png_bytes($text, $width, $height);
        if ($bytes === '') {
            return [
                'ok' => false,
                'bytes' => '',
                'from_cache' => false,
                'code' => 500,
                'error' => 'Failed to generate CAPTCHA image.',
            ];
        }

        file_put_contents(captcha_cache_file($token, $width, $height), $bytes, LOCK_EX);
        return [
            'ok' => true,
            'bytes' => $bytes,
            'from_cache' => false,
            'code' => 200,
            'error' => '',
        ];
    } finally {
        captcha_release_generation_slot($slotId);
    }
}

function captcha_validate_submission(string $answer, string $token): array
{
    $state = captcha_current_state();
    $now = time();

    if ($state === []) {
        return [
            'ok' => false,
            'message' => 'CAPTCHA session is missing. Please reload and try again.',
            'code' => 400,
        ];
    }

    $blockedUntil = (int) ($state['blocked_until'] ?? 0);
    if ($blockedUntil > $now) {
        return [
            'ok' => false,
            'message' => 'Too many failed attempts. Please wait and try again.',
            'code' => 429,
            'retry_after' => $blockedUntil - $now,
        ];
    }

    if (($state['token'] ?? '') !== $token) {
        return [
            'ok' => false,
            'message' => 'Invalid CAPTCHA token. Please refresh the challenge.',
            'code' => 403,
        ];
    }

    if ((int) ($state['expires_at'] ?? 0) < $now) {
        return [
            'ok' => false,
            'message' => 'CAPTCHA expired. Please refresh the challenge.',
            'code' => 410,
        ];
    }

    $attempts = (int) ($state['attempts'] ?? 0);
    if ($attempts >= CAPTCHA_MAX_ATTEMPTS) {
        $state['blocked_until'] = $now + CAPTCHA_LOCK_SECONDS;
        captcha_save_state($state);
        return [
            'ok' => false,
            'message' => 'Too many failed attempts. Please wait before retrying.',
            'code' => 429,
            'retry_after' => CAPTCHA_LOCK_SECONDS,
        ];
    }

    $incomingHash = captcha_hash_answer($answer);
    $expectedHash = (string) ($state['hash'] ?? '');
    if (hash_equals($expectedHash, $incomingHash)) {
        captcha_clear_state();
        return [
            'ok' => true,
            'message' => 'CAPTCHA verified successfully.',
            'code' => 200,
        ];
    }

    $attempts++;
    $state['attempts'] = $attempts;
    captcha_save_state($state);

    if ($attempts >= CAPTCHA_MAX_ATTEMPTS) {
        $state['blocked_until'] = $now + CAPTCHA_LOCK_SECONDS;
        captcha_save_state($state);
        return [
            'ok' => false,
            'message' => 'Maximum attempts reached. Challenge locked briefly.',
            'code' => 429,
            'retry_after' => CAPTCHA_LOCK_SECONDS,
        ];
    }

    // Rotate challenge after every failed attempt.
    $issued = captcha_issue_challenge(false);
    $nextToken = '';
    if ($issued['ok']) {
        $nextToken = $issued['token'];
    }

    return [
        'ok' => false,
        'message' => $issued['ok'] ? 'Incorrect CAPTCHA. A new challenge was generated.' : 'Incorrect CAPTCHA.',
        'code' => 422,
        'next_token' => $nextToken,
    ];
}

function captcha_send_no_cache_headers(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}
