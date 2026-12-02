#!/bin/bash
# Deploy Hostinger/HostGator (cPanel) — NÃO apaga storage/app/public
# O git NUNCA versiona as fotos (storage/app/public/.gitignore),
# então git pull sozinho não apaga nada — mas symlink errado ou
# recriação da pasta quebra as imagens. Este script previne isso.
set -e
cd /home/u933133168/domains/barbercontrolpnz.shop/public_html || exit 1
PHP=/opt/alt/php83/usr/bin/php

# 1) Backup do storage ANTES de qualquer git pull
# ATENÇÃO: backups/ fica dentro do public_html (web). Bloqueia acesso HTTP.
mkdir -p backups
echo "Require all denied" > backups/.htaccess
DATA=$(date +"%Y-%m-%d_%H-%M-%S")
if [ -d "storage/app/public" ]; then
  tar -czf "backups/storage-antes-deploy-${DATA}.tar.gz" -C storage/app public
  echo "Backup do storage criado."
fi

# 2) Atualiza código (fotos são untracked -> git pull NÃO as remove)
git pull origin main

# 3) Dependências + migrations
$PHP /usr/local/bin/composer install --no-dev --optimize-autoloader
$PHP artisan migrate --force

# 4) Link public/storage — suporta os 2 layouts:
#    a) App inteira dentro de public_html (caso atual): link correto é public_html/storage
#    b) Estrutura Laravel padrão (root + public/): link é public_html/public/storage
if [ -d "public" ]; then
  # Layout padrão: root tem pasta public/
  rm -f public/storage
  ln -sfn "$PWD/storage/app/public" "$PWD/public/storage"
  echo "Link criado: public/storage -> storage/app/public"
else
  # Layout public_html como pasta public do Laravel
  rm -f storage_link_tmp
  ln -sfn "$PWD/storage/app/public" "$PWD/storage"
  echo "Link criado: public_html/storage -> storage/app/public"
fi
# Garante que o symlink antigo errado não cause confusão
# (mantido por compatibilidade se o DocumentRoot apontar para public/)
if [ -d "public" ] && [ ! -e "public/storage" ]; then
  ln -sfn "$PWD/storage/app/public" "$PWD/public/storage"
fi

$PHP artisan fotos:verificar || true
$PHP artisan optimize:clear
$PHP artisan config:cache
echo "Deploy concluído sem tocar nas fotos."
