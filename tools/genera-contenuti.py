#!/usr/bin/env python3
"""Genera alcune pagine del sito Fullmoto in tools/content/pages/*.html (markup a blocchi).

Uso:  python3 -I tools/genera-contenuti.py   (dalla cartella del progetto)
Poi:  docker compose run --rm wpcli eval-file /tools/build-site.php

Pagine generate qui: home, moto-nuove, officina, banco-prova-dynojet, chi-siamo, squadra-corse.
Le altre pagine in tools/content/pages/ sono scritte a mano.
I dati da confermare prima della messa online sono marcati con verify() (evidenziati in giallo).
"""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from blocks import (CTA, SPACER, band, btn, btns, cols, eyebrow, grid, h2, h3, lead, p,  # noqa: E402
                    p_muted, timeline, ul, verify)

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, 'content', 'pages')
SISTER = 'https://fm-sister.invalid/'


def write(slug, *parts):
    with open(os.path.join(OUT, slug + '.html'), 'w') as f:
        f.write('\n\n'.join(parts) + '\n')


def steps(items):
    li = ''.join(f'<!-- wp:list-item -->\n<li>{i}</li>\n<!-- /wp:list-item -->' for i in items)
    return f'<!-- wp:list {{"ordered":true,"className":"fm-steps"}} -->\n<ol class="wp-block-list fm-steps">{li}</ol>\n<!-- /wp:list -->'


def card(slug, img, title, text):
    return f'<!-- FM_CARD {slug}|{img}|{title}|{text} -->'


def stat(num, text):
    """Card scura con un numero/parola in grande e una riga di testo."""
    return ('<!-- wp:group {"className":"fm-rider","style":{"border":{"radius":"6px"},"spacing":{"padding":{"top":"1.5rem","bottom":"1.5rem","left":"1.6rem","right":"1.6rem"},"blockGap":"0.4rem"}},"backgroundColor":"contrast","textColor":"base","layout":{"type":"default"}} -->\n'
            '<div class="wp-block-group fm-rider has-base-color has-contrast-background-color has-text-color has-background" style="border-radius:6px;padding-top:1.5rem;padding-right:1.6rem;padding-bottom:1.5rem;padding-left:1.6rem">\n'
            '<!-- wp:paragraph {"className":"fm-stat-num","style":{"typography":{"fontStyle":"italic","fontWeight":"800"}},"textColor":"accent-1","fontSize":"xx-large"} -->\n'
            f'<p class="fm-stat-num has-accent-1-color has-text-color has-xx-large-font-size" style="font-style:italic;font-weight:800">{num}</p>\n<!-- /wp:paragraph -->\n'
            + p_muted(text, None, '#e2e3e7') + '\n</div>\n<!-- /wp:group -->')


def quote(text, cite=''):
    c = f'<cite>{cite}</cite>' if cite else ''
    return (f'<!-- wp:quote -->\n<blockquote class="wp-block-quote"><!-- wp:paragraph -->\n<p>{text}</p>\n'
            f'<!-- /wp:paragraph -->{c}</blockquote>\n<!-- /wp:quote -->')


def cover(img_tag, inner, dim=75, min_h='560px'):
    """Cover a tutta larghezza con un'immagine del vecchio sito ({{...:ID}}) o 2026 ({{...26:KEY}})."""
    kind, key = img_tag
    src = '{{src' + kind + ':' + key + '|full}}'
    iid = '{{id' + kind + ':' + key + '}}'
    return (f'<!-- wp:cover {{"url":"{src}","id":{iid},"dimRatio":{dim},"customOverlayColor":"#0b0b0c","isUserOverlayColor":true,'
            f'"minHeight":{min_h.replace("px", "")},"isDark":true,"align":"full","className":"fm-tricolore","style":{{"spacing":{{"padding":'
            '{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}}},'
            '"layout":{"type":"constrained","contentSize":"1240px"}} -->\n'
            '<div class="wp-block-cover alignfull is-dark fm-tricolore" style="padding-top:var(--wp--preset--spacing--70);'
            'padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--70);padding-left:var(--wp--preset--spacing--40);'
            f'min-height:{min_h}"><img class="wp-block-cover__image-background wp-image-{iid}" alt="" src="{src}" data-object-fit="cover"/>'
            f'<span aria-hidden="true" class="wp-block-cover__background has-background-dim-{dim - dim % 10} has-background-dim" style="background-color:#0b0b0c"></span>'
            '<div class="wp-block-cover__inner-container">\n'
            '<!-- wp:group {"layout":{"type":"constrained","contentSize":"760px","justifyContent":"left"}} -->\n<div class="wp-block-group">\n'
            f'{inner}\n</div>\n<!-- /wp:group -->\n</div></div>\n<!-- /wp:cover -->')


def h2_white(t):
    return ('<!-- wp:heading {"level":2,"style":{"typography":{"fontStyle":"italic","textTransform":"uppercase"}},"textColor":"base","fontSize":"xx-large"} -->\n'
            f'<h2 class="wp-block-heading has-base-color has-text-color has-xx-large-font-size" style="font-style:italic;text-transform:uppercase">{t}</h2>\n<!-- /wp:heading -->')


# --------------------------------------------------------------------------- dati comuni
FANTIC_MODELLI = ('Caballero 500 e 700', 'XMF 125 e XM 50', 'Stealth 125', 'Issimo City')
QJ_MODELLI = ('SRK 125 e SRK 800 RR', 'SRT 600, 700 e 900 SX', 'ATR 125', 'Fort 4.0', 'SQ 200')

STORIA_AZIENDA = [
    ('1997', 'Corrado Caon apre <strong>Fullmoto</strong> a Cassano Magnago: vendita, ricambi e soprattutto officina'),
    ('1999', 'Il primo anno nel Mondiale Supersport 600: le corse diventano il nostro banco di prova'),
    ('2006', 'Arriva la <strong>sala prove insonorizzata con banco Dynojet 250i</strong>'),
    ('2007', 'Diventiamo <strong>concessionari Fantic</strong> · nasce Prorace Squadra Corse'),
    ('2013', 'Nel Mondiale Supersport con ParkinGO MV Agusta Corse: primo podio mondiale MV Agusta dopo 37 anni'),
    ('2016', 'Nasce <strong>Fullmoto Squadra Corse</strong>'),
    ('2018', 'Titolo italiano Premoto3 · Corrado miglior responsabile tecnico del CIV'),
    ('2022', 'Tre titoli italiani su tre nel CIV Junior'),
    ('2024', 'Diventiamo <strong>concessionari QJMotor</strong> · la squadra corre in Spagna, nella Moto4 ESBK'),
    ('2026', 'La squadra debutta nella Moto4 European Cup'),
]

SQUADRA_RISULTATI = [
    ('2026', 'Fullmoto AC Racing Junior Team: vittorie nel campionato spagnolo ESBK Moto4 con Alessio Arnold e Sebastiano Dossena, debutto nella <strong>Moto4 European Cup</strong>'),
    ('2025', '<strong>ESBK Talent: vicecampioni</strong> con Alessio Arnold e cinque vittorie'),
    ('2024', 'Debutto nella Moto4 del campionato spagnolo ESBK, con Rotek'),
    ('2023', 'CIV Junior: Tomàs Turetta terzo nella categoria 160'),
    ('2022', '<strong>CIV Junior: tre titoli italiani piloti su tre</strong> (Ohvale GP-2 190, Aprilia SP1 e SP2) e due titoli team'),
    ('2021', 'CIV Junior: vicecampioni Aprilia SP1 e MiniGP 50'),
    ('2020', '<strong>CIV Junior MiniGP 50: campioni italiani</strong> piloti con Giulio Pugliese e team'),
    ('2019', 'CIV Premoto3 con Davide Conte e Andrea Giombini · Supersport 600 con Ferruccio Lamborghini'),
    ('2018', '<strong>CIV Premoto3: campioni italiani</strong> piloti con Alessandro Morosi e team · Corrado Caon miglior responsabile tecnico del CIV'),
    ('2017', 'CIV Supersport 600 con il pluricampione italiano Massimo Roccoli'),
    ('2016', '<strong>CIV Ohvale GP-0 110: campione italiano</strong> Alessandro Morosi · MES 600 con Manuel Perseghin'),
    ('2014–2015', 'Mondiale Supersport con Alex Baldolini'),
    ('2013', 'Mondiale Supersport con ParkinGO MV Agusta Corse, Roberto Rolfo e Christian Iddon'),
    ('2011–2012', 'Forward Racing Junior Team con Franco Morbidelli e Luca Vitali · CIV Stock 600'),
    ('2010', 'Motomondiale Moto2 con Ferruccio Lamborghini'),
    ('2009', 'CIV Stock 600 con Ferruccio Lamborghini, due volte secondo · Europeo Superstock 600'),
    ('2007–2008', 'Nasce Prorace Squadra Corse · CIV Superstock 1000 con Francesco Ciacci'),
    ('1999–2006', 'Mondiale Supersport, trofei nazionali e CIV con BYRT Racing'),
]

DYNO_SPECS = [stat('250i', 'Banco Dynojet 250i CE a rulli'),
              stat('2006', 'Sala prove insonorizzata dal 2006'),
              stat('λ', 'Lettura lambda integrata'),
              stat('Freno', 'A correnti parassite, con cella di carico')]

# --------------------------------------------------------------------------- moto nuove
brand_fantic = '\n'.join([
    '<!-- wp:group {"className":"fm-brand-logo","layout":{"type":"default"}} -->\n<div class="wp-block-group fm-brand-logo">\n{{img:1407|medium|Logo Fantic Motor}}\n</div>\n<!-- /wp:group -->',
    h2('Fantic', big=False),
    p('<strong>Concessionari ufficiali dal 2007.</strong> Fantic è un marchio italiano nato nel 1968, conosciuto per '
      'le moto da fuoristrada e per le scrambler Caballero. Da noi trovi la gamma stradale e le cilindrate per chi '
      'comincia.'),
    ul([f'<strong>{m}</strong>' for m in FANTIC_MODELLI]),
    p_muted('Modelli presenti nel nostro listino ' + verify('2025–26: verificare la gamma attuale') + '.', 'small', '#5c5f66'),
])
brand_qj = '\n'.join([
    '<!-- wp:group {"className":"fm-brand-logo","layout":{"type":"default"}} -->\n<div class="wp-block-group fm-brand-logo">\n'
    '<!-- wp:paragraph {"style":{"typography":{"fontWeight":"800","fontStyle":"italic","letterSpacing":"0.02em"}},"fontSize":"xx-large"} -->\n'
    '<p class="has-xx-large-font-size" style="font-style:italic;font-weight:800;letter-spacing:0.02em">QJMOTOR</p>\n<!-- /wp:paragraph -->\n'
    '</div>\n<!-- /wp:group -->',
    h2('QJMotor', big=False),
    p('<strong>Concessionari ufficiali dal 2024.</strong> QJMotor è il marchio del gruppo Qianjiang, lo stesso di '
      'Benelli: moto moderne e ben equipaggiate, dalle 125 per la patente A1 alle naked sportive e alle crossover '
      'di media cilindrata.'),
    ul([f'<strong>{m}</strong>' for m in QJ_MODELLI]),
    p_muted('Modelli presenti nel nostro listino ' + verify('2025–26: verificare la gamma attuale') + '.', 'small', '#5c5f66'),
])

write('moto-nuove',
      lead('Siamo concessionari <strong>Fantic</strong> dal 2007 e <strong>QJMotor</strong> dal 2024. Ti aiutiamo a '
           'scegliere la moto giusta e la seguiamo anche dopo l’acquisto, nella nostra officina.'),
      '{{img:23858|full|Moto Fantic esposte allo showroom Fullmoto}}',
      SPACER,
      cols(brand_fantic, brand_qj, wide=True, center=False),
      SPACER,
      h2('Perché comprarla da noi', big=False),
      grid([stat('Officina', 'Tagliandi e manutenzione della tua moto nuova, nella nostra officina di via Boscaccio.'),
            stat('Ricambi', 'Ricambi e accessori originali e aftermarket per personalizzarla.'),
            stat('Dynojet', 'Se vuoi di più: scarichi, mappature e messa a punto verificate al banco prova.')], n=3, wide=True, minw='15rem'),
      h2('Le moto disponibili', big=False),
      p('L’elenco qui sotto è aggiornato in tempo reale dal nostro spazio su Moto.it. Per disponibilità, prove e '
        'informazioni chiamaci o passa in concessionaria.'),
      '<!-- wp:html -->\n<div class="fm-embed alignwide"><iframe src="https://dealer.moto.it/fullmoto/Nuovo" title="Moto nuove disponibili da Fullmoto su Moto.it" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe></div>\n<!-- /wp:html -->',
      btns(btn('https://dealer.moto.it/fullmoto/Nuovo', 'Apri l’elenco su Moto.it')).replace(
          'href="https://dealer.moto.it/fullmoto/Nuovo"', 'href="https://dealer.moto.it/fullmoto/Nuovo" target="_blank" rel="noreferrer noopener"'),
      SPACER, CTA)

# --------------------------------------------------------------------------- officina
write('officina',
      lead('La nostra officina multimarche si prende cura di moto e scooter di ogni tipo, dalla turistica alla '
           'supersportiva. Lavoriamo con lo stesso metodo che applichiamo in pista: diagnosi accurata, ricambi di '
           'qualità, originali o aftermarket.'),
      cols('\n'.join([
          h2('Cosa facciamo', big=False),
          ul(['Manutenzione ordinaria e straordinaria, tagliandi compresi',
              'Riparazioni e personalizzazioni',
              'Diagnosi dei guasti con strumentazione Texa',
              'Revisioni, con controlli pre-revisione',
              'Sostituzione ed equilibratura gomme',
              'Saldature su alluminio, titanio e acciaio',
              'Ritiro e consegna della moto a domicilio'])]),
           '{{img:1381|full|Il banco di lavoro dell’officina Fullmoto}}', wide=True),
      band('\n'.join([
          eyebrow('Come lavoriamo'), h2('Dalla diagnosi alla consegna', big=False),
          steps(['<strong>Accettazione</strong> – ascoltiamo come usi la moto e cosa non ti convince',
                 '<strong>Diagnosi</strong> – controllo visivo e strumentale, con Texa dove serve',
                 '<strong>Intervento</strong> – ricambi originali o aftermarket di qualità, scelti con te',
                 '<strong>Verifica</strong> – prova finale e, se serve, controllo al banco Dynojet',
                 '<strong>Consegna</strong> – ti spieghiamo cosa abbiamo fatto e cosa tenere d’occhio']),
          p_muted(verify('Passaggi da confermare con l’officina') + '.', 'small', '#5c5f66')]),
           'accent-3'),
      h2('Tutte le marche', big=False),
      p('Come concessionari seguiamo le Fantic e le QJMotor che vendiamo, e interveniamo su moto e scooter di tutte le '
        'principali case, tra cui Aprilia, BMW, Ducati, Honda, Kawasaki, MV Agusta, Piaggio, Peugeot, Suzuki, '
        'Triumph, Vespa e Yamaha.'),
      h2('Servizi specialistici', big=False),
      grid([card('sospensioni-moto', 1388, 'Sospensioni', 'Revisione e taratura di forcelle e mono, assetto su misura per strada e pista.'),
            card('preparazioni-motori', 1365, 'Preparazione motori', 'Elaborazioni Stock e Superbike e lavorazioni CNC.'),
            card('banco-prova-dynojet', 1624, 'Banco prova Dynojet', 'Potenza e coppia reali, carburazioni e mappature.'),
            card('centraline-moto', 1611, 'Centraline e mappature', 'Centraline aggiuntive, racing e originali.'),
            card('assistenza-in-pista', 1575, 'Assistenza in pista', 'Supporto tecnico e logistico in circuito.')],
           n=3, wide=True, minw='16rem'),
      h2('L’officina', big=False),
      '{{gallery:ids=1381,1380,1579,1578|cols=4}}',
      SPACER, CTA)

# --------------------------------------------------------------------------- banco prova
write('banco-prova-dynojet',
      lead('Dal 2006 Fullmoto ha una sala prove insonorizzata con banco <strong>Dynojet 250i</strong>: misuriamo '
           'potenza e coppia reali alla ruota e mettiamo a punto benzina e accensione di ogni moto, di serie o '
           'preparata.'),
      grid(DYNO_SPECS, n=4, wide=True, minw='12rem'),
      SPACER,
      cols('\n'.join([
          h2('Cosa facciamo al banco', big=False),
          ul(['Correzione delle mappe di tutte le centraline aggiuntive e di alcune centraline di serie',
              'Mappature personalizzate dopo il montaggio di scarico, filtro o kit',
              'Carburazioni',
              'Misura di potenza e coppia alla ruota, cavalli reali e velocità',
              'Messa a punto dopo la preparazione del motore, con grafici prima e dopo'])]),
           '{{img:1624|large|Grafico di potenza e coppia dal banco Dynojet Fullmoto}}', wide=True),
      band('\n'.join([
          eyebrow('Una sessione al banco'), h2('Come funziona', big=False),
          steps(['<strong>Controllo della moto</strong> – catena, gomme, livelli: al banco si va solo con la moto in ordine',
                 '<strong>Prova iniziale</strong> – potenza, coppia e rapporto aria/benzina con la configurazione attuale',
                 '<strong>Messa a punto</strong> – correzione della mappa sulla centralina o della carburazione',
                 '<strong>Prove di verifica</strong> – ripetiamo le misure fino al risultato',
                 '<strong>Risultato</strong> – ti mostriamo il confronto tra le curve prima e dopo']),
          p_muted(verify('Passaggi da confermare con l’officina') + '.', 'small', '#5c5f66')]),
           'accent-3'),
      h2('Dalla pista alla strada', big=False),
      p('È lo stesso banco su cui mettiamo a punto i motori per i piloti e per la nostra squadra corse, dalla '
        'Supersport 600 alla Premoto3: chi porta qui la propria moto stradale usa lo stesso metodo.'),
      h2('Alcuni grafici dal nostro banco', big=False),
      p('Curve di potenza e coppia di moto preparate e mappate da noi.'),
      '{{gallery:ids=1623,1624,1625,1626,1627,1628,1629,1630,1631,1632,1633,1634|cols=3|caps=BMW R 1200 GS con kit;BMW S 1000 R;Honda CBR 600 RR 2006–2014 con kit;Ducati Hypermotard 1100 con kit;Kawasaki ZX-10R 2011–2015 kit Stock;Suzuki GSX-R 1000 K5 con kit;MV Agusta F3 675 con kit;Yamaha R6 2006 con kit;Yamaha R6 2008–2014 kit Supersport;Yamaha R6 2005 con kit;Triumph Street Triple con kit;Yamaha T-Max 500 con kit}}',
      SPACER, CTA)

# --------------------------------------------------------------------------- chi siamo
write('chi-siamo',
      cols('\n'.join([
          h2('La nostra storia', big=False),
          p('Fullmoto nasce nel 1997 dalla passione per le due ruote di Corrado Caon. Fin dall’inizio l’attività unisce '
            'la vendita di moto nuove e usate e di ricambi e accessori, originali e aftermarket, ma il cuore '
            'dell’azienda è sempre stato l’officina.'),
          p('In poco tempo l’officina diventa un punto di riferimento per moto di ogni tipo, dalla turistica alla '
            'supersportiva: assistenza multimarche per moto e scooter, sviluppo e preparazione di motori e moto da '
            'competizione per privati e team. Oggi siamo concessionari Fantic e QJMotor.')]),
           '{{img:1764|large|La sede Fullmoto in via Boscaccio 2 a Cassano Magnago}}', wide=True),
      band(cols('\n'.join([eyebrow('Dal 1997 a oggi'), h2('Le tappe di Fullmoto', big=False),
                           p('Una concessionaria e officina cresciuta insieme alle corse: le date che ci hanno portato fin qui.'),
                           btns(btn('/squadra-corse/', 'La squadra corse', outline=True))]),
                timeline(STORIA_AZIENDA), center=False), 'accent-3'),
      cols('{{img:2357|large|Nello showroom Fullmoto}}',
           '\n'.join([
               h2('Dalle corse alla strada', big=False),
               p('La passione per i motori e lo spirito agonistico hanno portato Corrado ad affrontare sfide sempre più '
                 'impegnative: dal Campionato Italiano Velocità al Mondiale Moto2, fino al Mondiale Supersport, al fianco '
                 'di team come Forward Racing e ParkinGO MV Agusta Corse. Nel 2018 il CIV gli ha conferito il premio '
                 'speciale di miglior responsabile tecnico della stagione.'),
               quote('Un team di persone che condividono una meta comune può raggiungere traguardi impensabili.'),
               p('È questa esperienza che mettiamo a disposizione di ogni cliente: lo stesso metodo e la stessa cura, che '
                 'si tratti di un tagliando, di un cambio gomme, di una preparazione racing o di una mappatura sul banco '
                 'prova Dynojet.')]), wide=True),
      h2('Il nostro staff', big=False),
      p('Corrado, Sabrina, Enzo e Davide ti aspettano in via Boscaccio 2 a Cassano Magnago, per un consiglio '
        'sull’acquisto o per prendersi cura della tua moto.'),
      h2('Ricambi e accessori', big=False),
      p('Oltre ai ricambi originali trattiamo accessori e componenti aftermarket di marchi come Akrapovič, Arrow, MIVV, '
        'Brembo, Braking, Rizoma, Accossato e Fuchs Silkolene, insieme a caschi e abbigliamento tecnico.'),
      h2('Lo showroom e l’officina', big=False),
      '{{gallery:ids=1379,1766,1765,2287,1578,2360,2359,1380,1579,1381,2358,2289|cols=4}}',
      SPACER, CTA)

# --------------------------------------------------------------------------- squadra corse
banner = '''<!-- wp:group {"align":"wide","style":{"border":{"radius":"6px"},"spacing":{"padding":{"top":"1.6rem","bottom":"1.6rem","left":"1.8rem","right":"1.8rem"}},"elements":{"heading":{"color":{"text":"var:preset|color|base"}}}},"backgroundColor":"accent-1","textColor":"base","layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between"}} -->
<div class="wp-block-group alignwide has-base-color has-accent-1-background-color has-text-color has-background" style="border-radius:6px;padding-top:1.6rem;padding-right:1.8rem;padding-bottom:1.6rem;padding-left:1.8rem">
<!-- wp:group {"style":{"spacing":{"blockGap":"0.3rem"}},"layout":{"type":"default"}} -->
<div class="wp-block-group">
<!-- wp:heading {"level":2,"fontSize":"large"} -->
<h2 class="wp-block-heading has-large-font-size">La squadra ha un sito tutto suo</h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p>Piloti, stagioni, news, foto e partner di Fullmoto Squadra Corse.</p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:group -->
<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"backgroundColor":"base","textColor":"accent-1"} -->
<div class="wp-block-button"><a class="wp-block-button__link has-accent-1-color has-base-background-color has-text-color has-background wp-element-button" href="https://fm-sister.invalid/">Vai al sito della squadra</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->
</div>
<!-- /wp:group -->'''

write('squadra-corse',
      banner,
      lead('Le corse sono il nostro banco di prova. Dal 1999 Corrado Caon segue piloti e team nel Campionato Italiano '
           'Velocità, nell’Europeo e nei mondiali Moto2 e Supersport; dal 2016 lo fa con Fullmoto Squadra Corse, che '
           'fa crescere i giovani piloti dal CIV Junior fino al campionato spagnolo e alla Moto4 European Cup.'),
      p('Quello che impariamo in pista – metodo di lavoro, messa a punto, affidabilità sotto pressione – è lo stesso '
        'che mettiamo nella moto di ogni cliente.'),
      '{{img26:misano-5836|full|Fullmoto Squadra Corse al completo a Misano, ottobre 2026}}',
      grid([stat('6', 'Titoli italiani piloti, dal 2016 al 2022'),
            stat('4', 'Titoli italiani team'),
            stat('2°', 'ESBK Talent 2025 con Alessio Arnold')], n=3, wide=True, minw='14rem'),
      h2('Palmarès', big=False),
      timeline(SQUADRA_RISULTATI),
      SPACER,
      h2('Scopri di più', big=False),
      grid([card('collaborazioni-racing', 1586, 'Collaborazioni racing', 'Campionati, team, piloti e moto dal 1999 a oggi.'),
            card('galleria-racing', 23857, 'Galleria racing', 'Box, griglie di partenza e podi.'),
            card('galleria-clienti-privati', 1658, 'I nostri clienti in pista', 'Le moto preparate da noi, in circuito.'),
            card('dicono-di-noi', 1642, 'Rassegna stampa', 'Articoli e servizi su Fullmoto.')],
           n=4, wide=True, minw='14rem'),
      btns(btn(SISTER + 'news/', 'Le news della squadra'), btn(SISTER + 'piloti/', 'I piloti 2026', outline=True)),
      SPACER, CTA)

# --------------------------------------------------------------------------- home
with open(os.path.join(HERE, 'content', 'home.tpl.html')) as f:
    home = f.read()


def section(start_marker, end_marker, new, back=None):
    """Sostituisce nella home il blocco da start_marker a end_marker (inclusi).
    Con back, l'inizio è l'ultima occorrenza di back prima di start_marker."""
    global home
    a = home.index(start_marker)
    if back:
        a = home.rindex(back, 0, a)
    b = home.index(end_marker, a) + len(end_marker)
    home = home[:a] + new + home[b:]


marche = band('\n'.join([
    eyebrow('Concessionaria'), h2('Fantic e QJMotor, nuovo e usato'),
    cols('\n'.join([
        '<!-- wp:group {"className":"fm-brand-logo","layout":{"type":"default"}} -->\n<div class="wp-block-group fm-brand-logo">\n{{img:1407|medium|Logo Fantic Motor}}\n</div>\n<!-- /wp:group -->',
        h3('Fantic, dal 2007'),
        p('Il marchio italiano delle Caballero, delle motard e delle enduro: dalle 50 e 125 per chi comincia alle '
          'scrambler 500 e 700.')]),
         '\n'.join([
        '<!-- wp:group {"className":"fm-brand-logo","layout":{"type":"default"}} -->\n<div class="wp-block-group fm-brand-logo">\n'
        '<!-- wp:paragraph {"style":{"typography":{"fontWeight":"800","fontStyle":"italic","letterSpacing":"0.02em"}},"fontSize":"xx-large"} -->\n'
        '<p class="has-xx-large-font-size" style="font-style:italic;font-weight:800;letter-spacing:0.02em">QJMOTOR</p>\n<!-- /wp:paragraph -->\n</div>\n<!-- /wp:group -->',
        h3('QJMotor, dal 2024'),
        p('Il marchio del gruppo Qianjiang, lo stesso di Benelli: naked, sportive e crossover, dalla 125 alla 900.')]),
         '\n'.join([
        '{{img:1766|large|Moto usate esposte nello showroom Fullmoto}}',
        h3('Usato garantito'),
        p('Usato delle migliori marche, controllato in officina, garantito e finanziabile.')]), center=False),
    btns(btn('/moto-nuove/', 'Moto nuove'), btn('/moto-usate/', 'Moto usate', outline=True))]))

dyno = band(cols('\n'.join([
    eyebrow('Banco prova'), h2('Dynojet 250i, dal 2006'),
    p_muted('Nella nostra sala prove insonorizzata misuriamo potenza e coppia reali alla ruota e mettiamo a punto '
            'centraline e carburazioni: dopo uno scarico, un filtro, un kit o una preparazione completa. Lo stesso '
            'banco su cui sviluppiamo i motori per le corse.', None, '#e2e3e7'),
    ul(['Freno a correnti parassite e cella di carico', 'Lettura lambda integrata', 'Grafici prima e dopo per ogni intervento']),
    btns(btn('/banco-prova-dynojet/', 'Il banco prova'), btn('/centraline-moto/', 'Centraline e mappature', outline=True, white=True))]),
    '{{img:1624|large|Grafico di potenza e coppia dal banco Dynojet Fullmoto}}'), 'accent-2', dark=True)

storia = band(cols('\n'.join([
    eyebrow('La nostra storia'), h2('Dal 1997 tra officina e pista'),
    p('Una concessionaria e officina cresciuta insieme alle corse: dal Mondiale Supersport ai titoli italiani della '
      'nostra squadra, fino al campionato spagnolo e alla Moto4 European Cup.'),
    btns(btn('/chi-siamo/', 'Chi siamo', outline=True))]),
    timeline(STORIA_AZIENDA), center=False), 'accent-3')

squadra = cover(('26', 'misano-5836'), '\n'.join([
    eyebrow('Fullmoto Squadra Corse'), h2_white('Dalla pista alla tua moto'),
    p_muted('Dal 2016 la nostra squadra fa crescere i giovani piloti: sei titoli italiani tra CIV e CIV Junior, il '
            'secondo posto nell’ESBK Talent 2025 e, nel 2026, le vittorie nel campionato spagnolo e il debutto nella '
            'Moto4 European Cup.', None, '#e2e3e7'),
    btns(btn(SISTER, 'Il sito della squadra'), btn('/squadra-corse/', 'Il palmarès', outline=True, white=True))]))

# 1) "Moto nuove e usate" -> marchi; 2) cover squadra + news -> dyno, storia, squadra
section('<p class="fm-eyebrow">Concessionaria</p>', '<!-- /wp:group -->\n\n<!-- wp:cover', marche + '\n\n<!-- wp:cover',
        back='<!-- wp:group {"align":"full"')
section('<!-- wp:cover {"url":"{{src:23859|full}}"', 'Ultime news</h2>', 'FM_TMP')
section('FM_TMP', '<!-- /wp:query -->\n</div>\n<!-- /wp:group -->', dyno + '\n\n' + storia + '\n\n' + squadra)
home = home.replace("Moto nuove Fantic e QJMotor, usato garantito, assistenza multimarche e banco prova Dynojet. Con l'esperienza di oltre vent'anni nei campionati italiani e mondiali.",
                    "Concessionari Fantic e QJMotor, usato garantito, officina multimarche e banco prova Dynojet. Con l'esperienza di trent'anni nei box del CIV e dei mondiali.")
assert '/news/' not in home and 'wp:query' not in home
write('home', home)
print('ok')
