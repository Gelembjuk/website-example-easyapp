#!/usr/bin/env bash
#
# Deploys to hosting with SSH access:
#   build -> upload with rsync -> php cli.php db-migrate, clear compiled templates -> check the site.
#
#   deploy/deploy-ssh.sh             build and deploy
#   deploy/deploy-ssh.sh --no-build  deploy the existing build/release
#   deploy/deploy-ssh.sh --dry-run   show what would be uploaded, change nothing
#
# The server's .env, storage/ (logs, sessions, cache) and public/media/ (uploaded pictures)
# are never overwritten or deleted. See docs/DEPLOY.md.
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

load_config
require DEPLOY_SSH_HOST DEPLOY_SSH_USER DEPLOY_PATH DEPLOY_SITE_URL
PORT="${DEPLOY_SSH_PORT:-22}"
PHP="${DEPLOY_PHP:-php}"
TARGET="$DEPLOY_SSH_USER@$DEPLOY_SSH_HOST"
SSH=(ssh -p "$PORT" "$TARGET")

remote() { "${SSH[@]}" "cd '$DEPLOY_PATH' && $*"; }

[ "$BUILD" = 1 ] && "$ROOT/deploy/build.sh"
[ -d "$RELEASE" ] || die "no build/release. Run deploy/build.sh first."

echo "==> Checking the server"
"${SSH[@]}" "mkdir -p '$DEPLOY_PATH' && $PHP -r 'exit(version_compare(PHP_VERSION, \"8.1.0\", \">=\") ? 0 : 1);'" \
    || die "the server's '$PHP' is older than PHP 8.1. Set DEPLOY_PHP to a newer one (docs/DEPLOY.md)."

if ! "${SSH[@]}" "test -f '$DEPLOY_PATH/.env'"; then
    if [ -f "$ROOT/deploy/.env.production" ] && [ -z "$DRY" ]; then
        echo "==> First deploy: uploading deploy/.env.production as .env"
        scp -q -P "$PORT" "$ROOT/deploy/.env.production" "$TARGET:$DEPLOY_PATH/.env"
        "${SSH[@]}" "chmod 600 '$DEPLOY_PATH/.env'"
    else
        die "the server has no $DEPLOY_PATH/.env. Fill in deploy/.env.production (from deploy/env.production.example) and run again."
    fi
fi

FIRST_DEPLOY=0
"${SSH[@]}" "test -f '$DEPLOY_PATH/cli.php'" || FIRST_DEPLOY=1

echo "==> Uploading the site"
rsync -az --delete $DRY -e "ssh -p $PORT" \
    --exclude '/.env' \
    --exclude '/storage/' \
    --exclude '/public/media/' \
    "$RELEASE/" "$TARGET:$DEPLOY_PATH/"

# storage/ and public/media/: create the folders, never delete or overwrite what is there.
rsync -az --ignore-existing $DRY -e "ssh -p $PORT" "$RELEASE/storage/" "$TARGET:$DEPLOY_PATH/storage/"
rsync -az --ignore-existing $DRY -e "ssh -p $PORT" "$RELEASE/public/media/" "$TARGET:$DEPLOY_PATH/public/media/"

if [ -n "${DEPLOY_PUBLIC_PATH:-}" ]; then
    echo "==> Copying the public files to $DEPLOY_PUBLIC_PATH (layout B)"
    INDEX="$(mktemp)"
    make_public_index "$DEPLOY_PATH" "$INDEX"
    rsync -az $DRY -e "ssh -p $PORT" --exclude '/index.php' --exclude '/media/' "$RELEASE/public/" "$TARGET:$DEPLOY_PUBLIC_PATH/"
    rsync -az --ignore-existing $DRY -e "ssh -p $PORT" "$RELEASE/public/media/" "$TARGET:$DEPLOY_PUBLIC_PATH/media/"
    [ -z "$DRY" ] && scp -q -P "$PORT" "$INDEX" "$TARGET:$DEPLOY_PUBLIC_PATH/index.php"
    rm -f "$INDEX"
fi

if [ -n "$DRY" ]; then
    echo "Dry run: nothing was changed."
    exit 0
fi

echo "==> Database and template cache"
remote "chmod -R ug+rwX storage public/media \
    && $PHP cli.php db-migrate \
    && rm -f storage/template_compile/*"

if [ "$FIRST_DEPLOY" = 1 ]; then
    echo
    echo "First deploy done. Make yourself an administrator, once:"
    echo "  ssh -p $PORT $TARGET \"cd $DEPLOY_PATH && $PHP cli.php admin-create --email=you@example.com --password=…\""
    echo "Optional, a daily cron job in the hosting panel:"
    echo "  $PHP $DEPLOY_PATH/cli.php cleanup"
    echo
fi

check_site
