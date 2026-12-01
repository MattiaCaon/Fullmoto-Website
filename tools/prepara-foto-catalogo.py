#!/usr/bin/env python3
"""Scarica le foto ufficiali dei modelli del catalogo (fantic.com, qjmotoritaly.com) e ne salva una copia web.

Uso:  python3 -I tools/prepara-foto-catalogo.py [--forza]   (dalla cartella del progetto)

Legge tools/content/catalogo.json. Per ogni moto il campo "foto" è:
  - un indirizzo d'immagine (Fantic: https://www.fantic.com/Uploads/Veicoli/<hash>.jpg);
  - "og": l'immagine principale (og:image) della pagina ufficiale indicata in "link" (QJMotor);
  - vuoto: nessuna foto da scaricare (se c'è già il file, es. le foto 2027 estratte dal PDF «Fantic 2027
    Model Range», resta quello; altrimenti sul sito compare il segnaposto del marchio).
Salva tools/content/catalogo-foto/<slug>.jpg (max 1200 px, fondo bianco) e scrive in "foto_fonte"
l'indirizzo effettivamente usato. Le foto già presenti non vengono riscaricate (salvo --forza).
"""
import io
import json
import os
import re
import sys
import urllib.request

from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
DATA = os.path.join(HERE, 'content', 'catalogo.json')
OUT = os.path.join(HERE, 'content', 'catalogo-foto')
UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Firefox/128.0'


def get(url, referer=None):
    headers = {'User-Agent': UA}
    if referer:
        headers['Referer'] = referer   # il CDN delle foto QJMotor risponde solo con il referer del sito
    with urllib.request.urlopen(urllib.request.Request(url, headers=headers), timeout=40) as r:
        return r.read()


def og_image(page_url):
    html = get(page_url).decode('utf-8', 'replace')
    m = re.search(r'<meta[^>]+property="og:image"[^>]+content="([^"]+)"', html) or \
        re.search(r'<meta[^>]+content="([^"]+)"[^>]+property="og:image"', html)
    if not m:
        raise RuntimeError('og:image non trovata')
    return m.group(1)


def salva(raw, path):
    im = Image.open(io.BytesIO(raw))
    im.load()
    if im.mode in ('RGBA', 'LA', 'P'):
        im = im.convert('RGBA')
        bg = Image.new('RGB', im.size, (255, 255, 255))
        bg.paste(im, mask=im.split()[-1])
        im = bg
    else:
        im = im.convert('RGB')
    im.thumbnail((1200, 1200))
    im.save(path, 'JPEG', quality=84, optimize=True, progressive=True)
    return im.size


def main():
    forza = '--forza' in sys.argv
    os.makedirs(OUT, exist_ok=True)
    with open(DATA) as f:
        data = json.load(f)
    ok = skip = none = err = 0
    for m in data['moto']:
        path = os.path.join(OUT, m['slug'] + '.jpg')
        if not m.get('foto'):
            if not os.path.exists(path) or str(m.get('foto_fonte', '')).startswith('http'):
                m.pop('foto_fonte', None)   # tiene le fonti non scaricabili (es. foto 2027 estratte dal PDF Fantic)
            none += 1
            continue
        if os.path.exists(path) and not forza:
            skip += 1
            continue
        try:
            src = og_image(m['link']) if m['foto'] == 'og' else m['foto']
            ref = 'https://qjmotoritaly.com/' if 'thefastimg.com' in src else None
            size = salva(get(src, ref), path)
            m['foto_fonte'] = src
            ok += 1
            print(f"ok   {m['slug']:38} {size[0]}x{size[1]}  {src}")
        except Exception as e:   # noqa: BLE001  una foto mancante non blocca le altre
            err += 1
            print(f"ERR  {m['slug']:38} {e}")
    with open(DATA, 'w') as f:
        json.dump(data, f, ensure_ascii=False, indent=1)
        f.write('\n')
    print(f'scaricate {ok}, già presenti {skip}, senza foto ufficiale {none}, errori {err}')


if __name__ == '__main__':
    main()
