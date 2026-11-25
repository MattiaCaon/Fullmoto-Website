"""Piccoli helper per scrivere markup a blocchi Gutenberg valido."""

W = '"style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}}'
PAD = 'padding-top:var(--wp--preset--spacing--70);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--70);padding-left:var(--wp--preset--spacing--40)'


def band(inner, bg=None, dark=False):
    style = W + (',"elements":{"heading":{"color":{"text":"var:preset|color|base"}}}' if dark else '') + '}'
    attrs = '{"align":"full",' + style + (f',"backgroundColor":"{bg}"' if bg else '') + (',"textColor":"base"' if dark else '') + ',"layout":{"type":"constrained","contentSize":"1240px"}}'
    cls = 'wp-block-group alignfull' + (' has-base-color' if dark else '') + (f' has-{bg}-background-color' if bg else '') + (' has-text-color' if dark else '') + (' has-background' if bg else '')
    return f'<!-- wp:group {attrs} -->\n<div class="{cls}" style="{PAD}">\n{inner}\n</div>\n<!-- /wp:group -->'


def p(t):
    return f'<!-- wp:paragraph -->\n<p>{t}</p>\n<!-- /wp:paragraph -->'


def p_muted(t, size=None, color='#c9cad0'):
    fs = f',"fontSize":"{size}"' if size else ''
    cls = 'has-text-color' + (f' has-{size}-font-size' if size else '')
    return f'<!-- wp:paragraph {{"style":{{"color":{{"text":"{color}"}}}}{fs}}} -->\n<p class="{cls}" style="color:{color}">{t}</p>\n<!-- /wp:paragraph -->'


def lead(t):
    return f'<!-- wp:paragraph {{"fontSize":"large"}} -->\n<p class="has-large-font-size">{t}</p>\n<!-- /wp:paragraph -->'


def eyebrow(t):
    return f'<!-- wp:paragraph {{"className":"fm-eyebrow"}} -->\n<p class="fm-eyebrow">{t}</p>\n<!-- /wp:paragraph -->'


def h2(t, big=True):
    if big:
        return f'<!-- wp:heading {{"level":2,"fontSize":"xx-large"}} -->\n<h2 class="wp-block-heading has-xx-large-font-size">{t}</h2>\n<!-- /wp:heading -->'
    return f'<!-- wp:heading -->\n<h2 class="wp-block-heading">{t}</h2>\n<!-- /wp:heading -->'


def h3(t):
    return f'<!-- wp:heading {{"level":3}} -->\n<h3 class="wp-block-heading">{t}</h3>\n<!-- /wp:heading -->'


def ul(items, check=True):
    a = '{"className":"fm-checklist"}' if check else ''
    c = 'wp-block-list fm-checklist' if check else 'wp-block-list'
    li = ''.join(f'<!-- wp:list-item -->\n<li>{i}</li>\n<!-- /wp:list-item -->' for i in items)
    return f'<!-- wp:list {a} -->\n<ul class="{c}">{li}</ul>\n<!-- /wp:list -->'.replace('<!-- wp:list  -->', '<!-- wp:list -->')


def btn(href, label, outline=False, white=False):
    a, c, lc = [], 'wp-block-button', 'wp-block-button__link wp-element-button'
    if white:
        a.append('"textColor":"base"')
        lc = 'wp-block-button__link has-base-color has-text-color wp-element-button'
    if outline:
        a.append('"className":"is-style-outline"')
        c += ' is-style-outline'
    at = ('{' + ','.join(a) + '} ') if a else ''
    return f'<!-- wp:button {at}-->\n<div class="{c}"><a class="{lc}" href="{href}">{label}</a></div>\n<!-- /wp:button -->'


def btns(*b):
    return '<!-- wp:buttons -->\n<div class="wp-block-buttons">\n' + '\n'.join(b) + '\n</div>\n<!-- /wp:buttons -->'


def cols(*c, wide=False, center=True):
    gap = '"style":{"spacing":{"blockGap":{"left":"var:preset|spacing|60"}}}'
    a = '{' + ('"verticalAlignment":"center",' if center else '') + ('"align":"wide",' if wide else '') + gap + '}'
    cl = 'wp-block-columns' + (' alignwide' if wide else '') + (' are-vertically-aligned-center' if center else '')
    col_a = ' {"verticalAlignment":"center"}' if center else ''
    col_c = 'wp-block-column' + (' is-vertically-aligned-center' if center else '')
    inner = ''.join(f'<!-- wp:column{col_a} -->\n<div class="{col_c}">\n{x}\n</div>\n<!-- /wp:column -->\n' for x in c)
    return f'<!-- wp:columns {a} -->\n<div class="{cl}">\n{inner}</div>\n<!-- /wp:columns -->'


def grid(items, n=3, wide=False, minw='17rem'):
    al = '"align":"wide",' if wide else ''
    return (f'<!-- wp:group {{{al}"layout":{{"type":"grid","columnCount":{n},"minimumColumnWidth":"{minw}"}},"style":{{"spacing":{{"blockGap":"var:preset|spacing|40"}}}}}} -->\n'
            f'<div class="wp-block-group{" alignwide" if wide else ""}">\n' + '\n'.join(items) + '\n</div>\n<!-- /wp:group -->')


def tl_item(y, t):
    return (f'<!-- wp:group {{"style":{{"spacing":{{"blockGap":"0.2rem","padding":{{"bottom":"1.2rem"}}}}}},"layout":{{"type":"default"}}}} -->\n'
            f'<div class="wp-block-group" style="padding-bottom:1.2rem">\n{eyebrow(y)}\n{p(t)}\n</div>\n<!-- /wp:group -->')


def timeline(items):
    return ('<!-- wp:group {"className":"fm-timeline","layout":{"type":"default"}} -->\n<div class="wp-block-group fm-timeline">\n'
            + '\n'.join(tl_item(y, t) for y, t in items) + '\n</div>\n<!-- /wp:group -->')


def rider(name, nat, cat, txt, num=''):
    return f'''<!-- wp:group {{"className":"fm-rider","style":{{"border":{{"radius":"6px"}},"spacing":{{"padding":{{"top":"1.8rem","bottom":"1.8rem","left":"1.8rem","right":"1.8rem"}},"blockGap":"0.5rem"}},"elements":{{"heading":{{"color":{{"text":"var:preset|color|base"}}}}}}}},"backgroundColor":"contrast","textColor":"base","layout":{{"type":"default"}}}} -->
<div class="wp-block-group fm-rider has-base-color has-contrast-background-color has-text-color has-background" style="border-radius:6px;padding-top:1.8rem;padding-right:1.8rem;padding-bottom:1.8rem;padding-left:1.8rem">
{eyebrow(cat)}
<!-- wp:heading {{"level":3,"style":{{"typography":{{"fontStyle":"italic","textTransform":"uppercase"}}}},"fontSize":"x-large"}} -->
<h3 class="wp-block-heading has-x-large-font-size" style="font-style:italic;text-transform:uppercase">{name}</h3>
<!-- /wp:heading -->
{p_muted(nat, 'small', '#9fa1a8')}
{p_muted(txt, None, '#e2e3e7')}
''' + (f'''<!-- wp:paragraph {{"className":"fm-rider-num"}} -->
<p class="fm-rider-num">{num}</p>
<!-- /wp:paragraph -->
''' if num else '') + '''</div>
<!-- /wp:group -->'''


def verify(t):
    """Segnala nel testo un dato da verificare (evidenziato in giallo)."""
    return f'<mark class="fm-verify">{t}</mark>'


SPACER = '<!-- wp:spacer {"height":"var:preset|spacing|50"} -->\n<div style="height:var(--wp--preset--spacing--50)" aria-hidden="true" class="wp-block-spacer"></div>\n<!-- /wp:spacer -->'
CTA = '<!-- wp:pattern {"slug":"fullmoto/cta-contatti"} /-->'
