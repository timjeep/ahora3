#!/bin/bash
set -euo pipefail

DIR="/var/www/html/tower"

rm -rf "$DIR/resources/js" 2>/dev/null || true
