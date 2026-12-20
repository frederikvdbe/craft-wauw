#!/usr/bin/env bash
set -euo pipefail

SYNC_UPLOADS=false
for arg in "$@"; do
  case "$arg" in
    --uploads) SYNC_UPLOADS=true ;;
    *) echo "Unknown option: $arg" >&2; echo "Usage: $(basename "$0") [--uploads]" >&2; exit 1 ;;
  esac
done

cd "$(dirname "$0")/.."
source .env

REQUIRED_VARS=(STAGING_SSH STAGING_PATH)
MISSING=()
for var in "${REQUIRED_VARS[@]}"; do
  [ -n "${!var:-}" ] || MISSING+=("$var")
done
if [ "${#MISSING[@]}" -gt 0 ]; then
  echo "Error: missing variable(s) in .env: ${MISSING[*]}" >&2
  echo "See .env.example." >&2
  exit 1
fi

CONTROL_PATH="/tmp/ssh-wauw-%h"
SSH_OPTS="-o ControlMaster=auto -o ControlPath=$CONTROL_PATH -o ControlPersist=60"
REMOTE_DUMP="storage/backups/sync-local.sql"
LOCAL_DUMP="$(mktemp -d)/staging-db.sql.gz"
QUEUE_DAEMON="webextradaemons:craft-queue"

cleanup() {
  rm -f "$LOCAL_DUMP"
  ssh -O exit -o ControlPath="$CONTROL_PATH" "$STAGING_SSH" 2>/dev/null || true
}
trap cleanup EXIT

STEPS=3; $SYNC_UPLOADS && STEPS=4

ddev start

echo "Opening SSH connection..."
ssh $SSH_OPTS -fN "$STAGING_SSH"

echo "[1/$STEPS] Exporting and downloading staging database..."
ssh $SSH_OPTS "$STAGING_SSH" "cd $STAGING_PATH \
  && php craft db/backup $REMOTE_DUMP --overwrite --interactive=0 >&2 \
  && gzip -c $REMOTE_DUMP; rm -f $REMOTE_DUMP" > "$LOCAL_DUMP"
gzip -t "$LOCAL_DUMP"

echo "[2/$STEPS] Importing into local database..."
# The dump holds the staging queue. Stop the runner, so it can not start
# those jobs (e.g. a full Lightspeed sync) before the queue is emptied.
ddev exec supervisorctl stop "$QUEUE_DAEMON" || true
ddev import-db --file="$LOCAL_DUMP"
ddev craft queue/release all

echo "[3/$STEPS] Applying local migrations and project config..."
ddev craft up --interactive=0
ddev craft clear-caches/all
ddev exec supervisorctl start "$QUEUE_DAEMON" || true

if $SYNC_UPLOADS; then
  echo "[4/$STEPS] Syncing uploads..."
  # Image transforms (_WxH_… folders) are skipped: Craft makes them again.
  rsync -az --delete --exclude="_*/" \
    -e "ssh $SSH_OPTS" \
    "$STAGING_SSH:$STAGING_PATH/web/uploads/" \
    "web/uploads/"
fi

if $SYNC_UPLOADS; then
  echo "Done. Local database and uploads updated from staging."
else
  echo "Done. Local database updated from staging (uploads skipped; pass --uploads to include them)."
fi
