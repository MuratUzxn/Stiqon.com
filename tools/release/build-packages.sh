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
# Packages hold the files of the commit plus the theme's build – nothing else –
# and the same commit gives byte for byte the same packages, on any machine:
# files in a fixed order, each dated to the commit, in UTC, with the same modes,
# built with the libraries package-lock.json names. Changes that are not
# committed stop the build: they would travel in packages that bear the
# commit's date. Each package's version names its commit (0.1.0+<date>.<time>.
# <commit>), so that WordPress' screen for replacing an installed package shows
# which build is the newer one. Only packages that pass every check reach the
# target directory.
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

THEME=wp-content/themes/stiqon
PLUGIN=wp-content/plugins/stiqon-shop

# The libraries as package-lock.json names them – what CI installs with npm ci. Others would build
# other bytes under the same commit. (Platform-specific ones that are optional may be missing.)
node -e '
    const read = (file) => { try { return require(file).packages ?? null; } catch { return null; } };
    const locked = read(process.cwd() + "/package-lock.json");
    const installed = read(process.cwd() + "/node_modules/.package-lock.json");

    if (!locked || !installed) {
        console.error("No package-lock.json, or node_modules was not installed by npm 7 or later.");
        process.exit(1);
    }

    const stale = Object.entries(locked).filter(([path, entry]) => path !== "" && (installed[path] ? installed[path].version !== entry.version : !entry.optional));

    for (const [path, entry] of stale.slice(0, 10)) {
        console.error(`${path}: ${installed[path]?.version ?? "missing"} instead of ${entry.version}`);
    }

    process.exit(stale.length > 0 ? 1 : 0);
' || fail "node_modules does not match package-lock.json (above). Run: npm ci"

# Only what is committed. New files count as well: the theme's stylesheet is built from every
# template of the theme and the plugin, whether git knows it or not.
uncommitted="$(git status --porcelain --untracked-files=all -- "$THEME" "$PLUGIN" package.json package-lock.json vite.config.js)"
[ -z "$uncommitted" ] || fail "Not committed – commit it or set it aside (git stash --include-untracked), then build again:
$uncommitted"

# Each file goes into a package with the mode 644 – the same on every machine, whatever the
# umask of its checkout. Git keeps no executable file and no link here; it has to stay so.
special="$(git ls-files -s -- "$THEME" "$PLUGIN" | awk '$1 != "100644" { print $1, $4 }')"
[ -z "$special" ] || fail "Executable files or links among the files to pack – a package would turn them into plain files:
$special"

# The theme's styles and scripts, fresh from the sources being packed.
npm run build --silent >/dev/null

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

# One point in time for every file: the commit's.
STAMP="$(git log -1 --format=%cd --date=format-local:%Y%m%d%H%M.%S HEAD)"

# What a package's version adds to the one in the repository: the commit's date, time and name.
BUILD="$(git log -1 --format=%cd --date=format-local:%Y%m%d.%H%M HEAD).$(git rev-parse --short=7 HEAD)"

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

# Packs a staged directory: sorted, with the same modes everywhere, dated to the commit,
# without extra file attributes.
pack() { # name zip-file
    find "$STAGE/$1" -type d -exec chmod 755 {} +
    find "$STAGE/$1" -type f -exec chmod 644 {} +
    find "$STAGE/$1" -exec touch -h -t "$STAMP" {} +
    rm -f "$2"
    (cd "$STAGE" && find "$1" -print | LC_ALL=C sort | zip -q -X -D -@ "$2")
}

# The theme: its PHP, its pictures and its build. The sources of styles and scripts
# (assets/src) stay in the repository – a shop has no use for them.
stage "$THEME" stiqon assets/build
rm -rf "$STAGE/stiqon/assets/src"
[ -f "$STAGE/stiqon/assets/build/manifest.json" ] || fail "The theme's build is missing from the package."

stage "$PLUGIN" stiqon-shop

# The version of both packages names the build, in the three places that state it – each found
# once, all alike.
sed -i "s/^Version: \(.*\)\$/Version: \1+$BUILD/" "$STAGE/stiqon/style.css"
sed -i "s/^\( \* Version: \)\(.*\)\$/\1\2+$BUILD/" "$STAGE/stiqon-shop/stiqon-shop.php"
sed -i "s/\(public const VERSION = '\)\([^']*\)';/\1\2+$BUILD';/" "$STAGE/stiqon-shop/src/Plugin.php"
versions="$(
    sed -n -E 's/^Version: (.*)$/\1/p' "$STAGE/stiqon/style.css"
    sed -n -E 's/^ \* Version: (.*)$/\1/p' "$STAGE/stiqon-shop/stiqon-shop.php"
    sed -n -E "s/.*public const VERSION = '([^']*)';.*/\1/p" "$STAGE/stiqon-shop/src/Plugin.php"
)"
VERSION="$(sort -u <<<"$versions")"
[ "$(grep -c . <<<"$versions")" = 3 ] && [ "$(grep -c . <<<"$VERSION")" = 1 ] && [[ "$VERSION" == *"+$BUILD" ]] || fail "The packages' versions could not be stamped alike:
$versions"

pack stiqon "$STAGE/stiqon-theme.zip"
pack stiqon-shop "$STAGE/stiqon-shop.zip"

# Exactly what belongs in each package, nothing missing and nothing more: the files git keeps –
# for the theme without the sources of its styles and scripts, but with their build.
contents() { # zip-file name-in-zip
    unzip -Z1 "$1" | grep -v '/$' | sed "s|^$2/||" | LC_ALL=C sort
}

# Names as they are – not quoted with escapes, as git otherwise writes names with umlauts.
expected_theme() {
    { git -c core.quotePath=false ls-files -- "$THEME" | sed "s|^$THEME/||" | grep -v '^assets/src/'; (cd "$THEME" && find assets/build -type f); } | LC_ALL=C sort
}

expected_plugin() {
    git -c core.quotePath=false ls-files -- "$PLUGIN" | sed "s|^$PLUGIN/||" | LC_ALL=C sort
}

difference="$(diff <(expected_theme) <(contents "$STAGE/stiqon-theme.zip" stiqon))" || fail "stiqon-theme.zip differs from the theme's files (< missing, > extra):
$difference"
difference="$(diff <(expected_plugin) <(contents "$STAGE/stiqon-shop.zip" stiqon-shop))" || fail "stiqon-shop.zip differs from the plugin's files (< missing, > extra):
$difference"

# What must never be in a package: sources, development files, tests.
for package in stiqon-theme stiqon-shop; do
    if unzip -Z1 "$STAGE/$package.zip" | grep -E '(^|/)(assets/src|node_modules|tests?|\.git[^/]*|\.DS_Store)(/|$)|\.map$'; then
        fail "$package.zip contains the files listed above."
    fi
done

# Every check passed: now, and only now, the packages and their checksums go to the target.
mv -f "$STAGE/stiqon-theme.zip" "$STAGE/stiqon-shop.zip" "$TARGET/"
(cd "$TARGET" && sha256sum stiqon-theme.zip stiqon-shop.zip > SHA256SUMS)

echo "Packages of version $VERSION in $TARGET:"
(cd "$TARGET" && ls -l stiqon-theme.zip stiqon-shop.zip && cat SHA256SUMS)
