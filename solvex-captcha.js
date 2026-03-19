(function () {
    'use strict';

    var WIDGET_SELECTOR = '[data-solvex-captcha]';
    var STYLE_ID = 'solvex-captcha-widget-styles';

    function createEl(tag, text) {
        var el = document.createElement(tag);
        if (typeof text === 'string') {
            el.textContent = text;
        }
        return el;
    }

    function ensureStyles() {
        if (document.getElementById(STYLE_ID)) {
            return;
        }

        var style = document.createElement('style');
        style.id = STYLE_ID;
        style.textContent = [
            '.solvex-captcha{',
            '  --sx-bg:#f7fafc;',
            '  --sx-surface:#ffffff;',
            '  --sx-border:#d8e3ea;',
            '  --sx-border-strong:#b7c8d3;',
            '  --sx-ink:#12202b;',
            '  --sx-muted:#60717d;',
            '  --sx-accent:#1177c7;',
            '  --sx-accent-soft:rgba(17,119,199,0.12);',
            '  --sx-success:#13795b;',
            '  --sx-success-soft:rgba(19,121,91,0.12);',
            '  --sx-error:#b42318;',
            '  --sx-error-soft:rgba(180,35,24,0.12);',
            '  width:min(100%, 420px);',
            '  box-sizing:border-box;',
            '  display:grid;',
            '  gap:14px;',
            '  padding:16px;',
            '  border:1px solid var(--sx-border);',
            '  border-radius:18px;',
            '  background:linear-gradient(180deg,#ffffff 0%, #f7fbfe 100%);',
            '  box-shadow:0 18px 40px rgba(18,32,43,0.08);',
            '  font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;',
            '  color:var(--sx-ink);',
            '}',
            '.solvex-captcha *{box-sizing:border-box;}',
            '.solvex-captcha__head{display:grid;gap:4px;}',
            '.solvex-captcha__eyebrow{font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:var(--sx-accent);}',
            '.solvex-captcha__title{font-size:18px;font-weight:700;line-height:1.2;}',
            '.solvex-captcha__hint{font-size:13px;line-height:1.45;color:var(--sx-muted);}',
            '.solvex-captcha__media{display:grid;gap:10px;padding:12px;border:1px solid var(--sx-border);border-radius:14px;background:var(--sx-surface);}',
            '.solvex-captcha__image-wrap{position:relative;display:grid;place-items:center;min-height:118px;padding:10px;border:1px solid var(--sx-border);border-radius:12px;background:radial-gradient(circle at top left, rgba(17,119,199,0.08), transparent 52%), #f4f8fb;overflow:hidden;}',
            '.solvex-captcha__image-wrap::after{content:"";position:absolute;inset:0;background:linear-gradient(135deg, rgba(255,255,255,0.22), transparent 55%);pointer-events:none;}',
            '.solvex-captcha__image{display:block;max-width:100%;height:auto;border-radius:10px;position:relative;z-index:1;}',
            '.solvex-captcha.is-loading .solvex-captcha__image{opacity:0.45;filter:saturate(0.85);}',
            '.solvex-captcha__image-loading{position:absolute;inset:0;display:none;place-items:center;font-size:13px;font-weight:600;color:var(--sx-muted);backdrop-filter:blur(1px);z-index:2;}',
            '.solvex-captcha.is-loading .solvex-captcha__image-loading{display:grid;}',
            '.solvex-captcha__controls{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;}',
            '.solvex-captcha__cooldown{flex:1 1 180px;display:grid;gap:6px;min-width:0;}',
            '.solvex-captcha__cooldown-label{font-size:12px;font-weight:600;color:var(--sx-muted);}',
            '.solvex-captcha__progress{width:100%;height:7px;border:none;border-radius:999px;overflow:hidden;background:#e3edf3;}',
            '.solvex-captcha__progress::-webkit-progress-bar{background:#e3edf3;border-radius:999px;}',
            '.solvex-captcha__progress::-webkit-progress-value{background:linear-gradient(90deg, #7cc4ff, var(--sx-accent));border-radius:999px;}',
            '.solvex-captcha__progress::-moz-progress-bar{background:linear-gradient(90deg, #7cc4ff, var(--sx-accent));border-radius:999px;}',
            '.solvex-captcha__refresh{appearance:none;border:1px solid var(--sx-border-strong);background:var(--sx-surface);color:var(--sx-ink);border-radius:12px;padding:10px 14px;font-size:13px;font-weight:700;line-height:1;cursor:pointer;transition:border-color 120ms ease, box-shadow 120ms ease, background 120ms ease, color 120ms ease;white-space:nowrap;}',
            '.solvex-captcha__refresh:hover:not(:disabled),',
            '.solvex-captcha__refresh:focus-visible:not(:disabled){border-color:var(--sx-accent);box-shadow:0 0 0 4px var(--sx-accent-soft);outline:none;background:#fafdff;}',
            '.solvex-captcha__refresh:disabled{cursor:not-allowed;opacity:0.72;background:#f1f5f8;color:#6d7f8b;}',
            '.solvex-captcha__field{display:grid;gap:8px;}',
            '.solvex-captcha__label-row{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;}',
            '.solvex-captcha__label{font-size:13px;font-weight:700;color:var(--sx-ink);}',
            '.solvex-captcha__meta{font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:var(--sx-muted);}',
            '.solvex-captcha__input{width:100%;height:46px;border:1px solid var(--sx-border-strong);border-radius:12px;padding:0 14px;background:var(--sx-surface);color:var(--sx-ink);font-size:16px;font-weight:700;letter-spacing:0.18em;text-transform:uppercase;transition:border-color 120ms ease, box-shadow 120ms ease, background 120ms ease;}',
            '.solvex-captcha__input::placeholder{letter-spacing:0.02em;text-transform:none;font-size:14px;font-weight:500;color:#8a9aa5;}',
            '.solvex-captcha__input:hover{border-color:#9fb5c2;}',
            '.solvex-captcha__input:focus{outline:none;border-color:var(--sx-accent);box-shadow:0 0 0 4px var(--sx-accent-soft);background:#fcfeff;}',
            '.solvex-captcha__input[aria-invalid="true"]{border-color:var(--sx-error);box-shadow:0 0 0 4px var(--sx-error-soft);}',
            '.solvex-captcha__status{display:none;padding:10px 12px;border-radius:12px;font-size:13px;line-height:1.45;font-weight:600;border:1px solid transparent;}',
            '.solvex-captcha__status.is-visible{display:block;}',
            '.solvex-captcha__status.is-error{background:var(--sx-error-soft);border-color:rgba(180,35,24,0.18);color:var(--sx-error);}',
            '.solvex-captcha__status.is-success{background:var(--sx-success-soft);border-color:rgba(19,121,91,0.18);color:var(--sx-success);}',
            '.solvex-captcha__status.is-info{background:rgba(17,119,199,0.1);border-color:rgba(17,119,199,0.18);color:#0d5c97;}',
            '@media (prefers-color-scheme: dark){',
            '  .solvex-captcha{',
            '    --sx-bg:#0f1720;',
            '    --sx-surface:#14202a;',
            '    --sx-border:#243744;',
            '    --sx-border-strong:#355061;',
            '    --sx-ink:#f3f7fa;',
            '    --sx-muted:#a6b7c2;',
            '    --sx-accent:#59b5ff;',
            '    --sx-accent-soft:rgba(89,181,255,0.18);',
            '    --sx-success:#62c9a3;',
            '    --sx-success-soft:rgba(98,201,163,0.16);',
            '    --sx-error:#ff8d84;',
            '    --sx-error-soft:rgba(255,141,132,0.14);',
            '    background:linear-gradient(180deg,#12202a 0%, #0f171f 100%);',
            '    box-shadow:0 24px 48px rgba(0,0,0,0.28);',
            '  }',
            '  .solvex-captcha__image-wrap{background:radial-gradient(circle at top left, rgba(89,181,255,0.12), transparent 52%), #101921;}',
            '  .solvex-captcha__progress{background:#20313d;}',
            '  .solvex-captcha__progress::-webkit-progress-bar{background:#20313d;}',
            '  .solvex-captcha__refresh:disabled{background:#17232d;color:#90a2ae;}',
            '  .solvex-captcha__input::placeholder{color:#7f94a2;}',
            '}',
            '@media (max-width: 480px){',
            '  .solvex-captcha{padding:14px;border-radius:16px;}',
            '  .solvex-captcha__controls{align-items:stretch;}',
            '  .solvex-captcha__refresh{width:100%;}',
            '  .solvex-captcha__input{letter-spacing:0.12em;}',
            '}',
        ].join('');

        document.head.appendChild(style);
    }

    function initWidget(host) {
        if (host.__solvexCaptchaReady) {
            return;
        }
        host.__solvexCaptchaReady = true;
        ensureStyles();

        var form = host.closest('form');
        if (!form) {
            host.textContent = 'SOLVEX CAPTCHA must be inside a form.';
            return;
        }

        host.classList.add('solvex-captcha');

        var refreshUrl = host.getAttribute('data-refresh-url') || 'captcha_refresh.php';
        var cooldownDefault = parseInt(host.getAttribute('data-refresh-cooldown') || '8', 10);
        var refreshCooldown = Number.isFinite(cooldownDefault) && cooldownDefault > 0 ? cooldownDefault : 8;
        var tokenField = host.getAttribute('data-token-field') || 'captcha_token';
        var answerField = host.getAttribute('data-answer-field') || 'captcha_answer';
        var answerLabelText = host.getAttribute('data-answer-label') || 'Enter the code shown below';
        var answerPlaceholder = host.getAttribute('data-answer-placeholder') || 'Type the verification text';
        var refreshText = host.getAttribute('data-refresh-text') || 'Refresh CAPTCHA';

        var head = createEl('div');
        head.className = 'solvex-captcha__head';
        var eyebrow = createEl('div', 'Verification');
        eyebrow.className = 'solvex-captcha__eyebrow';
        var title = createEl('div', 'Human check required');
        title.className = 'solvex-captcha__title';
        var hint = createEl('div', 'Read the challenge image and type the characters exactly as shown.');
        hint.className = 'solvex-captcha__hint';
        head.appendChild(eyebrow);
        head.appendChild(title);
        head.appendChild(hint);

        var media = createEl('div');
        media.className = 'solvex-captcha__media';

        var imageWrap = createEl('div');
        imageWrap.className = 'solvex-captcha__image-wrap';
        var image = createEl('img');
        image.className = 'solvex-captcha__image';
        image.alt = 'CAPTCHA image';
        image.decoding = 'async';
        var imageLoading = createEl('div', 'Loading challenge...');
        imageLoading.className = 'solvex-captcha__image-loading';
        imageWrap.appendChild(image);
        imageWrap.appendChild(imageLoading);

        var controls = createEl('div');
        controls.className = 'solvex-captcha__controls';
        var cooldownWrap = createEl('div');
        cooldownWrap.className = 'solvex-captcha__cooldown';
        var cooldownLabel = createEl('div', 'Preparing challenge...');
        cooldownLabel.className = 'solvex-captcha__cooldown-label';
        var progress = createEl('progress');
        progress.className = 'solvex-captcha__progress';
        progress.max = 100;
        progress.value = 0;
        cooldownWrap.appendChild(cooldownLabel);
        cooldownWrap.appendChild(progress);

        var refreshButton = createEl('button', refreshText);
        refreshButton.type = 'button';
        refreshButton.className = 'solvex-captcha__refresh';
        controls.appendChild(cooldownWrap);
        controls.appendChild(refreshButton);

        media.appendChild(imageWrap);
        media.appendChild(controls);

        var field = createEl('div');
        field.className = 'solvex-captcha__field';
        var labelRow = createEl('div');
        labelRow.className = 'solvex-captcha__label-row';
        var answerLabel = createEl('label', answerLabelText);
        answerLabel.className = 'solvex-captcha__label';
        var meta = createEl('div', 'Case-sensitive');
        meta.className = 'solvex-captcha__meta';
        labelRow.appendChild(answerLabel);
        labelRow.appendChild(meta);

        var answerInput = createEl('input');
        answerInput.className = 'solvex-captcha__input';
        answerInput.type = 'text';
        answerInput.name = answerField;
        answerInput.autocomplete = 'off';
        answerInput.required = true;
        answerInput.maxLength = 16;
        answerInput.placeholder = answerPlaceholder;
        answerInput.spellcheck = false;
        answerInput.autocapitalize = 'characters';
        answerInput.setAttribute('inputmode', 'text');

        var tokenInput = createEl('input');
        tokenInput.type = 'hidden';
        tokenInput.name = tokenField;

        field.appendChild(labelRow);
        field.appendChild(answerInput);
        field.appendChild(tokenInput);

        var status = createEl('div');
        status.className = 'solvex-captcha__status';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');

        host.appendChild(head);
        host.appendChild(media);
        host.appendChild(field);
        host.appendChild(status);

        var cooldownTimer = null;

        image.addEventListener('load', function () {
            host.classList.remove('is-loading');
        });
        image.addEventListener('error', function () {
            host.classList.remove('is-loading');
            setStatus('Could not render the CAPTCHA image. Try refreshing.', 'error');
        });

        function setStatus(message, type) {
            status.className = 'solvex-captcha__status';
            answerInput.setAttribute('aria-invalid', type === 'error' ? 'true' : 'false');
            if (!message) {
                status.textContent = '';
                return;
            }
            status.textContent = message;
            status.classList.add('is-visible');
            status.classList.add(type === 'success' ? 'is-success' : type === 'info' ? 'is-info' : 'is-error');
        }

        function setReady(ready) {
            host.classList.toggle('is-ready', !!ready);
            refreshButton.disabled = !ready;
            refreshButton.textContent = ready ? refreshText : refreshText;
            if (ready) {
                cooldownLabel.textContent = 'Need a different image? Refresh is ready.';
                progress.value = 100;
            }
        }

        function clearCooldownTimer() {
            if (cooldownTimer !== null) {
                clearInterval(cooldownTimer);
                cooldownTimer = null;
            }
        }

        function startCooldown(seconds) {
            clearCooldownTimer();

            var totalSeconds = Math.max(0, Number(seconds) || 0);
            if (totalSeconds === 0) {
                setReady(true);
                return;
            }

            setReady(false);
            progress.value = 0;

            var ends = Date.now() + (totalSeconds * 1000);

            function tick() {
                var now = Date.now();
                var msLeft = Math.max(0, ends - now);
                var secLeft = Math.ceil(msLeft / 1000);
                var elapsedRatio = 1 - (msLeft / (totalSeconds * 1000));
                var pct = Math.max(0, Math.min(100, elapsedRatio * 100));

                progress.value = pct;
                cooldownLabel.textContent = secLeft > 0
                    ? 'Refresh available in ' + secLeft + 's'
                    : 'Need a different image? Refresh is ready.';
                refreshButton.textContent = secLeft > 0 ? 'Refresh in ' + secLeft + 's' : refreshText;

                if (msLeft <= 0) {
                    clearCooldownTimer();
                    refreshButton.textContent = refreshText;
                    setReady(true);
                }
            }

            tick();
            cooldownTimer = setInterval(tick, 100);
        }

        async function requestChallenge(forceNew) {
            setStatus('');
            host.classList.add('is-loading');
            refreshButton.disabled = true;

            try {
                var body = new URLSearchParams();
                body.set('mode', forceNew ? 'refresh' : 'init');

                var response = await fetch(refreshUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: body.toString()
                });
                var data = await response.json();

                if (!response.ok || !data.ok) {
                    host.classList.remove('is-loading');
                    if (data && Number.isFinite(Number(data.retry_after))) {
                        startCooldown(Number(data.retry_after));
                    } else {
                        setReady(true);
                    }
                    setStatus((data && data.message) ? data.message : 'Failed to load CAPTCHA.', 'error');
                    return;
                }

                tokenInput.value = data.token || '';
                image.src = (data.image_url || '') + '&t=' + Date.now();
                answerInput.value = '';

                if (data.width && data.height) {
                    image.width = Number(data.width);
                    image.height = Number(data.height);
                }

                setStatus('', 'info');
                startCooldown(refreshCooldown);
            } catch (err) {
                host.classList.remove('is-loading');
                setStatus('Could not load CAPTCHA.', 'error');
                startCooldown(refreshCooldown);
            } finally {
                if (!host.classList.contains('is-ready')) {
                    refreshButton.disabled = true;
                }
            }
        }

        refreshButton.addEventListener('click', function () {
            requestChallenge(true);
        });
        requestChallenge(false);
    }

    function init() {
        var hosts = document.querySelectorAll(WIDGET_SELECTOR);
        if (!hosts.length) {
            return;
        }

        hosts.forEach(initWidget);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
        return;
    }
    init();
})();
