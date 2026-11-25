#!/usr/bin/env bash
# Scarica dal vecchio sito pubblico:
#   - tutte le immagini della Libreria Media (originali, non solo le miniature)
#   - testi di pagine e articoli in JSON (utili per riscrivere i contenuti)
# Gira tutto dentro un container Alpine: sull'host non viene installato nulla.
#
# Uso: ./scarica-vecchio-sito.sh [https://www.fullmoto.it]
set -euo pipefail

SITE="${1:-https://www.fullmoto.it}"
OUT="$(cd "$(dirname "$0")" && pwd)/old-site"
mkdir -p "$OUT"

docker run --rm \
  -v "$OUT":/out \
  -e SITE="$SITE" \
  -e HOST_UID="$(id -u)" -e HOST_GID="$(id -g)" \
  alpine:3 sh -euc '
apk add --no-cache curl jq wget >/dev/null
cd /out
mkdir -p json media

# 1) Export via REST API (?rest_route funziona anche con permalink "index.php/")
for type in pages posts media; do
  p=1
  while :; do
    f="json/${type}-${p}.json"
    code=$(curl -s -o "$f" -w "%{http_code}" \
      "$SITE/?rest_route=/wp/v2/${type}&per_page=100&page=${p}")
    if [ "$code" != 200 ] || [ "$(jq "length" "$f" 2>/dev/null || echo 0)" -eq 0 ]; then
      rm -f "$f"; break
    fi
    echo "  scaricato $f"
    p=$((p+1))
  done
done

# 2) Immagini originali dalla Libreria Media
if ls json/media-*.json >/dev/null 2>&1; then
  jq -r ".[].source_url" json/media-*.json | sort -u > media/urls.txt
  echo "Trovati $(wc -l < media/urls.txt) file nella Libreria Media, scarico..."
  wget -q --show-progress -nc -x -nH -P media -i media/urls.txt || true
else
  # 3) Piano B: REST API disattivata -> crawl del sito tenendo solo le immagini
  echo "REST API non disponibile, uso il crawl delle pagine..."
  wget -q --show-progress -r -l 5 -np -nc -nH -P media -e robots=off \
    -A jpg,jpeg,png,webp,gif,svg "$SITE/" || true
fi

chown -R "$HOST_UID:$HOST_GID" /out
'

echo
echo "Fatto. Foto in: $OUT/media/wp-content/uploads/"
echo "Testi in:       $OUT/json/"
