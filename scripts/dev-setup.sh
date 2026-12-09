#!/usr/bin/env bash
set -e

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

echo "[1/7] Checking environment file..."
if [ ! -f .env ]; then
  echo "ERROR: .env was not found."
  echo "Copy .env.example to .env, fill credentials, then run this script again."
  exit 1
fi

echo "[2/7] Installing Composer dependencies if needed..."
if [ ! -d vendor ]; then
  composer install
else
  echo "vendor already exists, skipping composer install."
fi

echo "[3/7] Installing Node dependencies if needed..."
if [ ! -d node_modules ]; then
  npm ci
else
  echo "node_modules already exists, skipping npm install."
fi

echo "[4/7] Checking local environment and clearing caches..."
key_status=0
php scripts/check-dev-app-key.php || key_status=$?
if [ "$key_status" -ne 0 ] && [ "$key_status" -ne 10 ]; then
  exit "$key_status"
fi
php artisan optimize:clear

echo "[5/7] Ensuring APP_KEY exists..."
if [ "$key_status" -eq 10 ]; then
  php artisan key:generate
  php scripts/check-dev-app-key.php
else
  echo "APP_KEY already set, preserving existing key."
fi

echo "[6/7] Running migrations..."
php artisan migrate

echo "[7/7] Building frontend assets..."
npm run build

echo "Done. Project setup completed successfully."
