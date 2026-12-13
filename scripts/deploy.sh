#!/usr/bin/env bash
set -euo pipefail

case "${1:-}" in
    --create-admin) installer_arg=' --create-admin'; ssh_terminal=(-t); sync_flags=() ;;
    --dry-run) installer_arg=''; ssh_terminal=(); sync_flags=(--dry-run --itemize-changes) ;;
    '') installer_arg=''; ssh_terminal=(); sync_flags=() ;;
    *) printf 'Usage: bash scripts/deploy.sh [--create-admin | --dry-run]\n' >&2; exit 2 ;;
esac

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
server='xkar@medina.xkar.web.id'
ssh_options=(-o BatchMode=yes -o PreferredAuthentications=publickey -o StrictHostKeyChecking=yes -o ConnectTimeout=10 -o ServerAliveInterval=15 -o ServerAliveCountMax=3 -p 2248)

printf '%s\n' 'Checking SSH access and the remote POS directory…'
ssh "${ssh_options[@]}" "$server" 'test -d /home/xkar/pos/public && test -w /home/xkar/pos'

printf '%s\n' 'Checking or uploading POS files with rsync…'
rsync -av --timeout=120 --info=progress2 "${sync_flags[@]}" -e "ssh ${ssh_options[*]}" \
    --include='/.env.example' --exclude='/.env' --exclude='/.env.*' \
    --exclude='/.git' --exclude='/.agents' --exclude='/.aws' --exclude='/.codex' \
    --exclude='/vendor/' --exclude='/node_modules/' --exclude='/public/hot' \
    --exclude='/public/build/' --exclude='/public/storage' \
    --exclude='/database/*.sqlite*' --exclude='/storage/' \
    --exclude='/bootstrap/cache/*.php' \
    ./ "$server:/home/xkar/pos/"

if [[ "${1:-}" == --dry-run ]]; then
    exit 0
fi

printf '%s\n' 'Running the POS installer on Medina…'
ssh "${ssh_options[@]}" "${ssh_terminal[@]}" "$server" "
    set -e
    cd /home/xkar/pos
    if test -x /opt/remi/php84/root/usr/bin/php; then
        export PATH=/opt/remi/php84/root/usr/bin:\$PATH
    fi
    if test -x /opt/asdig/node/bin/node; then
        export PATH=/opt/asdig/node/bin:\$PATH
    fi
    exec bash scripts/install.sh$installer_arg
"
