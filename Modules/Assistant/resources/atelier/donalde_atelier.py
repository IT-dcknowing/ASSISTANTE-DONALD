"""Atelier de Donalde : le même contenu, bien présenté, en Excel, Word, PDF ou page HTML.

    from donalde_atelier import *
    style = Style(principale='#0B3D2E', accent='#E0A100', police='Work Sans', police_titres='Fraunces', arrondi=16)
    style = Style.depuis_site(releve)          # « style » renvoyé par l'outil lire_style_site

    blocs = [
        titre('Activité'), texte('Une phrase, avec du **gras** si utile.'),
        chiffres(('Produits', '48,2 M FCFA', '+12 % sur un an'), ('Clients', '132')),
        tableau(['Mois', ('Produits (FCFA)', 'montant'), ('Part', 'pourcent')], [['Janvier', 1200000, .25], ...], total=True, legende='…'),
        graphique('barres', ['Janv.', 'Févr.'], {'Produits': [12, 15]}, legende='…', unite='M FCFA'),   # barres, barres_h, lignes, anneau
        liste('Premier point', 'Second point'), liste('Étape 1', 'Étape 2', numeros=True),
        encadre('À retenir', '…'), image('/chemin/vue.png', 'légende'), saut(),
    ]
    document_pdf('Rapport.pdf', 'Titre', blocs, style, sous_titre='…', auteur='DC-KNOWING', date='29 décembre 2026')
    document_word('Rapport.docx', …) ; page_html('Rapport.html', …)      # mêmes paramètres ; page_html accepte menu=True

    classeur_excel('Suivi.xlsx', 'Titre', [
        feuille('Ventes', ['Client', ('Date', 'date'), ('Quantité', 'nombre'), ('Prix', 'montant'), ('Total', 'montant', '={Quantité}*{Prix}')],
                lignes, total=['Total'], graphique=('barres', 'Client', ['Total']), note='…'),
    ], style, sous_titre='…', chiffres=[('Ventes totales', ('Ventes', 'Total'), 'montant')])
    # Une colonne à formule reçoit aussi sa valeur calculée dans « lignes » : le fichier reste juste même sans recalcul.

    print(verifier('Suivi.xlsx')) ; print(apercu('Rapport.pdf'))          # défauts trouvés ; images des pages, à regarder
"""
import base64
import colorsys
import datetime as dt
import html as _html
import io
import mimetypes
import os
import re
import shutil
import subprocess
import tempfile
from dataclasses import dataclass

INSECABLE = '\u00a0'
SERIFS = ('serif', 'georgia', 'times', 'garamond', 'fraunces', 'playfair', 'merriweather', 'lora', 'baskerville', 'cormorant', 'libre caslon', 'dm serif', 'cambria')


# --- Couleurs -------------------------------------------------------------------------------------------------

def _rvb(couleur):
    c = couleur.lstrip('#')
    c = ''.join(x * 2 for x in c) if len(c) == 3 else c
    return tuple(int(c[i:i + 2], 16) for i in (0, 2, 4))


def _hex(rvb):
    return '#%02X%02X%02X' % tuple(max(0, min(255, round(x))) for x in rvb)


def melange(a, b, part):
    """Couleur a, mêlée de « part » (0 à 1) de b."""
    return _hex([x * (1 - part) + y * part for x, y in zip(_rvb(a), _rvb(b))])


def contraste(a, b):
    def lum(c):
        v = [x / 255 for x in _rvb(c)]
        v = [x / 12.92 if x <= .03928 else ((x + .055) / 1.055) ** 2.4 for x in v]
        return .2126 * v[0] + .7152 * v[1] + .0722 * v[2]
    haut, bas = sorted((lum(a), lum(b)), reverse=True)
    return (haut + .05) / (bas + .05)


def sur(fond):
    """Couleur de texte lisible sur ce fond."""
    return '#FFFFFF' if contraste('#FFFFFF', fond) >= contraste('#161616', fond) else '#161616'


def lisible(couleur, fond='#FFFFFF', seuil=4.5):
    """Même teinte, foncée ou éclaircie jusqu'à être lisible en texte sur ce fond."""
    vers = '#000000' if contraste('#000000', fond) > contraste('#FFFFFF', fond) else '#FFFFFF'
    for pas in range(21):
        essai = melange(couleur, vers, pas / 20)
        if contraste(essai, fond) >= seuil:
            return essai
    return vers


@dataclass
class Style:
    principale: str = '#1F2A44'
    accent: str = '#D9A400'
    fond: str = '#FFFFFF'
    texte: str = '#1E2328'
    police: str = 'Calibri'
    police_titres: str = ''
    arrondi: int = 12
    majuscules: bool = False

    def __post_init__(self):
        self.police_titres = self.police_titres or self.police
        self.principale, self.accent, self.fond, self.texte = (_hex(_rvb(c)) for c in (self.principale, self.accent, self.fond, self.texte))
        # Un fond sombre ou un texte trop pâle ne donnent pas un document lisible une fois imprimé.
        if contraste(self.texte, self.fond) < 7:
            self.texte = '#1E2328' if contraste('#1E2328', self.fond) >= 7 else '#F5F5F5'
        self.papier = '#FFFFFF'
        self.encre = self.texte if contraste(self.texte, self.papier) >= 7 else '#1E2328'
        self.discret = lisible(melange(self.encre, self.papier, .35), self.papier, 4.6)
        self.filet = melange(self.principale, self.papier, .82)
        self.voile = melange(self.principale, self.papier, .94)
        self.titre = lisible(self.principale, self.papier)
        self.accent_lisible = lisible(self.accent, self.papier)

    @classmethod
    def depuis_site(cls, releve):
        """Style tiré du relevé de l'outil lire_style_site."""
        releve = releve.get('style', releve)
        c, p, f = releve.get('couleurs', {}), releve.get('polices', {}), releve.get('formes', {})

        def vive(code):
            r, v, b = _rvb(code)
            return colorsys.rgb_to_hsv(r / 255, v / 255, b / 255)[1] > .25 and max(r, v, b) > 40

        vives = [x for x in [c.get('annoncee'), c.get('boutons_fond'), *c.get('vives', [])] if x and vive(x)]
        sombres = [x for x in [c.get('pied'), c.get('annoncee'), c.get('en_tete'), c.get('titres'), *vives] if x and contraste(x, '#FFFFFF') >= 4.5]
        principale = next((x for x in sombres if vive(x)), sombres[0] if sombres else '#1F2A44')
        accent = next((x for x in [c.get('boutons_fond'), *vives] if x and vive(x) and x != principale), vives[0] if vives else principale)
        rayon = re.match(r'([\d.]+)(px|rem|em)?', str(f.get('arrondi_cartes') or f.get('arrondi_boutons') or '10px'))
        rayon = float(rayon.group(1)) * (16 if rayon.group(2) in ('rem', 'em') else 1) if rayon else 10
        fond = c.get('fond', '#FFFFFF')
        return cls(principale=principale, accent=accent, fond=fond if contraste(fond, '#161616') > 9 else '#FFFFFF',
                   texte=c.get('texte', '#1E2328'), police=p.get('texte') or 'Calibri', police_titres=p.get('titres') or '',
                   arrondi=int(min(28, rayon)), majuscules=bool(p.get('titres_majuscules')))

    @property
    def series(self):
        """Couleurs des séries d'un graphique, bien distinctes sur fond blanc."""
        voulues = [self.principale, self.accent, melange(self.principale, '#FFFFFF', .45), '#2A7F9E', '#B4552D', '#6D5BA6', '#5E7D3A', '#8A8F98']
        gardees = []
        for c in voulues:
            c = c if contraste(c, '#FFFFFF') >= 1.9 else lisible(c, '#FFFFFF', 2.2)
            if all(sum(abs(x - y) for x, y in zip(_rvb(c), _rvb(g))) > 120 for g in gardees):
                gardees.append(c)
        return gardees


# --- Contenu --------------------------------------------------------------------------------------------------

def titre(texte, niveau=1): return {'type': 'titre', 'texte': texte, 'niveau': niveau}
def texte(contenu): return {'type': 'texte', 'texte': contenu}
def liste(*elements, numeros=False): return {'type': 'liste', 'elements': elements, 'numeros': numeros}
def chiffres(*elements): return {'type': 'chiffres', 'elements': [(*e, '')[:3] if len(e) < 3 else e[:3] for e in elements]}
def encadre(titre_, contenu): return {'type': 'encadre', 'titre': titre_, 'texte': contenu}
def image(chemin, legende=''): return {'type': 'image', 'chemin': chemin, 'legende': legende}
def saut(): return {'type': 'saut'}


def tableau(colonnes, lignes, total=False, legende=''):
    """« total » : True pour sommer les colonnes de montants et de nombres, ou une ligne toute faite."""
    cols = [_colonne(c) for c in colonnes]
    lignes = [list(l) for l in lignes]
    for i, l in enumerate(lignes):
        if len(l) != len(cols):
            raise ValueError(f'Tableau « {legende or cols[0][0]} » : la ligne {i + 1} a {len(l)} valeurs pour {len(cols)} colonnes.')
    if total is True:
        total = ['Total' if j == 0 else (sum(l[j] for l in lignes if isinstance(l[j], (int, float))) if g in ('montant', 'nombre') else None) for j, (_, g, _) in enumerate(cols)]
    return {'type': 'tableau', 'colonnes': cols, 'lignes': lignes, 'total': total or None, 'legende': legende}


def graphique(genre, categories, series, legende='', unite=''):
    if genre not in ('barres', 'barres_h', 'lignes', 'anneau'):
        raise ValueError('Genres de graphique : barres, barres_h, lignes, anneau.')
    for nom, valeurs in series.items():
        if len(valeurs) != len(categories):
            raise ValueError(f'Graphique : « {nom} » a {len(valeurs)} valeurs pour {len(categories)} catégories.')
    if not categories or not series:
        raise ValueError('Graphique sans données.')
    if genre == 'anneau' and (min(list(series.values())[0]) < 0 or sum(list(series.values())[0]) <= 0):
        raise ValueError('Un anneau montre des parts : il lui faut des valeurs positives.')
    return {'type': 'graphique', 'genre': genre, 'categories': list(categories), 'series': series, 'legende': legende, 'unite': unite}


def _colonne(c):
    return (c, 'texte', None) if isinstance(c, str) else (*c, 'texte', None)[:3] if len(c) == 1 else (*c, None)[:3]


def afficher(valeur, genre='texte'):
    """Écriture française : 1 234 567 ; 12,5 % ; 29/12/2026."""
    if valeur is None or valeur == '':
        return ''
    if isinstance(valeur, (dt.date, dt.datetime)):
        return valeur.strftime('%d/%m/%Y')
    if isinstance(valeur, bool) or not isinstance(valeur, (int, float)):
        return str(valeur)
    if genre == 'pourcent':
        return f'{valeur * 100:.1f}'.replace('.', ',').replace(',0', '') + INSECABLE + '%'
    decimales = 0 if genre == 'montant' or float(valeur).is_integer() else 2
    ecrit = f'{valeur:,.{decimales}f}'
    if genre == 'axe' and decimales:
        ecrit = ecrit.rstrip('0').rstrip('.')
    return ecrit.replace(',', INSECABLE).replace('.', ',')


def _date(date):
    if date is not None:
        return str(date)
    mois = 'janvier février mars avril mai juin juillet août septembre octobre novembre décembre'.split()
    j = dt.date.today()
    return f'{j.day} {mois[j.month - 1]} {j.year}'


def _gras(contenu):
    """Découpe « du **gras** » en morceaux (texte, est_gras)."""
    return [(m, i % 2 == 1) for i, m in enumerate(re.split(r'\*\*(.+?)\*\*', str(contenu))) if m]


# --- Graphiques -----------------------------------------------------------------------------------------------

def _polices_ttf(nom):
    """Fichiers .ttf (normal, gras) les plus proches de cette police parmi celles installées."""
    from matplotlib import font_manager as fm
    trouvees = {}
    for f in fm.fontManager.ttflist:
        if f.fname.lower().endswith('.ttf') and f.style == 'normal' and f.stretch in ('normal', 5):
            poids = f.weight if isinstance(f.weight, int) else fm.weight_dict.get(f.weight, 400)
            trouvees.setdefault(f.name.lower(), {}).setdefault(poids, f.fname)
    serif = any(s in nom.lower() for s in SERIFS) and 'sans' not in nom.lower()
    secours = ['liberation serif', 'dejavu serif'] if serif else ['inter', 'carlito', 'open sans', 'roboto', 'liberation sans', 'dejavu sans']
    for famille in [nom.lower(), *secours, 'dejavu sans']:
        poids = trouvees.get(famille)
        if poids and 400 in poids and any(p >= 600 for p in poids):
            return famille, poids[400], poids[min((p for p in poids if p >= 600), key=lambda p: abs(p - 700))]
    raise RuntimeError('Aucune police installée.')


def _dessiner(bloc, style, chemin, largeur=7.2, hauteur=None):
    import matplotlib
    matplotlib.use('Agg')
    import matplotlib.pyplot as plt
    from matplotlib.ticker import FuncFormatter, MaxNLocator

    svg = str(chemin).endswith('.svg')
    famille = _polices_ttf(style.police)[0]
    vrai = next(f.name for f in matplotlib.font_manager.fontManager.ttflist if f.name.lower() == famille)
    genre, categories, series = bloc['genre'], [str(c) for c in bloc['categories']], bloc['series']
    couleurs = style.series
    while len(couleurs) < max(len(series), len(categories) if genre == 'anneau' else 0):
        couleurs = couleurs + [melange(c, '#FFFFFF', .35) for c in couleurs]
    if genre == 'anneau':
        largeur, hauteur = 4.2, hauteur or 2.5
    hauteur = hauteur or (max(2.2, .42 * len(categories) * max(1, len(series) * .7) + .9) if genre == 'barres_h' else 3.3)

    with plt.rc_context({'font.family': vrai, 'font.size': 10, 'svg.fonttype': 'path', 'svg.hashsalt': 'donalde', 'axes.unicode_minus': False}):
        fig, ax = plt.subplots(figsize=(largeur, hauteur))
        nombre = FuncFormatter(lambda v, _: afficher(round(v, 6), 'axe'))
        seule = len(series) == 1
        if genre == 'anneau':
            valeurs = list(series.values())[0]
            somme = sum(valeurs) or 1
            parts, _ = ax.pie(valeurs, colors=couleurs, startangle=90, counterclock=False, wedgeprops={'width': .38, 'edgecolor': 'white', 'linewidth': 2})
            ax.legend(parts, [f'{c}  {afficher(v / somme, "pourcent")}' for c, v in zip(categories, valeurs)], loc='center left', bbox_to_anchor=(1.02, .5), frameon=False, labelcolor=style.encre)
            ax.text(0, 0, afficher(somme, 'axe') + (f'\n{bloc["unite"]}' if bloc['unite'] else ''), ha='center', va='center', fontsize=12, fontweight='bold', color=style.titre)
        else:
            rangs = list(range(len(categories)))
            for i, (nom, valeurs) in enumerate(series.items()):
                if genre == 'lignes':
                    ax.plot(rangs, valeurs, color=couleurs[i], linewidth=2.2, marker='o', markersize=5, markeredgecolor='white', label=nom)
                    ax.annotate(afficher(valeurs[-1], 'axe'), (rangs[-1], valeurs[-1]), textcoords='offset points', xytext=(8, 0), va='center', fontsize=9, fontweight='bold', color=lisible(couleurs[i]))
                    continue
                epaisseur = (.62 if seule else .8) / len(series)
                places = [r + (i - (len(series) - 1) / 2) * epaisseur for r in rangs]
                barres = (ax.barh if genre == 'barres_h' else ax.bar)(places, valeurs, epaisseur * .94, color=couleurs[i], label=nom)
                if len(series) * len(categories) <= 14:
                    ax.bar_label(barres, [afficher(v, 'axe') for v in valeurs], padding=3, fontsize=8.5, color=style.encre)
            axe_noms, axe_valeurs = (ax.yaxis, ax.xaxis) if genre == 'barres_h' else (ax.xaxis, ax.yaxis)
            axe_noms.set_ticks(rangs, categories)
            if genre == 'barres_h':
                ax.invert_yaxis()
                ax.margins(x=.12)
            elif max(map(len, categories), default=0) * len(categories) > 85:
                plt.setp(ax.get_xticklabels(), rotation=30, ha='right')
            if genre != 'barres_h':
                ax.margins(y=.14)
            axe_valeurs.set_major_locator(MaxNLocator(5))
            axe_valeurs.set_major_formatter(nombre)
            axe_valeurs.grid(True, color=style.filet, linewidth=.8)
            ax.set_axisbelow(True)
            for cote in ax.spines.values():
                cote.set_visible(False)
            ax.tick_params(length=0, colors=style.discret, labelsize=9)
            axe_noms.set_tick_params(labelcolor=style.encre)
            if bloc['unite']:
                ax.set_title(f'en {bloc["unite"]}', loc='left', fontsize=9, color=style.discret)
            if not seule:
                ax.legend(loc='lower right', bbox_to_anchor=(1, 1), ncols=min(4, len(series)), frameon=False, fontsize=9, labelcolor=style.encre)
        fig.savefig(chemin, dpi=200, bbox_inches='tight', transparent=svg, **({'metadata': {'Date': None, 'Creator': None}} if svg else {}))
        plt.close(fig)


# --- PDF ------------------------------------------------------------------------------------------------------

def document_pdf(chemin, titre_, blocs, style=None, sous_titre='', auteur='', date=None):
    from reportlab.lib.colors import HexColor
    from reportlab.lib.enums import TA_RIGHT
    from reportlab.lib.pagesizes import A4
    from reportlab.lib.styles import ParagraphStyle
    from reportlab.lib.units import mm
    from reportlab.pdfbase import pdfmetrics
    from reportlab.pdfbase.ttfonts import TTFont
    from reportlab.pdfgen.canvas import Canvas
    from reportlab.platypus import BaseDocTemplate, CondPageBreak, Flowable, Frame, Image, KeepTogether, NextPageTemplate, PageBreak, PageTemplate, Paragraph, Spacer, Table, TableStyle

    s, date = style or Style(), _date(date)
    for alias, nom in (('Corps', s.police), ('Titres', s.police_titres)):
        _, normal, gras = _polices_ttf(nom)
        pdfmetrics.registerFont(TTFont(alias, normal))
        pdfmetrics.registerFont(TTFont(alias + '-Gras', gras))
        pdfmetrics.registerFontFamily(alias, normal=alias, bold=alias + '-Gras', italic=alias, boldItalic=alias + '-Gras')
    couleur = HexColor
    largeur, marge = A4[0] - 40 * mm, 20 * mm

    def riche(contenu):
        return ''.join(f'<b>{_html.escape(m)}</b>' if g else _html.escape(m) for m, g in _gras(contenu)).replace('\u202f', INSECABLE).replace('\n', '<br/>')

    def forme(nom='Corps', taille=10, **o):
        return ParagraphStyle('f', fontName=nom, fontSize=taille, leading=o.pop('leading', taille * 1.45), textColor=couleur(o.pop('couleur', s.encre)), **o)

    corps, petit = forme(spaceAfter=7), forme(taille=8.5, couleur=s.discret, spaceBefore=3, spaceAfter=10)
    grand = (lambda t: t.upper()) if s.majuscules else (lambda t: t)
    sur_bande = sur(s.principale)
    p_titre = Paragraph(riche(grand(titre_)), forme('Titres-Gras', 24, couleur=sur_bande, leading=28))
    p_sous = Paragraph(riche(sous_titre), forme(taille=11.5, couleur=melange(sur_bande, s.principale, .12))) if sous_titre else None
    h_titre = p_titre.wrap(largeur, 1000)[1]
    h_sous = p_sous.wrap(largeur, 1000)[1] + 3 * mm if p_sous else 0
    bande = 30 * mm + h_titre + h_sous

    class Pagine(Canvas):
        def __init__(self, *a, **k):
            super().__init__(*a, **k)
            self._pages = []

        def showPage(self):
            self._pages.append(dict(self.__dict__))
            self._startPage()

        def save(self):
            for i, page in enumerate(self._pages, 1):
                self.__dict__.update(page)
                self.setFont('Corps', 8)
                self.setFillColor(couleur(s.discret))
                self.drawString(marge, 11 * mm, ' · '.join(x for x in (auteur, date) if x))
                self.drawRightString(A4[0] - marge, 11 * mm, f'{i} / {len(self._pages)}')
                super().showPage()
            super().save()

    def premiere(c, _):
        c.setFillColor(couleur(s.principale))
        c.rect(0, A4[1] - bande, A4[0], bande, stroke=0, fill=1)
        c.setFillColor(couleur(s.accent))
        c.rect(0, A4[1] - bande - 1.6 * mm, A4[0], 1.6 * mm, stroke=0, fill=1)
        c.setFont('Corps-Gras', 8.5)
        c.setFillColor(couleur(lisible(s.accent, s.principale, 4.5)))
        c.drawString(marge, A4[1] - 14 * mm, ' · '.join(x for x in (auteur, date) if x))
        p_titre.drawOn(c, marge, A4[1] - 19 * mm - h_titre)
        if p_sous:
            p_sous.drawOn(c, marge, A4[1] - 19 * mm - h_titre - h_sous)

    def suivante(c, _):
        c.setFont('Corps', 8)
        c.setFillColor(couleur(s.discret))
        c.drawString(marge, A4[1] - 12 * mm, titre_[:90])
        c.setStrokeColor(couleur(s.accent))
        c.setLineWidth(1.2)
        c.line(marge, A4[1] - 15 * mm, marge + 16 * mm, A4[1] - 15 * mm)

    class Chiffres(Flowable):
        def __init__(self, elements):
            super().__init__()
            self.lignes = [elements[i:i + 3] if len(elements) in (3, 5, 6, 9) else elements[i:i + 4] for i in range(0, len(elements), 3 if len(elements) in (3, 5, 6, 9) else 4)]
            self.width, self.height = largeur, 27 * mm * len(self.lignes) + 2 * mm

        def wrap(self, *_):
            return self.width, self.height

        def draw(self):
            c = self.canv
            for r, ligne in enumerate(self.lignes):
                l = (largeur - 4 * mm * (len(ligne) - 1)) / len(ligne)
                for i, (nom, valeur, detail) in enumerate(ligne):
                    x, y = i * (l + 4 * mm), self.height - (r + 1) * 27 * mm + 2 * mm
                    c.setFillColor(couleur(s.voile))
                    c.roundRect(x, y, l, 24 * mm, min(s.arrondi, 14) * .5, stroke=0, fill=1)
                    c.setFillColor(couleur(s.accent))
                    c.rect(x + 4 * mm, y + 20.6 * mm, 8 * mm, .8 * mm, stroke=0, fill=1)
                    place = l - 8 * mm
                    for contenu, police, taille, teinte, haut in ((str(nom), 'Corps', 8.5, s.discret, 15.6), (str(valeur), 'Titres-Gras', 16, s.titre, 8.4), (str(detail), 'Corps', 8, s.discret, 3.6)):
                        while taille > 5 and pdfmetrics.stringWidth(contenu, police, taille) > place:
                            taille -= .5
                        c.setFont(police, taille)
                        c.setFillColor(couleur(teinte))
                        c.drawString(x + 4 * mm, y + haut * mm, contenu)

    suite, dossier = [NextPageTemplate('suivante')], tempfile.mkdtemp()
    for rang, b in enumerate(blocs):
        genre = b['type']
        if genre == 'titre':
            n1 = b['niveau'] == 1
            # Un titre ne reste jamais seul en bas de page.
            suite += [CondPageBreak(38 * mm), Paragraph(riche(grand(b['texte']) if n1 else b['texte']), forme('Titres-Gras', 15 if n1 else 11.5, couleur=s.titre if n1 else s.encre, spaceBefore=12 if n1 else 7, spaceAfter=6 if n1 else 4, keepWithNext=1))]
        elif genre == 'texte':
            suite += [Paragraph(riche(b['texte']), corps)]
        elif genre == 'liste':
            for i, e in enumerate(b['elements'], 1):
                puce = f'{i}.' if b['numeros'] else '•'
                suite.append(Paragraph(riche(e), forme(leftIndent=6 * mm, bulletIndent=1 * mm, spaceAfter=3.5, bulletFontName='Corps-Gras', bulletFontSize=10, bulletColor=couleur(s.accent_lisible)), bulletText=puce))
            suite.append(Spacer(1, 5))
        elif genre == 'chiffres':
            suite += [Spacer(1, 4), Chiffres(b['elements']), Spacer(1, 8)]
        elif genre == 'encadre':
            t = Table([[[Paragraph(riche(b['titre']), forme('Titres-Gras', 11, couleur=s.titre, spaceAfter=3)), Paragraph(riche(b['texte']), forme())]]], colWidths=[largeur])
            t.setStyle(TableStyle([('BACKGROUND', (0, 0), (-1, -1), couleur(melange(s.accent, '#FFFFFF', .88))), ('LINEBEFORE', (0, 0), (0, -1), 3, couleur(s.accent)), ('LEFTPADDING', (0, 0), (-1, -1), 5 * mm), ('RIGHTPADDING', (0, 0), (-1, -1), 5 * mm), ('TOPPADDING', (0, 0), (-1, -1), 3.5 * mm), ('BOTTOMPADDING', (0, 0), (-1, -1), 4 * mm)]))
            suite += [Spacer(1, 4), t, Spacer(1, 10)]
        elif genre == 'tableau':
            suite += _tableau_pdf(b, s, largeur, riche, forme, petit, couleur)
        elif genre in ('graphique', 'image'):
            source = b.get('chemin')
            if genre == 'graphique':
                source = os.path.join(dossier, f'g{rang}.png')
                _dessiner(b, s, source)
            img = Image(source)
            naturelle = img.imageWidth * 72 / 200 if genre == 'graphique' and b['genre'] == 'anneau' else largeur
            echelle = min(min(largeur, naturelle) / img.imageWidth, 105 * mm / img.imageHeight)
            img.drawWidth, img.drawHeight, img.hAlign = img.imageWidth * echelle, img.imageHeight * echelle, 'LEFT'
            groupe = [img] if not b['legende'] else [Paragraph(riche(b['legende']), forme('Corps-Gras', 9.5, spaceBefore=5, spaceAfter=4)), img]
            suite += [KeepTogether(groupe), Spacer(1, 10)]
        elif genre == 'saut':
            suite.append(PageBreak())

    def cadre(haut):
        return Frame(marge, 18 * mm, largeur, A4[1] - haut - 18 * mm, 0, 0, 0, 0)

    doc = BaseDocTemplate(str(chemin), pagesize=A4, title=titre_, author=auteur or 'Donalde', subject=sous_titre, lang='fr-FR')
    doc.addPageTemplates([PageTemplate('premiere', [cadre(bande + 11 * mm)], onPage=premiere), PageTemplate('suivante', [cadre(24 * mm)], onPage=suivante)])
    try:
        doc.build(suite, canvasmaker=Pagine)
    finally:
        shutil.rmtree(dossier, ignore_errors=True)
    return str(chemin)


def _largeurs(b, largeur, minimum=.07):
    """Largeur de chaque colonne selon ce qu'elle contient."""
    lignes = b['lignes'][:200] + ([b['total']] if b['total'] else [])
    poids = []
    for j, (nom, genre, _) in enumerate(b['colonnes']):
        tailles = sorted(len(afficher(l[j], genre)) for l in lignes) or [1]
        # Un nombre ou un mot ne se coupe pas ; un texte long peut passer à la ligne.
        mots = max((len(m) for m in nom.split()), default=1) * 1.15
        poids.append(max(mots, tailles[-1] * 1.05 if genre != 'texte' else min(34, tailles[int(len(tailles) * .9) - 1] if len(tailles) > 4 else tailles[-1])) + 2)
    somme = sum(poids)
    parts = [max(minimum, p / somme) for p in poids]
    return [largeur * p / sum(parts) for p in parts]


def _tableau_pdf(b, s, largeur, riche, forme, petit, couleur):
    from reportlab.lib.enums import TA_RIGHT
    from reportlab.platypus import Paragraph, Spacer, Table, TableStyle

    taille = 9 if len(b['colonnes']) <= 6 else 7.5 if len(b['colonnes']) <= 9 else 6.5
    sur_tete = sur(s.principale)

    def cellules(ligne, police='Corps', teinte=None):
        return [Paragraph(riche(afficher(v, g)), forme(police, taille, couleur=teinte or s.encre, leading=taille * 1.3, alignment=TA_RIGHT if g != 'texte' else 0)) for v, (_, g, _) in zip(ligne, b['colonnes'])]

    donnees = [[Paragraph(riche(n), forme('Corps-Gras', taille, couleur=sur_tete, leading=taille * 1.3, alignment=TA_RIGHT if g != 'texte' else 0)) for n, g, _ in b['colonnes']]]
    donnees += [cellules(l) for l in b['lignes']]
    regles = [('BACKGROUND', (0, 0), (-1, 0), couleur(s.principale)), ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'), ('LINEBELOW', (0, 1), (-1, -1), .5, couleur(s.filet)),
              ('LEFTPADDING', (0, 0), (-1, -1), 6), ('RIGHTPADDING', (0, 0), (-1, -1), 6), ('TOPPADDING', (0, 0), (-1, -1), 4.5), ('BOTTOMPADDING', (0, 0), (-1, -1), 5.5)]
    regles += [('BACKGROUND', (0, i), (-1, i), couleur(s.voile)) for i in range(2, len(donnees), 2)]
    if b['total']:
        donnees.append(cellules(b['total'], 'Corps-Gras', s.titre))
        regles += [('BACKGROUND', (0, -1), (-1, -1), couleur('#FFFFFF')), ('LINEABOVE', (0, -1), (-1, -1), 1.4, couleur(s.principale))]
    t = Table(donnees, colWidths=_largeurs(b, largeur), repeatRows=1)
    t.setStyle(TableStyle(regles))
    tete = [Paragraph(riche(b['legende']), forme('Corps-Gras', 9.5, spaceBefore=5, spaceAfter=4, keepWithNext=1))] if b['legende'] else []
    return [*tete, t, Spacer(1, 12)]


# --- Word -----------------------------------------------------------------------------------------------------

def document_word(chemin, titre_, blocs, style=None, sous_titre='', auteur='', date=None):
    from docx import Document
    from docx.enum.table import WD_TABLE_ALIGNMENT
    from docx.enum.text import WD_ALIGN_PARAGRAPH
    from docx.oxml import OxmlElement
    from docx.oxml.ns import qn
    from docx.shared import Emu, Mm, Pt, RGBColor

    s, date = style or Style(), _date(date)
    doc = Document()
    page = doc.sections[0]
    page.page_width, page.page_height = Mm(210), Mm(297)
    page.left_margin = page.right_margin = Mm(20)
    page.top_margin, page.bottom_margin = Mm(22), Mm(20)
    largeur = Mm(170)

    def rvb(c): return RGBColor(*_rvb(c))

    def police(objet, nom, taille=None, teinte=None, gras=None):
        objet.font.name = nom
        rpr = objet.element.get_or_add_rPr() if hasattr(objet.element, 'get_or_add_rPr') else objet._element.get_or_add_rPr()
        fontes = rpr.find(qn('w:rFonts'))
        for cle in list(fontes.attrib):
            if 'Theme' in cle:
                del fontes.attrib[cle]
        for cle in ('w:ascii', 'w:hAnsi', 'w:eastAsia', 'w:cs'):
            fontes.set(qn(cle), nom)
        if taille: objet.font.size = Pt(taille)
        if teinte: objet.font.color.rgb = rvb(teinte)
        if gras is not None: objet.font.bold = gras

    styles = doc.styles
    police(styles['Normal'], s.police, 10.5, s.encre)
    styles['Normal'].paragraph_format.space_after = Pt(7)
    styles['Normal'].paragraph_format.line_spacing = 1.2
    langue = OxmlElement('w:lang')
    langue.set(qn('w:val'), 'fr-FR')
    styles['Normal'].element.get_or_add_rPr().append(langue)
    for nom, taille, teinte, avant, apres in (('Title', 24, sur(s.principale), 0, 4), ('Heading 1', 15, s.titre, 16, 6), ('Heading 2', 12, s.encre, 10, 4)):
        police(styles[nom], s.police_titres, taille, teinte, True)
        f = styles[nom].paragraph_format
        f.space_before, f.space_after, f.keep_with_next = Pt(avant), Pt(apres), True
        styles[nom].font.all_caps = s.majuscules and nom != 'Heading 2'
        for bordure in styles[nom].element.findall('.//' + qn('w:pBdr')):
            bordure.getparent().remove(bordure)
    for nom in ('List Bullet', 'List Number'):
        styles[nom].paragraph_format.space_after = Pt(3)

    def ecrire(p, contenu, **o):
        for morceau, gras in _gras(contenu):
            r = p.add_run(morceau)
            if gras or o.get('gras'): r.bold = True
            if 'taille' in o: r.font.size = Pt(o['taille'])
            if 'teinte' in o: r.font.color.rgb = rvb(o['teinte'])
            if 'police' in o: police(r, o['police'])
        return p

    def fond(cellule, c):
        tcpr = cellule._tc.get_or_add_tcPr()
        for ancien in tcpr.findall(qn('w:shd')):
            tcpr.remove(ancien)
        e = OxmlElement('w:shd')
        for cle, v in (('w:val', 'clear'), ('w:color', 'auto'), ('w:fill', c.lstrip('#'))):
            e.set(qn(cle), v)
        tcpr.append(e)

    def bords(cellule, **cotes):
        tcpr = cellule._tc.get_or_add_tcPr()
        e = tcpr.find(qn('w:tcBorders'))
        if e is None:
            e = OxmlElement('w:tcBorders')
            # L'ordre des balises compte pour Word : les bordures passent avant le fond.
            repere = tcpr.find(qn('w:shd'))
            tcpr.append(e) if repere is None else repere.addprevious(e)
        for cote in ('top', 'left', 'bottom', 'right'):
            if cote in cotes:
                b_ = OxmlElement(f'w:{cote}')
                for cle, v in (('w:val', 'single'), ('w:sz', str(int(cotes[cote][0] * 8))), ('w:space', '0'), ('w:color', cotes[cote][1].lstrip('#'))):
                    b_.set(qn(cle), v)
                e.append(b_)

    def grille(lignes, colonnes, largeurs, marges=(80, 110, 80, 110)):
        t = doc.add_table(lignes, colonnes)
        t.alignment, t.autofit = WD_TABLE_ALIGNMENT.CENTER, False
        pr = t._tbl.tblPr
        m = OxmlElement('w:tblCellMar')
        for cote, v in zip(('top', 'left', 'bottom', 'right'), marges):
            e = OxmlElement(f'w:{cote}')
            e.set(qn('w:w'), str(v))
            e.set(qn('w:type'), 'dxa')
            m.append(e)
        repere = pr.find(qn('w:tblLook'))
        pr.append(m) if repere is None else repere.addprevious(m)
        for j, l in enumerate(largeurs):
            t.columns[j].width = Emu(int(l))
            for c in t.columns[j].cells:
                c.width = Emu(int(l))
        for rangee in t.rows:
            e = OxmlElement('w:cantSplit')
            rangee._tr.get_or_add_trPr().append(e)
        return t

    def champ(p, code):
        for genre, contenu in (('begin', None), (None, code), ('separate', None), ('valeur', '1'), ('end', None)):
            r = p.add_run('1' if genre == 'valeur' else '')
            r.font.size, r.font.color.rgb = Pt(8), rvb(s.discret)
            if genre == 'valeur':
                continue
            e = OxmlElement('w:instrText' if genre is None else 'w:fldChar')
            if genre is None:
                e.set(qn('xml:space'), 'preserve')
                e.text = contenu
            else:
                e.set(qn('w:fldCharType'), genre)
            r._r.append(e)

    # Bandeau de titre
    t = grille(1, 1, [largeur], (260, 300, 260, 300))
    c = t.cell(0, 0)
    fond(c, s.principale)
    bords(c, bottom=(5, s.accent))
    infos = ' · '.join(x for x in (auteur, date) if x)
    ecrire(c.paragraphs[0], infos, gras=True, taille=9, teinte=lisible(s.accent, s.principale, 4.5))
    ecrire(c.add_paragraph(style='Title'), titre_)
    if sous_titre:
        ecrire(c.add_paragraph(), sous_titre, taille=11.5, teinte=melange(sur(s.principale), s.principale, .12)).paragraph_format.space_after = Pt(0)
    doc.add_paragraph().paragraph_format.space_after = Pt(2)

    pied = page.footer.paragraphs[0]
    ecrire(pied, f'{titre_[:70]} · {date}\t\t', taille=8, teinte=s.discret)
    pied.paragraph_format.tab_stops.clear_all()
    for ancien in styles['Footer'].element.findall('.//' + qn('w:tabs')):
        ancien.getparent().remove(ancien)
    from docx.enum.text import WD_TAB_ALIGNMENT
    pied.runs[0].text = pied.runs[0].text.replace('\t\t', '\t')
    pied.paragraph_format.tab_stops.add_tab_stop(largeur, WD_TAB_ALIGNMENT.RIGHT)
    champ(pied, 'PAGE')
    ecrire(pied, ' / ', taille=8, teinte=s.discret)
    champ(pied, 'NUMPAGES')

    dossier, liste_num = tempfile.mkdtemp(), 0
    for rang, b in enumerate(blocs):
        genre = b['type']
        if genre == 'titre':
            doc.add_heading(b['texte'], 1 if b['niveau'] == 1 else 2)
        elif genre == 'texte':
            for partie in str(b['texte']).split('\n'):
                ecrire(doc.add_paragraph(), partie)
        elif genre == 'liste':
            for i, e in enumerate(b['elements'], 1):
                if b['numeros']:
                    # Numéros écrits : chaque liste repart à 1, dans tous les logiciels.
                    p = doc.add_paragraph()
                    p.paragraph_format.left_indent, p.paragraph_format.first_line_indent, p.paragraph_format.space_after = Mm(7), Mm(-6), Pt(3)
                    p.paragraph_format.tab_stops.add_tab_stop(Mm(7))
                    ecrire(p, f'{i}.\t', gras=True, teinte=s.accent_lisible)
                    ecrire(p, e)
                else:
                    ecrire(doc.add_paragraph(style='List Bullet'), e)
        elif genre == 'chiffres':
            par = 3 if len(b['elements']) in (3, 5, 6, 9) else min(4, len(b['elements']))
            for debut in range(0, len(b['elements']), par):
                groupe = b['elements'][debut:debut + par]
                t = grille(1, len(groupe) * 2 - 1, [x for i in range(len(groupe)) for x in ([Mm(3)] if i else []) + [(largeur - Mm(3) * (len(groupe) - 1)) / len(groupe)]], (120, 140, 110, 100))
                for i, (nom, valeur, detail) in enumerate(groupe):
                    c = t.cell(0, i * 2)
                    fond(c, s.voile)
                    bords(c, top=(2.5, s.accent))
                    ecrire(c.paragraphs[0], nom, taille=9, teinte=s.discret).paragraph_format.space_after = Pt(1)
                    taille = 16 if len(str(valeur)) <= 13 else 13 if len(str(valeur)) <= 17 else 11
                    ecrire(c.add_paragraph(), valeur, gras=True, taille=taille, teinte=s.titre, police=s.police_titres).paragraph_format.space_after = Pt(1)
                    if detail:
                        ecrire(c.add_paragraph(), detail, taille=8.5, teinte=s.discret).paragraph_format.space_after = Pt(0)
                doc.add_paragraph().paragraph_format.space_after = Pt(2)
        elif genre == 'encadre':
            t = grille(1, 1, [largeur], (150, 240, 150, 200))
            c = t.cell(0, 0)
            fond(c, melange(s.accent, '#FFFFFF', .88))
            bords(c, left=(3, s.accent))
            ecrire(c.paragraphs[0], b['titre'], gras=True, taille=11, teinte=s.titre).paragraph_format.space_after = Pt(2)
            ecrire(c.add_paragraph(), b['texte']).paragraph_format.space_after = Pt(0)
            doc.add_paragraph().paragraph_format.space_after = Pt(2)
        elif genre == 'tableau':
            if b['legende']:
                p = ecrire(doc.add_paragraph(), b['legende'], gras=True, taille=10)
                p.paragraph_format.keep_with_next, p.paragraph_format.space_after = True, Pt(4)
            lignes = b['lignes'] + ([b['total']] if b['total'] else [])
            t = grille(len(lignes) + 1, len(b['colonnes']), _largeurs(b, largeur), (60, 90, 60, 90))
            e = OxmlElement('w:tblHeader')
            t.rows[0]._tr.get_or_add_trPr().append(e)
            taille = 9.5 if len(b['colonnes']) <= 6 else 8
            for i, rangee in enumerate(t.rows):
                est_total = b['total'] and i == len(lignes)
                for j, c in enumerate(rangee.cells):
                    nom, g, _ = b['colonnes'][j]
                    p = c.paragraphs[0]
                    p.paragraph_format.space_after = Pt(0)
                    p.paragraph_format.line_spacing = 1.05
                    if g != 'texte':
                        p.alignment = WD_ALIGN_PARAGRAPH.RIGHT
                    if i == 0:
                        fond(c, s.principale)
                        ecrire(p, nom, gras=True, taille=taille, teinte=sur(s.principale))
                        continue
                    ecrire(p, afficher(lignes[i - 1][j], g), taille=taille, **({'gras': True, 'teinte': s.titre} if est_total else {}))
                    if est_total:
                        bords(c, top=(1.5, s.principale))
                    else:
                        if i % 2 == 0: fond(c, s.voile)
                        bords(c, bottom=(.5, s.filet))
            doc.add_paragraph().paragraph_format.space_after = Pt(4)
        elif genre in ('graphique', 'image'):
            source = b.get('chemin')
            if genre == 'graphique':
                source = os.path.join(dossier, f'g{rang}.png')
                _dessiner(b, s, source)
            if b['legende']:
                p = ecrire(doc.add_paragraph(), b['legende'], gras=True, taille=10)
                p.paragraph_format.keep_with_next, p.paragraph_format.space_after = True, Pt(4)
            from PIL import Image as Photo
            with Photo.open(source) as im:
                l, h = im.size
            p = doc.add_paragraph()
            img = p.add_run().add_picture(source, width=min(largeur, Emu(int(Mm(105) * l / h)), Emu(int(l / 200 * 914400)) if genre == 'graphique' and b['genre'] == 'anneau' else largeur))
            img._inline.docPr.set('descr', b['legende'] or 'Illustration')
        elif genre == 'saut':
            doc.add_page_break()
    shutil.rmtree(dossier, ignore_errors=True)
    doc.core_properties.title, doc.core_properties.author, doc.core_properties.language = titre_, auteur or 'Donalde', 'fr-FR'
    doc.core_properties.comments = ''
    doc.save(str(chemin))
    return str(chemin)


# --- Page HTML ------------------------------------------------------------------------------------------------

def _pile(nom):
    serif = any(x in nom.lower() for x in SERIFS) and 'sans' not in nom.lower()
    return f"'{nom}', " + ("Georgia, 'Times New Roman', serif" if serif else "'Segoe UI', system-ui, -apple-system, Roboto, Arial, sans-serif")


def css(style=None):
    """Feuille de style de base, à reprendre aussi pour une page écrite à la main."""
    s = style or Style()
    clair = melange(s.fond, s.principale, .05)
    carte = '#FFFFFF' if contraste(s.fond, '#161616') > 9 else melange(s.fond, '#FFFFFF', .08)
    return f""":root{{--principale:{s.principale};--sur-principale:{sur(s.principale)};--accent:{s.accent};--sur-accent:{sur(s.accent)};--fond:{s.fond};--carte:{carte};--voile:{clair};--texte:{s.texte};--discret:{lisible(melange(s.texte, s.fond, .35), s.fond, 4.6)};--titre:{lisible(s.principale, s.fond)};--filet:{melange(s.fond, s.principale, .14)};--arrondi:{s.arrondi}px}}
*{{box-sizing:border-box}}html{{scroll-behavior:smooth;-webkit-text-size-adjust:100%}}
body{{margin:0;background:var(--fond);color:var(--texte);font:16px/1.65 {_pile(s.police)}}}
h1,h2,h3{{font-family:{_pile(s.police_titres)};line-height:1.15;text-wrap:balance;{'text-transform:uppercase;letter-spacing:.01em;' if s.majuscules else 'letter-spacing:-.015em;'}}}
h1{{font-size:clamp(2rem,5vw,3.4rem);margin:.3em 0}}h2{{font-size:clamp(1.4rem,3vw,2rem);color:var(--titre);margin:2.2em 0 .6em}}h3{{font-size:1.15rem;margin:1.6em 0 .4em}}
p{{margin:0 0 1em;max-width:70ch}}img,svg{{max-width:100%;height:auto}}a{{color:var(--titre)}}
.contenu{{width:min(1080px,100% - 40px);margin-inline:auto}}
.bandeau{{background:var(--principale);color:var(--sur-principale);padding:clamp(40px,8vw,92px) 0;border-bottom:6px solid var(--accent)}}
.bandeau p{{font-size:1.15rem;opacity:.88;margin:0}}.surtitre{{font-size:.82rem!important;font-weight:700;letter-spacing:.08em;text-transform:uppercase;opacity:1!important}}
.menu{{position:sticky;top:0;z-index:2;background:var(--fond);border-bottom:1px solid var(--filet)}}.menu div{{display:flex;gap:22px;overflow-x:auto;padding:12px 0}}.menu a{{white-space:nowrap;text-decoration:none;font-weight:600;font-size:.93rem}}.menu a:hover{{text-decoration:underline}}h2[id]{{scroll-margin-top:64px}}
main{{padding:12px 0 72px}}
.chiffres{{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:16px;margin:24px 0}}
.chiffre{{background:var(--carte);border:1px solid var(--filet);border-top:4px solid var(--accent);border-radius:var(--arrondi);padding:18px 20px}}
.chiffre b{{display:block;font:700 1.7rem/1.2 {_pile(s.police_titres)};color:var(--titre);margin:4px 0;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}}.chiffre span,.chiffre small{{color:var(--discret);font-size:.9rem}}
figure{{margin:28px 0}}figcaption{{font-weight:700;margin-bottom:10px}}.cadre{{background:#FFFFFF;border:1px solid var(--filet);border-radius:var(--arrondi);padding:18px;overflow-x:auto}}.cadre>svg{{display:block;margin:auto}}.large>svg{{width:100%;min-width:440px;max-width:860px}}
.tableau{{overflow-x:auto;background:var(--carte);border:1px solid var(--filet);border-radius:var(--arrondi)}}table{{width:100%;border-collapse:collapse;font-size:.95rem;font-variant-numeric:tabular-nums}}
th{{background:var(--principale);color:var(--sur-principale);text-align:left;font-weight:600}}th,td{{padding:11px 16px}}td{{border-top:1px solid var(--filet)}}tbody tr:nth-child(even){{background:var(--voile)}}.n{{text-align:right;white-space:nowrap}}tfoot td{{font-weight:700;color:var(--titre);border-top:2px solid var(--principale)}}
.encadre{{background:color-mix(in srgb,var(--accent) 12%,var(--fond));border-left:5px solid var(--accent);border-radius:0 var(--arrondi) var(--arrondi) 0;padding:18px 22px;margin:28px 0}}.encadre strong{{display:block;color:var(--titre);font-size:1.08rem;margin-bottom:4px}}.encadre p{{margin:0}}
li{{margin:.35em 0;max-width:70ch}}li::marker{{color:{lisible(s.accent, s.fond, 3)};font-weight:700}}
.bouton{{display:inline-block;background:var(--accent);color:var(--sur-accent);font-weight:700;text-decoration:none;padding:13px 26px;border-radius:min(var(--arrondi),999px)}}
.cartes{{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:20px;margin:24px 0}}.carte{{background:var(--carte);border:1px solid var(--filet);border-radius:var(--arrondi);padding:24px}}.carte h3{{margin-top:0}}
footer{{background:var(--voile);border-top:1px solid var(--filet);padding:26px 0;color:var(--discret);font-size:.9rem}}footer p{{margin:0}}
@media(max-width:560px){{th,td{{padding:9px 11px}}.chiffres{{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}}.chiffre{{padding:13px 14px}}.chiffre b{{font-size:1.25rem}}}}
@media(prefers-reduced-motion:reduce){{html{{scroll-behavior:auto}}}}
@media print{{.menu{{display:none}}body{{font-size:11pt}}.bandeau{{padding:28px 0}}*{{print-color-adjust:exact;-webkit-print-color-adjust:exact}}figure,.encadre,.chiffre,tr{{break-inside:avoid}}}}"""


def page_html(chemin, titre_, blocs, style=None, sous_titre='', auteur='', date=None, menu=False):
    s, date = style or Style(), _date(date)

    def riche(contenu):
        return ''.join(f'<strong>{_html.escape(m)}</strong>' if g else _html.escape(m) for m, g in _gras(contenu)).replace('\n', '<br>')

    corps, liens, dossier = [], [], tempfile.mkdtemp()
    for rang, b in enumerate(blocs):
        genre = b['type']
        legende = f'<figcaption>{riche(b["legende"])}</figcaption>' if b.get('legende') else ''
        if genre == 'titre':
            if b['niveau'] == 1:
                liens.append((f's{rang}', b['texte']))
                corps.append(f'<h2 id="s{rang}">{riche(b["texte"])}</h2>')
            else:
                corps.append(f'<h3>{riche(b["texte"])}</h3>')
        elif genre == 'texte':
            corps.append(f'<p>{riche(b["texte"])}</p>')
        elif genre == 'liste':
            balise = 'ol' if b['numeros'] else 'ul'
            corps.append(f'<{balise}>' + ''.join(f'<li>{riche(e)}</li>' for e in b['elements']) + f'</{balise}>')
        elif genre == 'chiffres':
            corps.append('<div class="chiffres">' + ''.join(f'<div class="chiffre"><span>{riche(n)}</span><b>{riche(v)}</b>{f"<small>{riche(d)}</small>" if d else ""}</div>' for n, v, d in b['elements']) + '</div>')
        elif genre == 'encadre':
            corps.append(f'<div class="encadre"><strong>{riche(b["titre"])}</strong><p>{riche(b["texte"])}</p></div>')
        elif genre == 'tableau':
            def rangee(ligne, balise='td'):
                return '<tr>' + ''.join(f'<{balise}{chr(32) + "class=" + chr(34) + "n" + chr(34) if g != "texte" else ""}>{riche(afficher(v, g))}</{balise}>' for v, (_, g, _) in zip(ligne, b['colonnes'])) + '</tr>'
            pied = f'<tfoot>{rangee(b["total"])}</tfoot>' if b['total'] else ''
            corps.append(f'<figure>{legende}<div class="tableau" tabindex="0"><table><thead>{rangee([n for n, _, _ in b["colonnes"]], "th")}</thead><tbody>{"".join(map(rangee, b["lignes"]))}</tbody>{pied}</table></div></figure>')
        elif genre == 'graphique':
            source = os.path.join(dossier, f'g{rang}.svg')
            _dessiner(b, s, source)
            with open(source, encoding='utf-8') as f:
                dessin = f.read()
            dessin = re.sub(r'<style.*?</style>', '', dessin[dessin.index('<svg'):], flags=re.S)
            dessin = re.sub(r'\b(id="|url\(#|href="#)', lambda m: m.group(1) + f'g{rang}-', dessin)
            description = _html.escape(f'Graphique : {b["legende"] or ", ".join(b["series"])}', quote=True)
            corps.append(f'<figure>{legende}<div class="cadre{'' if b['genre'] == 'anneau' else ' large'}">{dessin.replace("<svg", f"<svg role={chr(34)}img{chr(34)} aria-label={chr(34)}{description}{chr(34)}", 1)}</div></figure>')
        elif genre == 'image':
            corps.append(f'<figure>{legende}<img src="{image_integree(b["chemin"])}" alt="{_html.escape(b["legende"], quote=True)}"></figure>')
        elif genre == 'saut':
            corps.append('<div style="break-after:page"></div>')
    shutil.rmtree(dossier, ignore_errors=True)
    navigation = '<nav class="menu"><div class="contenu">' + ''.join(f'<a href="#{i}">{riche(t)}</a>' for i, t in liens) + '</div></nav>' if menu and len(liens) > 1 else ''
    infos = ' · '.join(x for x in (auteur, date) if x)
    page = f"""<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{_html.escape(titre_)}</title>
<style>
{css(s)}
</style>
</head>
<body>
<header class="bandeau"><div class="contenu"><p class="surtitre" style="color:{lisible(s.accent, s.principale, 4.5)}">{riche(infos)}</p><h1>{riche(titre_)}</h1>{f'<p>{riche(sous_titre)}</p>' if sous_titre else ''}</div></header>
{navigation}
<main class="contenu">
{chr(10).join(corps)}
</main>
<footer><div class="contenu"><p>{riche(infos)}</p></div></footer>
</body>
</html>
"""
    with open(chemin, 'w', encoding='utf-8') as f:
        f.write(page)
    return str(chemin)


def image_integree(chemin):
    """Image placée dans la page elle-même (« data: »), pour un fichier qui s'ouvre partout."""
    with open(chemin, 'rb') as f:
        return f'data:{mimetypes.guess_type(str(chemin))[0] or "image/png"};base64,{base64.b64encode(f.read()).decode()}'


# --- Excel ----------------------------------------------------------------------------------------------------

def feuille(nom, colonnes, lignes, total=(), graphique=None, note='', titre=''):
    """« total » : noms des colonnes à sommer ; « graphique » : (genre, colonne des noms, [colonnes de valeurs])."""
    cols = [_colonne(c) for c in colonnes]
    noms = [c[0] for c in cols]
    for i, l in enumerate(lignes):
        if len(l) != len(cols):
            raise ValueError(f'Feuille « {nom} » : la ligne {i + 1} a {len(l)} valeurs pour {len(cols)} colonnes.')
    for x in [*total, *([graphique[1], *graphique[2]] if graphique else [])]:
        if x not in noms:
            raise ValueError(f'Feuille « {nom} » : colonne « {x} » inconnue.')
    nom = re.sub(r"[\[\]:*?/\\']", ' ', nom).strip()[:31]
    return {'nom': nom, 'titre': titre or nom, 'colonnes': cols, 'lignes': [list(l) for l in lignes], 'total': list(total), 'graphique': graphique, 'note': note}


def classeur_excel(chemin, titre_, feuilles, style=None, sous_titre='', auteur='', date=None, chiffres=()):
    """« chiffres » : (libellé, (feuille, colonne sommée) ou formule « =… », genre[, valeur calculée]) en tête de la synthèse."""
    import xlsxwriter
    from xlsxwriter.utility import xl_col_to_name, xl_rowcol_to_cell

    s, date = style or Style(), _date(date)
    classeur = xlsxwriter.Workbook(str(chemin), {'default_date_format': 'dd/mm/yyyy', 'strings_to_formulas': False, 'strings_to_urls': False, 'nan_inf_to_errors': True})
    classeur.set_properties({'title': titre_, 'author': auteur or 'Donalde', 'subject': sous_titre})
    classeur.set_calc_mode('auto')
    formats_nombre = {'montant': '#,##0;[Red]-#,##0;"-"', 'nombre': '#,##0.##', 'entier': '#,##0', 'pourcent': '0.0%', 'date': 'dd/mm/yyyy'}
    caches = {}

    def f(**o):
        cle = tuple(sorted(o.items()))
        if cle not in caches:
            caches[cle] = classeur.add_format({'font_name': s.police, 'font_size': 10.5, 'font_color': s.encre, 'valign': 'vcenter', **o})
        return caches[cle]

    def genre_fin(genre, valeurs):
        return 'entier' if genre == 'nombre' and all(float(v).is_integer() for v in valeurs if isinstance(v, (int, float))) else genre

    def bandeau(ws, contenu, dessous, colonnes):
        ws.hide_gridlines(2)
        ws.set_default_row(18)
        ws.set_row(0, 34)
        ws.set_row(1, 20)
        ws.set_row(2, 4)
        for j in range(colonnes):
            ws.write_blank(0, j, None, f(bg_color=s.principale))
            ws.write_blank(1, j, None, f(bg_color=s.principale))
            ws.write_blank(2, j, None, f(bg_color=s.accent))
        ws.write_string(0, 0, contenu, f(bold=True, font_size=16, font_name=s.police_titres, font_color=sur(s.principale), bg_color=s.principale, indent=1))
        ws.write_string(1, 0, dessous, f(font_size=10, font_color=melange(sur(s.principale), s.principale, .15), bg_color=s.principale, indent=1))

    def imprimer(ws, paysage, tete=None, lignes=0):
        ws.set_paper(9)
        ws.set_landscape() if paysage else ws.set_portrait()
        ws.fit_to_pages(1, 1 if lignes <= 40 else 0)
        ws.set_margins(.5, .5, .6, .7)
        ws.set_footer(f'&L&8{titre_[:60].replace("&", "&&")}&R&8&P / &N')
        if tete is not None:
            ws.repeat_rows(tete)

    infos = ' · '.join(x for x in (sous_titre, auteur, date) if x)
    synthese = classeur.add_worksheet('Synthèse') if chiffres else None
    reperes = {}
    prepares = []
    for fe in feuilles:
        ws = classeur.add_worksheet(fe['nom'])
        ws.set_tab_color(s.principale)
        noms = [c[0] for c in fe['colonnes']]
        debut, fin = 5, 5 + len(fe['lignes']) - 1
        bandeau(ws, fe['titre'], infos if not chiffres else f'{titre_} · {date}', max(len(noms), 4))
        genres = [genre_fin(g, [l[j] for l in fe['lignes']]) for j, (_, g, _) in enumerate(fe['colonnes'])]
        ws.set_row(4, 32 if any(len(n) > 14 for n in noms) else 24)
        for j, (nom, g, _) in enumerate(fe['colonnes']):
            ws.write_string(4, j, nom, f(bold=True, font_color=sur(s.principale), bg_color=lisible(s.principale, '#FFFFFF', 3), text_wrap=True, align='right' if g not in ('texte', 'date') else 'left', indent=2 if g not in ('texte', 'date') else 1))
            textes = [len(afficher(l[j], g)) for l in fe['lignes']]
            somme = sum(l[j] for l in fe['lignes'] if isinstance(l[j], (int, float)) and not isinstance(l[j], bool)) if nom in fe['total'] else 0
            ws.set_column(j, j, min(48, max(11, max(map(len, nom.split()), default=0) * 1.15 + 6, (max(textes, default=0)) * 1.12 + 3, len(afficher(somme, g)) * 1.2 + 3)))
        for i, ligne in enumerate(fe['lignes']):
            r = debut + i
            for j, (v, g) in enumerate(zip(ligne, genres)):
                o = {'bottom': 1, 'bottom_color': s.filet, **({'bg_color': s.voile} if i % 2 else {})}
                o |= {'num_format': formats_nombre[g], 'align': 'right', 'indent': 1} if g in formats_nombre else {'indent': 1}
                if g == 'date': o |= {'align': 'left'}
                if g == 'texte' and len(str(v or '')) > 44: o |= {'text_wrap': True}
                formule = fe['colonnes'][j][2]
                if formule:
                    ref = re.sub(r'\{([^}]+)\}', lambda m: xl_rowcol_to_cell(r, noms.index(m.group(1))), formule)
                    ws.write_formula(r, j, ref, f(**o), v if v is not None else 0)
                elif v is None or v == '':
                    ws.write_blank(r, j, None, f(**o))
                elif isinstance(v, (dt.date, dt.datetime)):
                    ws.write_datetime(r, j, v, f(**o))
                elif isinstance(v, (int, float)) and not isinstance(v, bool):
                    ws.write_number(r, j, v, f(**o))
                else:
                    ws.write_string(r, j, str(v), f(**o))
        r = fin + 1
        if fe['total'] and fe['lignes']:
            for j, (nom, g) in enumerate(zip(noms, genres)):
                o = {'bold': True, 'font_color': s.titre, 'top': 2, 'top_color': s.principale}
                if nom in fe['total']:
                    somme = sum(l[j] for l in fe['lignes'] if isinstance(l[j], (int, float)))
                    col = xl_col_to_name(j)
                    # SOUS.TOTAL suit les filtres : le total est celui des lignes affichées.
                    ws.write_formula(r, j, f'=SUBTOTAL(109,{col}{debut + 1}:{col}{fin + 1})', f(**o, num_format=formats_nombre.get(g, '#,##0'), align='right', indent=1), somme)
                    reperes[(fe['nom'], nom)] = (f"=SUM('{fe['nom']}'!{col}{debut + 1}:{col}{fin + 1})", somme, g)
                else:
                    ws.write_string(r, j, 'Total' if j == 0 else '', f(**o, indent=1))
            r += 1
        if fe['note']:
            ws.write_string(r + 1, 0, fe['note'], f(font_size=9.5, font_color=s.discret, indent=1))
        ws.freeze_panes(5, 1 if len(noms) > 4 else 0)
        if fe['lignes']:
            ws.autofilter(4, 0, fin, len(noms) - 1)
        imprimer(ws, len(noms) > 5, 4, len(fe['lignes']))
        if fe['graphique'] and fe['lignes']:
            g = _graphique_excel(classeur, fe, noms, debut, fin, s)
            prepares.append(g)
            if synthese is None:
                ws.insert_chart(4, len(noms) + 1, g)

    if synthese is not None:
        ws = synthese
        ws.set_tab_color(s.accent)
        # Trois cartes par rangée séparées par une colonne étroite, puis les graphiques sur la même largeur.
        ws.set_column(0, 10, 13)
        ws.set_column(3, 3, 2)
        ws.set_column(7, 7, 2)
        bandeau(ws, titre_, infos, 11)
        r = 4
        for i, element in enumerate(chiffres):
            nom, source, g = (*element, 'montant')[:3] if len(element) == 2 else element[:3]
            if isinstance(source, str):
                formule, valeur = source, element[3] if len(element) > 3 else 0
            else:
                if tuple(source) not in reperes:
                    raise ValueError(f'Synthèse : « {source[1]} » n’est pas totalisée dans la feuille « {source[0]} ».')
                formule, valeur, _ = reperes[tuple(source)]
            c, l = (i % 3) * 4, r + (i // 3) * 3
            ws.set_row(l, 22)
            ws.set_row(l + 1, 32)
            ws.set_row(l + 2, 10)
            ws.merge_range(l, c, l, c + 2, nom, f(font_size=10, font_color=s.discret, bg_color=s.voile, top=5, top_color=s.accent, indent=1))
            ws.merge_range(l + 1, c, l + 1, c + 2, '', f(bold=True, font_size=18, font_name=s.police_titres, font_color=s.titre, bg_color=s.voile, align='left', indent=1, num_format=formats_nombre.get(genre_fin(g, [valeur]), '#,##0')))
            ws.write_formula(l + 1, c, formule, f(bold=True, font_size=18, font_name=s.police_titres, font_color=s.titre, bg_color=s.voile, align='left', indent=1, num_format=formats_nombre.get(genre_fin(g, [valeur]), '#,##0')), valeur)
        r += -(-len(chiffres) // 3) * 3 + 1
        for i, g in enumerate(prepares):
            g.set_size({'width': 900 if len(prepares) == 1 else 444, 'height': 320})
            ws.insert_chart(r + (i // 2) * 14, 0, g, {'x_offset': (i % 2) * 456})
        imprimer(ws, True)
        ws.activate()
    classeur.close()
    return str(chemin)


def _graphique_excel(classeur, fe, noms, debut, fin, s):
    genre, axe, valeurs = fe['graphique']
    sorte = {'barres': 'column', 'barres_h': 'bar', 'lignes': 'line', 'anneau': 'doughnut'}[genre]
    g = classeur.add_chart({'type': sorte})
    couleurs = s.series
    x = noms.index(axe)
    for i, nom in enumerate(valeurs):
        j, c = noms.index(nom), couleurs[i % len(couleurs)]
        serie = {'name': [fe['nom'], 4, j], 'categories': [fe['nom'], debut, x, fin, x], 'values': [fe['nom'], debut, j, fin, j], 'gap': 60}
        if genre == 'lignes':
            serie |= {'line': {'color': c, 'width': 2.25}, 'marker': {'type': 'circle', 'size': 6, 'fill': {'color': c}, 'border': {'color': '#FFFFFF'}}}
        elif genre == 'anneau':
            serie |= {'points': [{'fill': {'color': couleurs[k % len(couleurs)]}} for k in range(fin - debut + 1)], 'data_labels': {'percentage': True, 'font': {'color': '#FFFFFF', 'bold': True}}}
        else:
            serie |= {'fill': {'color': c}, 'border': {'none': True}}
        g.add_series(serie)
    police = {'name': s.police, 'size': 9, 'color': s.discret}
    g.set_title({'name': f"{fe['titre']} : {', '.join(valeurs)}", 'name_font': {'name': s.police_titres, 'size': 12, 'bold': True, 'color': s.titre}, 'overlay': False})
    g.set_legend({'none': True} if genre != 'anneau' and len(valeurs) == 1 else {'position': 'bottom', 'font': police})
    sans_trait = {'num_font': police, 'line': {'none': True}, 'major_tick_mark': 'none'}
    axe_v = {**sans_trait, 'num_format': '#,##0', 'major_gridlines': {'visible': True, 'line': {'color': s.filet, 'width': .75}}}
    axe_n = {**sans_trait, 'major_gridlines': {'visible': False}}
    if genre == 'barres_h':
        g.set_x_axis(axe_v)
        g.set_y_axis({**axe_n, 'reverse': True})
    elif genre != 'anneau':
        g.set_x_axis(axe_n)
        g.set_y_axis(axe_v)
    g.set_chartarea({'border': {'color': s.filet}, 'fill': {'color': '#FFFFFF'}})
    g.set_size({'width': 640, 'height': 340})
    return g


# --- Relecture ------------------------------------------------------------------------------------------------

def verifier(chemin):
    """Défauts repérés dans un fichier fini ; liste vide si tout va bien."""
    chemin, defauts = str(chemin), []
    if not os.path.exists(chemin) or os.path.getsize(chemin) == 0:
        return ['Fichier absent ou vide.']
    suffixe = chemin.lower().rsplit('.', 1)[-1]
    if suffixe in ('html', 'htm'):
        with open(chemin, encoding='utf-8') as f:
            page = f.read()
        # Un lien cliquable vers un site est permis ; tout ce que la page chargerait d'ailleurs ne s'affichera pas.
        if re.search(r'<(?:script|link|img|iframe|source|video)\b[^>]*\b(?:src|href)\s*=\s*["\']?(?:https?:)?//', page, re.I) or re.search(r'url\(\s*["\']?(?:https?:)?//|@import', page, re.I):
            defauts.append('La page appelle un fichier extérieur (police, image, script) : intègre-le ou retire-le.')
        if re.search(r'<script\b|\son[a-z]+\s*=\s*["\']', page, re.I):
            defauts.append('La page contient un programme : il ne tournera pas dans l’aperçu. Préfère HTML et CSS seuls (details, :target, :checked).')
        if 'name="viewport"' not in page:
            defauts.append('Il manque la balise viewport : la page sera illisible sur téléphone.')
        if not re.search(r'<title>\s*\S', page):
            defauts.append('Il manque un titre de page.')
        if re.search(r'lorem ipsum|\bTODO\b|\bXXX\b', page):
            defauts.append('Il reste du texte de remplissage.')
    elif suffixe in ('xlsx', 'xlsm'):
        import openpyxl
        formules, valeurs = openpyxl.load_workbook(chemin), openpyxl.load_workbook(chemin, data_only=True)
        for ws in formules:
            for ligne in ws.iter_rows():
                for c in ligne:
                    v = valeurs[ws.title][c.coordinate].value
                    if isinstance(v, str) and v.startswith('#') and v.rstrip('!?/0AN').isupper():
                        defauts.append(f'{ws.title}!{c.coordinate} : erreur {v}.')
                    if c.data_type == 'f' and v is None:
                        defauts.append(f'{ws.title}!{c.coordinate} : formule sans valeur calculée (recalcule le classeur avec LibreOffice).')
                    if len(defauts) > 20:
                        return defauts
    elif suffixe == 'pdf':
        import pypdf
        lecture = pypdf.PdfReader(chemin)
        for i, page in enumerate(lecture.pages, 1):
            contenu = page.extract_text() or ''
            if not contenu.strip() and not page.images:
                defauts.append(f'Page {i} vide.')
            if '■' in contenu or '\ufffd' in contenu:
                defauts.append(f'Page {i} : caractère que la police ne sait pas écrire.')
    elif suffixe == 'docx':
        from docx import Document
        doc = Document(chemin)
        if not any(p.text.strip() for p in doc.paragraphs) and not doc.tables:
            defauts.append('Document vide.')
    return defauts


def apercu(chemin, dossier='/tmp/apercus', pages=6):
    """Images des premières pages, à regarder avant de remettre le fichier (vide si la conversion est impossible)."""
    os.makedirs(dossier, exist_ok=True)
    chemin = str(chemin)
    base = os.path.splitext(os.path.basename(chemin))[0]
    if not chemin.lower().endswith('.pdf'):
        bureau = shutil.which('soffice') or shutil.which('libreoffice')
        if bureau is None:
            return []
        subprocess.run([bureau, '--headless', '--convert-to', 'pdf', '--outdir', dossier, chemin], capture_output=True, timeout=120, check=False)
        chemin = os.path.join(dossier, base + '.pdf')
        if not os.path.exists(chemin):
            return []
    import pypdfium2
    images = []
    pdf = pypdfium2.PdfDocument(chemin)
    for i in range(min(pages, len(pdf))):
        sortie = os.path.join(dossier, f'{base}-{i + 1}.png')
        pdf[i].render(scale=1.4).to_pil().save(sortie)
        images.append(sortie)
    pdf.close()
    return images
