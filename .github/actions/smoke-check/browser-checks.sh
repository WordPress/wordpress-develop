#!/bin/bash
#
# Walks the main pages of an installed WordPress single site, or the main site and the network admin of a
# network, in the runner's Chrome, and fails on broken pages, console errors, or scripts that do not load.
#
# Runs from the root of the installation, with WP-CLI and Node.js available. See serve.sh for how the site
# is served, and browser-smoke.js for the walkthrough.

set -euo pipefail

: "${RUNNER_TEMP:?}" "${GITHUB_OUTPUT:?}" "${GITHUB_ACTION_PATH:?}" "${WP_ADMIN_USER:?}" "${WP_ADMIN_PASSWORD:?}"

# shellcheck source=SCRIPTDIR/serve.sh
source "$( dirname "${BASH_SOURCE[0]}" )/serve.sh"

# Set before anything can fail, so the screenshots upload always has a name. action.yml adds the job ID.
# PHP can print notices to stdout around the value, so mark it.
# shellcheck disable=SC2016 # PHP code, not shell.
db_version="$(wp eval 'echo "DB_VERSION=", $GLOBALS["wpdb"]->get_var( "SELECT VERSION()" ), "\n";' | sed -n 's/^DB_VERSION=//p')"
db_type='mysql'
[[ "${db_version}" != *MariaDB* ]] || db_type='mariadb'
php_version="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
artifact_name="browser-checks-wp${version}-php${php_version}-${db_type}${db_version%%-*}${network}"
echo "artifact-name=${artifact_name//[^A-Za-z0-9._-]/-}" >> "${GITHUB_OUTPUT}"

prepare_site

# The registry can time out, so retry like the run-with-retry action: wait 10 s, then 20 s.
for attempt in 1 2 3; do
  npm ci --ignore-scripts --no-audit --no-fund --prefix "${GITHUB_ACTION_PATH}" && break
  [ "${attempt}" -lt 3 ] || { echo '::error::could not install playwright-core'; exit 1; }
  echo "::warning::npm ci failed on attempt ${attempt} of 3."
  sleep $(( attempt * 10 ))
done

ignore_unload_policy=0
VERSION="${version}" php -r 'exit( version_compare( getenv( "VERSION" ), "6.4", "<" ) ? 0 : 1 );' \
  && ignore_unload_policy=1
branch="$( echo "${version}" | cut -d - -f 1 | cut -d . -f 1,2 )"
ignore_sync_xhr=0
[ "${branch}" != '5.2' ] || ignore_sync_xhr=1
ignore_find_template=0
[ "${branch}" != '6.0' ] || ignore_find_template=1

start_server

browser_output="${RUNNER_TEMP}/browser-smoke.txt"
browser_status=0
SMOKE_BASE="${site_url}" SMOKE_USER="${WP_ADMIN_USER}" SMOKE_PASS="${WP_ADMIN_PASSWORD}" SMOKE_CHANNEL=chrome \
  SMOKE_CONNECT_TO="${connect_to}" SMOKE_IGNORE_UNLOAD_POLICY="${ignore_unload_policy}" \
  SMOKE_IGNORE_SYNC_XHR="${ignore_sync_xhr}" SMOKE_IGNORE_FIND_TEMPLATE="${ignore_find_template}" \
  SMOKE_NETWORK="$( [ -n "${network}" ] && echo 1 || echo 0 )" \
  PW_PATH="${GITHUB_ACTION_PATH}/node_modules/playwright-core" \
  timeout --kill-after=15s 6m node "${GITHUB_ACTION_PATH}/browser-smoke.js" "${RUNNER_TEMP}/browser-smoke" \
  > "${browser_output}" || browser_status=$?
# The time limit stops a hung page well before the job limit, so the log, the server log check, and the
# screenshots upload still run. The output holds result.json and the ::error:: lines, or one ::error:: line on a crash.
if [ "${browser_status}" -eq 0 ]; then
  echo 'ok  browser'
else
  cat "${browser_output}"
  # timeout returns 124, or 137 when it had to kill node.
  [ "${browser_status}" -ne 124 ] && [ "${browser_status}" -ne 137 ] \
    || echo '::error::the browser walkthrough did not finish in 6 minutes'
fi

check_server_log

# Checked after the server log, so a fatal that broke a page also shows as a server log error.
[ "${browser_status}" -eq 0 ] || { echo '::error::the browser walkthrough failed'; exit 1; }
