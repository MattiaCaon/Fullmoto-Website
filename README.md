# Nuovo sito fullmoto.it — ambiente locale

Tutto gira in Docker: sull'host serve solo `docker` + `docker compose`.

## 1. Recupera foto e testi dal vecchio sito

```bash
chmod +x scarica-vecchio-sito.sh
./scarica-vecchio-sito.sh
```

- Foto originali → `old-site/media/wp-content/uploads/AAAA/MM/...`
- Testi di pagine/articoli → `old-site/json/*.json`

Il vecchio sito resta online e intatto: lo script legge solo pagine pubbliche.

## 2. Avvia WordPress in locale

```bash
cp .env.example .env    # poi metti password casuali
mkdir -p wp-content
docker compose up -d
```

Apri <http://localhost:8080> — admin: <http://localhost:8080/wp-admin> (utente `admin`, password `admin`, solo locale).

Installazione da zero (se riparti con `down -v`):

```bash
docker compose run --rm wpcli core install --url=http://localhost:8080 --title=Fullmoto \
  --admin_user=admin --admin_password=admin --admin_email=admin@fullmoto.local --skip-email
docker compose run --rm wpcli language core install it_IT --activate
docker compose run --rm wpcli rewrite structure '/%postname%/'
docker compose run --rm wpcli theme activate fullmoto
```

Strumenti extra (WP-CLI e phpMyAdmin su <http://localhost:8081>):

```bash
docker compose --profile tools up -d phpmyadmin
docker compose run --rm wpcli plugin list
```

## 3. Importa foto e costruisci il sito

```bash
python3 -I tools/genera-contenuti.py                                # rigenera alcune pagine (vedi sotto)
docker compose run --rm wpcli eval-file /tools/import-media.php     # foto → Libreria Media
docker compose run --rm wpcli eval-file /tools/import-foto-2026.php # 6 foto 2026 della squadra (dal progetto gemello)
docker compose run --rm wpcli eval-file /tools/import-catalogo.php  # catalogo moto nuove (solo la prima volta, vedi sotto)
docker compose run --rm wpcli eval-file /tools/build-site.php       # pagine, menu, logo, redirect news
```

Entrambi gli script si possono rilanciare: aggiornano, non duplicano.

- `import-media.php` copia le foto mantenendo i percorsi `uploads/AAAA/MM/` e riporta
  titolo/data/alt originali. Salta le immagini demo del vecchio tema e i `.bmp`
  (duplicati di un `.jpg`).
- `genera-contenuti.py` scrive home, moto nuove, officina, banco prova, chi siamo e squadra
  corse in `tools/content/pages/` (la home parte da `tools/content/home.tpl.html`). Le altre
  pagine in quella cartella sono scritte a mano.
- `build-site.php` crea le pagine da `tools/content/pages/*.html` (titoli, estratti e
  immagini in evidenza in `tools/content/pages.json`), il menu, logo e icona (dal tema).
- **News:** le 83 news del vecchio sito parlano tutte di corse e sono state spostate sul sito
  della squadra, con gli stessi indirizzi. Qui `build-site.php` le elimina e salva gli slug
  nell'opzione `fm_moved_to_sister`; il tema reindirizza (301) i vecchi link, `/news/` e
  `/category/...` al sito della squadra. Le foto restano nella libreria media.
- I testi evidenziati in giallo sono dati da confermare prima della messa online.
  **Attenzione:** rilanciandolo sovrascrive le pagine con i file in `tools/content/`;
  dopo aver iniziato a modificarle dall'editor di WordPress non rilanciarlo più
  (o riporta prima le modifiche nei file).

## Messa online su register.it senza perdere posizioni su Google

Il vecchio sito è su `https://www.fullmoto.it` (con www e https) e tutte le sue pagine hanno indirizzi
`/index.php/<pagina>/`. Il nuovo sito usa `/<pagina>/`: i vecchi indirizzi portano alla pagina nuova con
**un solo redirect 301** (WordPress per le pagine con lo stesso nome, il tema per quelle rinominate o
spostate: `fullmoto_legacy_redirect()` e il redirect delle news in `theme/fullmoto/functions.php`).
Le foto mantengono gli stessi indirizzi (`/wp-content/uploads/AAAA/MM/...`). L'elenco completo dei vecchi
indirizzi (123 tra pagine, news, categorie, archivi e indirizzi trovati su Google, più 814 foto) è in
`tools/content/vecchi-url.txt`.

**Prima di cambiare sito**

1. **Stesso indirizzo di prima:** in WordPress *Indirizzo WordPress* e *Indirizzo sito* =
   `https://www.fullmoto.it` (con www). Portando il database dal locale:
   `wp search-replace 'http://localhost:8080' 'https://www.fullmoto.it' --all-tables`.
2. **Una sola versione del dominio:** `http://` e `fullmoto.it` senza www devono portare con un 301 a
   `https://www.fullmoto.it/` (come oggi). Dal pannello register.it (HTTPS forzato e redirect al www) oppure
   in cima al `.htaccess`, prima del blocco di WordPress:

   ```apache
   RewriteEngine On
   RewriteCond %{HTTPS} off [OR]
   RewriteCond %{HTTP_HOST} !^www\.fullmoto\.it$ [NC]
   RewriteRule ^ https://www.fullmoto.it%{REQUEST_URI} [L,R=301]
   ```
3. **Visibile ai motori di ricerca:** *Impostazioni → Lettura → Visibilità per i motori di ricerca* senza
   spunta (opzione `blog_public` = 1). In locale è nascosto apposta: online, con la spunta, ogni pagina
   avrebbe il tag «noindex» e Google toglierebbe il sito dai risultati (il tema lo segnala in bacheca).
4. **Permalink** «Nome articolo» (`/%postname%/`), come in locale.
5. **Sito della squadra online prima o insieme:** 96 vecchi indirizzi (news, categorie, pagine racing)
   portano lì. Impostare `fm_sister_url` su entrambi i siti con il dominio definitivo e rendere visibile
   ai motori di ricerca anche quello.
6. Tenere una copia del vecchio sito finché la verifica qui sotto non è pulita.

**Subito dopo**

7. `tools/verifica-redirect.sh https://www.fullmoto.it` deve chiudere con `errori 0` e nessuna catena
   (controlla anche che l'hosting gestisca gli indirizzi `/index.php/...`).
8. **Google Search Console** (proprietà `fullmoto.it`, e una per il dominio della squadra): inviare la
   sitemap `https://www.fullmoto.it/wp-sitemap.xml`, controllare con *Controllo URL* la home e le pagine
   principali, e seguire il rapporto *Pagine* per 2–4 settimane. Non serve il «Cambio di indirizzo»: il
   dominio resta lo stesso. Un po' di movimento nelle posizioni nelle prime settimane è normale.
9. **Scheda Google Business Profile:** il link al sito resta `https://www.fullmoto.it/`.

Titoli per Google: ogni pagina ha un titolo con le parole che si cercano e la zona (es. «Preparazione
motori moto a Varese – Fullmoto Cassano Magnago»), nel campo `seo_title` di `tools/content/pages.json`.

## Foto del sito (dalla bacheca)

Menu **Foto del sito**: tutte le foto delle pagine, pagina per pagina e sezione per sezione (immagini,
gallerie, foto di sfondo, immagine in evidenza), più logo e icona del sito. Clic sulla foto o **Cambia foto**
→ si sceglie (o si carica) la foto nuova dalla libreria, si corregge il testo alternativo e si salva: cambia
solo quel punto della pagina. Ogni salvataggio crea una revisione (Modifica pagina → Revisioni per tornare
indietro). Codice: `theme/fullmoto/inc/foto.php` (uguale nel tema della squadra).
Le foto del catalogo moto si cambiano dalla scheda di ogni moto (Catalogo moto → Modifica).

**Originali eliminati:** `tools/rimuovi-originali.php` toglie gli originali a piena risoluzione delle foto che
WordPress ha ridimensionato o raddrizzato (`-scaled`, `-rotated`): il sito non li usa (–370 MB). Un vecchio
link a un originale porta alla copia usata (redirect nel tema). Dopo un nuovo `import-media.php` va rilanciato.

## Pacchetti per register.it e anteprima

```bash
python3 -I tools/prepara-pacchetti.py   # ../consegna/pacchetti-register: database, zip, LEGGIMI.txt, CREDENZIALI.txt
tools/anteprima.sh                      # ../consegna/anteprima-fullmoto-AAAA-MM-GG.zip: i due siti da aprire nel browser
```

`tools/anteprima.sh` è il comando unico per l'anteprima da condividere: fotografa i siti **come sono ora**
(pagine, foto, catalogo e modifiche fatte in bacheca), avvia da solo i container spenti, aspetta che i siti
rispondano, crea lo zip con la data nel nome e rispegne quello che ha acceso. Si può indicare un'altra
cartella di uscita: `tools/anteprima.sh ~/Scrivania`. Usa `tools/crea-anteprima.py`.

`prepara-pacchetti.py` (opzioni `--sito` e `--squadra` per gli indirizzi definitivi) esporta i due database con
gli indirizzi online, visibili ai motori di ricerca e con un amministratore nuovo (password casuale in
`CREDENZIALI.txt`), poi ripristina i database locali. Gli zip contengono WordPress, tema, traduzioni,
`wp-config.php` da completare con i dati del database e `.htaccess` (https, www, redirect); le foto sono in zip
da ~200 MB. Istruzioni passo passo per cPanel in `LEGGIMI.txt`. La cartella `consegna/` è fuori da git
(contiene le credenziali): non va condivisa, tranne l'anteprima.

`crea-anteprima.py` visita tutte le pagine dei due siti locali e le salva come file statici con link relativi:
si estrae lo zip e si apre `APRI-QUI.html` (nessun server, nessuna connessione). Nell'anteprima le foto delle
gallerie si aprono in una nuova scheda invece che nel riquadro ingrandito.

## Catalogo moto nuove (Fantic e QJMotor)

La pagina **Moto nuove** mostra il catalogo con lo shortcode `[fm_catalogo]`: una sezione apribile per
anno (ora **Gamma 2027**, aperta, solo Fantic, e **Gamma 2026**, Fantic e QJMotor), le moto divise per marca
e categoria come nei listini, e per ognuna il bollino **In sede / Su ordinazione / In arrivo**. Non ci sono prezzi.
Motocross ed enduro non sono mostrati: le 13 Fantic 2026 «Enduro» e «Fantic Racing» sono nascoste (bozze, si
riattivano con la spunta «Visibile» in Panoramica) e nel 2027 non sono state inserite Motocross, Enduro e Trail.

**Aggiornare il catalogo (dalla bacheca, senza toccare i file):** menu **Catalogo moto**.

- **Panoramica e disponibilità**: tutte le moto in una tabella. Cambi disponibilità, visibilità sul
  sito, anno, ordine e nota pubblica (es. «MY 2024, km 0»), poi un solo **Salva modifiche**.
  Lì si scelgono anche gli **anni mostrati sul sito** (es. `2027, 2026` quando arriverà il listino 2027).
- **Modifica** (o **Aggiungi moto**): nome, marca, categoria, cilindrata, motore, patente, colori,
  link alla scheda ufficiale, novità e la foto (riquadro «Foto della moto»). Il campo «Da verificare»
  è un promemoria: finché è compilato, sul sito compare evidenziato in giallo.
- **Tutte le moto**: l'elenco classico, con le azioni di gruppo «Segna In sede / Su ordinazione / In arrivo».

Dati iniziali: `tools/content/catalogo.json`, trascritto dai listini al pubblico Fantic (aggiornato al
05/11/2026, 31 versioni) e QJMotor (in vigore dal 01/11/2026, 26 versioni) fotografati in concessionaria.
Disponibilità iniziale: le QJMotor evidenziate sul listino e le Fantic in pronta consegna su Moto.it.
Le foto sono quelle ufficiali di fantic.com e qjmotoritaly.com (`tools/content/catalogo-foto/`, create
con `python3 -I tools/prepara-foto-catalogo.py`); 7 novità non hanno ancora una foto ufficiale e mostrano
il logo del marchio. **Gamma 2027** (14 moto, slug `fantic-2027-…`): modelli e foto dal PDF «Fantic 2027
Model Range» (foto estratte dal PDF, `foto_fonte` lo indica); cilindrata, patente, colori e link sono quelli
del modello 2026 equivalente, tutte «Su ordinazione». Nel JSON `"visibile": false` = moto nascosta (bozza).
`import-catalogo.php` si può rilanciare: aggiunge le moto nuove del file e completa
solo i campi vuoti, senza toccare quello che è stato cambiato in bacheca (`… import-catalogo.php reset`
riporta tutto come nel file).

## Struttura

| Cartella | Cosa c'è |
|---|---|
| `theme/fullmoto/` | Tema figlio di Twenty Twenty-Five: colori, font, header, footer, template, SEO e sicurezza (`functions.php`). Logo: `assets/logo-fullmoto.png` (logo ovale Fullmoto) |
| `tools/` | Script di import/costruzione e contenuti delle pagine |
| `old-site/` | Copia del vecchio sito (sola lettura) |
| `wp-content/` | Upload, plugin e temi di WordPress (gestita dal container) |

## Sito gemello: Fullmoto Squadra Corse

Il sito della squadra è in `../fullmoto-squadracorse` (<http://localhost:8082>). I link tra i due
siti leggono l'opzione `fm_sister_url` (qui vale `http://localhost:8082/`); in produzione:
`docker compose run --rm wpcli option update fm_sister_url https://<dominio-squadra-corse>/`.
Dettagli nel README di quel progetto.

Tutto quello che riguarda la squadra (palmarès, collaborazioni 1999–2016, gallerie racing, news) sta
solo sul sito della squadra: qui le pagine `squadra-corse`, `collaborazioni-racing` e `galleria-racing`
vengono eliminate da `build-site.php` e il tema reindirizza i vecchi indirizzi (opzione `fm_moved_pages`).
Da dicembre 2026 sono state tolte anche «Assistenza in pista», «I nostri clienti in pista» e «Rassegna stampa»:
`build-site.php` le elimina e il tema reindirizza i vecchi indirizzi a Officina e Chi siamo (`fullmoto_legacy_redirect()`).

## 4. Pubblicazione (quando il sito è pronto)

1. Attiva l'hosting WordPress sul pannello Register.it **senza ancora cambiare il record A**
   (o, se lo cambia da solo, rimetti `185.2.4.147` finché non sei pronto).
2. Esporta il sito locale con un plugin di migrazione (es. *All-in-One WP Migration*
   o *Duplicator*) e importalo sul nuovo hosting.
3. Prova il nuovo hosting prima del cambio aggiungendo in `/etc/hosts`:
   `<IP-nuovo-hosting>  fullmoto.it www.fullmoto.it` → vedi il sito nuovo solo tu.
4. Tutto ok → cambia il record A sul pannello DNS, togli la riga da `/etc/hosts`.

### Prima di andare online

- [ ] Completare e far verificare la pagina **Privacy e cookie**
- [ ] Verificare orari, telefoni ed e-mail (presi dal vecchio sito)
- [ ] Confermare i modelli Fantic e QJMotor in listino (pagina Moto nuove) e i passaggi «Come lavoriamo»
      in Officina e Banco prova (evidenziati in giallo)
- [ ] Logo: c'è solo la versione 316 px del vecchio sito; se esiste un originale vettoriale, sostituire
      `theme/fullmoto/assets/logo-fullmoto.png` e rilanciare `build-site.php`
- [ ] Se si vorranno news della concessionaria (eventi, novità Fantic/QJMotor), ricreare la pagina News
      e togliere il redirect di `/news/` in `functions.php`
- [ ] Cambiare utente e password admin (non `admin`/`admin`!)
- [ ] *Impostazioni → Lettura*: togliere la spunta "Scoraggia i motori di ricerca"
- [ ] Non copiare `WP_DEVELOPMENT_MODE` in produzione (serve solo in locale)
- [ ] Bloccare `xmlrpc.php` anche dal server (`.htaccess`) e attivare HTTPS
- [ ] Facoltativo: plugin SEO (Yoast/Rank Math) — il tema disattiva da solo i suoi meta tag

**Non toccare i record MX, TXT (SPF/DMARC) e `_domainkey`**: sono la posta.

## Comandi utili

| Cosa | Comando |
|---|---|
| Fermare | `docker compose down` |
| Ripartire da zero | `docker compose down -v && sudo rm -rf wp-content/*` |
| Log | `docker compose logs -f wordpress` |
| Backup DB | `docker compose exec db sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' > backup.sql` |
