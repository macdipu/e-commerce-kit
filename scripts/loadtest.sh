#!/usr/bin/env bash
# Simple load test for YOUR OWN shop. Run it from another computer, not the shop server.
# Usage: scripts/loadtest.sh https://your-shop.com [visitors-at-once=10] [total-requests=200]
# Needs ApacheBench ("ab"): sudo apt install apache2-utils
set -euo pipefail

URL="${1:-}"
CONCURRENCY="${2:-10}"
REQUESTS="${3:-200}"

if [[ -z "$URL" ]]; then
  echo "Usage: $0 https://your-shop.com [visitors-at-once] [total-requests]"
  exit 1
fi
if ! command -v ab >/dev/null 2>&1; then
  echo "ApacheBench (ab) is missing. Install it: sudo apt install apache2-utils"
  exit 1
fi

URL="${URL%/}"
echo "Load test: $CONCURRENCY visitors at once, $REQUESTS requests per page, on $URL"
echo "Only test a shop you own."
echo

for path in "/" "/shop" "/search?q=a" "/track-order"; do
  echo "== $path"
  ab -q -k -n "$REQUESTS" -c "$CONCURRENCY" -H "Accept-Language: bn" "$URL$path" 2>/dev/null \
    | grep -E "Failed requests|Non-2xx|Requests per second|Time per request:.*\(mean\)|  50%|  95%|  99%" || true
  echo
done

echo "Healthy: 0 failed, median (50%) under 300 ms. See docs/PERFORMANCE.md."
