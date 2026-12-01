#!/bin/sh
# Controlla che ogni indirizzo del vecchio sito porti a una pagina esistente, con al massimo un redirect.
# Uso:  tools/verifica-redirect.sh [https://www.fullmoto.it]   (senza argomento: sito locale)
# Esito: elenco dei problemi (404, catene di redirect) e un riepilogo; codice di uscita 1 se c'è qualche errore.
set -u
BASE=${1:-http://localhost:8080}
LIST=$(dirname "$0")/content/vecchi-url.txt
ok=0; bad=0; hops=0
while read -r p; do
	case "$p" in ''|'#'*) continue ;; esac
	r=$(curl -s -o /dev/null -L --max-redirs 5 -w '%{http_code} %{num_redirects} %{url_effective}' "$BASE$p")
	code=${r%% *}; n=$(echo "$r" | cut -d' ' -f2)
	if [ "$code" != 200 ]; then bad=$((bad + 1)); echo "ERRORE $r  <- $p"
	elif [ "$n" -gt 1 ]; then hops=$((hops + 1)); ok=$((ok + 1)); echo "CATENA $r  <- $p"
	else ok=$((ok + 1)); fi
done < "$LIST"
echo "OK $ok · errori $bad · catene di redirect $hops  ($BASE)"
[ "$bad" -eq 0 ]
