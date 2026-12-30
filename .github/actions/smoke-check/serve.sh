#!/bin/bash
# The scripts that source this file use its variables.
# shellcheck disable=SC2034
#
# Shared by http-checks.sh, browser-checks.sh, and ../background-update/background-update.sh: prepares the
# site and serves it with php -S.
#
# Source it from the root of the installation, with WP-CLI available. The site must be installed at
# http://localhost/. Requests connect to the local server but send Host: localhost, so a network finds its
# main site and no URL in the database changes. php -S does no rewrites, so subsites are not checked.

set -euo pipefail

: "${RUNNER_TEMP:?}"

site_port=8889
site_url='http://localhost'
connect_to="localhost:80:127.0.0.1:${site_port}"
server_log="${RUNNER_TEMP}/server-$( basename "${0}" .sh ).log"

version="$(wp core version)"
network=''
! wp core is-installed --network || network='-multisite'

prepare_site() {
  local installed_url
  # Every request sends Host: localhost, so another install URL would fail later with a vague error.
  installed_url="$(wp option get siteurl)"
  [ "${installed_url%/}" = "${site_url}" ] \
    || { echo "::error::the site must be installed at ${site_url}/, not ${installed_url}"; exit 1; }

  # Nothing undoes these, so cron stays off and external requests stay blocked afterwards.
  # A fresh install shows posts here already, but the front page check needs it.
  wp option update show_on_front posts
  # Both make requests no check asked for, and the update checks call api.wordpress.org.
  wp config set DISABLE_WP_CRON true --raw
  wp config set WP_HTTP_BLOCK_EXTERNAL true --raw
}

stop_server() {
  local status=$?
  # The server's workers share its process group, so stop the whole group.
  kill -- "-${server_pid}" 2> /dev/null || true
  wait "${server_pid}" 2> /dev/null || true
  [ "${status}" -eq 0 ] || cat "${server_log}" || true
  exit "${status}"
}

start_server() {
  local deadline ready_code prepend_file=''
  # See flush-headers.php for the PHP 7.1 crash it prevents.
  ! php -r 'exit( PHP_VERSION_ID >= 70100 && PHP_VERSION_ID < 70200 ? 0 : 1 );' > /dev/null \
    || prepend_file="$( cd "$( dirname "${BASH_SOURCE[0]}" )" > /dev/null && pwd )/flush-headers.php"
  # Job control gives the server its own process group.
  set -m
  # opcache counts php -S as a web SAPI, so the runner's JIT runs here and segfaults.
  # A browser asks for many files at once. PHP 7.4 and newer answer them in parallel; older PHP ignores the variable.
  PHP_CLI_SERVER_WORKERS=4 php -d opcache.jit=disable -d auto_prepend_file="${prepend_file}" \
    -S "127.0.0.1:${site_port}" -t . > "${server_log}" 2>&1 &
  server_pid=$!
  set +m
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
}

# Catches a fatal during shutdown too. An empty log would let the grep pass silently.
check_server_log() {
  local processes
  [ -s "${server_log}" ] || { echo '::error::the server wrote no log'; exit 1; }
  if grep -qE 'Fatal error|Uncaught' "${server_log}"; then
    echo '::error::the server logged a fatal error'
    exit 1
  fi
  # The log does not show a crash. A crashed worker stays in the process group as a zombie, and the server runs on.
  # Wait first, because a crashed process becomes a zombie only after its core dump.
  sleep 1
  processes="$(ps -A -o pgid=,stat=)"
  if ! kill -0 "${server_pid}" 2> /dev/null \
    || ! awk -v group="${server_pid}" '$1 == group && $2 ~ /^Z/ { found = 1 } END { exit found }' <<< "${processes}"; then
    echo '::error::a server process stopped before the checks ended'
    exit 1
  fi
  echo 'ok  server log'
}
