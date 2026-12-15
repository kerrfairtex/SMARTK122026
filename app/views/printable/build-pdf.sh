#!/bin/sh
# Rebuild the downloadable blank enrollment form (public/forms/enrollment-form.pdf)
# from its source, app/views/printable/enrollment-form.html. Run it after
# changing the source, then commit both files. Needs Chromium (any build with
# --headless and --print-to-pdf).
set -eu

root=$(cd "$(dirname "$0")/../../.." && pwd)
src="$root/app/views/printable/enrollment-form.html"
out="$root/public/forms/enrollment-form.pdf"
browser=${CHROMIUM:-$(command -v chromium-browser || command -v chromium || command -v google-chrome)}

mkdir -p "$(dirname "$out")"
"$browser" --headless --no-sandbox --disable-gpu --no-pdf-header-footer \
    --print-to-pdf="$out" "file://$src" 2>/dev/null
echo "Wrote $out"
