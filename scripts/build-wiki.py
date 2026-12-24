#!/usr/bin/env python3
"""Builds the GitHub wiki pages from HANDBUCH.md (the full documentation; README.md is the short overview).

Usage: python3 scripts/build-wiki.py <output-dir> <version>
The workflow .github/workflows/wiki.yml runs this on every push to main that changes
HANDBUCH.md, this script or the version, and pushes the pages to openwehr.wiki.git.
The Handbuch stays the source; the wiki is a snapshot per version.
"""
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
REPO = 'https://github.com/roberteinsle/openwehr'
src = open(os.path.join(ROOT, 'HANDBUCH.md'), encoding='utf-8').read().split('\n')
out, version = sys.argv[1], sys.argv[2]


def slug(h):
    h = re.sub(r'[^\w\- ]', '', h.strip().lower(), flags=re.UNICODE)
    return h.replace(' ', '-')


def page_name(title):
    t = re.sub(r'\(.*?\)', '', title.replace('&', 'und').replace('`', '')).strip()
    t = re.sub(r'[^\w\- äöüÄÖÜß]', '', t)
    return re.sub(r'\s+', '-', t.strip())


secs, cur = [], None
for line in src:
    if line.startswith('## '):
        cur = {'title': line[3:].strip(), 'lines': []}
        secs.append(cur)
    elif cur is not None:
        cur['lines'].append(line)
intro = src[2:src.index(next(l for l in src if l.startswith('## ')))]
S = {s['title']: s for s in secs}
pages, anchor = {}, {}


def add(page, title, lines, readme_titles):
    pages[page] = (title, lines)
    for t in readme_titles:
        anchor[slug(t)] = page


def sub(lines, name):
    o, on = [], False
    for l in lines:
        if l.startswith('### '):
            on = l[4:].strip().startswith(name)
        if on:
            o.append(l)
    return o


# "## Funktionen" belongs to the Fahrzeugbuchung, apart from the core parts
fun = S['Funktionen']['lines']
booking = ['Rollen', 'Kalender', 'Buchen', 'Nachrichten zur Buchung', 'Konflikte und Entscheidungen', 'Fahrzeug-Monitor']
fb = S['Fahrzeugbuchung']['lines'] + ['']
for n in booking:
    fb += sub(fun, n)
add('Fahrzeugbuchung', 'Fahrzeugbuchung', fb, ['Fahrzeugbuchung', 'Funktionen'])
add('Anmeldung-und-Profil', 'Anmeldung und Profil', sub(fun, 'Anmeldung') + sub(fun, 'Profil') + sub(fun, 'Feedback'), [])
add('Admin-Bereich', 'Admin-Bereich', sub(fun, 'Admin-Bereich') + sub(fun, 'Wachen-Monitor') + sub(fun, 'DIVERA-Webhook') + sub(fun, 'E-Mails'), [])
for h in ['Anmeldung', 'Profil', 'Feedback']:
    anchor[slug(h)] = 'Anmeldung-und-Profil'
for h in ['Admin-Bereich (`/admin`)', 'E-Mails']:
    anchor[slug(h)] = 'Admin-Bereich'
anchor[slug('Wachen-Monitor')] = 'Admin-Bereich#wachen-monitor'
anchor[slug('DIVERA-Webhook')] = 'Admin-Bereich#divera-webhook'
for h in booking:
    anchor[slug(h)] = 'Fahrzeugbuchung'

about = ['Tech-Stack', 'Lizenz', 'Ideen und Weiterentwicklung']
modules = []
for s in secs:
    t = s['title']
    if t in ('Fahrzeugbuchung', 'Funktionen', 'Module im Überblick', *about):
        continue
    p = page_name(t)
    add(p, t, s['lines'], [t])
    for l in s['lines']:
        if l.startswith('### '):
            anchor[slug(l[4:])] = p + '#' + slug(l[4:])
    if t not in ('Erste Schritte auf dem Handy', 'Startseite und Navigation', 'Installation', 'Konfiguration', 'Karten einrichten', 'Datenschutz für Betreiber', 'Sicherheit',
                 'Bestand'):  # a core page, not a module: the list below is the module count people see
        modules.append(p)
extra = []
for t in about:
    if t in S:
        extra += ['## ' + t] + S[t]['lines']
add('Über-openwehr', 'Über openwehr', extra, about)


def fix(text):
    def repl(m):
        label, target = m.group(1), m.group(2)
        if target.startswith('#'):
            return f'[{label}]({anchor.get(target[1:], target)})'
        if re.match(r'^(https?:|mailto:)', target):
            return m.group(0)
        return f'[{label}]({REPO}/blob/main/{target})'
    return re.sub(r'\[([^\]]+)\]\(([^)\s]+)\)', repl, text)


os.makedirs(out, exist_ok=True)
for p, (title, lines) in pages.items():
    body = re.sub(r'^### ', '## ', '\n'.join(lines).strip('\n'), flags=re.M)
    open(f'{out}/{p}.md', 'w', encoding='utf-8').write(fix(body) + '\n')

overview = fix('\n'.join(S['Module im Überblick']['lines']).strip('\n'))
intro_text = fix(' '.join(l for l in intro if l.strip()))
open(f'{out}/Home.md', 'w', encoding='utf-8').write(f"""**openwehr** – {intro_text}

Dieses Wiki beschreibt, was openwehr kann und wie es eingerichtet wird – für Wehrführung, Admins, Rollenträger und Mitglieder. Stand: **{version}**. Die Grundlage ist das [Handbuch]({REPO}/blob/main/HANDBUCH.md) im Repository; bei Abweichungen gilt es.

**Fragen, Ideen und Austausch:** im [Forum auf openwehr.de](https://www.openwehr.de/forum) – Antworten helfen auch anderen Wehren. Bestätigte Fehler bitte als [Issue]({REPO}/issues/new/choose).

## Einstieg
- [[Installation]] – Server, Coolify, Datenbank, erste Schritte, Updates und Sicherungen
- [[Konfiguration]] – Umgebungsvariablen
- [[Karten einrichten|Karten-einrichten]] – Hydranten, Objekte und Alarmkarte ohne Schlüssel, Google freiwillig
- [[Erste Schritte auf dem Handy|Erste-Schritte-auf-dem-Handy]] – für Kameraden: App aufs Handy, anmelden, Passkey, Push
- [[Startseite und Navigation|Startseite-und-Navigation]] – Startseite, Suche, Glocke, Modulleiste, Personalakte
- [[Anmeldung und Profil|Anmeldung-und-Profil]] – Login ohne Passwort, Profil, Feedback
- [[Admin-Bereich]] – Kameraden, Abteilungen, Funktionen, Module, Wachen-Monitor, E-Mail-Texte, Logs
- [[Datenschutz für Betreiber|Datenschutz-für-Betreiber]] – Pflichten der Wehr, Kinder und Jugendliche, Vorlage für die Datenschutzhinweise
- [[Sicherheit]] – Updates, Prüfungen, Lücken melden

## Module im Überblick
{overview}

Weitere Infos: [[Über openwehr|Über-openwehr]] (Technik, Lizenz, Ideen) · [Releases]({REPO}/releases) · [www.openwehr.de](https://www.openwehr.de)
""")
side = ['**[[Startseite|Home]]**', '', '💬 **[Forum](https://www.openwehr.de/forum)** – Fragen & Ideen', '', '**Einstieg**', '- [[Installation]]', '- [[Konfiguration]]', '- [[Karten einrichten|Karten-einrichten]]',
        '- [[Erste Schritte auf dem Handy|Erste-Schritte-auf-dem-Handy]]',
        '- [[Startseite und Navigation|Startseite-und-Navigation]]', '- [[Anmeldung und Profil|Anmeldung-und-Profil]]',
        '- [[Bestand]]', '- [[Admin-Bereich]]', '- [[Sicherheit]]', '', '**Module**', '- [[Fahrzeugbuchung]]'] \
    + [f'- [[{pages[p][0]}|{p}]]' for p in modules] + ['', '- [[Über openwehr|Über-openwehr]]']
open(f'{out}/_Sidebar.md', 'w', encoding='utf-8').write('\n'.join(side) + '\n')
open(f'{out}/_Footer.md', 'w', encoding='utf-8').write(
    f'openwehr {version} · freie Software unter der [AGPL-3.0]({REPO}/blob/main/LICENSE) · '
    f'[www.openwehr.de](https://www.openwehr.de) · Fragen und Ideen: [Forum](https://www.openwehr.de/forum) · Fehler: [Issues]({REPO}/issues)\n')
unresolved = set(re.findall(r'\]\((#[^)]+)\)', ''.join(open(f'{out}/{f}', encoding='utf-8').read() for f in os.listdir(out))))
print(f'{len(pages) + 1} pages written to {out}' + (f'; unresolved anchors: {unresolved}' if unresolved else ''))
