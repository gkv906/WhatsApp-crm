#!/bin/bash

# Production Deployment Script for cPanel/Hostinger & VPS
# According to Ultra Master Prompt specifications

echo "============================================================"
echo " Starting WhatsApp CRM Ultra Production Deployment"
echo "============================================================"

# 1. Install Composer Dependencies (Production Mode)
echo "[1/4] Installing Composer Dependencies..."
composer install --no-dev --optimize-autoloader

# 2. Run Database Migrations
echo "[2/4] Running Database Migrations..."
php artisan migrate --force

# 3. Optimize Laravel framework
echo "[3/4] Optimizing Application..."
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# 4. Storage Link (if needed for local disks instead of S3)
echo "[4/4] Ensuring Storage Link..."
php artisan storage:link

echo "============================================================"
echo " Deployment Complete!"
echo " "
echo " Ensure the following on Hostinger / cPanel:"
echo " 1. Set the domain document root to the 'public' folder"
echo " 2. Set up a Cron Job to run every minute:"
echo "    * * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1"
echo " 3. If Queue Workers aren't possible via Supervisor, use the cron fallback:"
echo "    * * * * * cd /path-to-your-project && php artisan queue:work --stop-when-empty"
echo "============================================================"
