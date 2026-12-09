# Setup Guide

## Active development workflow
Keep real `.env` files only in their authorized local/server locations. Never include them in a distribution ZIP, shared development archive, or repository.

## Windows
Run:
```bat
scripts\dev-setup.bat
```

## Linux / macOS / Git Bash
Run:
```bash
bash scripts/dev-setup.sh
```

## What the scripts do
- check that `.env` exists
- install Composer dependencies if missing
- install locked Node dependencies with `npm ci` if missing
- clear cached config/view/routes
- require local configuration, preserve valid existing raw/base64 app keys, and generate only from one explicit blank `APP_KEY=` entry; invalid or conflicting keys require manual resolution
- run migrations
- build frontend assets

## If `.env` is missing
1. Copy `.env.example` to `.env`
2. Fill only isolated local database credentials. Keep live delivery flags off; do not supply real provider keys during development.
3. Run the setup script again

## Release packaging rule
Distribute only a reviewed release package without real `.env` files or customer data. `.env.example` is a development example, not a production configuration.

The existing `scripts/package-dev-zip.sh` and `scripts/package-dev-zip.bat` now archive the exact committed HEAD only, with no worktree copy or overwrite. They exclude untracked `.env`, local uploads, logs and uncommitted changes by construction. Review tracked content for secrets, customer data, asset entitlement and release suitability before sharing; a committed source archive is not a commercial installation package.

## Isolated clean merchant foundation (candidate; not a production installer)

The default DatabaseSeeder is a **development demo**: it creates Tag Marketplace copy and sample catalog data. Do not use it for a merchant installation.

On an exclusive, empty, already migrated local MySQL database named `flowra_install_<identifier>` (or the isolated test database `dynamic_test` under APP_ENV=testing), the explicit clean-foundation path is:

```bash
php artisan db:seed --class=MerchantFoundationSeeder
```

The seeder refuses other environments/hosts/database names, existing settings or commerce data, and non-pristine shipping method configuration. It inserts a neutral bilingual identity and an original neutral mark, keeps catalog/customer/order data empty, starts payment and shipping choices disabled and disables configured external notification channels. These are initial settings in the existing editors, not module exclusions or proof that every outbound runtime path is blocked. No credentials or users/roles are created by the seeder. Configure actual merchant identity, content, catalog, delivery, payment, communication and authorized accounts separately before any access is opened. Do not run it on QAS, PRD or an existing store. Do not use the demo seeder after this path.

This candidate is not a distributable package or permission to install for a merchant. Licensing, protected installation/runtime configuration, account provisioning, provider isolation, fiscal fit, full clean install and sanitized upgrade, recovery, release lineage and owner approval remain separate gates.

### First owner qualification (offline only)

After the explicit clean foundation, with exclusive offline access and no web server or workers, use `php artisan merchant:provision-first-owner` only in the isolated local/test database described above. The command asks for the owner identity and hidden password twice, refuses existing accounts/business data or enabled external channels, uses the existing owner role/account lifecycle, and records an audit event. No email is sent or email ownership verified. It is not a deployed-store bootstrap or ownership-transfer path. Do not invoke against QAS, PRD or any live merchant.
