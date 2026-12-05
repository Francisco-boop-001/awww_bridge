#!/usr/bin/env bash
set -euo pipefail

if [ "$WSL_DISTRO_NAME" != DwemerAI4Skyrim3-test2 ] || [ "$(id -u)" -ne 0 ]; then
    echo 'Refusing fixture execution outside the disposable clone as root' >&2
    exit 70
fi
if [ "$#" -ne 1 ]; then
    exit 70
fi
case "$1" in
    core_host_pg.php|settings_page.php|acceptance_pg.php) fixture=$1 ;;
    *) echo 'Unknown integration fixture' >&2; exit 70 ;;
esac

cd /tmp
database="chim_awww_test_$(date +%s)_$$"
runuser -u postgres -- createdb --template=template0 "$database"
trap 'runuser -u postgres -- dropdb --if-exists "$database"' EXIT
runuser -u postgres -- pg_dump --schema-only --no-owner --no-privileges -d dwemer \
    | runuser -u postgres -- psql -X -q --single-transaction -v ON_ERROR_STOP=1 -d "$database" -f -
fixture_dir=$(dirname "$(realpath "$0")")
runuser -u postgres -g www-data -- env AWWW_FIXTURE_DB="$database" php "$fixture_dir/$fixture"
