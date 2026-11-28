#!/usr/bin/env bash
# Solo rota logs expresamente pertenecientes a IZZY; no elimina datos de DB.
set -euo pipefail
source "$(dirname "$0")/cron-common.sh"
umask 077
LOG_DIR="$IZZY_ROOT/storage/logs"
[[ -d "$LOG_DIR" ]] || exit 0
# Bloqueo no invasivo, evita mantenimientos simultáneos.
exec 9>"$LOG_DIR/.izzy-log-maintenance.lock"
flock -n 9 || exit 0
# Rota únicamente logs propios si sobrepasan 10 MiB; conserva ~30 días de históricos.
rotate() {
 local file="$1" sz today dest
 [[ -f "$file" && ! -L "$file" ]] || return 0
 sz="$(stat -c %s "$file")"
 (( sz >= 10485760 )) || return 0
 today="$(date +%Y%m%d-%H%M%S)-$$"
 dest="$file.$today"
 mv -- "$file" "$dest"
 : >"$file"
 chmod 600 "$file"
 gzip -n -- "$dest"
}
# Cada instalación rota sus propios logs.
for name in process_jobs.log facturas_recurrentes.log facturas_recurrentes_demo.log php-error.log; do
 rotate "$LOG_DIR/$name"
 find "$LOG_DIR" -maxdepth 1 -type f -name "$name.????????-??????-*.gz" -mtime +30 -delete
done
