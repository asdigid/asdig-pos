#!/usr/bin/env bash
set -euo pipefail

if (( $# < 1 || $# > 2 )) || [[ ! $1 =~ ^https://[a-zA-Z0-9.-]+(:[0-9]+)?/?$ || ( $# == 2 && $2 != --fix-permissions ) ]]; then
    printf 'Usage: provide your HTTPS site address, optionally followed by --fix-permissions.\n' >&2
    exit 2
fi

destination=asdig-pos
if [[ -e "$destination" || -L "$destination" ]]; then
    printf '%s already exists. Run scripts/install.sh from the existing checkout to complete setup.\n' "$destination" >&2
    exit 1
fi

for executable in gh git php composer node npm; do
    if ! command -v "$executable" >/dev/null; then
        printf '%s must be available on PATH.\n' "$executable" >&2
        exit 1
    fi
done

gh repo clone asdigid/asdig-pos "$destination" -- --branch main --single-branch
export ASDIG_POS_INSTALL_URL="${1%/}"
export ASDIG_POS_CHOOSE_DATABASE=1
shift
exec bash "$destination/scripts/install.sh" --create-admin "$@"
