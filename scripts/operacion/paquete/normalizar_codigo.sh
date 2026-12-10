#!/bin/bash
# Solo sobre staging limpio. Nunca usar en una instalación viva ni recorrer storage o vendor.
set -euo pipefail
base=$(realpath "${1:?Directorio de staging}")
test -f "$base/artisan" && test -f "$base/public/index.php"
for dir in storage vendor node_modules .git; do test ! -e "$base/$dir" && test ! -L "$base/$dir"; done
if [[ -n "$(find "$base" -type l -print -quit)" ]]; then exit 2; fi
find "$base" -type d -exec chmod 750 {} +
find "$base" -type f -exec chmod 640 {} +
find "$base/public" -type d -exec chmod 755 {} +
find "$base/public" -type f -exec chmod 644 {} +
