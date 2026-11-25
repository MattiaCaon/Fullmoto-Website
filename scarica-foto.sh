#!/bin/sh
# Scarica tutte le immagini del sito attuale www.fullmoto.it
# dentro ./foto-vecchio-sito, usando un container usa-e-getta.
set -eu

DEST="$(pwd)/foto-vecchio-sito"
mkdir -p "$DEST"

docker run --rm \
  -v "$DEST:/data" \
  -e HOST_UID="$(id -u)" -e HOST_GID="$(id -g)" \
  alpine:latest sh -c '
    apk add --no-cache wget >/dev/null
    wget --recursive --level=6 --no-clobber --no-parent \
         --wait=0.3 --random-wait -e robots=off \
         --domains=fullmoto.it,www.fullmoto.it \
         --accept=jpg,jpeg,png,gif,webp,svg,JPG,JPEG,PNG \
         --directory-prefix=/data \
         https://www.fullmoto.it/ || true
    chown -R "$HOST_UID:$HOST_GID" /data
  '

echo
echo "Immagini scaricate: $(find "$DEST" -type f | wc -l)"
echo "Solo originali (senza le miniature -300x200 ecc.):"
find "$DEST" -type f | grep -Ev -- '-[0-9]+x[0-9]+\.[a-zA-Z]+$' | wc -l
