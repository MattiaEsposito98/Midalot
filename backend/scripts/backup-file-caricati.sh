#!/bin/bash
# Copia sul proprio computer i file caricati in produzione (avatar, copertine,
# media delle domande, vetrina). Da lanciare dal proprio computer (Git Bash),
# MAI dal browser e MAI da un URL del sito.
#
# Sul server il comando `app:backup-uploads` gira gia' da solo ogni domenica
# notte e tiene gli ultimi 4 zip in storage/app/backups (fuori dal sito pubblico).
# Questo script ne crea uno nuovo, lo scarica in backups/ e tiene in locale solo
# l'ultimo: una copia fuori dal server, nel caso il server si rompa.
#
# Uso:
#   cd backend/scripts
#   ./backup-file-caricati.sh

set -euo pipefail

SSH_HOST="midalot_mattia_backend@midalot.live"
SSH_PORT=222
SSH_KEY="$HOME/.ssh/midalot_key"
REMOTE_DIR="~/web/midalot-backend"
SSH=(ssh -p "$SSH_PORT" -i "$SSH_KEY" -o BatchMode=yes "$SSH_HOST")

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKUPS_DIR="$SCRIPT_DIR/../../backups"
mkdir -p "$BACKUPS_DIR"

echo "1/4  Creo un backup nuovo sul server..."
"${SSH[@]}" "cd ${REMOTE_DIR} && php artisan app:backup-uploads --keep=4"

NAME=$("${SSH[@]}" "cd ${REMOTE_DIR}/storage/app/backups && ls -1 file-caricati-*.zip | sort | tail -1")
if [ -z "$NAME" ]; then
  echo "ERRORE: nessun backup trovato sul server."
  exit 1
fi
REMOTE_MD5=$("${SSH[@]}" "md5sum ${REMOTE_DIR}/storage/app/backups/${NAME} | cut -d' ' -f1")

echo "2/4  Scarico ${NAME}..."
"${SSH[@]}" "cat ${REMOTE_DIR}/storage/app/backups/${NAME}" > "$BACKUPS_DIR/${NAME}.part"

echo "3/4  Verifico l'integrita' del file scaricato..."
LOCAL_MD5=$(md5sum "$BACKUPS_DIR/${NAME}.part" | cut -d' ' -f1)
if [ "$REMOTE_MD5" != "$LOCAL_MD5" ]; then
  rm -f "$BACKUPS_DIR/${NAME}.part"
  echo "ERRORE: il file scaricato non corrisponde a quello sul server. Riprova; i backup in locale non sono stati toccati."
  exit 1
fi
mv "$BACKUPS_DIR/${NAME}.part" "$BACKUPS_DIR/${NAME}"

echo "4/4  Tengo in locale solo l'ultimo backup dei file..."
for f in "$BACKUPS_DIR"/file-caricati-*.zip; do
  [ "$(basename "$f")" = "$NAME" ] || rm -f "$f"
done

SIZE_MB=$(du -m "$BACKUPS_DIR/${NAME}" | cut -f1)
echo ""
echo "Backup dei file completato: backups/${NAME} (${SIZE_MB} MB)"
echo "Contiene i ritratti degli utenti: non va condiviso ne' caricato altrove."
