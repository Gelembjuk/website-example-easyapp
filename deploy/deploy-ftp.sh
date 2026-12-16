#!/usr/bin/env bash
#
# Deploys to hosting with FTP only (no SSH):
#   build -> upload with lftp -> call the site's deploy hook (db-migrate, template cache) -> check.
#
#   deploy/deploy-ftp.sh             build and deploy
#   deploy/deploy-ftp.sh --no-build  deploy the existing build/release
#   deploy/deploy-ftp.sh --dry-run   show what would be uploaded, change nothing
#
# Needs lftp (macOS: brew install lftp; Ubuntu: apt install lftp).
# The server's .env, storage/ and public/media/ are never overwritten. See docs/DEPLOY.md.
#
set -euo pipefail
. "$(dirname "$0")/lib.sh"

BUILD=1
DRY=""
for arg in "$@"; do
    case "$arg" in
        --no-build) BUILD=0 ;;
        --dry-run) DRY="--dry-run" ;;
        *) die "unknown option $arg" ;;
    esac
done

command -v lftp >/dev/null || die "lftp is not installed (macOS: brew install lftp)."

load_config
require DEPLOY_FTP_HOST DEPLOY_FTP_USER DEPLOY_FTP_PASSWORD DEPLOY_FTP_PATH DEPLOY_SITE_URL DEPLOY_HOOK_TOKEN
[ "${#DEPLOY_HOOK_TOKEN}" -ge 32 ] || die "DEPLOY_HOOK_TOKEN must be at least 32 characters."

[ "$BUILD" = 1 ] && "$ROOT/deploy/build.sh"
[ -d "$RELEASE" ] || die "no build/release. Run deploy/build.sh first."

PUBLIC_STEP=""
INDEX="$(mktemp)"
trap 'rm -f "$INDEX"' EXIT
if [ -n "${DEPLOY_FTP_PUBLIC_PATH:-}" ]; then
    # index.php needs the site's real path on disk, which FTP does not show.
    [ -n "${DEPLOY_PATH:-}" ] || die "set DEPLOY_PATH to the site's real path on the server (shown in the hosting panel, e.g. /home/username/site)."
    make_public_index "$DEPLOY_PATH" "$INDEX"
    PUBLIC_STEP="mirror -R $DRY --exclude-glob index.php --exclude '^media/' --verbose=1 '$RELEASE/public' '$DEPLOY_FTP_PUBLIC_PATH';"
    PUBLIC_STEP="$PUBLIC_STEP mirror -R --only-missing $DRY --verbose=1 '$RELEASE/public/media' '$DEPLOY_FTP_PUBLIC_PATH/media';"
    [ -z "$DRY" ] && PUBLIC_STEP="$PUBLIC_STEP put -O '$DEPLOY_FTP_PUBLIC_PATH' '$INDEX' -o index.php;"
fi

echo "==> Uploading over FTP (this takes a while the first time)"
lftp -u "$DEPLOY_FTP_USER,$DEPLOY_FTP_PASSWORD" "$DEPLOY_FTP_HOST" <<LFTP
set ftp:ssl-allow yes
set net:max-retries 3
set cmd:fail-exit yes
mkdir -p -f '$DEPLOY_FTP_PATH'
mirror -R --delete $DRY --parallel=4 --verbose=1 \
    --exclude-glob .env \
    --exclude '^storage/' \
    --exclude '^public/media/' \
    '$RELEASE' '$DEPLOY_FTP_PATH'
mirror -R --only-missing $DRY --verbose=1 '$RELEASE/storage' '$DEPLOY_FTP_PATH/storage'
mirror -R --only-missing $DRY --verbose=1 '$RELEASE/public/media' '$DEPLOY_FTP_PATH/public/media'
$PUBLIC_STEP
bye
LFTP

if [ -n "$DRY" ]; then
    echo "Dry run: nothing was changed."
    exit 0
fi

echo "==> Database and template cache, through the deploy hook"
curl -fsS --max-time 120 -X POST -H "X-Deploy-Token: $DEPLOY_HOOK_TOKEN" "${DEPLOY_SITE_URL%/}/deploy/hook/" \
    || die "the deploy hook failed. Is .env uploaded, with the same DEPLOY_HOOK_TOKEN? (docs/DEPLOY.md, Troubleshooting)"

check_site
