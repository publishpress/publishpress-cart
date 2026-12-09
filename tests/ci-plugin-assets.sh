#!/usr/bin/env bash
set -euo pipefail

repository="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
source "$repository/tests/bin/lib/wp-env.sh"
temporary="$(mktemp -d)"
server_pid=""
cleanup() {
	if [ -n "$server_pid" ]; then
		kill -- "-$server_pid" 2>/dev/null || true
		wait "$server_pid" 2>/dev/null || true
	fi
	rm -rf -- "$temporary"
}
trap cleanup EXIT

fixture_root="$temporary/publishpress-cart"
fixture_wp="$fixture_root/.ci-wordpress"
plugins="$fixture_wp/wp-content/plugins"
mkdir -p "$plugins" "$fixture_root/tests/ppcart-fixtures/js" \
	"$fixture_root/.git" "$fixture_root/dev-workspace-cache"
cp "$repository/.rsync-filters-pre-build" "$fixture_root/.rsync-filters-pre-build"
for asset in admin/js/ppcart-admin.js admin/css/ppcart-admin.css \
	public/js/ppcart-public.js public/css/ppcart-public.css; do
	mkdir -p "$fixture_root/$(dirname "$asset")"
	cp "$repository/$asset" "$fixture_root/$asset"
done
printf '%s\n' '<?php // Synthetic plugin fixture.' > "$fixture_root/publishpress-cart.php"
printf '%s\n' '<?php // Synthetic helper fixture.' > "$fixture_root/tests/ppcart-fixtures/ppcart-fixtures.php"
printf '%s\n' 'window.cartFixtureLoaded = true;' > "$fixture_root/tests/ppcart-fixtures/js/mock.js"
printf '%s\n' 'synthetic-private-configuration' > "$fixture_root/.env"
printf '%s\n' 'synthetic-private-cache' > "$fixture_root/dev-workspace-cache/auth.json"
printf '%s\n' '<?php http_response_code(404); echo "Synthetic fallback";' > "$fixture_wp/index.php"

regression_plugin_root() { printf '%s\n' "$fixture_root"; }
regression_resolve_wp_path() { printf '%s\n' "$fixture_wp"; }
export REGRESSION_WP_RUNTIME=host

# Existing local host sites retain their source links.
export GITHUB_ACTIONS=false
regression_link_cart_plugin
regression_link_fixtures_plugin
test -L "$plugins/publishpress-cart"
test -L "$plugins/ppcart-fixtures"

# The managed CI site replaces those links with in-root runtime copies.
export GITHUB_ACTIONS=true
regression_link_fixtures_plugin
regression_link_cart_plugin
test ! -L "$plugins/publishpress-cart"
test ! -L "$plugins/ppcart-fixtures"
test ! -e "$plugins/publishpress-cart/.ci-wordpress"
test ! -e "$plugins/publishpress-cart/.env"
test ! -e "$plugins/publishpress-cart/.git"
test ! -e "$plugins/publishpress-cart/dev-workspace-cache"

port="$(php -r '$socket = stream_socket_server("tcp://127.0.0.1:0"); echo substr(strrchr(stream_socket_get_name($socket, false), ":"), 1);')"
fixture_url="http://127.0.0.1:$port"
printf '%s\n' '{}' > "$temporary/wp-cli.yml"
WP_CLI_CONFIG_PATH="$temporary/wp-cli.yml" setsid "${WP_CLI:-wp}" server --allow-root \
	--path="$fixture_wp" --docroot="$fixture_wp" --host=127.0.0.1 --port="$port" \
	> "$temporary/server.log" 2>&1 &
server_pid=$!
ready=0
for _ in $(seq 1 100); do
	if [ "$(curl -s --max-time 1 -o /dev/null -w '%{http_code}' "$fixture_url/" || true)" = 404 ]; then
		ready=1
		break
	fi
	sleep 0.1
done
if [ "$ready" != 1 ]; then
	cat "$temporary/server.log" >&2
	exit 1
fi

regression_wp() { printf '%s/wp-content/plugins/publishpress-cart/\n' "$fixture_url"; }
regression_verify_cart_assets
curl -fsS "$fixture_url/wp-content/plugins/ppcart-fixtures/js/mock.js" -o "$temporary/mock.js"
cmp "$fixture_root/tests/ppcart-fixtures/js/mock.js" "$temporary/mock.js"
test "$(curl -s -o /dev/null -w '%{http_code}' "$fixture_url/wp-content/plugins/publishpress-cart/.env")" = 404

# Missing assets stop setup instead of causing browser timeouts.
rm "$plugins/publishpress-cart/public/js/ppcart-public.js"
if regression_verify_cart_assets > "$temporary/preflight.log" 2>&1; then
	echo 'Asset preflight accepted a missing checkout script.' >&2
	exit 1
fi
regression_link_cart_plugin
regression_verify_cart_assets

# The same helpers must not opt custom host sites into destructive syncing.
fixture_wp="$temporary/existing-site"
if regression_is_managed_ci_site; then
	echo 'A custom host site was treated as disposable CI.' >&2
	exit 1
fi
echo 'PASS: CI runtime and fixture assets are served inside the WP-CLI docroot; local links and private files are preserved'
