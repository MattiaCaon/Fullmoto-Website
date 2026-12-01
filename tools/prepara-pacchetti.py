#!/usr/bin/env python3
"""Prepara i pacchetti per mettere online i due siti su register.it (hosting cPanel).

Uso (dalla cartella fullmoto-sito, con i container di entrambi i progetti avviati):
    python3 -I tools/prepara-pacchetti.py [--sito https://www.fullmoto.it] [--squadra https://squadracorse.fullmoto.it]
                                          [--uscita ../consegna/pacchetti-register]

Per ogni sito crea nella cartella di uscita:
  database-<sito>.sql            database con indirizzi definitivi, visibile ai motori di ricerca,
                                 amministratore rinominato con una password nuova (vedi CREDENZIALI.txt)
  1-wordpress-<sito>.zip         WordPress, tema, traduzioni, wp-config.php (da completare) e .htaccess
  2-foto-<sito>-N.zip            le foto (wp-content/uploads), divise in zip da ~200 MB
più LEGGIMI.txt (istruzioni passo passo) e CREDENZIALI.txt (da conservare e non condividere).

Il database locale viene modificato solo per il tempo dell'esportazione e poi ripristinato da una copia.
"""
import argparse
import datetime
import os
import secrets
import shutil
import string
import subprocess
import sys
import tarfile
import tempfile
import zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
SITO = os.path.dirname(HERE)
SQUADRA = os.path.join(os.path.dirname(SITO), 'fullmoto-squadracorse')
MAX_ZIP = 200 * 1024 * 1024


def siti(url_sito, url_squadra):
    return [
        dict(nome='fullmoto', progetto=SITO, locale='http://localhost:8080', url=url_sito, altro_locale='http://localhost:8082',
             altro_url=url_squadra, tema='fullmoto', prefix='fm_', admin='fullmoto-admin', email='info@fullmoto.it', www=True),
        dict(nome='squadracorse', progetto=SQUADRA, locale='http://localhost:8082', url=url_squadra, altro_locale='http://localhost:8080',
             altro_url=url_sito, tema='fullmoto-sc', prefix='fmsc_', admin='squadracorse-admin', email='fullmotoracingteam@gmail.com', www=False),
    ]


def dc(s, *args, stdin=None, capture=True):
    """docker compose nel progetto del sito."""
    cmd = ['docker', 'compose', *args]
    r = subprocess.run(cmd, cwd=s['progetto'], input=stdin, capture_output=capture)
    if r.returncode != 0:
        sys.exit(f"errore: {' '.join(cmd)}\n{r.stderr.decode(errors='replace')[-2000:]}")
    return r.stdout


def wp(s, *args, stdin=None):
    return dc(s, 'run', '--rm', '-T', 'wpcli', *args, stdin=stdin)


def password(n=20):
    alfabeto = string.ascii_letters + string.digits + '-_.!@#%+='
    return ''.join(secrets.choice(alfabeto) for _ in range(n))


def esporta_db(s, out_sql, backup_sql, pwd):
    backup = wp(s, 'db', 'export', '-', '--add-drop-table')
    with open(backup_sql, 'wb') as f:
        f.write(backup)
    try:
        for a, b in ((s['locale'], s['url']), (s['altro_locale'], s['altro_url'])):
            wp(s, 'search-replace', a, b, '--all-tables-with-prefix', '--quiet')
        wp(s, 'option', 'update', 'blog_public', '1')
        wp(s, 'option', 'update', 'fm_sister_url', s['altro_url'].rstrip('/') + '/')
        wp(s, 'option', 'update', 'admin_email', s['email'])
        wp(s, 'user', 'update', 'admin', f'--user_pass={pwd}', f"--user_email={s['email']}", '--skip-email')
        wp(s, 'db', 'query', f"UPDATE {s['prefix']}users SET user_login='{s['admin']}' WHERE user_login='admin'")
        wp(s, 'transient', 'delete', '--all')
        dump = wp(s, 'db', 'export', '-', '--add-drop-table').decode('utf-8')
    finally:
        wp(s, 'db', 'import', '-', stdin=backup)   # il sito locale torna com'era
    # le prime righe dei dump di MariaDB 11 ("sandbox mode") non si importano su MySQL/MariaDB più vecchi
    righe = [r for r in dump.splitlines(True) if 'enable the sandbox mode' not in r]
    dump = ''.join(righe).replace('utf8mb4_uca1400_ai_ci', 'utf8mb4_unicode_520_ci')
    assert s['locale'] not in dump, 'indirizzi locali rimasti nel database'
    with open(out_sql, 'w', encoding='utf-8') as f:
        f.write(dump)
    home = wp(s, 'option', 'get', 'home').decode().strip()
    assert home == s['locale'], f'ripristino del database locale non riuscito ({home})'


def wp_config(s):
    sale = '\n'.join(
        f"define( '{k}', '{''.join(secrets.choice(string.ascii_letters + string.digits + '!@#%^&*()-_[]{{}}<>~+=,.;:/?|') for _ in range(64))}' );"
        for k in ('AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'))
    return f"""<?php
/**
 * Configurazione di {s['nome']} ({s['url']}).
 * DA COMPLETARE: nome del database, utente e password creati in cPanel → Database MySQL.
 * I due siti possono usare lo stesso database: le tabelle hanno prefissi diversi (fm_ e fmsc_).
 */
define( 'DB_NAME', 'INSERISCI_NOME_DATABASE' );
define( 'DB_USER', 'INSERISCI_UTENTE_DATABASE' );
define( 'DB_PASSWORD', 'INSERISCI_PASSWORD_DATABASE' );
define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

{sale}

$table_prefix = '{s['prefix']}';

// dietro un proxy (nginx davanti ad Apache) WordPress deve sapere che la richiesta è in https
if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {{
	$_SERVER['HTTPS'] = 'on';
}}

define( 'WP_ENVIRONMENT_TYPE', 'production' );
define( 'WP_DEBUG', false );
define( 'DISALLOW_FILE_EDIT', true );   // niente modifica dei file di tema e plugin dalla bacheca
define( 'FORCE_SSL_ADMIN', true );
define( 'WP_POST_REVISIONS', 20 );

if ( ! defined( 'ABSPATH' ) ) {{
	define( 'ABSPATH', __DIR__ . '/' );
}}
require_once ABSPATH . 'wp-settings.php';
"""


def htaccess(s):
    host = s['url'].split('://', 1)[1].strip('/')
    canon = f"""# Una sola versione del sito: https://{host}/ (redirect 301 da http e{' da fullmoto.it senza www' if s['www'] else ''})
# (con i server dietro un proxy, come register.it, l'https si riconosce da X-Forwarded-Proto: niente redirect infiniti)
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteCond %{{HTTP_HOST}} !^{host.replace('.', r'\.')}$ [NC]
RewriteRule ^ https://{host}%{{REQUEST_URI}} [L,R=301]
RewriteCond %{{HTTP:X-Forwarded-Proto}} !https
RewriteCond %{{HTTPS}} !=on
RewriteRule ^ https://{host}%{{REQUEST_URI}} [L,R=301]
</IfModule>

"""
    return canon + """# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress

# niente elenco dei file nelle cartelle
Options -Indexes
"""


def aggiungi(z, src, arc):
    comp = zipfile.ZIP_STORED if arc.lower().endswith(('.jpg', '.jpeg', '.png', '.webp', '.gif', '.zip', '.woff2', '.mo')) else zipfile.ZIP_DEFLATED
    z.write(src, arc, compress_type=comp)


def pacchetto_file(s, uscita):
    tmp = tempfile.mkdtemp(prefix='fm-pacchetto-')
    try:
        # 1) WordPress (dal container), senza wp-content e senza la configurazione di Docker
        tar = dc(s, 'exec', '-T', 'wordpress', 'tar', '-C', '/var/www/html', '-cf', '-',
                 '--exclude=./wp-content', '--exclude=./wp-config.php', '--exclude=./wp-config-docker.php', '--exclude=./.htaccess', '.')
        tpath = os.path.join(tmp, 'core.tar')
        with open(tpath, 'wb') as f:
            f.write(tar)
        core = os.path.join(tmp, 'core')
        with tarfile.open(tpath) as t:
            t.extractall(core, filter='data')
        z1 = os.path.join(uscita, f"1-wordpress-{s['nome']}.zip")
        wc = os.path.join(s['progetto'], 'wp-content')
        with zipfile.ZipFile(z1, 'w') as z:
            for dp, _, fs in os.walk(core):
                for f in fs:
                    p = os.path.join(dp, f)
                    aggiungi(z, p, os.path.relpath(p, core))
            z.writestr('wp-config.php', wp_config(s))
            z.writestr('.htaccess', htaccess(s))
            z.write(os.path.join(wc, 'index.php'), 'wp-content/index.php')
            for sub in ('languages', 'plugins', 'themes/twentytwentyfive'):
                base = os.path.join(wc, sub)
                for dp, _, fs in os.walk(base):
                    for f in fs:
                        p = os.path.join(dp, f)
                        aggiungi(z, p, 'wp-content/' + os.path.relpath(p, wc))
            tema = os.path.join(s['progetto'], 'theme', s['tema'])   # sorgente del tema nel progetto
            for dp, dn, fs in os.walk(tema):
                dn[:] = [d for d in dn if d not in ('__pycache__', '.git')]
                for f in fs:
                    p = os.path.join(dp, f)
                    aggiungi(z, p, f"wp-content/themes/{s['tema']}/" + os.path.relpath(p, tema))
            z.writestr('wp-content/themes/index.php', '<?php\n// Silence is golden.\n')
        # 2) foto, in zip da ~200 MB (cartelle anno/mese intere)
        up = os.path.join(wc, 'uploads')
        gruppi, cur, size = [], [], 0
        for anno in sorted(os.listdir(up)):
            for mese in sorted(os.listdir(os.path.join(up, anno))) if os.path.isdir(os.path.join(up, anno)) else ['']:
                d = os.path.join(up, anno, mese) if mese else os.path.join(up, anno)
                dsize = sum(os.path.getsize(os.path.join(dp, f)) for dp, _, fs in os.walk(d) for f in fs) if os.path.isdir(d) else os.path.getsize(d)
                if cur and size + dsize > MAX_ZIP:
                    gruppi.append(cur)
                    cur, size = [], 0
                cur.append(d)
                size += dsize
        if cur:
            gruppi.append(cur)
        zips = []
        for i, g in enumerate(gruppi, 1):
            zp = os.path.join(uscita, f"2-foto-{s['nome']}-{i}.zip")
            with zipfile.ZipFile(zp, 'w') as z:
                for d in g:
                    if os.path.isfile(d):
                        aggiungi(z, d, 'wp-content/' + os.path.relpath(d, wc))
                        continue
                    for dp, _, fs in os.walk(d):
                        for f in fs:
                            p = os.path.join(dp, f)
                            aggiungi(z, p, 'wp-content/' + os.path.relpath(p, wc))
            zips.append(zp)
        return z1, zips
    finally:
        shutil.rmtree(tmp, ignore_errors=True)


def mb(p):
    return f'{os.path.getsize(p) / 1e6:.0f} MB'


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--sito', default='https://www.fullmoto.it')
    ap.add_argument('--squadra', default='https://squadracorse.fullmoto.it')
    ap.add_argument('--uscita', default=os.path.join(os.path.dirname(SITO), 'consegna', 'pacchetti-register'))
    a = ap.parse_args()
    uscita = os.path.abspath(a.uscita)
    os.makedirs(os.path.join(uscita, '_copia-db-locale'), exist_ok=True)
    cred, elenco = [], []
    for s in siti(a.sito.rstrip('/'), a.squadra.rstrip('/')):
        print(f"== {s['nome']} → {s['url']}")
        pwd = password()
        sql = os.path.join(uscita, f"database-{s['nome']}.sql")
        esporta_db(s, sql, os.path.join(uscita, '_copia-db-locale', f"{s['nome']}-locale.sql"), pwd)
        z1, zf = pacchetto_file(s, uscita)
        cred.append(f"{s['url']}/wp-admin/\n  utente:   {s['admin']}\n  password: {pwd}\n  e-mail:   {s['email']}\n")
        elenco.append((s, sql, z1, zf))
        print('  ', os.path.basename(sql), mb(sql), '·', os.path.basename(z1), mb(z1), '·', ', '.join(f'{os.path.basename(z)} {mb(z)}' for z in zf))
    with open(os.path.join(uscita, 'CREDENZIALI.txt'), 'w') as f:
        f.write('Accesso alla bacheca dei siti online (password nuove, diverse da quelle locali).\n'
                'Conservale in un posto sicuro e non condividere questo file. Dopo il primo accesso puoi\n'
                'cambiare la password da Utenti → Profilo e creare un utente personale per chi aggiorna il sito.\n\n'
                + '\n'.join(cred))
    os.chmod(os.path.join(uscita, 'CREDENZIALI.txt'), 0o600)
    with open(os.path.join(uscita, 'LEGGIMI.txt'), 'w') as f:
        f.write(leggimi(elenco, a.sito.rstrip('/'), a.squadra.rstrip('/')))
    print('pacchetti in', uscita)


def leggimi(elenco, url_sito, url_squadra):
    host_sq = url_squadra.split('://', 1)[1]
    def files(s, sql, z1, zf):
        return f"   - {os.path.basename(sql)}\n   - {os.path.basename(z1)}\n" + ''.join(f'   - {os.path.basename(z)}\n' for z in zf)
    return f"""MESSA ONLINE SU REGISTER.IT (cPanel) — preparato il {datetime.date.today():%d/%m/%Y}

Indirizzi: {url_sito}  e  {url_squadra}
Requisiti dell'hosting: PHP 8.2 o 8.3, un database MySQL/MariaDB, circa 1 GB di spazio, certificato SSL.

File
 fullmoto.it:
{files(*elenco[0])} squadra corse:
{files(*elenco[1])} CREDENZIALI.txt   accesso alla bacheca dei due siti (non condividere)
 _copia-db-locale/ copia dei database locali, solo per sicurezza (non va caricata)

0. PRIMA DI TUTTO: copia di sicurezza del vecchio sito
   cPanel → Backup → "Scarica un backup completo" (o almeno la cartella public_html e il database).

1. PHP
   cPanel → "Seleziona versione PHP" (o MultiPHP Manager): scegli 8.3 (o 8.2) per il dominio.

2. Database (uno solo per entrambi i siti)
   cPanel → Database MySQL: crea un database e un utente, assegna l'utente al database con
   "Tutti i privilegi". Annota nome del database, utente e password.
   cPanel → phpMyAdmin: seleziona il database → Importa → database-fullmoto.sql, poi di nuovo
   Importa → database-squadracorse.sql (le tabelle hanno prefissi diversi: fm_ e fmsc_).

3. File di fullmoto.it (cartella public_html)
   cPanel → Gestione file → public_html: sposta i file del vecchio sito in una cartella di riserva
   (es. "vecchio-sito", fuori da public_html) oppure eliminali dopo il backup.
   Carica in public_html 1-wordpress-fullmoto.zip e i file 2-foto-fullmoto-*.zip, poi per ognuno
   tasto destro → Estrai (nella stessa cartella public_html). Elimina gli zip dopo l'estrazione.
   Modifica public_html/wp-config.php: al posto di INSERISCI_... metti nome del database, utente e password.
   (Se l'upload dal browser non va per la dimensione, carica gli zip via FTP con FileZilla.)

4. Squadra corse ({host_sq})
   cPanel → Domini (o Sottodomini): crea {host_sq} e annota la sua cartella (es. public_html/squadracorse
   o {host_sq}). Ripeti il punto 3 in quella cartella con i file *-squadracorse*, stesso database.
   Attiva il certificato SSL per il sottodominio (cPanel → SSL/TLS Status → AutoSSL).

5. Primo accesso e controlli
   - Apri {url_sito}/wp-admin/ con le credenziali di CREDENZIALI.txt (e poi la squadra).
   - Impostazioni → Permalink → "Salva le modifiche" (rigenera le regole degli indirizzi).
   - Impostazioni → Lettura: "Scoraggia i motori di ricerca" deve essere SENZA spunta (già impostato).
   - Prova qualche vecchio indirizzo: {url_sito}/index.php/chi-siamo/ deve aprire la pagina Chi siamo.
     Verifica completa dal computer del progetto: tools/verifica-redirect.sh {url_sito}
   - Google Search Console: invia la sitemap {url_sito}/wp-sitemap.xml (e {url_squadra}/wp-sitemap.xml).

Se qualcosa va storto: rimetti i file del vecchio sito in public_html (il vecchio database non viene toccato,
il nuovo usa tabelle con un altro prefisso).
"""


if __name__ == '__main__':
    main()
