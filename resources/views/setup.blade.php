<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ASDIG POS setup</title>
    <style>
        :root { font: 16px/1.5 system-ui, sans-serif; color: #202b29; background: #f3f6f4; }
        * { box-sizing: border-box; }
        body { margin: 0; }
        main { width: min(100% - 2rem, 56rem); margin: clamp(1rem, 6vw, 4rem) auto; padding: clamp(1.25rem, 5vw, 3rem); background: #fff; border: 1px solid #d8e3dd; border-radius: 1rem; }
        h1 { margin: 0 0 .5rem; font-size: clamp(1.7rem, 5vw, 2.3rem); line-height: 1.15; letter-spacing: -.035em; }
        p { margin: .5rem 0 1rem; color: #42564d; }
        form, .grid, .field { display: grid; gap: 1rem; }
        .field { align-content: start; gap: .35rem; min-width: 0; }
        label, legend { font-weight: 650; }
        input, select, button, .button { font: inherit; border-radius: .5rem; }
        input, select { width: 100%; min-height: 2.65rem; border: 1px solid #9eafa6; padding: .45rem .65rem; color: inherit; background: #fff; }
        fieldset { margin: 0; min-width: 0; padding: 1rem; border: 1px solid #d8e3dd; border-radius: .65rem; }
        legend { padding: 0 .4rem; }
        button, .button { justify-self: start; display: inline-block; padding: .65rem 1rem; border: 0; color: #fff; background: #185e48; font-weight: 650; text-decoration: none; cursor: pointer; }
        .password-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
        .password-actions button { padding: .35rem .65rem; color: #185e48; background: #eff6f2; border: 1px solid #b6ccc0; }
        .confirmation { position: relative; }
        .confirmation input { padding-inline-end: 2.5rem; }
        .confirmation-mark { position: absolute; inset-inline-end: .75rem; top: 50%; transform: translateY(-50%); font-size: 1.25rem; font-weight: 700; pointer-events: none; }
        .confirmation-mark[data-state="match"] { color: #147044; }
        .confirmation-mark[data-state="mismatch"] { color: #b42318; }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
        :focus-visible { outline: 3px solid #477bdb; outline-offset: 3px; }
        small { color: #42564d; }
        .errors { padding: .8rem 1rem .8rem 2rem; background: #fff0ef; color: #8e2a20; border: 1px solid #e9b7b1; border-radius: .65rem; }
        [hidden] { display: none !important; }
        @media (min-width: 36rem) { .columns { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>
</head>
<body>
<main>
    @if ($complete)
        <h1>ASDIG POS is ready</h1>
        <p>Your database is configured and your administrator account is ready to use.</p>
        <a class="button" href="{{ route('login', absolute: false) }}">Go to sign in</a>
    @else
        <h1>Set up ASDIG POS</h1>
        <p>Connect a database and create the first administrator account.</p>

        @if ($errors)
            <ul class="errors" role="alert">
                @foreach ($errors as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @php
            $field = static function (string $key, string $default = ''): string {
                $value = request()->post($key);

                return is_string($value) ? $value : $default;
            };
        @endphp

        <form method="post" action="{{ route('setup.install', absolute: false) }}" autocomplete="off">
            <div class="field">
                <label for="setup_token">Setup token</label>
                <input id="setup_token" name="setup_token" type="password" required maxlength="64" aria-describedby="setup-token-help">
                <small id="setup-token-help">Use the token printed by <code>bash scripts/install.sh --web</code>.</small>
            </div>

            <div class="field">
                <label for="app_url">Site address</label>
                <input id="app_url" name="app_url" type="url" value="{{ $field('app_url', url('/')) }}" required maxlength="255">
            </div>

            <div class="field">
                <label for="database">Database</label>
                <select id="database" name="database">
                    <option value="sqlite">SQLite</option>
                    <option value="mysql" @selected($field('database') === 'mysql')>MySQL</option>
                </select>
            </div>

            <fieldset id="mysql-settings" class="grid">
                <legend>MySQL connection</legend>
                <small>Create the database and a user with migration permissions on your server first. These fields apply only to MySQL.</small>
                <div class="grid columns">
                    <div class="field">
                        <label for="db_host">Host</label>
                        <input id="db_host" name="db_host" value="{{ $field('db_host', '127.0.0.1') }}" maxlength="255">
                    </div>
                    <div class="field">
                        <label for="db_port">Port</label>
                        <input id="db_port" name="db_port" type="number" min="1" max="65535" value="{{ $field('db_port', '3306') }}">
                    </div>
                    <div class="field">
                        <label for="db_name">Database name</label>
                        <input id="db_name" name="db_name" value="{{ $field('db_name') }}" maxlength="64">
                    </div>
                    <div class="field">
                        <label for="db_user">Database username</label>
                        <input id="db_user" name="db_user" value="{{ $field('db_user') }}" maxlength="128">
                    </div>
                </div>
                <div class="field">
                    <label for="db_password">Database password</label>
                    <input id="db_password" name="db_password" type="password" maxlength="1024">
                    <div class="password-actions" hidden>
                        <button type="button" data-password-toggle="db_password" aria-controls="db_password">Show database password</button>
                    </div>
                </div>
            </fieldset>

            <fieldset class="grid">
                <legend>Administrator account</legend>
                <div class="grid columns">
                    <div class="field">
                        <label for="name">Name</label>
                        <input id="name" name="name" value="{{ $field('name') }}" maxlength="255" autocomplete="name" required>
                    </div>
                    <div class="field">
                        <label for="email">Email</label>
                        <input id="email" name="email" type="email" value="{{ $field('email') }}" maxlength="254" autocomplete="username" required>
                    </div>
                    <div class="field">
                        <label for="password">Password</label>
                        <input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" aria-describedby="password-help" required>
                        <small id="password-help">At least 12 characters.</small>
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Confirm password</label>
                        <div class="confirmation">
                            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" maxlength="72" required>
                            <span id="confirmation-mark" class="confirmation-mark" aria-hidden="true" hidden></span>
                        </div>
                        <span id="confirmation-status" class="sr-only" role="status"></span>
                    </div>
                </div>
                <div class="password-actions" hidden>
                    <button id="generate-password" type="button" hidden>Generate password</button>
                    <button type="button" data-password-toggle="password password_confirmation" aria-controls="password password_confirmation">Show admin password</button>
                </div>
            </fieldset>

            <button type="submit">Install ASDIG POS</button>
        </form>
        <script>
            const database = document.getElementById('database');
            const mysqlSettings = document.getElementById('mysql-settings');
            const updateDatabaseFields = () => {
                mysqlSettings.hidden = database.value !== 'mysql';
                mysqlSettings.disabled = mysqlSettings.hidden;
            };
            database.addEventListener('change', updateDatabaseFields);
            updateDatabaseFields();

            for (const button of document.querySelectorAll('[data-password-toggle]')) {
                const fields = button.dataset.passwordToggle.split(' ').map(id => document.getElementById(id));
                const label = button.textContent.trim();

                button.parentElement.hidden = false;
                button.addEventListener('click', () => {
                    const show = fields[0].type === 'password';
                    fields.forEach(field => { field.type = show ? 'text' : 'password'; });
                    button.textContent = show ? label.replace('Show', 'Hide') : label;
                });
            }

            const password = document.getElementById('password');
            const confirmation = document.getElementById('password_confirmation');
            const mark = document.getElementById('confirmation-mark');
            const status = document.getElementById('confirmation-status');
            const checkConfirmation = () => {
                const hasConfirmation = confirmation.value !== '';
                const matches = hasConfirmation && password.value === confirmation.value;
                const mismatch = hasConfirmation && !matches;
                const message = mismatch ? 'Passwords do not match.' : matches ? 'Passwords match.' : '';

                mark.hidden = !hasConfirmation;
                mark.dataset.state = matches ? 'match' : 'mismatch';
                mark.textContent = matches ? '✓' : '✕';
                confirmation.setCustomValidity(mismatch ? message : '');
                confirmation.setAttribute('aria-invalid', String(mismatch));
                if (status.textContent !== message) {
                    status.textContent = message;
                }
            };

            for (const field of [password, confirmation]) {
                field.addEventListener('input', checkConfirmation);
                field.addEventListener('change', checkConfirmation);
            }
            window.addEventListener('pageshow', checkConfirmation);
            checkConfirmation();

            const generator = document.getElementById('generate-password');
            if (typeof window.crypto?.getRandomValues === 'function') {
                generator.hidden = false;
                generator.addEventListener('click', () => {
                    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
                    const random = window.crypto.getRandomValues(new Uint8Array(24));
                    password.value = Array.from(random, byte => alphabet[byte % alphabet.length]).join('');
                    confirmation.value = password.value;
                    checkConfirmation();
                });
            }
        </script>
    @endif
</main>
</body>
</html>
