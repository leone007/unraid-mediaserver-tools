#!/usr/bin/env python3
# Carries the skin's jurialmunkey dependencies in repository.jellynas (item 205, owner 2026-12-10: "the newest,
# jurialmunkey's"). Why: Kodi Omega (xbmc/addons/AddonRepos.cpp FindDependency) looks for a dependency that is not in
# the official repository ONLY in the repository the parent add-on came from, so script.texturemaker and
# resource.font.robotocjksc were never found while the skin comes from repository.jellynas. For a dependency that is
# also in the official repository, Kodi takes the higher of the official and the newest third-party version (update
# mode "any repository"), so carrying the newest copy here makes repository.jurialmunkey unnecessary for the skin.
#
# For every id of DEPS: the newest version in jurialmunkey's common index (repo/zips) is downloaded, checked (zip opens, its
# <id>/addon.xml has the same id and version) and uploaded as an asset of the GitHub release whose tag is the add-on id
# (the newest KEEP zips stay); then dist/kodi/skins/addons.xml (+ .md5) is rewritten: the skin's entry stays as it is,
# the dependencies' entries come from the zips' addon.xml. repository.jellynas reads that file as its second <dir>
# with datadir .../releases/download/, so Kodi finds <datadir><id>/<id>-<version>.zip.
# Usage: python3 tools/kodi_deps_sync.py [--dry-run]     token: $GH_TOKEN, else ~/.gh_token (never printed)
# Weekly by .github/workflows/kodi-deps.yml; exit code 1 on an error.
import hashlib, io, os, re, subprocess, sys, tempfile, urllib.request, zipfile
import xml.etree.ElementTree as ET
R = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..'))
SKINS = os.path.join(R, 'dist', 'kodi', 'skins')
SKIN_ID = 'skin.arctic.fuse.2.jellynas'
GH_REPO, KEEP = 'leone007/unraid-mediaserver-tools', 2
# since 2026-12-21 the scripts, modules and resources are in repo/zips; omega/zips and piers/zips hold only the skins
JM = 'https://raw.githubusercontent.com/jurialmunkey/repository.jurialmunkey/master/repo/zips/'
# the skin's requires that come from jurialmunkey, plus their own jurialmunkey requires that need a newer
# version than the official repository has (script.module.jurialmunkey 0.2.39, script.module.infotagger 0.1.0)
DEPS = ['script.skinvariables', 'script.texturemaker', 'plugin.video.themoviedb.helper', 'resource.font.robotocjksc',
        'script.module.jurialmunkey', 'script.module.infotagger']
DRY = '--dry-run' in sys.argv


def get(url):
    req = urllib.request.Request(url, headers={'User-Agent': 'kodi-deps-sync'})
    with urllib.request.urlopen(req, timeout=300) as r:
        return r.read()


def vkey(v):
    return tuple(int(x) for x in re.findall(r'\d+', v))


def token():
    t = os.environ.get('GH_TOKEN', '').strip()
    return t or open(os.path.expanduser('~/.gh_token')).read().strip()


def gh(*args):
    p = subprocess.run(('gh',) + args, capture_output=True, text=True, env=dict(os.environ, GH_TOKEN=token()))
    if p.returncode:
        raise RuntimeError('gh %s: %s' % (' '.join(args[:2]), (p.stderr or p.stdout).strip()[:300]))
    return p.stdout


def blocks(xml):
    """{id: '<addon ...>...</addon>'} of an addons.xml text"""
    return {m.group(1): m.group(0) for m in re.finditer(r'<addon\s[^>]*?\bid="([^"]+)".*?</addon>', xml, re.S)}


def newest(index, aid):
    root = ET.fromstring(index)
    vs = [a.get('version') for a in root.findall('addon') if a.get('id') == aid]
    if not vs:
        raise RuntimeError('%s: not in jurialmunkey repo/zips index' % aid)
    return max(vs, key=vkey)


def fetch(aid, ver, tmp):
    name = '%s-%s.zip' % (aid, ver)
    data = get(JM + aid + '/' + name)
    with zipfile.ZipFile(io.BytesIO(data)) as z:
        if z.testzip() is not None:
            raise RuntimeError(name + ': damaged zip')
        # jurialmunkey's resource.font.robotocjksc-0.0.3.zip has the top folder "resource.font.robotcjksc" (typo);
        # the copy stays unchanged (it installs fine from his repository), so read the one top folder's addon.xml
        tops = {n.split('/', 1)[0] for n in z.namelist()}
        if len(tops) != 1:
            raise RuntimeError(name + ': not one top folder')
        x = z.read(tops.pop() + '/addon.xml').decode('utf-8')
    root = ET.fromstring(x.encode('utf-8'))
    if root.get('id') != aid or root.get('version') != ver:
        raise RuntimeError('%s: addon.xml says %s %s' % (name, root.get('id'), root.get('version')))
    fn = os.path.join(tmp, name)
    open(fn, 'wb').write(data)
    return fn, re.sub(r'^<\?xml[^>]*>\s*', '', x).strip(), hashlib.md5(data).hexdigest(), len(data)


def release(aid, fn):
    try:
        gh('release', 'view', aid, '-R', GH_REPO)
    except RuntimeError:
        gh('release', 'create', aid, '-R', GH_REPO, '--title', aid + ' (Kodi repository files)', '--notes',
           'Unchanged copy of jurialmunkey\'s %s for repository.jellynas, so Kodi finds the Arctic Fuse 2 '
           'JELLYNAS dependencies. Source: %s%s/. Sync: tools/kodi_deps_sync.py.' % (aid, JM, aid))
    names = gh('release', 'view', aid, '-R', GH_REPO, '--json', 'assets', '-q', '.assets[].name').split()
    base = os.path.basename(fn)
    if base in names:
        return 'already there'
    gh('release', 'upload', aid, fn, '-R', GH_REPO)
    names.append(base)
    zips = sorted((n for n in names if n.startswith(aid + '-') and n.endswith('.zip')), key=lambda n: vkey(n[len(aid):]))
    for old in zips[:-KEEP]:
        gh('release', 'delete-asset', aid, old, '-y', '-R', GH_REPO)
    return 'uploaded'


def main():
    index = get(JM + 'addons.xml')
    cur = open(os.path.join(SKINS, 'addons.xml'), encoding='utf-8').read()
    have = blocks(cur)
    if SKIN_ID not in have:
        raise RuntimeError('dist/kodi/skins/addons.xml has no %s entry' % SKIN_ID)
    out = [have[SKIN_ID]]
    with tempfile.TemporaryDirectory() as tmp:
        for aid in DEPS:
            ver = newest(index, aid)
            old = have.get(aid)
            oldv = re.search(r'version="([^"]+)"', old.split('>', 1)[0]).group(1) if old else None
            if oldv == ver:
                out.append(old)
                print('OK   %s %s (unchanged)' % (aid, ver))
                continue
            fn, xml, md5, size = fetch(aid, ver, tmp)
            state = 'dry run' if DRY else release(aid, fn)
            out.append(xml)
            print('OK   %s %s -> %s  %s  %.1f MB  md5 %s' % (aid, oldv or '-', ver, state, size / 1e6, md5))
    data = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<addons>\n%s\n</addons>\n' % '\n'.join(out)
    ET.fromstring(data.encode('utf-8'))
    if data == cur:
        print('OK   dist/kodi/skins/addons.xml unchanged')
        return 0
    if DRY:
        print('OK   dry run: dist/kodi/skins/addons.xml would change (%d add-ons)' % len(out))
        return 0
    open(os.path.join(SKINS, 'addons.xml'), 'w', encoding='utf-8').write(data)
    open(os.path.join(SKINS, 'addons.xml.md5'), 'w').write(hashlib.md5(data.encode('utf-8')).hexdigest())
    print('OK   dist/kodi/skins/addons.xml written (%d add-ons)' % len(out))
    return 0


if __name__ == '__main__':
    try:
        sys.exit(main())
    except (RuntimeError, OSError, KeyError, ET.ParseError, zipfile.BadZipFile) as x:
        print('FAIL ' + str(x)); sys.exit(1)
