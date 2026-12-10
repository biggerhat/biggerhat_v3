#!/usr/bin/env python3
"""Build GitHub release notes from the "## Release notes" section of merged pull requests.

Usage: release_notes.py --since 2026-12-01T00:00:00Z [--until 2026-12-08T00:00:00Z] [--input prs.json]

Reads merged pull requests (from `gh pr list`, or a JSON file for testing), keeps those merged in the window whose "## Release notes" section is not empty
and not "none", and prints Markdown grouped by area label. Prints nothing when there is nothing to announce. The first line is `<!-- sha:... -->`, the newest merge commit,
so the workflow can tag it.
"""
import argparse
import json
import re
import subprocess
import sys

AREAS = [
    ('area:tabletop', 'Tabletop'),
    ('area:game-tracker', 'Game Tracker'),
    ('area:crew-builder', 'Crew Builder'),
    ('area:campaign', 'Campaign'),
    ('area:tournaments', 'Tournaments'),
    ('area:database', 'Database'),
    ('area:tos', 'The Other Side'),
    ('area:collection', 'Collection and Wishlist'),
    ('area:release-status', 'Spoilers and Beta'),
    ('area:api-bot', 'API and Discord bot'),
    ('area:admin', 'Admin'),
]
OTHER = 'Everywhere else'


def notes_of(body: str) -> str:
    m = re.search(r'(?ims)^##[ \t]+release notes[ \t]*\n(.*?)(?=^##[ \t]|\Z)', body or '')
    if not m:
        return ''
    text = re.sub(r'(?s)<!--.*?-->', '', m.group(1))
    text = '\n'.join(line for line in text.splitlines() if '🤖' not in line).strip()
    return '' if text.lower() == 'none' else text


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument('--since', required=True)
    ap.add_argument('--until')
    ap.add_argument('--input')
    a = ap.parse_args()

    if a.input:
        prs = json.load(open(a.input))
    else:
        out = subprocess.run(
            ['gh', 'pr', 'list', '--state', 'merged', '--base', 'main', '--limit', '300', '--json', 'number,title,mergedAt,body,labels,mergeCommit,url'],
            check=True, capture_output=True, text=True,
        ).stdout
        prs = json.loads(out)

    groups: dict[str, list[str]] = {}
    newest = None
    count = 0
    for pr in sorted(prs, key=lambda p: p['mergedAt']):
        if pr['mergedAt'] <= a.since or (a.until and pr['mergedAt'] > a.until):
            continue
        notes = notes_of(pr.get('body') or '')
        if not notes:
            continue
        labels = {l['name'] for l in pr.get('labels', [])}
        area = next((title for key, title in AREAS if key in labels), OTHER)
        num = pr['number']
        link = pr.get('url') or f"https://github.com/biggerhat/biggerhat_v3/pull/{num}"
        entry = f"### {pr['title']} ([#{num}]({link}))\n\n{notes}"
        groups.setdefault(area, []).append(entry)
        count += 1
        mc = (pr.get('mergeCommit') or {}).get('oid')
        if mc:
            newest = mc

    if not count:
        return 0
    order = [t for _, t in AREAS] + [OTHER]
    if newest:
        print(f'<!-- sha:{newest} -->')
    for title in order:
        if title in groups:
            print(f'\n## {title}\n')
            print('\n\n'.join(groups[title]))
    return 0


if __name__ == '__main__':
    sys.exit(main())
