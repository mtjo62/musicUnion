#!/bin/bash
# usage: run_site.sh <site_dir> [extra config lines file]  -> builds a fresh copy of the app and starts php -S on 8099
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO="${REPO:-$(cd "$HERE/.." && pwd)}"
SP="${TMPD:-/tmp}"
SITE=$1
pkill -f "php -S 127.0.0.1:8099" 2>/dev/null; sleep 0.5
rm -rf "$SITE"; mkdir -p "$SITE/public_html"
cp -r $REPO/public_html/collab "$SITE/public_html/collab"
cp -r $REPO/collab_private "$SITE/collab_private"
rm -rf "$SITE/collab_private/data"
cat > "$SITE/collab_private/config.php" <<PHP
<?php declare(strict_types=1);
return [
    "app_name" => "musicUnion",
    "timezone" => "UTC",
    "data_dir" => __DIR__ . "/data",
    "setup_code" => "test-setup-code-1234567890",
    "max_upload_mb" => 1,
    "storage_limit_mb" => 3,
    "invite_days" => 7,
    "session_idle_seconds" => 28800,
    "cookie_secure" => false,
$(cat "${2:-/dev/null}")
];
PHP
cd "$SITE/public_html/collab"
nohup php -S 127.0.0.1:8099 -d post_max_size=1500K -d upload_max_filesize=2M -d opcache.enable=0 > "$SP/server.log" 2>&1 &
sleep 1
curl -s -o /dev/null -w "server up: %{http_code}\n" http://127.0.0.1:8099/setup.php
