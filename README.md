# ASDIG POS

ASDIG POS is a point-of-sale project for cafés, shops, and retail stores. The application uses Laravel 13, Livewire 4, Vue 3, TypeScript, and Vite.

| Path | Access |
| --- | --- |
| `/` | Sign in for guests, register for signed-in staff |
| `/admin/` | Administrators |

## Browser setup

After running the preparation command below, open `https://yourdomain/` with your actual hostname. The homepage redirects to `https://yourdomain/setup` for initial setup and shows the sign-in page after setup succeeds.

On a fresh server, clone the repository using your SSH access, then prepare the application.

```bash
git clone git@github.com:asdigid/asdig-pos.git
cd asdig-pos
bash scripts/install.sh --web
```

On Linux, if the wizard reports a file permission issue, run this from the checkout as the file owner:

```bash
bash scripts/install.sh --web --fix-permissions
```

Use Git, PHP 8.3 or newer, Composer, and Node.js 22.12 or newer on the Node 22 line. The command installs dependencies, builds the frontend, and prints a setup token. Enable PHP's `pdo_sqlite` for SQLite or `pdo_mysql` for MySQL.

1. Point your HTTPS site's document root at `asdig-pos/public`. The PHP process needs to read the setup token and temporarily write to the project directory to create `.env`. For SQLite, it also needs write access to `database/`.
2. Visit `https://yourdomain/setup`, enter the setup token from your terminal, and confirm the site's HTTPS address.
3. Choose SQLite or enter the connection details for a fresh MySQL database and a user with migration permissions. Fill in the first administrator's name, email, and password.
4. Submit the form. Setup runs the Laravel migrations, creates the administrator, and directs you to sign in. The setup page closes when the configuration is saved. Once setup completes, remove the PHP process's temporary write access to the project directory while keeping the normal Laravel runtime directories writable.

If you use a reverse proxy, configure it and Laravel's trusted proxy settings so Laravel recognizes the original request as HTTPS.

The setup page reports filesystem paths PHP cannot use. Keep the token at `600` for the PHP process's owner, or at `640` for a restricted group that PHP belongs to. The browser installer creates `.env` and a new SQLite database at `600`. An existing SQLite database and its journal files must stay private and writable by PHP.

## Terminal alternative

### One-command server install

Use Git, GitHub CLI, PHP 8.3 or newer, Composer, and Node.js 22.12 or newer on the Node 22 line. Enable the PHP `pdo_sqlite` extension for SQLite or `pdo_mysql` for MySQL. Sign in with `gh auth login` using an account that can read `asdigid/asdig-pos`.

From the parent directory where you want to install, open a terminal and run this command with your site's HTTPS address.

```bash
installer=$(gh api -H 'Accept: application/vnd.github.raw+json' 'repos/asdigid/asdig-pos/contents/scripts/bootstrap.sh?ref=main') && bash -c "$installer" asdig-pos-bootstrap https://pos.example.com
```

The command clones `main` into a new `asdig-pos` directory and prompts you to choose a database.

- **SQLite** is the default. The installer creates the local database file.
- **MySQL** requires an existing database and a user with permission to run migrations. The installer prompts for the host, port, database name, username, and password.

The installer saves the settings to `.env`, installs dependencies, builds the frontend, runs migrations on the selected database, and prompts you to create an administrator. Point your HTTPS site's web root at `asdig-pos/public`.

If setup is interrupted after cloning, enter the new checkout and run the manual installer below. If setup stopped before creating `.env`, add `ASDIG_POS_CHOOSE_DATABASE=1` before the manual command to see the database prompt again. If `.env` already exists, the installer uses its settings. Migrations create or update the database schema. Moving existing SQLite data to MySQL is a separate operation.

### Manual alternative

Use this flow if you already have the source, use an SSH deploy key, or need to configure MySQL before setup. For a fresh checkout with SSH repository access, run the commands below. For an existing checkout, start in its project directory and keep the existing `.env`.

```bash
git clone git@github.com:asdigid/asdig-pos.git
cd asdig-pos
```

If your deploy key has a custom filename, select it with `GIT_SSH_COMMAND='ssh -i /path/to/deploy-key -o IdentitiesOnly=yes'` when cloning.

For a new installation, set `ASDIG_POS_INSTALL_URL` to your HTTPS address when running the installer. For MySQL, first copy `.env.example` to `.env` and set `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and your database settings there.

```bash
ASDIG_POS_INSTALL_URL=https://pos.example.com bash scripts/install.sh --create-admin
```

If you already configured `.env`, run `bash scripts/install.sh --create-admin` for the first setup. For updates, pull the source with `git pull --ff-only` and run `bash scripts/install.sh`.

### Fix file permissions on Linux

Run this from the project checkout as the file owner to fix permissions without running setup or migrations.

```bash
bash scripts/install.sh --fix-permissions
```

You can combine the flag with `--web` or `--create-admin`, or append it after the site URL in the one-command terminal installer. The fix sets standard application files to `644` and directories and existing executables to `755`. It skips symlinks, dependencies, and runtime directories, and leaves ownership unchanged. It protects `.env`, the setup token, the cached Laravel configuration, and `database/*.sqlite` files and their sidecars. Check the permissions of any SQLite file configured outside that location separately.

Keep `storage/` and `bootstrap/cache/` writable by PHP. If PHP runs under a separate account, use a restricted shared group. Use `640` where PHP only needs to read a private file and `660` where both accounts need to write SQLite. Keep the SQLite directory writable by PHP so it can create journal files.

## Resolve dependencies

Use PHP 8.3 or newer, Composer, and Node.js 22.12 or newer on the Node 22 line. Run the following from the project directory on a machine that can reach Packagist and npm. The current Composer lockfile predates the Livewire dependency. The first command updates it, and npm generates a frontend lockfile.

```bash
composer update livewire/livewire
npm install
npm run typecheck
npm run build
```

Keep both updated lockfiles with the source. For subsequent installs, use `composer install` and `npm ci`.

## Local setup

Copy `.env.example` to `.env` on first setup and set `APP_URL=http://127.0.0.1:8000`. The default local database is SQLite, which requires the PHP PDO SQLite extension.

```bash
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan pos:create-admin
php artisan test
php artisan serve
```

## Medina deployment

The application root is `/home/xkar/pos`, and the web root for [pos.xkar.web.id](https://pos.xkar.web.id) is `/home/xkar/pos/public`.

Run from the local project directory with your Medina key loaded in your SSH agent. The script verifies the server against your known hosts and uses public-key authentication. If the key has a passphrase, load it once in the current SSH agent before deploying.

```bash
bash scripts/deploy.sh --dry-run
bash scripts/deploy.sh --create-admin
```

Use `--create-admin` for the first deployment. It opens a remote terminal so you can enter the ASDIG POS administrator details. For later deployments, run `bash scripts/deploy.sh`. The installer uses Packagist and npm on Medina, builds the frontend, and applies migrations. The script uses Medina’s Remi PHP 8.4 and ASDIG Node runtime when those paths are available. A fresh installation defaults to SQLite. To use MySQL, configure the server’s `.env` before deploying.

After the first successful install, copy the resolved dependency lockfiles back to the local project so future deployments use the same versions.

```bash
scp -P 2248 xkar@medina.xkar.web.id:/home/xkar/pos/composer.lock .
scp -P 2248 xkar@medina.xkar.web.id:/home/xkar/pos/package-lock.json .
```

Open [pos.xkar.web.id](https://pos.xkar.web.id) to sign in. Administrators are redirected to `/admin/` and staff see the register at `/`.
