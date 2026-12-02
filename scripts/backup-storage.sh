#!/bin/bash
# Backup do storage/app/public (fotos de serviços, logos, etc.)
# Uso: bash scripts/backup-storage.sh
# Gera: backups/storage-YYYY-MM-DD_HH-MM-SS.tar.gz
set -e
cd "$(dirname "$0")/.."

mkdir -p backups
echo "Require all denied" > backups/.htaccess
DATA=$(date +"%Y-%m-%d_%H-%M-%S")
DEST="backups/storage-${DATA}.tar.gz"

if [ ! -d "storage/app/public" ]; then
  echo "ERRO: storage/app/public não encontrado."
  exit 1
fi

tar -czf "$DEST" -C storage/app public
echo "Backup criado: $DEST"
ls -lh "$DEST"

# Mantém apenas os 10 backups mais recentes
ls -t backups/storage-*.tar.gz 2>/dev/null | tail -n +11 | xargs -r rm -f
echo "Backups antigos (além dos 10 recentes) removidos."
