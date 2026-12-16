#!/usr/bin/env bash
#
# Builds a release of the committed code, ready to upload to the hosting:
#
#   build/release/       the files to upload (with the Composer packages in src/vendor)
#   build/release.zip    the same, for uploading through a hosting panel's file manager
#
# Only COMMITTED files are built (git archive): commit before you deploy.
# Needs on this computer: git, PHP, Composer (`composer`, or src/composer.phar). zip if present, else PHP makes the zip.
#
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BUILD="$ROOT/build"
RELEASE="$BUILD/release"
PHP="${PHP:-php}"

die() { echo "ERROR: $*" >&2; exit 1; }

cd "$ROOT"

if [ -n "$(git status --porcelain)" ]; then
    echo "Note: you have uncommitted changes. They are NOT in the build (only committed files are)."
fi

if command -v composer >/dev/null; then
    COMPOSER=(composer)
elif [ -f "$ROOT/src/composer.phar" ]; then
    COMPOSER=("$PHP" "$ROOT/src/composer.phar")
else
    die "Composer is not installed. Install it (https://getcomposer.org/download/) or put composer.phar into src/."
fi

echo "==> Exporting $(git rev-parse --short HEAD)"
rm -rf "$RELEASE" "$BUILD/release.zip"
mkdir -p "$RELEASE"
git archive HEAD | tar -x -C "$RELEASE"
git rev-parse --short HEAD > "$RELEASE/REVISION"

echo "==> Composer (production packages only)"
(cd "$RELEASE/src" && "${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet)

echo "==> Removing what the server does not need"
cd "$RELEASE"
rm -rf tests .github .claude docs deploy tools/devserver.php \
       .gitignore .gitattributes .editorconfig .env.example CLAUDE.md AGENTS.md README.md LICENSE src/composer.phar
# storage/ must exist and be writable, but start empty. public/media/ is the server's own.
find storage -type f ! -name .htaccess ! -name .gitkeep -delete
rm -rf public/media/*/

echo "==> Zipping"
cd "$BUILD"
if command -v zip >/dev/null; then
    zip -qr release.zip release
else
    # Git Bash on Windows has no zip; PHP's zip extension does the same.
    "$PHP" -r '
        $zip = new ZipArchive();
        $zip->open("release.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE) || exit(1);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("release", FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($files as $file) {
            $name = str_replace("\\", "/", "release/" . $files->getSubPathname());
            $file->isDir() ? $zip->addEmptyDir($name) : $zip->addFile($file->getPathname(), $name);
        }
        $zip->close() || exit(1);
    '
fi

echo
echo "Built $(cat "$RELEASE/REVISION"): $RELEASE"
echo "        and $BUILD/release.zip ($(du -h release.zip | cut -f1))"
