#!/bin/bash
cd /home/u933133168/domains/barbercontrolpnz.shop/public_html || exit 1
PHP=/opt/alt/php83/usr/bin/php
git pull origin main
$PHP /usr/local/bin/composer install --no-dev --optimize-autoloader
$PHP artisan migrate --force
ln -sfn /home/u933133168/domains/barbercontrolpnz.shop/public_html/storage/app/public /home/u933133168/domains/barbercontrolpnz.shop/public_html/public/storage
$PHP artisan optimize:clear
$PHP artisan config:cache
