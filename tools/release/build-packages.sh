#!/usr/bin/env bash
# Builds the two packages a shop is installed from, through WordPress' own
# upload forms (Design → Themes → Theme hochladen, Plugins → Plugin hochladen):
#
#   tools/release/build-packages.sh [target directory, default: dist]
#
#   stiqon-theme.zip   the theme, with its built styles and scripts (no sources)
#   stiqon-shop.zip    the plugin "Stiqon Shop-Funktionen"
#   SHA256SUMS         their checksums
#
# Packages hold the files git tracks plus the theme's build, never untracked
# files, and the same commit gives byte for byte the same packages – on any
# machine: files in a fixed order, each dated to the commit, in UTC.
set -euo pipefail

export TZ=UTC

REPO="$(cd "$(dirname "$0")/../.." && pwd)"
TARGET="$(mkdir -p "${1:-$REPO/dist}" && cd "${1:-$REPO/dist}" && pwd)"

fail() {
    echo "build-packages: $*" >&2
    exit 1
}

for tool in git npm zip unzip sha256sum; do
    command -v "$tool" >/dev/null || fail "Required tool not found: $tool"
done

[ -d "$REPO/node_modules" ] || fail "The frontend packages are missing. Run: npm ci"

cd "$REPO"

# The theme's styles and scripts, fresh from the sources being packed.
npm run build --silent >/dev/null

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

# One point in time for every file: the commit's.
STAMP="$(git log -1 --format=%cd --date=format-local:%Y%m%d%H%M.%S HEAD)"

# Copies the checked-in files of a directory, plus extra paths, into the stage.
stage() { # source-directory name-in-zip [extra paths relative to the source...]
    local source="$1" name="$2"
    shift 2

    mkdir -p "$STAGE/$name"

    git ls-files -z -- "$source" | while IFS= read -r -d '' file; do
        mkdir -p "$STAGE/$name/$(dirname "${file#"$source"/}")"
        cp -p "$file" "$STAGE/$name/${file#"$source"/}"
    done

    for extra in "$@"; do
        cp -pR "$source/$extra" "$STAGE/$name/$(dirname "$extra")/"
    done
}

# Packs a staged directory: sorted, dated to the commit, without extra file attributes.
pack() { # name zip-file
    find "$STAGE/$1" -exec touch -h -t "$STAMP" {} +
    rm -f "$2"
    (cd "$STAGE" && find "$1" -print | LC_ALL=C sort | zip -q -X -D -@ "$2")
}

# The theme: its PHP, its pictures and its build. The sources of styles and scripts
# (assets/src) stay in the repository – a shop has no use for them.
stage wp-content/themes/stiqon stiqon assets/build
rm -rf "$STAGE/stiqon/assets/src"
[ -f "$STAGE/stiqon/assets/build/manifest.json" ] || fail "The theme's build is missing from the package."

stage wp-content/plugins/stiqon-shop stiqon-shop

pack stiqon "$TARGET/stiqon-theme.zip"
pack stiqon-shop "$TARGET/stiqon-shop.zip"

# What must never be in a package: sources, development files, tests.
for package in stiqon-theme stiqon-shop; do
    if unzip -Z1 "$TARGET/$package.zip" | grep -E '(^|/)(assets/src|node_modules|tests?|\.git[^/]*|\.DS_Store)(/|$)|\.map$'; then
        fail "$package.zip contains the files listed above."
    fi
done

(cd "$TARGET" && sha256sum stiqon-theme.zip stiqon-shop.zip > SHA256SUMS)

echo "Packages in $TARGET:"
(cd "$TARGET" && ls -l stiqon-theme.zip stiqon-shop.zip && cat SHA256SUMS)
