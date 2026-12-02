#!/bin/bash
# Restaura um backup do storage/app/public
# Uso: bash scripts/restore-storage.sh backups/storage-XXXX.tar.gz
set -e
cd "$(dirname "$0")/.."

if [ -z "$1" ]; then
  echo "Uso: bash scripts/restore-storage.sh <arquivo.tar.gz>"
  echo "Backups disponíveis:"
  ls -lh backups/storage-*.tar.gz 2>/dev/null || echo "  (nenhum backup em backups/)"
  exit 1
fi

if [ ! -f "$1" ]; then
  echo "ERRO: arquivo não encontrado: $1"
  exit 1
fi

# Segurança: backup do estado atual antes de sobrescrever
mkdir -p backups
DATA=$(date +"%Y-%m-%d_%H-%M-%S")
tar -czf "backups/storage-antes-restore-${DATA}.tar.gz" -C storage/app public 2>/dev/null || true
echo "Backup de segurança do estado atual criado."

tar -xzf "$1" -C storage/app
echo "Restaurado de $1 para storage/app/public"

php artisan storage:link 2>/dev/null || true
echo "Link public/storage verificado."
php artisan fotos:verificar || true
