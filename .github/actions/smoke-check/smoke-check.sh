#!/bin/bash
#
# Smoke checks an installed WordPress single site or the main site of a network over HTTP.
#
# Runs from the root of the installation, with WP-CLI available. The site must be installed at
# http://localhost/. curl connects to the local server but sends Host: localhost, so a network finds its
# main site and no URL in the database changes. php -S does no rewrites, so subsites are not checked.
# Then the runner's Chrome walks the main pages and fails on broken pages, console errors, or missing scripts.

set -euo pipefail

: "${RUNNER_TEMP:?}" "${GITHUB_OUTPUT:?}" "${GITHUB_ACTION_PATH:?}" "${WP_ADMIN_USER:?}" "${WP_ADMIN_PASSWORD:?}"

site_port=8889
site_url='http://localhost'
connect_to="localhost:80:127.0.0.1:${site_port}"
server_log="${RUNNER_TEMP}/server.log"
jar="${RUNNER_TEMP}/cookies.txt"
: > "${jar}"
response="${RUNNER_TEMP}/response.txt"
code="${RUNNER_TEMP}/http-code.txt"
http_code=''

version="$(wp core version)"

# Every request sends Host: localhost, so another install URL would fail later with a vague error.
installed_url="$(wp option get siteurl)"
[ "${installed_url%/}" = "${site_url}" ] \
  || { echo "::error::the site must be installed at ${site_url}/, not ${installed_url}"; exit 1; }

# Set before the HTTP checks, so the screenshots upload always has a name. The suffix keeps
# the name unique even if the action cannot read job.check_run_id.
# PHP can print notices to stdout around the value, so mark it.
# shellcheck disable=SC2016 # PHP code, not shell.
db_version="$(wp eval 'echo "DB_VERSION=", $GLOBALS["wpdb"]->get_var( "SELECT VERSION()" ), "\n";' | sed -n 's/^DB_VERSION=//p')"
db_type='mysql'
[[ "${db_version}" != *MariaDB* ]] || db_type='mariadb'
network=''
! wp core is-installed --network || network='-multisite'
php_version="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
artifact_name="browser-smoke-wp${version}-php${php_version}-${db_type}${db_version%%-*}${network}-$(date +%s)-${RANDOM}"
echo "artifact-name=${artifact_name//[^A-Za-z0-9._-]/-}" >> "${GITHUB_OUTPUT}"

# Nothing undoes these, so cron stays off and external requests stay blocked afterwards.
# A fresh install shows posts here already, but the front page check below needs it.
wp option update show_on_front posts
# Both make requests no check asked for, and the update checks call api.wordpress.org.
wp config set DISABLE_WP_CRON true --raw
wp config set WP_HTTP_BLOCK_EXTERNAL true --raw

# opcache counts php -S as a web SAPI, so the runner's JIT runs here and segfaults.
php -d opcache.jit=disable -S "127.0.0.1:${site_port}" -t . > "${server_log}" 2>&1 &
server_pid=$!

stop_server() {
  local status=$?
  kill "${server_pid}" 2> /dev/null || true
  wait "${server_pid}" 2> /dev/null || true
  [ "${status}" -eq 0 ] || cat "${server_log}" || true
  exit "${status}"
}
trap stop_server EXIT

# No connection prints 000 and exits 7, which set -e would take as fatal.
deadline=$(( SECONDS + 30 ))
while :; do
  ready_code="$(curl --silent --max-time 5 --output /dev/null --write-out '%{http_code}' \
    --connect-to "${connect_to}" "${site_url}/" || true)"
  [ "${ready_code}" = '000' ] || break
  [ "${SECONDS}" -lt "${deadline}" ] || { echo '::error::the server never answered'; exit 1; }
  sleep 1
done

fail() {
  echo "::error::${1}"
  tail -n 20 "${response}"
  exit 1
}

# An HTTP error returns to the caller. No reply at all is fatal.
fetch() {
  local path="${1}" status=0
  shift
  : > "${response}"
  curl --silent --show-error --max-time 30 --output "${response}" \
    --write-out '%{http_code}' --cookie "${jar}" --cookie-jar "${jar}" --connect-to "${connect_to}" \
    "$@" "${site_url}${path}" > "${code}" || status=$?
  http_code="$(cat "${code}")"
  [ "${status}" -eq 0 ] || [ "${status}" -eq 22 ] \
    || fail "${path} got no reply and curl exited ${status}"
  return "${status}"
}

check() {
  local path="${1}" marker status=0
  shift
  fetch "${path}" --fail-with-body || status=$?
  [ "${status}" -eq 0 ] || fail "${path} returned HTTP ${http_code}"
  for marker in "$@"; do
    grep -qF -e "${marker}" "${response}" || fail "${path} did not contain: ${marker}"
  done
  echo "ok  ${path}"
}

# A fatal mid-page still returns 200, so every check also asks for the closing tag.
check '/' "content=\"WordPress ${version}\"" 'Hello world!' '</html>'

fetch '/?rest_route=/' --fail-with-body || fail "/?rest_route=/ returned HTTP ${http_code}"
jq -e --arg url "${site_url}" '.url == $url and ( .namespaces | index( "wp/v2" ) )' "${response}" > /dev/null \
  || fail 'the REST index was not the expected JSON'
echo 'ok  /?rest_route=/'

# It prints this for an empty database too, which the checks above rule out.
check '/wp-admin/upgrade.php' 'No Update Required' '</html>'

fetch '/?p=99999999' || true
[ "${http_code}" = '404' ] || fail "a missing post returned ${http_code}, expected 404"
grep -qF '</html>' "${response}" || fail 'the 404 page was cut short'
echo 'ok  404 handling'

login_status=0
fetch '/wp-login.php' --fail-with-body \
  --data-urlencode "log=${WP_ADMIN_USER}" --data-urlencode "pwd=${WP_ADMIN_PASSWORD}" || login_status=$?
[ "${login_status}" -eq 0 ] || fail "logging in returned HTTP ${http_code}"
grep -qF 'wordpress_logged_in_' "${jar}" || fail 'logging in did not set an authentication cookie'
echo 'ok  login'

# The admin bar renders only for a logged-in user.
check '/wp-admin/' 'id="wpadminbar"' '</html>'

if [ -n "${network}" ]; then
  check '/wp-admin/network/' 'id="wpadminbar"' ' network-admin' '</html>'
else
  echo 'skip /wp-admin/network/ (not a network)'
fi

npm ci --ignore-scripts --no-audit --no-fund --prefix "${GITHUB_ACTION_PATH}" \
  || { echo '::error::could not install playwright-core'; exit 1; }
ignore_unload_policy=0
VERSION="${version}" php -r 'exit( version_compare( getenv( "VERSION" ), "6.4", "<" ) ? 0 : 1 );' \
  && ignore_unload_policy=1
browser_output="${RUNNER_TEMP}/browser-smoke.txt"
browser_status=0
SMOKE_BASE="${site_url}" SMOKE_USER="${WP_ADMIN_USER}" SMOKE_PASS="${WP_ADMIN_PASSWORD}" SMOKE_CHANNEL=chrome \
  SMOKE_CONNECT_TO="${connect_to}" SMOKE_IGNORE_UNLOAD_POLICY="${ignore_unload_policy}" \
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

# Catches a fatal during shutdown. An empty log would let the grep pass silently.
[ -s "${server_log}" ] || { echo '::error::the server wrote no log'; exit 1; }
if grep -qE 'Fatal error|Uncaught|Segmentation fault' "${server_log}"; then
  echo '::error::the server logged a fatal error'
  exit 1
fi
echo 'ok  server log'

# Checked after the server log, so a fatal that broke a page also shows as a server log error.
[ "${browser_status}" -eq 0 ] || { echo '::error::the browser walkthrough failed'; exit 1; }
