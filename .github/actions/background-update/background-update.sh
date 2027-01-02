#!/bin/bash
#
# Lets an installed WordPress single site update itself to a local package, and checks the result.
#
# A request to wp-cron.php starts the update, as on a real site. WP-CLI only prepares the site and reads the
# result, because it loads WordPress in a different way and can hide a failure.
#
# Runs from the root of the installation, with WP-CLI available. See ../smoke-check/serve.sh for how the site is served.

set -euo pipefail

: "${RUNNER_TEMP:?}" "${PACKAGE:?}"

# shellcheck source=SCRIPTDIR/../smoke-check/serve.sh
source "$( dirname "${BASH_SOURCE[0]}" )/../smoke-check/serve.sh"

fail() {
  echo "::error::${1}"
  exit 1
}

PACKAGE="$( realpath "${PACKAGE}" )"
unpacked="$( mktemp -d "${RUNNER_TEMP}/package.XXXXXX" )"
unzip -q "${PACKAGE}" -d "${unpacked}"
PACKAGE_DIR="${unpacked}/wordpress"
CONNECT_TO="${connect_to}"
export PACKAGE PACKAGE_DIR CONNECT_TO

# shellcheck disable=SC2016
read -r new_version new_db_version <<< "$(
  php -r 'require getenv( "PACKAGE_DIR" ) . "/wp-includes/version.php"; echo "$wp_version $wp_db_version";'
)"
old_db_version="$( wp option get db_version )"
echo "Updating from ${version} (database ${old_db_version}) to ${new_version} (database ${new_db_version})"
[ "${old_db_version}" != "${new_db_version}" ] \
  || echo '::warning::both versions have the same database version, so this does not test the database upgrade'

# Page views must not start the update first, and only the offer below may answer for WordPress.org.
# A direct request to wp-cron.php still works.
prepare_site

mu_plugin='wp-content/mu-plugins/offer-update.php'
mkdir -p "$( dirname "${mu_plugin}" )"
cp "$( dirname "${BASH_SOURCE[0]}" )/offer-update.php" "${mu_plugin}"

# For a minute after the last version check or cron run, WordPress starts no other. WP-CLI can cause both.
wp eval '
  delete_site_transient( "update_core" );
  delete_transient( "doing_cron" );
  wp_clear_scheduled_hook( "wp_version_check" );
  wp_schedule_event( time(), "twicedaily", "wp_version_check" );
'

start_server

# wp-cron.php replies after the update ends.
curl --silent --show-error --fail --max-time 300 --connect-to "${connect_to}" "${site_url}/wp-cron.php" \
  || fail 'wp-cron.php did not complete'

rm "${mu_plugin}"

grep -F 'Background update of core started by /wp-cron.php' "${server_log}" \
  || fail 'wp-cron.php did not start an update'

installed_version="$( wp core version )"
[ "${installed_version}" = "${new_version}" ] \
  || fail "the site has WordPress ${installed_version}, expected ${new_version}"
echo "ok  version ${installed_version}"

db_version="$( wp option get db_version )"
[ "${db_version}" = "${new_db_version}" ] \
  || fail "the site has database version ${db_version}, expected ${new_db_version}"
echo "ok  database version ${db_version}"

[ "$( wp eval 'echo wp_json_encode( get_site_option( "auto_core_update_failed" ) );' )" = 'false' ] \
  || fail 'WordPress recorded a failed update in auto_core_update_failed'
echo 'ok  no recorded failure'

[ ! -e .maintenance ] || fail 'the update left the site in maintenance mode'
echo 'ok  maintenance mode'

# The update does not remove directories that become empty.
find wp-admin wp-includes -type d -empty -delete
diff -rq -x wp-content -x wp-config.php -x "$( basename "${PACKAGE}" )" "${PACKAGE_DIR}" . \
  || fail 'the core files are not the same as the files in the package'
echo 'ok  core files'

check_server_log
