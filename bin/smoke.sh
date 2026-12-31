#!/bin/bash
set -euo pipefail

# Usage: ./bin/smoke.sh [path-to-phar]
# Runs a built PHAR the way a user would: version, command list, help, init,
# build, and watch with the dev server, with and without the externalServer
# setting. Exits with 1 on the first failure.
# The port for the watch check can be set with PROTON_SMOKE_PORT.

TARGET=${1:-builds/proton}

if [ ! -f "$TARGET" ]; then
    echo "Error: No PHAR found at $TARGET"
    echo "Usage: ./bin/smoke.sh [path-to-phar]"
    exit 1
fi

PHAR="$(cd "$(dirname "$TARGET")" && pwd)/$(basename "$TARGET")"
PORT=${PROTON_SMOKE_PORT:-8791}
WORK=$(mktemp -d)
WATCH_PID=""

cleanup() {
    if [ -n "$WATCH_PID" ]; then
        kill "$WATCH_PID" 2>/dev/null || true
        wait "$WATCH_PID" 2>/dev/null || true
    fi
    rm -rf "$WORK"
}
trap cleanup EXIT

fail() {
    echo "FAIL: $1" >&2
    if [ -f "$WORK/watch.log" ]; then
        echo "--- watch output:" >&2
        cat "$WORK/watch.log" >&2
    fi
    exit 1
}

# Fetch a page from the dev server. Prints nothing when the server is not up.
fetch() {
    curl --silent --max-time 5 "http://localhost:$PORT$1" || true
}

# Wait up to 15 seconds for a page to contain a text.
wait_for() {
    local path=$1 text=$2
    for _ in $(seq 1 30); do
        if fetch "$path" | grep --quiet --fixed-strings "$text"; then
            return 0
        fi
        sleep 0.5
    done
    return 1
}

echo "==> Smoke testing $PHAR"

echo "==> Version"
php "$PHAR" --version | grep --quiet "Proton" || fail "--version does not print the Proton version"

echo "==> Command list"
COMMANDS=$(php "$PHAR" list --raw)
for command in build watch init data self-update; do
    echo "$COMMANDS" | grep --quiet "^$command " || fail "the $command command is missing"
done
for command in app:build make:command test; do
    if echo "$COMMANDS" | grep --quiet "^$command "; then
        fail "the development command $command is in the release build"
    fi
done

echo "==> Help for a command"
php "$PHAR" build --help | grep --quiet "Build all pages" || fail "build --help does not show the help for build"

echo "==> Init"
cd "$WORK"
php "$PHAR" init > /dev/null
[ -d src/pages ] || fail "init did not create src/pages"

cat > proton.yml <<EOF
npmBuild: ''
port: $PORT
EOF
echo '<html><body>{% block content %}{% endblock %}</body></html>' > src/layouts/default.html
echo '<header>First header</header>' > src/partials/header.html
echo '{% include "header.html" %}<h1>Home</h1>' > src/pages/index.html
echo '<h1>About</h1>' > src/pages/about.html
printf -- '---\nlayout: none\n---\nUser-agent: *\nDisallow: /admin\n' > src/pages/robots.txt

echo "==> Build"
php "$PHAR" build > /dev/null
grep --quiet "First header" dist/index.html || fail "build did not write the home page with its partial"
[ -f dist/about/index.html ] || fail "build did not write dist/about/index.html"
[ -f dist/robots.txt ] || fail "build did not write dist/robots.txt"
grep --quiet "^Disallow: /admin$" dist/robots.txt || fail "robots.txt was not written as rendered"

echo "==> Watch and dev server"
php "$PHAR" watch > "$WORK/watch.log" 2>&1 &
WATCH_PID=$!
wait_for / "First header" || fail "the dev server does not serve the home page"
fetch / | grep --quiet "/__reload" || fail "the dev server does not add the live reload script"

echo '<header>Second header</header>' > src/partials/header.html
wait_for / "Second header" || fail "watch did not rebuild after a partial changed"

kill "$WATCH_PID"
wait "$WATCH_PID" 2>/dev/null || true
WATCH_PID=""

echo "==> Watch for another web server"
echo 'externalServer: true' >> proton.yml
php "$PHAR" watch > "$WORK/watch.log" 2>&1 &
WATCH_PID=$!
wait_for / "Second header" || fail "the dev server does not serve the home page with externalServer on"
grep --quiet "localhost:$PORT/__reload" dist/index.html || fail "watch did not write the live reload script into the page"
curl --silent --include --max-time 5 "http://localhost:$PORT/__reload" | grep --quiet --ignore-case "^Access-Control-Allow-Origin: \*" \
    || fail "the reload check cannot be read from another server"
[ "$(fetch / | grep --count "<script")" = "1" ] || fail "the dev server added a second live reload script"
grep --quiet "__reload" dist/robots.txt && fail "the live reload script was written into robots.txt"

kill "$WATCH_PID"
wait "$WATCH_PID" 2>/dev/null || true
WATCH_PID=""

php "$PHAR" build > /dev/null
grep --quiet "__reload" dist/index.html && fail "build left the live reload script in the page"

echo "==> Smoke test passed"
