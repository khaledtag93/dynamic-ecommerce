@echo off
setlocal
cd /d "%~dp0\.." || exit /b 1

echo [1/7] Checking environment file...
if not exist .env (
  echo ERROR: .env was not found.
  echo Copy .env.example to .env, fill credentials, then run this script again.
  exit /b 1
)

echo [2/7] Installing Composer dependencies if needed...
if not exist vendor (
  call composer install || exit /b 1
) else (
  echo vendor already exists, skipping composer install.
)

echo [3/7] Installing Node dependencies if needed...
if not exist node_modules (
  call npm ci || exit /b 1
) else (
  echo node_modules already exists, skipping npm install.
)

echo [4/7] Checking local environment and clearing caches...
php scripts/check-dev-app-key.php
set "KEY_STATUS=%ERRORLEVEL%"
if not "%KEY_STATUS%"=="0" if not "%KEY_STATUS%"=="10" exit /b 1
php artisan optimize:clear || exit /b 1

echo [5/7] Ensuring APP_KEY exists...
if "%KEY_STATUS%"=="10" (
  php artisan key:generate || exit /b 1
  php scripts/check-dev-app-key.php || exit /b 1
) else (
  echo APP_KEY already set, preserving existing key.
)

echo [6/7] Running migrations...
php artisan migrate || exit /b 1

echo [7/7] Building frontend assets...
call npm run build || exit /b 1

echo Done. Project setup completed successfully.
endlocal
