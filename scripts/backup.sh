#!/usr/bin/env bash
# Sauvegarde et restauration de la base PostgreSQL de la pile de production (compose.prod.yaml).
# Usage (depuis n'importe où) :
#   scripts/backup.sh [dossier]            écrit <dossier>/classeur-AAAAMMJJ-HHMMSS.dump (défaut : ./backups)
#   scripts/backup.sh restore <fichier>    remplace le contenu de la base par celui du fichier
# Environnement optionnel :
#   COMPOSE_ENV_FILE   fichier de variables (défaut : .env.prod)
#   COMPOSE_PROJECT    nom du projet compose (défaut : celui de compose.prod.yaml)
set -euo pipefail
# Les sauvegardes contiennent des données personnelles : fichiers et dossiers lisibles par leur seul propriétaire.
umask 077

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

COMPOSE=(docker compose -f compose.prod.yaml --env-file "${COMPOSE_ENV_FILE:-.env.prod}")
[ -n "${COMPOSE_PROJECT:-}" ] && COMPOSE+=(-p "$COMPOSE_PROJECT")

# Compte et base sont lus dans l'environnement du conteneur (connexion locale par le socket) : rien à répéter ici.
if [ "${1:-}" = restore ]; then
	file="${2:?usage: scripts/backup.sh restore <fichier>}"
	[ -f "$file" ] || { echo "Fichier introuvable : $file" >&2; exit 1; }
	# --clean --if-exists : remplace les objets existants. Arrêter php et worker avant (voir docs/deploiement.md).
	"${COMPOSE[@]}" exec -T database sh -c "pg_restore --clean --if-exists --no-owner -U \"\$POSTGRES_USER\" -d \"\$POSTGRES_DB\"" <"$file"
	echo "Base restaurée depuis $file"
	exit 0
fi

dir="${1:-./backups}"
mkdir -p "$dir"
file="$dir/classeur-$(date +%Y%m%d-%H%M%S).dump"
if ! "${COMPOSE[@]}" exec -T database sh -c "pg_dump --format=custom -U \"\$POSTGRES_USER\" \"\$POSTGRES_DB\"" >"$file"; then
	rm -f "$file"
	echo 'Échec de la sauvegarde' >&2
	exit 1
fi
[ -s "$file" ] || { rm -f "$file"; echo 'Sauvegarde vide' >&2; exit 1; }
echo "$file"
