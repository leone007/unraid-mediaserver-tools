#!/usr/bin/env python3
"""Build the kodi.leone007.net site (item 205) into an output folder.

  python3 tools/kodi_site_build.py [--out _site] [--offline DIR]

Sources (all in the repo):
  kodi/site/utmutato.md     the guide, editable by the owner on GitHub
  kodi/site/sablon.html     page template
  kodi/site/logo.webp, logo_kicsi.png, favicon.png, kepek/
  kodi/site/kodi-beall/     Kodi settings to copy (cleaned of personal paths)
  dist/kodi/repository.jellynas.zip

Downloaded at build time (newest upstream, checked):
  repository.jurialmunkey, repository.kontell (from their GitHub Pages index),
  script.service.ignoreforcedsubtitles (pinned GitHub release).
--offline DIR takes those three from DIR instead (for local tests).

Output: index.html (guide), /kodi/ (Kodi file source: zips + kodi-beall, each folder with a
plain link index whose link text equals the href, as Kodi's HTTP directory parser expects),
/64/ and /32/ (redirect to the Kodi 21.3 APKs, GitHub release kodi-apk-21.3).
Run by .github/workflows/kodi-site.yml on every push that touches these sources.
"""
import argparse
import datetime
import html
import io
import pathlib
import re
import shutil
import sys
import urllib.request
import zipfile

import markdown

ROOT = pathlib.Path(__file__).resolve().parent.parent
SITE = ROOT / 'kodi' / 'site'
REL = 'https://github.com/leone007/unraid-mediaserver-tools/releases/download/kodi-apk-21.3/'
APK = {'64': REL + 'kodi-21.3-Omega-arm64-v8a.apk', '32': REL + 'kodi-21.3-Omega-armeabi-v7a.apk'}
UPSTREAM = {
    # stable file name on our site: (addon id, index page to scan or direct url, regex for the zip)
    'repository.jurialmunkey.zip': ('repository.jurialmunkey',
                                    'https://jurialmunkey.github.io/repository.jurialmunkey/',
                                    r'repository\.jurialmunkey-[0-9.]+\.zip'),
    'repository.kontell.zip': ('repository.kontell', 'https://kontell.github.io/repository.kontell/',
                               r'repository\.kontell-[0-9.]+\.zip'),
    'script.service.ignoreforcedsubtitles.zip': (
        'script.service.ignoreforcedsubtitles',
        'https://github.com/adam-aph/script.service.ignoreforcedsubtitles/releases/download/v0.1.9/'
        'script.service.ignoreforcedsubtitles-0.1.9.zip', None),
}
# absolute paths of a real machine (Mac, Windows, Linux home); special://home/ is Kodi's own and fine
PERSONAL = re.compile(r'/Users/|%2fUsers%2f|[A-Z]:\\\\Users|%5cUsers%5c|(?<!special:/)/home/[a-z]', re.I)


def fetch(url):
    req = urllib.request.Request(url, headers={'User-Agent': 'kodi-site-build'})
    with urllib.request.urlopen(req, timeout=60) as r:
        return r.read()


def vkey(name):
    return [int(x) for x in re.findall(r'\d+', name)]


def check_zip(data, addon_id):
    """Kodi installs a zip only when its top folder is the add-on id with an addon.xml inside."""
    z = zipfile.ZipFile(io.BytesIO(data))
    if z.testzip() is not None:
        sys.exit(f'broken zip: {addon_id}')
    xml = z.read(f'{addon_id}/addon.xml').decode('utf-8', 'replace')
    m = re.search(r'<addon\b[^>]*\bid="([^"]+)"', xml)
    if not m or m.group(1) != addon_id:
        sys.exit(f'addon id mismatch in {addon_id}')
    v = re.search(r'<addon\b[^>]*\bversion="([^"]+)"', xml)
    return v.group(1) if v else '?'


def upstream_zips(dst, offline):
    out = {}
    for name, (aid, src, pat) in UPSTREAM.items():
        if offline:
            cands = sorted(pathlib.Path(offline).glob(aid + '*.zip'), key=lambda p: vkey(p.name))
            if not cands:
                sys.exit(f'offline: no {aid}*.zip in {offline}')
            data = cands[-1].read_bytes()
        elif pat:
            page = fetch(src).decode('utf-8', 'replace')
            names = sorted(set(re.findall(pat, page)), key=vkey)
            if not names:
                sys.exit(f'no zip found on {src}')
            data = fetch(src + names[-1])
        else:
            data = fetch(src)
        out[name] = check_zip(data, aid)
        (dst / name).write_bytes(data)
    return out


def dir_index(folder, title):
    """Plain listing; Kodi keeps only links whose text equals the href."""
    for sub in [folder] + [p for p in sorted(folder.rglob('*')) if p.is_dir()]:
        items = sorted(sub.iterdir(), key=lambda p: (p.is_file(), p.name.lower()))
        rows = []
        for p in items:
            if p.name == 'index.html':
                continue
            href = p.name + ('/' if p.is_dir() else '')
            rows.append(f'<a href="{html.escape(href)}">{html.escape(href)}</a><br>')
        rel = '/' + str(sub.relative_to(folder.parent)).replace('\\', '/') + '/'
        (sub / 'index.html').write_text(
            '<!doctype html>\n<html><head><meta charset="utf-8"><title>Index of '
            f'{html.escape(rel)}</title></head>\n<body><h1>Index of {html.escape(rel)}</h1>\n'
            f'<p>{html.escape(title)}</p>\n' + '\n'.join(rows) + '\n</body></html>\n',
            encoding='utf-8')


def redirect(dst, url):
    dst.mkdir(parents=True, exist_ok=True)
    u = html.escape(url)
    (dst / 'index.html').write_text(
        '<!doctype html>\n<html lang="hu"><head><meta charset="utf-8">'
        f'<meta http-equiv="refresh" content="0; url={u}">'
        '<meta name="viewport" content="width=device-width, initial-scale=1">'
        '<title>Kodi 21.3 letöltése</title></head>\n'
        f'<body style="background:#0d0a1a;color:#ece9f5;font:16px system-ui;padding:24px">'
        f'<p>A Kodi 21.3 letöltése indul. Ha nem indul el: <a style="color:#22c8f0" href="{u}">{u}</a></p>'
        f'<script>location.replace({url!r});</script></body></html>\n', encoding='utf-8')


def render_guide(md_text):
    md_text = re.sub(r'<!--.*?-->', '', md_text, flags=re.S).strip()
    # GitHub accepts 2-3 space nested lists, Python-Markdown wants 4: normalise so the owner's edits look the same
    md_text = re.sub(r'^ {2,3}(?=(?:[-*+]|\d+\.)\s)', '    ', md_text, flags=re.M)
    m = re.match(r'#\s+(.+)\n', md_text)
    if not m:
        sys.exit('utmutato.md must start with "# title"')
    title = m.group(1).strip()
    rest = md_text[m.end():]
    parts = re.split(r'^##\s+', rest, flags=re.M)
    conv = lambda t: markdown.markdown(t, extensions=['tables', 'sane_lists'])
    lead_md = parts[0].strip()
    # a leading blockquote becomes the amber note above the steps
    lead_lines, note_lines = [], []
    for ln in lead_md.splitlines():
        (note_lines if ln.startswith('>') else lead_lines).append(ln)
    lead = conv('\n'.join(lead_lines))
    lead_text = re.sub(r'<[^>]+>', '', lead).strip().split('\n')[0]
    body = []
    if note_lines:
        body.append('<div class="note">' + conv('\n'.join(l.lstrip('> ') for l in note_lines)) + '</div>')
    for i, sec in enumerate(parts[1:]):
        head, _, txt = sec.partition('\n')
        hm = re.match(r'(\S+)\s*·\s*(.+)', head.strip())
        num, name = (hm.group(1), hm.group(2)) if hm else ('', head.strip())
        sid = 'lepes-' + (re.sub(r'\W', '', num) or 'x' + str(i))
        body.append(f'<details id="{sid}"><summary><span class="n">{html.escape(num)}</span>'
                    f'<span>{html.escape(name)}</span></summary>\n<div class="tx">{conv(txt)}</div></details>')
    return title, lead, lead_text, '\n'.join(body)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--out', default=str(ROOT / '_site'))
    ap.add_argument('--offline', help='folder with the upstream zips (local test)')
    a = ap.parse_args()
    out = pathlib.Path(a.out)
    if out.exists():
        shutil.rmtree(out)
    out.mkdir(parents=True)

    title, lead, lead_text, body = render_guide((SITE / 'utmutato.md').read_text(encoding='utf-8'))
    date = datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=1))).strftime('%Y.%m.%d.')
    page = (SITE / 'sablon.html').read_text(encoding='utf-8')
    for k, v in {'TITLE': html.escape(title), 'LEAD_TEXT': html.escape(lead_text, quote=True),
                 'LEAD': lead, 'BODY': body, 'DATE': date}.items():
        page = page.replace('{{' + k + '}}', v)
    (out / 'index.html').write_text(page, encoding='utf-8')
    for f in ('logo.webp', 'logo_kicsi.png', 'favicon.png'):
        shutil.copy2(SITE / f, out / f)
    if (SITE / 'kepek').is_dir():
        shutil.copytree(SITE / 'kepek', out / 'kepek', ignore=shutil.ignore_patterns('.gitkeep'))

    kodi = out / 'kodi'
    kodi.mkdir()
    jz = (ROOT / 'dist/kodi/repository.jellynas.zip').read_bytes()
    vers = {'repository.jellynas.zip': check_zip(jz, 'repository.jellynas')}
    (kodi / 'repository.jellynas.zip').write_bytes(jz)
    vers.update(upstream_zips(kodi, a.offline))
    # pinned zips kept in the repo (kodi/site/zip), copied byte for byte; a GitHub master zip has
    # '<id>-master/' as its top folder, which Kodi accepts (owner's devices), so only the id is checked
    for zp in sorted((SITE / 'zip').glob('*.zip')):
        z = zipfile.ZipFile(zp)
        tops = {n.split('/')[0] for n in z.namelist()}
        xml = z.read(tops.pop() + '/addon.xml').decode('utf-8', 'replace') if len(tops) == 1 else ''
        m = re.search(r'<addon\b[^>]*\bid="([^"]+)"[^>]*\bversion="([^"]+)"', xml, re.S)
        if not m or not zp.name.startswith(m.group(1)):
            sys.exit(f'bad pinned zip {zp.name}')
        shutil.copy2(zp, kodi / zp.name)
        vers[zp.name] = m.group(2)
    shutil.copytree(SITE / 'kodi-beall', kodi / 'kodi-beall')
    for p in (kodi / 'kodi-beall').rglob('*'):
        if p.is_file() and PERSONAL.search(p.read_text(encoding='utf-8', errors='replace')):
            sys.exit(f'personal path left in {p.relative_to(out)}: clean it first')
    dir_index(kodi, 'JELLYNAS Kodi forrás · kodi.leone007.net')
    for k, url in APK.items():
        redirect(out / k, url)
    (out / '404.html').write_text(
        '<!doctype html><meta charset="utf-8"><meta http-equiv="refresh" content="0; url=/">'
        '<title>Nincs ilyen oldal</title><a href="/">kodi.leone007.net</a>\n', encoding='utf-8')

    for n, v in sorted(vers.items()):
        print(f'{n}: {v}')
    print('site:', out, sum(1 for p in out.rglob('*') if p.is_file()), 'files')


if __name__ == '__main__':
    main()
