# solveX

SOLVEX CAPTCHA is a PHP image CAPTCHA package with server-side validation, token checks, refresh cooldowns, and rate limiting.

## Included Files

- `captcha.php`
- `captcha_lib.php`
- `captcha_refresh.php`
- `solvex-captcha.js`
- `fonts/`

## Requirements

- PHP with GD enabled
- Writable project directory so `storage/` can be created automatically

## Quick Setup

1. Copy the package files into your PHP project.
2. Keep `fonts/` beside the PHP files.
3. Add the widget container inside your form:

```html
<form method="post" autocomplete="off">
    <div data-solvex-captcha data-refresh-url="captcha_refresh.php"></div>
    <button type="submit">Submit</button>
</form>

<script src="solvex-captcha.js"></script>
```

4. Validate on submit:

```php
<?php
require_once __DIR__ . '/captcha_lib.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['captcha_token']) ? strtolower(trim((string) $_POST['captcha_token'])) : '';
    $answer = isset($_POST['captcha_answer']) ? (string) $_POST['captcha_answer'] : '';

    $result = captcha_validate_submission($answer, $token);
    if ($result['ok']) {
        // Continue processing
    }
}
```

## Notes

- Replace `CAPTCHA_SECRET` in `captcha_lib.php` before production use.
- `storage/` is generated at runtime for cache and rate-limit state.
- Demo and standalone documentation files are intentionally not included in this repo copy.
