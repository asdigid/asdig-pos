# ASDIG POS

ASDIG POS is a point-of-sale project for cafés, shops, and retail stores. The application uses Laravel 13, Livewire 4, Vue 3, TypeScript, and Vite.

| Path | Access |
| --- | --- |
| `/` | Sign in for guests, register for signed-in staff |
| `/admin/` | Administrators |

## One-command server install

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
