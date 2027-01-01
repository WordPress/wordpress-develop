#!/bin/bash
#
# Checks an installed WordPress single site, or the main site and the network admin of a network, over HTTP
# with curl.
#
# Runs from the root of the installation, with WP-CLI available. See serve.sh for how the site is served.

set -euo pipefail

: "${RUNNER_TEMP:?}" "${WP_ADMIN_USER:?}" "${WP_ADMIN_PASSWORD:?}"

# shellcheck source=SCRIPTDIR/serve.sh
source "$( dirname "${BASH_SOURCE[0]}" )/serve.sh"

jar="${RUNNER_TEMP}/cookies.txt"
: > "${jar}"
response="${RUNNER_TEMP}/response.txt"
code="${RUNNER_TEMP}/http-code.txt"
http_code=''

prepare_site
start_server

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

check_server_log
