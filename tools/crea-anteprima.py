#!/usr/bin/env python3
"""Crea un'anteprima statica dei due siti, da aprire nel browser senza server (doppio clic su APRI-QUI.html).

Uso (dalla cartella fullmoto-sito, con i container di entrambi i progetti avviati):
    python3 -I tools/crea-anteprima.py [--uscita ../consegna]

Visita tutte le pagine raggiungibili dei due siti locali (localhost:8080 e :8082), salva HTML, fogli di stile,
script, font e foto, e riscrive i link in percorsi relativi: anteprima-fullmoto/fullmoto/... e .../squadracorse/...
Poi crea anteprima-fullmoto.zip. Adattamenti necessari per i file aperti dal disco (file://):
  - i font vanno in un unico foglio di stile con i dati incorporati (i browser bloccano i font "da file");
  - gli script "module" di WordPress (menu mobile, lightbox) non funzionano da file: vengono tolti e il menu
    mobile è sostituito da un piccolo script equivalente; le foto delle gallerie si aprono in una nuova scheda;
  - srcset viene tolto: ogni foto usa la misura scelta da WordPress per quella posizione.
"""
import argparse
import base64
import collections
import datetime
import os
import posixpath
import re
import shutil
import sys
import urllib.error
import urllib.parse
import urllib.request
import zipfile

SITI = {'fullmoto': 'http://localhost:8080', 'squadracorse': 'http://localhost:8082'}
NOMI = {'fullmoto': 'Fullmoto – concessionaria e officina', 'squadracorse': 'Fullmoto Squadra Corse'}
ESCLUSI = re.compile(r'/(wp-admin|wp-login\.php|wp-json|xmlrpc\.php|feed|comments/feed|wp-sitemap)|[?&](s|p|replytocom|share)=|/embed/?$')
UA = {'User-Agent': 'fullmoto-anteprima'}

MENU_JS = """<script>/* anteprima: menu mobile senza gli script "module" di WordPress */
document.querySelectorAll('.wp-block-navigation__responsive-container-open').forEach(function(b){
 var nav=b.closest('nav'),c=nav&&nav.querySelector('.wp-block-navigation__responsive-container');if(!c){return;}
 b.addEventListener('click',function(){c.classList.add('is-menu-open','has-modal-open');document.documentElement.classList.add('has-modal-open');});
 var x=c.querySelector('.wp-block-navigation__responsive-container-close');
 if(x){x.addEventListener('click',function(){c.classList.remove('is-menu-open','has-modal-open');document.documentElement.classList.remove('has-modal-open');});}
});
document.querySelectorAll('.wp-lightbox-container img').forEach(function(i){i.style.cursor='zoom-in';i.addEventListener('click',function(){window.open(i.currentSrc||i.src,'_blank');});});
document.querySelectorAll('.wp-lightbox-container button').forEach(function(b){b.remove();});
</script>"""


def sito_di(url):
    """(sito, percorso) se l'indirizzo è di uno dei due siti locali, altrimenti None."""
    u = urllib.parse.urlsplit(url)
    for nome, base in SITI.items():
        b = urllib.parse.urlsplit(base)
        if u.scheme in ('http', 'https') and u.netloc == b.netloc:
            return nome, u.path or '/'
    return None


def file_locale(nome, path):
    """Percorso del file nell'anteprima (relativo alla radice)."""
    p = urllib.parse.unquote(path)
    if p.endswith('/') or not posixpath.splitext(p)[1]:
        p = p.rstrip('/') + '/index.html'
    return posixpath.normpath(nome + p)


class Anteprima:
    def __init__(self, root):
        self.root = root
        self.pagine = collections.deque()
        self.viste = set()
        self.alias = {}       # indirizzo → indirizzo finale (dopo i redirect)
        self.asset = {}       # url → file locale (o None se non scaricabile)
        self.font_css = {}    # sito → testo @font-face

    def fetch(self, url):
        u = urllib.parse.urlsplit(url)   # nomi di file con lettere accentate (es. passerò.jpg): percent-encoding
        url = u._replace(path=urllib.parse.quote(u.path, safe="/%:@!$&'()*+,;=-._~")).geturl()
        req = urllib.request.Request(url, headers=UA)
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                return r.geturl(), r.headers.get_content_type(), r.read()
        except urllib.error.HTTPError as e:
            return url, None, e.code
        except Exception:   # noqa: BLE001
            return url, None, None

    def scarica(self, url):
        url = urllib.parse.urldefrag(url)[0]
        if url in self.asset:
            return self.asset[url]
        s = sito_di(url)
        if not s:
            self.asset[url] = None
            return None
        final, ctype, data = self.fetch(url)
        if not isinstance(data, bytes):
            self.asset[url] = None
            return None
        dest = file_locale(*sito_di(final)) if sito_di(final) else None
        if not dest:
            self.asset[url] = None
            return None
        self.asset[url] = dest
        full = os.path.join(self.root, dest)
        os.makedirs(os.path.dirname(full), exist_ok=True)
        if ctype == 'text/css' or dest.endswith('.css'):
            data = self.css(data.decode('utf-8', 'replace'), final, dest).encode('utf-8')
        with open(full, 'wb') as f:
            f.write(data)
        return dest

    def rel(self, dest, da):
        r = posixpath.relpath(dest, posixpath.dirname(da))
        return urllib.parse.quote(r, safe='/._-~')

    def css(self, text, base, dest):
        def rep(m):
            u = m.group(2).strip()
            if u.startswith(('data:', '#')):
                return m.group(0)
            d = self.scarica(urllib.parse.urljoin(base, u))
            return f'url({m.group(1)}{self.rel(d, dest)}{m.group(1)})' if d else m.group(0)
        return re.sub(r'url\(\s*([\'"]?)([^\'")]+)\1\s*\)', rep, text)

    def link(self, url, da, base):
        """Riscrive un link (pagina o file) in percorso relativo, accodando le pagine da visitare."""
        if not url or url.startswith(('#', 'mailto:', 'tel:', 'javascript:', 'data:')):
            return url
        full = urllib.parse.urljoin(base, url)
        full, frag = urllib.parse.urldefrag(full)
        s = sito_di(full)
        if not s:
            return url
        if ESCLUSI.search(full):
            return url
        path = s[1]
        is_page = path.endswith('/') or not posixpath.splitext(path)[1] or path.endswith('.html')
        if is_page:
            full = urllib.parse.urlsplit(full)._replace(query='').geturl()
            full = self.alias.get(full, full)
            if full not in self.viste:
                self.viste.add(full)
                self.pagine.append(full)
            dest = file_locale(*sito_di(full))
        else:
            dest = self.scarica(full)
            if not dest:
                return url
        return self.rel(dest, da) + (('#' + frag) if frag else '')

    def pagina(self, url):
        final, ctype, data = self.fetch(url)
        if final != url:
            self.alias[url] = final
            if final in self.viste or not sito_di(final):
                return
            self.viste.add(final)
        if ctype != 'text/html' or not isinstance(data, bytes):
            return
        nome, path = sito_di(final)
        dest = file_locale(nome, path)
        html = data.decode('utf-8', 'replace')
        # script "module" e importmap: non funzionano da file://
        html = re.sub(r'<script[^>]*type="(importmap|module)"[^>]*>.*?</script>\s*', '', html, flags=re.S)
        html = re.sub(r'<link[^>]*rel="modulepreload"[^>]*>\s*', '', html)
        html = re.sub(r'<script[^>]*\bid="wp-script-module-data-[^"]*"[^>]*>.*?</script>\s*', '', html, flags=re.S)
        html = re.sub(r'<script type="speculationrules">.*?</script>\s*', '', html, flags=re.S)
        html = re.sub(r'<link rel="(https://api\.w\.org/|alternate|shortlink|EditURI)"[^>]*>\s*', '', html)
        html = re.sub(r"<link rel='(shortlink|https://api\.w\.org/)'[^>]*>\s*", '', html)
        # font: un foglio di stile con i font incorporati, uno per sito
        def fonts(m):
            if nome not in self.font_css:
                css = m.group(1)
                def emb(mm):
                    u = urllib.parse.urljoin(final, mm.group(2))
                    _, _, raw = self.fetch(u)
                    return f"url(data:font/woff2;base64,{base64.b64encode(raw).decode()})" if isinstance(raw, bytes) else mm.group(0)
                self.font_css[nome] = re.sub(r'url\(([\'"]?)([^\'")]+)\1\)', emb, css)
                fp = os.path.join(self.root, nome, 'anteprima-font.css')
                os.makedirs(os.path.dirname(fp), exist_ok=True)
                with open(fp, 'w') as f:
                    f.write(self.font_css[nome])
            return '<!--FM-FONT-->'
        html = re.sub(r'<style class="wp-fonts-local">(.*?)</style>', fonts, html, flags=re.S)
        html = re.sub(r'\s(srcset|sizes)="[^"]*"', '', html)
        # attributi con indirizzi
        html = re.sub(r'(\s(?:href|src|poster|data-src))=(["\'])(.*?)\2',
                      lambda m: f'{m.group(1)}={m.group(2)}{self.link(m.group(3), dest, final)}{m.group(2)}', html)
        html = re.sub(r'url\(\s*([\'"]?)(https?://localhost:80(?:80|82)/[^\'")]+)\1\s*\)',
                      lambda m: f'url({m.group(1)}{self.link(m.group(2), dest, final)}{m.group(1)})', html)
        html = re.sub(r'<style([^>]*)>(.*?)</style>', lambda m: f'<style{m.group(1)}>{self.css(m.group(2), final, dest)}</style>', html, flags=re.S)
        html = html.replace('<!--FM-FONT-->', f'<link rel="stylesheet" href="{self.rel(nome + "/anteprima-font.css", dest)}">')
        html = html.replace('</body>', MENU_JS + '\n</body>', 1)
        full = os.path.join(self.root, dest)
        os.makedirs(os.path.dirname(full), exist_ok=True)
        with open(full, 'w', encoding='utf-8') as f:
            f.write(html)

    def run(self):
        for nome, base in SITI.items():   # senza i siti locali avviati l'anteprima sarebbe vuota
            _, ctype, data = self.fetch(base + '/')
            if ctype != 'text/html':
                sys.exit(f'errore: il sito {nome} ({base}) non risponde: avvia i container (docker compose up -d)')
        for base in SITI.values():
            self.viste.add(base + '/')
            self.pagine.append(base + '/')
        n = 0
        while self.pagine:
            self.pagina(self.pagine.popleft())
            n += 1
            if n % 25 == 0:
                print(f'  {n} pagine…', flush=True)
        return n


def indice(root):
    righe = ''.join(f'<li><a href="{nome}/index.html"><strong>{titolo}</strong><span>{SITI[nome].replace("http://localhost:8080", "www.fullmoto.it").replace("http://localhost:8082", "squadracorse.fullmoto.it")}</span></a></li>'
                    for nome, titolo in NOMI.items())
    return f"""<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Anteprima dei siti Fullmoto</title><style>
body{{font-family:system-ui,sans-serif;background:#1b1c1e;color:#fff;margin:0;min-height:100vh;display:grid;place-items:center}}
main{{max-width:34rem;padding:2rem}}h1{{font-style:italic;text-transform:uppercase;margin:0 0 .3rem}}p{{color:#c9cad0;line-height:1.5}}
ul{{list-style:none;padding:0;display:grid;gap:1rem;margin:1.5rem 0}}a{{display:block;padding:1.1rem 1.3rem;border-radius:8px;background:#fff;color:#141414;text-decoration:none;border-left:6px solid #c8102e}}
a:hover{{background:#f3f3f1}}a span{{display:block;color:#5c5f66;font-size:.9rem;margin-top:.2rem}}small{{color:#9a9ba1}}
</style></head><body><main><h1>Anteprima Fullmoto</h1>
<p>Versione di prova dei due nuovi siti, aggiornata al {datetime.date.today():%d/%m/%Y}, da guardare nel browser: non serve internet né un programma.
I link tra le pagine e tra i due siti funzionano come online.</p><ul>{righe}</ul>
<small>Nell'anteprima non funzionano solo le parti che richiedono il server (bacheca, ricerca). Le foto delle gallerie si aprono in una nuova scheda.</small>
</main></body></html>"""


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--uscita', default=os.path.join(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))), 'consegna'))
    a = ap.parse_args()
    root = os.path.join(os.path.abspath(a.uscita), 'anteprima-fullmoto')
    if os.path.isdir(root):
        shutil.rmtree(root)
    os.makedirs(root)
    ap_ = Anteprima(root)
    n = ap_.run()
    with open(os.path.join(root, 'APRI-QUI.html'), 'w') as f:
        f.write(indice(root))
    zp = root + '.zip'
    with zipfile.ZipFile(zp, 'w') as z:
        for dp, _, fs in os.walk(root):
            for f in fs:
                p = os.path.join(dp, f)
                comp = zipfile.ZIP_STORED if f.lower().endswith(('.jpg', '.jpeg', '.png', '.webp', '.woff2', '.pdf')) else zipfile.ZIP_DEFLATED
                z.write(p, os.path.relpath(p, os.path.dirname(root)), compress_type=comp)
    files = sum(len(fs) for _, _, fs in os.walk(root))
    print(f'{n} pagine visitate, {files} file · {zp} ({os.path.getsize(zp) / 1e6:.0f} MB)')
    mancanti = [u for u, d in ap_.asset.items() if d is None and sito_di(u)]
    if mancanti:
        print('file non scaricati:', len(mancanti), mancanti[:10], file=sys.stderr)


if __name__ == '__main__':
    main()
