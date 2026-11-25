#!/bin/sh
# Screenshot di una pagina locale con Firefox headless: tools/shot.sh <percorso> <out.png> [larghezza]
set -eu
S=/tmp/claude-1000/-home-matt-Projects-FullMoto-fullmoto-sito/8ce26905-ffd7-4437-9338-04ed00400dd2/scratchpad
mkdir -p "$S/ffprofile"
timeout 60 firefox --headless --profile "$S/ffprofile" --no-remote --window-size="${3:-1440},900" --screenshot "$2" "http://localhost:8080$1" >/dev/null 2>&1
