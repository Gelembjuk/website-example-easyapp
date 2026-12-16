# Shared helpers for the deploy scripts. Not run on its own.

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
RELEASE="$ROOT/build/release"

die() { echo "ERROR: $*" >&2; exit 1; }

load_config() {
    [ -f "$ROOT/deploy/deploy.env" ] || die "deploy/deploy.env is missing. Copy deploy/deploy.env.example and fill it in (see docs/DEPLOY.md)."
    set -a
    # shellcheck disable=SC1091
    . "$ROOT/deploy/deploy.env"
    set +a
}

require() {
    for name in "$@"; do
        [ -n "${!name:-}" ] || die "$name is empty in deploy/deploy.env"
    done
}

# Writes the public_html index.php that points back to the site's folder (layout B).
make_public_index() { # $1 = the site's path on the server, $2 = output file
    sed "s#__APP_PATH__#$1#" "$ROOT/deploy/public_html/index.php" > "$2"
}

# Asks the live site whether it answers: the home page must give 200.
check_site() {
    local url="${DEPLOY_SITE_URL%/}/"
    local code
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$url" || true)"
    if [ "$code" = "200" ]; then
        echo "==> $url answers 200. Deployed."
    else
        echo "WARNING: $url answered '$code'. Look at storage/logs/error.txt on the server (docs/DEPLOY.md, Troubleshooting)."
        exit 1
    fi
}
