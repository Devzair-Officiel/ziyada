#!/usr/bin/env bash
# =============================================================================
# backup.sh — Sauvegarde PostgreSQL + uploads
# =============================================================================
# Usage :
#   ./scripts/backup.sh
#
# Variables d'environnement requises (depuis .env ou l'environnement système) :
#   POSTGRES_USER (défaut : postgres), POSTGRES_DB (défaut : POSTGRES_USER), POSTGRES_PASSWORD
#   COMPOSE_PROJECT_NAME — projet compose, préfixe des volumes Docker (défaut : ziyada)
#   BACKUP_DIR   — répertoire local où stocker les dumps  (défaut : ./backups)
#   BACKUP_RETAIN_DAYS — nombre de jours de rétention     (défaut : 30)
#   NOTIFY_EMAIL — adresse email pour les alertes d'échec (optionnel)
# =============================================================================

set -euo pipefail

# ── Configuration ─────────────────────────────────────────────────────────────
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"

# Charger uniquement les variables POSTGRES_*, BACKUP_*, NOTIFY_EMAIL et COMPOSE_PROJECT_NAME depuis .env
# (évite les variables en lecture seule comme UID)
load_env() {
    local file="$1"
    [[ -f "$file" ]] || return 0
    while IFS= read -r line; do
        # Ignorer commentaires et lignes vides
        [[ "$line" =~ ^[[:space:]]*# ]] && continue
        [[ -z "${line// }" ]] && continue
        # N'importer que les variables qui nous intéressent
        if [[ "$line" =~ ^(POSTGRES_|BACKUP_|NOTIFY_EMAIL|COMPOSE_PROJECT_NAME) ]]; then
            local key="${line%%=*}"
            local val="${line#*=}"
            # Retirer les guillemets éventuels
            val="${val%\"}"
            val="${val#\"}"
            val="${val%\'}"
            val="${val#\'}"
            export "$key=$val"
        fi
    done < "$file"
}

load_env "$PROJECT_DIR/.env"
load_env "$PROJECT_DIR/.env.prod.local"

# Mêmes défauts que l'image postgres : utilisateur « postgres », base au nom de l'utilisateur
POSTGRES_USER="${POSTGRES_USER:-postgres}"
POSTGRES_DB="${POSTGRES_DB:-$POSTGRES_USER}"
POSTGRES_PASSWORD="${POSTGRES_PASSWORD:-}"
POSTGRES_HOST="${POSTGRES_HOST:-localhost}"   # sur le serveur hôte après exposition du port
POSTGRES_PORT="${POSTGRES_PORT:-5432}"

BACKUP_DIR="${BACKUP_DIR:-$PROJECT_DIR/backups}"
BACKUP_RETAIN_DAYS="${BACKUP_RETAIN_DAYS:-30}"
NOTIFY_EMAIL="${NOTIFY_EMAIL:-}"
# Préfixe des volumes Docker : nom du projet compose (non exporté, les appels docker compose gardent leur défaut)
COMPOSE_PROJECT="${COMPOSE_PROJECT_NAME:-ziyada}"

TIMESTAMP=$(date +%Y%m%d_%H%M%S)
BACKUP_FILE="$BACKUP_DIR/db_${POSTGRES_DB}_${TIMESTAMP}.sql.gz"
UPLOADS_FILE="$BACKUP_DIR/uploads_${TIMESTAMP}.tar.gz"

# ── Fonctions ─────────────────────────────────────────────────────────────────
log()  { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"; }
fail() {
    log "ERREUR : $*"
    if [[ -n "$NOTIFY_EMAIL" ]] && command -v mail &>/dev/null; then
        echo "Backup échoué sur $(hostname) : $*" | mail -s "[BACKUP FAILED] ziyada" "$NOTIFY_EMAIL"
    fi
    exit 1
}

# ── Vérifications ──────────────────────────────────────────────────────────────
mkdir -p "$BACKUP_DIR"
command -v pg_dump &>/dev/null  || fail "pg_dump introuvable — installer postgresql-client"
command -v gzip    &>/dev/null  || fail "gzip introuvable"

# ── 1. Dump PostgreSQL ─────────────────────────────────────────────────────────
log "Démarrage du dump PostgreSQL → $BACKUP_FILE"

# Via Docker Compose (recommandé quand la BDD tourne dans Docker)
if command -v docker &>/dev/null && docker compose -f "$PROJECT_DIR/compose.yaml" ps database 2>/dev/null | grep -q "running\|Up"; then
    PGPASSWORD="$POSTGRES_PASSWORD" \
    docker compose -f "$PROJECT_DIR/compose.yaml" exec -T database \
        pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB" \
    | gzip > "$BACKUP_FILE" \
    || fail "pg_dump via Docker a échoué"
else
    # BDD exposée directement (prod sans Docker ou port mappé)
    PGPASSWORD="$POSTGRES_PASSWORD" \
    pg_dump -h "$POSTGRES_HOST" -p "$POSTGRES_PORT" -U "$POSTGRES_USER" "$POSTGRES_DB" \
    | gzip > "$BACKUP_FILE" \
    || fail "pg_dump direct a échoué"
fi

log "Dump terminé : $(du -sh "$BACKUP_FILE" | cut -f1)"

# ── 2. Sync des volumes Docker vers OVH Object Storage ────────────────────────
UPLOADS_VOLUME="/var/lib/docker/volumes/${COMPOSE_PROJECT}_uploads_data/_data"
VIDEOS_VOLUME="/var/lib/docker/volumes/${COMPOSE_PROJECT}_videos_data/_data"
# Volumes introuvables : signalés tout de suite, échec (e-mail, sortie 1) après la copie distante du dump
MISSING_VOLUMES=()

# rclone peut être installé dans le home de l'utilisateur courant ou de devzair
RCLONE_BIN="$(command -v rclone 2>/dev/null || echo /usr/local/bin/rclone)"
RCLONE_CONFIG="${HOME}/.config/rclone/rclone.conf"
# Si on tourne en sudo (root), utiliser la config de devzair
if [[ "$(id -u)" == "0" ]] && [[ -f "/home/devzair/.config/rclone/rclone.conf" ]]; then
    RCLONE_CONFIG="/home/devzair/.config/rclone/rclone.conf"
fi

rclone_cmd() { "$RCLONE_BIN" --config "$RCLONE_CONFIG" "$@"; }

if [[ -x "$RCLONE_BIN" ]] && rclone_cmd listremotes 2>/dev/null | grep -q "^backup:"; then
    if [[ -d "$UPLOADS_VOLUME" ]]; then
        log "Sync images uploads → backup:ziyada-backups/uploads/"
        rclone_cmd sync "$UPLOADS_VOLUME" backup:ziyada-backups/uploads/ \
            --transfers 4 --log-level INFO \
            || log "AVERTISSEMENT : sync uploads a échoué"
    else
        log "ERREUR : volume uploads introuvable : $UPLOADS_VOLUME"
        MISSING_VOLUMES+=("$UPLOADS_VOLUME")
    fi
    if [[ -d "$VIDEOS_VOLUME" ]]; then
        log "Sync vidéos → backup:ziyada-backups/videos/"
        rclone_cmd sync "$VIDEOS_VOLUME" backup:ziyada-backups/videos/ \
            --transfers 2 --log-level INFO \
            || log "AVERTISSEMENT : sync vidéos a échoué"
    else
        log "ERREUR : volume vidéos introuvable : $VIDEOS_VOLUME"
        MISSING_VOLUMES+=("$VIDEOS_VOLUME")
    fi
else
    log "rclone non configuré — médias non sauvegardés."
fi

# ── 3. Sync vers stockage distant (rclone) ─────────────────────────────────────
# Nécessite rclone configuré avec un remote nommé "backup"
# Voir : https://rclone.org/docs/ — rclone config
if [[ -x "$RCLONE_BIN" ]] && rclone_cmd listremotes 2>/dev/null | grep -q "^backup:"; then
    log "Sync BDD vers stockage distant (rclone backup:ziyada-backups/)…"
    rclone_cmd copy "$BACKUP_DIR" backup:ziyada-backups/ \
        --include "*.gz" \
        --transfers 2 \
        --log-level INFO \
        || log "AVERTISSEMENT : rclone sync a échoué — backup local conservé"
    log "Sync distant terminé."
else
    log "rclone non configuré — backup local uniquement."
fi

# ── 4. Rotation — suppression des vieux backups ────────────────────────────────
log "Suppression des backups locaux de plus de ${BACKUP_RETAIN_DAYS} jours…"
find "$BACKUP_DIR" -name "*.gz" -mtime +"$BACKUP_RETAIN_DAYS" -delete
log "Rotation terminée."

if (( ${#MISSING_VOLUMES[@]} > 0 )); then
    fail "volume(s) Docker introuvable(s), médias non sauvegardés : ${MISSING_VOLUMES[*]} (vérifier COMPOSE_PROJECT_NAME)"
fi

# ── 5. Résumé ──────────────────────────────────────────────────────────────────
log "✓ Backup terminé avec succès."
log "  BDD     : $BACKUP_FILE"
[[ -f "$UPLOADS_FILE" ]] && log "  Uploads : $UPLOADS_FILE"
log "  Espace backups : $(du -sh "$BACKUP_DIR" | cut -f1)"
