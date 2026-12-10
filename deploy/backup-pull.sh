#!/usr/bin/env bash
# Lot D : copie hors site des sauvegardes chiffrées, exécutée DEPUIS une machine distincte du serveur (cron quotidien).
#
# Le serveur ne détient aucun accès à cette machine : un serveur compromis (rançongiciel) ne peut ni effacer ni
# chiffrer les copies déjà récupérées. Côté serveur, restreindre la clé SSH de cette machine à la lecture seule
# du dossier des sauvegardes, par exemple dans ~/.ssh/authorized_keys :
#   command="rrsync -ro /var/www/usk/shared/storage/app/backups",restrict ssh-ed25519 AAAA... backup-puller
#
# Usage : backup-pull.sh <source rsync> <dossier local> [remote rclone avec verrouillage d'objet]
#   ex. : backup-pull.sh usk-backup@serveur:/ /srv/usk-backups wasabi-locked:usk-backups
#
# Garanties : aucun fichier existant n'est jamais remplacé (--ignore-existing) ni supprimé ; chaque archive est
# contrôlée contre son empreinte .sha256 ; toute anomalie fait échouer le script (code non nul, pour l'alerte cron).
set -euo pipefail

source_path="${1:?source rsync attendue}"
destination="${2:?dossier local attendu}"
immutable_remote="${3:-}"

mkdir -p "$destination"
chmod 700 "$destination"

rsync --archive --ignore-existing --include='*.tar.uskbk' --include='*.tar.uskbk.sha256' --exclude='*' \
    "$source_path" "$destination/"

status=0
shopt -s nullglob
for archive in "$destination"/*.tar.uskbk; do
    if [[ ! -f "$archive.sha256" ]]; then
        echo "EMPREINTE ABSENTE : $(basename "$archive")" >&2
        status=1
        continue
    fi
    expected="$(cut -d' ' -f1 "$archive.sha256")"
    if command -v sha256sum >/dev/null; then
        actual="$(sha256sum "$archive" | cut -d' ' -f1)"
    else
        actual="$(shasum -a 256 "$archive" | cut -d' ' -f1)"
    fi
    if [[ "$expected" != "$actual" ]]; then
        echo "ARCHIVE ALTÉRÉE : $(basename "$archive")" >&2
        status=1
    fi
done

latest="$(ls -t "$destination"/*.tar.uskbk 2>/dev/null | head -n 1 || true)"
if [[ -z "$latest" ]] || [[ -n "$(find "$latest" -mmin +1560)" ]]; then
    echo "AUCUNE SAUVEGARDE DE MOINS DE 26 H dans $destination" >&2
    status=1
fi

# Copie immuable facultative : stockage objet avec verrouillage (object lock / WORM), rétention fixée côté fournisseur.
if [[ -n "$immutable_remote" && $status -eq 0 ]]; then
    rclone copy --immutable --include '*.tar.uskbk' --include '*.tar.uskbk.sha256' "$destination" "$immutable_remote"
fi

exit $status
