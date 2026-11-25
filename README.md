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
docker compose run --rm wpcli eval-file /tools/import-media.php   # foto → Libreria Media
docker compose run --rm wpcli eval-file /tools/build-site.php     # pagine, menu, news
```

Entrambi gli script si possono rilanciare: aggiornano, non duplicano.

- `import-media.php` copia le foto mantenendo i percorsi `uploads/AAAA/MM/` e riporta
  titolo/data/alt originali. Salta le immagini demo del vecchio tema e i `.bmp`
  (duplicati di un `.jpg`).
- `build-site.php` crea le pagine da `tools/content/pages/*.html` (titoli, estratti e
  immagini in evidenza in `tools/content/pages.json`), il menu e importa le 83 news
  ripulite (titoli riscritti in `tools/content/post-titles.json`).
  **Attenzione:** rilanciandolo sovrascrive le pagine con i file in `tools/content/`;
  dopo aver iniziato a modificarle dall'editor di WordPress non rilanciarlo più
  (o riporta prima le modifiche nei file).

## Struttura

| Cartella | Cosa c'è |
|---|---|
| `theme/fullmoto/` | Tema figlio di Twenty Twenty-Five: colori, font, header, footer, template, SEO e sicurezza (`functions.php`) |
| `tools/` | Script di import/costruzione e contenuti delle pagine |
| `old-site/` | Copia del vecchio sito (sola lettura) |
| `wp-content/` | Upload, plugin e temi di WordPress (gestita dal container) |

## Sito gemello: Fullmoto Squadra Corse

Il sito della squadra è in `../fullmoto-squadracorse` (<http://localhost:8082>). I link tra i due
siti leggono l'opzione `fm_sister_url` (qui vale `http://localhost:8082/`); in produzione:
`docker compose run --rm wpcli option update fm_sister_url https://<dominio-squadra-corse>/`.
Dettagli nel README di quel progetto.

## 4. Pubblicazione (quando il sito è pronto)

1. Attiva l'hosting WordPress sul pannello Register.it **senza ancora cambiare il record A**
   (o, se lo cambia da solo, rimetti `185.2.4.147` finché non sei pronto).
2. Esporta il sito locale con un plugin di migrazione (es. *All-in-One WP Migration*
   o *Duplicator*) e importalo sul nuovo hosting.
3. Prova il nuovo hosting prima del cambio aggiungendo in `/etc/hosts`:
   `<IP-nuovo-hosting>  fullmoto.it www.fullmoto.it` → vedi il sito nuovo solo tu.
4. Tutto ok → cambia il record A sul pannello DNS, togli la riga da `/etc/hosts`.

### Prima di andare online

- [ ] Inserire la **partita IVA** nel footer (`theme/fullmoto/parts/footer.html`) e nella privacy
- [ ] Completare e far verificare la pagina **Privacy e cookie**
- [ ] Verificare orari, telefoni ed e-mail (presi dal vecchio sito)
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
| Backup DB | `docker compose exec db mariadb-dump -ufullmoto -plocale-fullmoto-2026 fullmoto > backup.sql` |
