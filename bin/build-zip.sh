#!/usr/bin/env bash
# Build dist/empire-<version>.zip (and dist/empire.zip) from plugin/empire.
# The zip holds one top-level folder, empire/, as WordPress expects.
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(sed -n "s/^ \* Version: *//p" plugin/empire/empire.php | tr -d '[:space:]')
const=$(sed -n "s/^define( 'EMPIRE_VERSION', '\(.*\)' );/\1/p" plugin/empire/empire.php)
if [ "$version" != "$const" ]; then
  echo "Version header ($version) and EMPIRE_VERSION ($const) differ." >&2
  exit 1
fi
if [ "${GITHUB_REF_TYPE:-}" = tag ] && [ "${GITHUB_REF_NAME#v}" != "$version" ]; then
  echo "Tag ${GITHUB_REF_NAME} does not match plugin version $version." >&2
  exit 1
fi
rm -rf dist && mkdir -p dist
(cd plugin && zip -qr -X "../dist/empire-$version.zip" empire -x '*/.DS_Store' '*/node_modules/*')
cp "dist/empire-$version.zip" dist/empire.zip
echo "dist/empire-$version.zip"
