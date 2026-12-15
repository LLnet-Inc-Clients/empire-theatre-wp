#!/usr/bin/env bash
# Install the plugin's PHP libraries (Dompdf, for the printable menu) into
# plugin/empire/vendor and strip what a running site never needs, so the
# plugin zip stays small. vendor/ is committed: the zip ships the folder as is.
set -euo pipefail
cd "$(dirname "$0")/../plugin/empire"
rm -rf vendor
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
cd vendor
find . -mindepth 3 -maxdepth 3 \( -name .git -o -name .github -o -name tests -o -name test -o -name Build -o -name docs -o -name bin \) -exec rm -rf {} +
find . -mindepth 3 -maxdepth 3 -type f \( -name '*.md' -o -name 'phpunit*' -o -name 'phpcs*' -o -name '.*' -o -name 'Makefile' -o -name 'composer.lock' \) -delete
# Dompdf's DejaVu fonts (5 MB): the menu uses the plugin's own Inter and Archivo Black.
rm -f dompdf/dompdf/lib/fonts/DejaVu*
