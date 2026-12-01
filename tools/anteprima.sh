#!/bin/sh
# Crea lo zip dell'anteprima offline dei due siti (fullmoto.it e squadra corse) dallo stato attuale:
# pagine, foto e modifiche fatte in bacheca, così come sono ora nei siti locali.
#
# Uso:  tools/anteprima.sh [cartella-di-uscita]        (predefinita: ../consegna)
# Esito: <uscita>/anteprima-fullmoto-AAAA-MM-GG.zip — si estrae e si apre APRI-QUI.html, senza server.
#
# Se i container dei siti sono spenti li avvia, aspetta che rispondano e alla fine li rispegne.
set -eu
SITO=$(cd "$(dirname "$0")/.." && pwd)
SQUADRA=$(cd "$SITO/../fullmoto-squadracorse" && pwd)
OUT=$(mkdir -p "${1:-$SITO/../consegna}" && cd "${1:-$SITO/../consegna}" && pwd)
AVVIATI=""

spegni() {   # rispegne solo i servizi avviati da questo script (progetto:servizio)
	for x in $AVVIATI; do
		d=${x%:*}; svc=${x##*:}
		echo "spengo $svc di $(basename "$d")"
		(cd "$d" && docker compose stop "$svc" >/dev/null 2>&1) || true
	done
}
trap spegni EXIT

for d in "$SITO" "$SQUADRA"; do
	for svc in db wordpress; do
		if [ -z "$(cd "$d" && docker compose ps -q --status running "$svc" 2>/dev/null)" ]; then
			echo "avvio $svc di $(basename "$d")…"
			(cd "$d" && docker compose up -d "$svc" >/dev/null 2>&1)
			AVVIATI="$AVVIATI $d:$svc"
		fi
	done
done

for porta in 8080 8082; do
	i=0
	until [ "$(curl -s -o /dev/null -w '%{http_code}' "http://localhost:$porta/")" = 200 ]; do
		i=$((i + 1))
		if [ "$i" -gt 60 ]; then
			echo "errore: http://localhost:$porta/ non risponde dopo 2 minuti" >&2
			exit 1
		fi
		sleep 2
	done
done

python3 -I "$SITO/tools/crea-anteprima.py" --uscita "$OUT"
ZIP="$OUT/anteprima-fullmoto-$(date +%Y-%m-%d).zip"
mv -f "$OUT/anteprima-fullmoto.zip" "$ZIP"
echo "pronto: $ZIP ($(du -h "$ZIP" | cut -f1))"
