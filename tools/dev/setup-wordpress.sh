#!/usr/bin/env bash
# Builds a local WordPress installation for this project: WordPress, WooCommerce
# and Germanized in pinned versions, in German, with the theme and the plugin of
# this repository linked in and the shop set up for Germany.
#
#   tools/dev/setup-wordpress.sh [--site dev] [--port 8200] [--fresh] [--from-packages DIR]
#
#   --site NAME   which installation to build (default "dev"); each has its own
#                 directory and database, so a preview and a test run can coexist
#   --port PORT   port the site is served on (default 8200)
#   --fresh       throw the site's files and database away first
#   --from-packages DIR
#                 install theme and plugin from the packages in DIR
#                 (tools/release/build-packages.sh) instead of linking them in
#                 from this repository – as a shop gets them
#
# Running it again without --fresh keeps the site's content and passwords. It
# brings WordPress and the plugins to the pinned versions and puts the settings
# this script is responsible for (address, language, theme, shop basics) back.
#
# Environment:
#   STIQON_WP_ROOT             where WordPress lives (default /srv/stiqon-wp as root,
#                              otherwise ~/.stiqon-wp) – never inside the repository
#   STIQON_DB_HOST             database server (default 127.0.0.1)
#   STIQON_DB_ADMIN_USER       its administrator (default root)
#   STIQON_DB_ADMIN_PASSWORD   the administrator's password; empty means the local
#                              socket of this machine's own server
set -euo pipefail

SITE_ARG=""
PORT=8200
FRESH=0
PACKAGES=""

# An option that takes a value has to be given one.
value() { # option [value]
    if [ $# -lt 2 ] || [ -z "$2" ] || [[ "$2" == --* ]]; then
        echo "$1 needs a value." >&2
        exit 1
    fi
}

while [ $# -gt 0 ]; do
    case "$1" in
        --site) value "$@"; SITE_ARG="$2"; shift 2 ;;
        --port) value "$@"; PORT="$2"; shift 2 ;;
        --fresh) FRESH=1; shift ;;
        --from-packages) value "$@"; PACKAGES="$2"; shift 2 ;;
        *) echo "Unknown option: $1" >&2; exit 1 ;;
    esac
done

[ -n "$SITE_ARG" ] && export STIQON_SITE="$SITE_ARG"

. "$(dirname "$0")/lib.sh"

# Both values end up in file names, database names and SQL.
[[ "$SITE_NAME" =~ ^[a-z0-9]+$ ]] || fail "The site name may only contain lowercase letters and digits."
[[ "$PORT" =~ ^[0-9]{2,5}$ ]] || fail "The port has to be a number."

if [ -n "$PACKAGES" ]; then
    [ -f "$PACKAGES/stiqon-theme.zip" ] && [ -f "$PACKAGES/stiqon-shop.zip" ] || fail "No packages in $PACKAGES. Build them: tools/release/build-packages.sh"
    PACKAGES="$(cd "$PACKAGES" && pwd)"
fi

URL="http://127.0.0.1:$PORT"
DB_NAME="stiqon_$SITE_NAME"
DB_USER="stiqon_$SITE_NAME"

for tool in php curl unzip sha256sum sha512sum; do
    command -v "$tool" >/dev/null || fail "Required tool not found: $tool"
done

command -v mariadb >/dev/null || command -v mysql >/dev/null || fail "No MariaDB/MySQL client found."

if ! db_admin -e 'SELECT 1' >/dev/null 2>&1; then
    # On a machine of our own (root, local server) the server may simply not be started yet.
    if [ "$(id -u)" = "0" ] && [ -z "${STIQON_DB_ADMIN_PASSWORD:-}" ] && command -v service >/dev/null; then
        say "Starting the local database server"
        service mariadb start >/dev/null 2>&1 || service mysql start >/dev/null 2>&1 || true
        sleep 3
    fi

    db_admin -e 'SELECT 1' >/dev/null 2>&1 || fail "Cannot reach the database server as $DB_ADMIN_USER. Is it running, and may this user administer it?"
fi

# --- Directories, and who owns them (see lib.sh) ----------------------------------

mkdir -p "$STIQON_WP_ROOT/sites" "$DOWNLOADS" "$(dirname "$WP_CLI")"

if [ "$(id -u)" = "0" ]; then
    id "$WP_USER" >/dev/null 2>&1 || useradd --system --create-home --shell /usr/sbin/nologin "$WP_USER"

    chown root: "$STIQON_WP_ROOT" "$STIQON_WP_ROOT/sites" "$DOWNLOADS" "$(dirname "$WP_CLI")"
    chmod 755 "$STIQON_WP_ROOT" "$STIQON_WP_ROOT/sites" "$DOWNLOADS" "$(dirname "$WP_CLI")"
    find "$DOWNLOADS" "$(dirname "$WP_CLI")" -maxdepth 1 -type f -exec chown root: {} +
fi

# WordPress' installer reads the packages as the site's user – which exists by now. Asked here, not
# when the installer fails: that would be after --fresh has thrown the site away.
if [ -n "$PACKAGES" ] && { ! as_site_user test -r "$PACKAGES/stiqon-theme.zip" || ! as_site_user test -r "$PACKAGES/stiqon-shop.zip"; }; then
    fail "The site's user ($(as_site_user id -un)) cannot read the packages in $PACKAGES. Put them where it can – into the repository's dist directory, say."
fi

# --- Packages ---------------------------------------------------------------------
# WordPress' own downloader cannot be relied on here (it does not use an HTTP proxy
# and is switched off in the local configuration), so everything is fetched with
# curl and installed from the file.

# Fetches a file unless it is there already, and refuses it unless it matches its
# pinned checksum. A file that does not match is deleted, so that the next run
# downloads it anew instead of failing on the same file again.
fetch() { # url target sha256|sha512 checksum
    if [ ! -f "$2" ]; then
        say "Downloading $(basename "$2")"
        curl -fsSL -o "$2.part" "$1" || { rm -f "$2.part"; fail "Download failed: $1"; }
        mv "$2.part" "$2"
    fi

    if [ "$("${3}sum" "$2" | cut -d' ' -f1)" != "$4" ]; then
        rm -f "$2"
        fail "$(basename "$2") did not match the checksum in tools/dev/versions.env and was deleted. Run again to download it anew."
    fi

    chmod 644 "$2"
}

# Language packs are revised by their translators without a new version number,
# so they carry no pinned checksum.
install_language() { # type slug version locale target-directory
    local file="$DOWNLOADS/lang-$2-$3-$4.zip" path="translation/$1/$2/$3/$4.zip"

    if [ "$1" = "core" ]; then
        path="translation/core/$3/$4.zip"
    fi

    if [ ! -f "$file" ]; then
        curl -fsSL -o "$file.part" "https://downloads.wordpress.org/$path" || { rm -f "$file.part"; fail "Download failed: $path"; }
        mv "$file.part" "$file"
        chmod 644 "$file"
    fi

    as_site_user unzip -o -q "$file" -d "$5"
}

fetch "https://raw.githubusercontent.com/wp-cli/builds/$WP_CLI_COMMIT/phar/wp-cli.phar" "$WP_CLI" sha512 "$WP_CLI_SHA512"

CORE_ZIP="$DOWNLOADS/wordpress-$WORDPRESS_VERSION.zip"

fetch "https://downloads.wordpress.org/release/wordpress-$WORDPRESS_VERSION.zip" "$CORE_ZIP" sha256 "$WORDPRESS_SHA256"
fetch "https://downloads.wordpress.org/plugin/woocommerce.$WOOCOMMERCE_VERSION.zip" "$DOWNLOADS/woocommerce.$WOOCOMMERCE_VERSION.zip" sha256 "$WOOCOMMERCE_SHA256"
fetch "https://downloads.wordpress.org/plugin/woocommerce-germanized.$GERMANIZED_VERSION.zip" "$DOWNLOADS/woocommerce-germanized.$GERMANIZED_VERSION.zip" sha256 "$GERMANIZED_SHA256"
fetch "https://downloads.wordpress.org/plugin/mollie-payments-for-woocommerce.$MOLLIE_VERSION.zip" "$DOWNLOADS/mollie-payments-for-woocommerce.$MOLLIE_VERSION.zip" sha256 "$MOLLIE_SHA256"
fetch "https://downloads.wordpress.org/plugin/two-factor.$TWO_FACTOR_VERSION.zip" "$DOWNLOADS/two-factor.$TWO_FACTOR_VERSION.zip" sha256 "$TWO_FACTOR_SHA256"

# --- Start over, if asked ---------------------------------------------------------

if [ "$FRESH" = "1" ]; then
    say "Removing site \"$SITE_NAME\""
    db_admin -e "DROP DATABASE IF EXISTS \`$DB_NAME\`"
    rm -rf "$SITE_DIR" "$SITE_ENV" "$SITE_MAILS"
fi

# --- Settings and passwords: generated once per site, kept next to it, never in the repository

if [ ! -e "$SITE_ENV" ]; then
    random() { head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | cut -c1-24; }

    (
        umask 077
        cat > "$SITE_ENV" <<EOF
SITE_URL=$URL
SITE_PORT=$PORT
DB_NAME=$DB_NAME
DB_USER=$DB_USER
DB_PASSWORD=$(random)
ADMIN_USER=admin
ADMIN_PASSWORD=$(random)
EOF
    )
fi

[ -f "$SITE_ENV" ] && [ ! -L "$SITE_ENV" ] || fail "$SITE_ENV is not a plain file."

if [ "$(id -u)" = "0" ]; then
    chown root: "$SITE_ENV"
fi

chmod 600 "$SITE_ENV"

# Port and address follow the latest call.
sed -i "s|^SITE_URL=.*|SITE_URL=$URL|; s|^SITE_PORT=.*|SITE_PORT=$PORT|" "$SITE_ENV"

read_site_env

# --- Database ---------------------------------------------------------------------

db_admin <<EOF
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
CREATE USER IF NOT EXISTS '$DB_USER'@'%' IDENTIFIED BY '$DB_PASSWORD';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
ALTER USER '$DB_USER'@'%' IDENTIFIED BY '$DB_PASSWORD';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'%';
EOF

# --- WordPress --------------------------------------------------------------------

mkdir -p "$SITE_DIR" "$SITE_MAILS"

if [ "$(id -u)" = "0" ]; then
    chown "$WP_USER": "$SITE_DIR" "$SITE_MAILS"
fi

# What the site would have sent holds names, addresses and links that set a
# password: for the site's own user (and whoever administers the machine).
chmod 700 "$SITE_MAILS"

# The version the site's files are, read from the files themselves.
core_version() {
    [ -f "$SITE_DIR/wp-includes/version.php" ] || return 0

    as_site_user php -r 'include $argv[1]; echo $wp_version;' "$SITE_DIR/wp-includes/version.php"
}

if [ "$(core_version)" != "$WORDPRESS_VERSION" ]; then
    say "Installing WordPress $WORDPRESS_VERSION"
    as_site_user rm -rf "$SITE_DIR/.unpack"
    as_site_user unzip -q "$CORE_ZIP" -d "$SITE_DIR/.unpack"
    # Over another version this replaces every file of the package and leaves
    # everything else – configuration, plugins, uploads – as it is.
    as_site_user cp -a "$SITE_DIR/.unpack/wordpress/." "$SITE_DIR/"
    as_site_user rm -rf "$SITE_DIR/.unpack"
fi

if [ ! -f "$SITE_DIR/wp-config.php" ]; then
    # The password is read from standard input: on a command line every user of
    # the machine could see it in the list of processes.
    wp config create --dbname="$DB_NAME" --dbuser="$DB_USER" --dbhost="$DB_HOST" --prompt=dbpass --quiet <<<"$DB_PASSWORD" >/dev/null

    # A development and test installation: no calls to the outside, no self-updates,
    # errors go to wp-content/debug.log where the test run reads them.
    wp config set WP_ENVIRONMENT_TYPE local --quiet

    for constant in WP_HTTP_BLOCK_EXTERNAL=true AUTOMATIC_UPDATER_DISABLED=true DISALLOW_FILE_EDIT=true WP_DEBUG=true WP_DEBUG_LOG=true WP_DEBUG_DISPLAY=false; do
        wp config set "${constant%%=*}" "${constant#*=}" --raw --quiet
    done
fi

# It holds the database password.
as_site_user chmod 600 "$SITE_DIR/wp-config.php"

# WordPress asks wordpress.org for updates whenever a plugin is installed or an admin
# page is opened. Those calls are blocked here and would fill the output and the log
# with warnings, so a local-only helper answers them with "nothing new".
as_site_user mkdir -p "$SITE_DIR/wp-content/mu-plugins"
as_site_user tee "$SITE_DIR/wp-content/mu-plugins/local-environment.php" >/dev/null <<'PHP'
<?php
/**
 * Local installation only (written by tools/dev/setup-wordpress.sh).
 */
add_filter('pre_http_request', static function ($response, $arguments, $url) {
    $host = (string) parse_url((string) $url, PHP_URL_HOST);

    if ($host === 'wordpress.org' || str_ends_with($host, '.wordpress.org')) {
        return ['headers' => [], 'body' => '', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
    }

    return $response;
}, 10, 3);
PHP

# German, in the formal address ("Sie") the shop uses. The packs are in place before
# the installer runs, so that it writes its first content in that language.
as_site_user mkdir -p "$SITE_DIR/wp-content/languages/plugins"
install_language core core "$WORDPRESS_VERSION" de_DE "$SITE_DIR/wp-content/languages"
install_language core core "$WORDPRESS_VERSION" de_DE_formal "$SITE_DIR/wp-content/languages"

# The address is given with the question: before the installation WordPress has
# none, and guessing one from a command line leaves a warning in the site's log.
if ! wp core is-installed --url="$URL" 2>/dev/null; then
    # The password comes on standard input, like the database's above.
    wp core install --url="$URL" --title="Stiqon" --admin_user="$ADMIN_USER" --admin_email=admin@example.test \
        --locale=de_DE_formal --skip-email --prompt=admin_password --quiet <<<"$ADMIN_PASSWORD" >/dev/null
else
    # After a change of version the database may need bringing up to date.
    wp core update-db --quiet
fi

# The address follows the latest call (the port may have changed).
wp option update siteurl "$URL" --quiet
wp option update home "$URL" --quiet
wp site switch-language de_DE_formal --quiet

# Dates and times the German way ("30. November 2026", "14:30"). An installation
# in the browser takes these formats from the language it is set up in; the one
# from the command line above leaves WordPress' English defaults, and an order's
# confirmation then gives its date as "November 30, 2026".
wp option update date_format 'j. F Y' --quiet
wp option update time_format 'G:i' --quiet

# --- Plugins ----------------------------------------------------------------------

install_plugin() { # slug version
    if [ "$(wp plugin get "$1" --field=version 2>/dev/null || true)" != "$2" ]; then
        say "Installing $1 $2"
        wp plugin install "$DOWNLOADS/$1.$2.zip" --force --quiet
    fi

    for locale in de_DE de_DE_formal; do
        install_language plugin "$1" "$2" "$locale" "$SITE_DIR/wp-content/languages/plugins"
    done

    wp plugin is-active "$1" || wp plugin activate "$1" --quiet
}

install_plugin woocommerce "$WOOCOMMERCE_VERSION"
install_plugin woocommerce-germanized "$GERMANIZED_VERSION"
install_plugin mollie-payments-for-woocommerce "$MOLLIE_VERSION"
install_plugin two-factor "$TWO_FACTOR_VERSION"

# --- This repository's theme and plugin -------------------------------------------

# "ln -sfn" onto a real directory would put the link inside it and report success.
link_into_site() { # source target
    if [ -e "$2" ] && [ ! -L "$2" ]; then
        fail "$2 exists and is not a link to this repository. Move it away, then run again."
    fi

    as_site_user ln -sfn "$1" "$2"
}

# Noted in the site while theme and plugin are copies from packages: a later run without
# --from-packages puts links back in their place – and removes nothing it did not install.
FROM_PACKAGES="$SITE_DIR/.stiqon-from-packages"

if [ -n "$PACKAGES" ]; then
    # From the packages, with WordPress' own installer – the one behind the upload forms of
    # the administration. The site then holds copies, not links to this repository.
    for linked in "$SITE_DIR/wp-content/themes/stiqon" "$SITE_DIR/wp-content/plugins/stiqon-shop"; do
        if [ -L "$linked" ]; then
            as_site_user rm "$linked"
        fi
    done

    as_site_user touch "$FROM_PACKAGES"
    say "Installing theme and plugin from $PACKAGES"
    wp theme install "$PACKAGES/stiqon-theme.zip" --force --quiet
    wp plugin install "$PACKAGES/stiqon-shop.zip" --force --quiet
else
    if [ -f "$FROM_PACKAGES" ]; then
        say "Replacing the copies from packages by links into this repository"

        for copy in "$SITE_DIR/wp-content/themes/stiqon" "$SITE_DIR/wp-content/plugins/stiqon-shop"; do
            if [ -d "$copy" ] && [ ! -L "$copy" ]; then
                as_site_user rm -rf "$copy"
            fi
        done

        as_site_user rm -f "$FROM_PACKAGES"
    fi

    link_into_site "$REPO/wp-content/themes/stiqon" "$SITE_DIR/wp-content/themes/stiqon"
    link_into_site "$REPO/wp-content/plugins/stiqon-shop" "$SITE_DIR/wp-content/plugins/stiqon-shop"
fi

# A local site sends no mail: what it would send is written to $SITE_MAILS instead.
as_site_user mkdir -p "$SITE_DIR/wp-content/mu-plugins"
link_into_site "$REPO/tools/dev/mu-plugins/stiqon-dev-mail.php" "$SITE_DIR/wp-content/mu-plugins/stiqon-dev-mail.php"

# The site's own administrator logs in with the password alone; every other account that may
# do more than a customer sets up a second factor, as in the shop. And tests may say which
# address a login comes from, so that the login brake keeps them apart.
link_into_site "$REPO/tools/dev/mu-plugins/stiqon-dev-login.php" "$SITE_DIR/wp-content/mu-plugins/stiqon-dev-login.php"
wp user meta update "$ADMIN_USER" stiqon_dev_without_second_factor 1 --quiet

if [ -z "$PACKAGES" ]; then
    [ -f "$REPO/wp-content/themes/stiqon/assets/build/manifest.json" ] || fail "The theme is not built yet. Run: npm ci && npm run build"
fi

wp plugin is-active stiqon-shop || wp plugin activate stiqon-shop --quiet
wp theme activate stiqon --quiet

# --- Shop settings, the example assortment and the example designs ------------------

wp eval-file "$REPO/tools/dev/shop-settings.php" --quiet
wp rewrite structure '/%postname%/' --quiet
wp wc tool run install_pages --user="$ADMIN_USER" --quiet
wp eval-file "$REPO/tools/dev/example-catalogue.php" --quiet
wp eval-file "$REPO/tools/dev/example-designs.php" --quiet

# --- Pages the theme has templates for ----------------------------------------------

ensure_page() { # slug title status
    local pages

    # Listed and compared, not looked up by name: WP-CLI acts as nobody here, and to
    # nobody WordPress does not show a single private page asked for by its name –
    # the page would be created again on every run.
    pages="$(wp post list --post_type=page --post_status=any --field=post_name)"

    if ! grep -qx -- "$1" <<<"$pages"; then
        wp post create --post_type=page --post_name="$1" --post_title="$2" --post_status="$3" --quiet
    fi
}

# One page per area of the shop, as the theme lists them (stiqon_area_definitions()).
# Asked for first, so that the script stops if the theme cannot say.
areas="$(wp eval 'foreach (stiqon_required_pages() as $slug => $title) { echo $slug, "\t", $title, "\n"; }')"

while IFS=$'\t' read -r slug title; do
    if [ -n "$slug" ]; then
        ensure_page "$slug" "$title" publish
    fi
done <<<"$areas"

# The sample sheet is a working document: private, and its template turns away
# everybody who does not look after the site's appearance.
ensure_page musterbogen Musterbogen private

wp rewrite flush --quiet

say ""
say "Site \"$SITE_NAME\" is ready: $URL"
say "  serve it:        STIQON_SITE=$SITE_NAME tools/dev/serve.sh"
say "  admin login:     $URL/wp-login.php  (user and password: $SITE_ENV)"
