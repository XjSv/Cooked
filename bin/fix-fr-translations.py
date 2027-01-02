#!/usr/bin/env python3
"""Apply French translations from fix_fr_translations_data.py to cooked-fr_FR.po.

Only msgstr / msgstr[n] lines are changed. msgctxt, comments, and wrapping of
unchanged entries are left as-is. Empty msgstr values and values that differ
from the data file are updated. Existing translations not in the data file
are left alone.
"""

import re
import sys
from pathlib import Path
from typing import List, Optional, Tuple

from fix_fr_translations_data import CORE_PLURALS, CORE_SINGULAR

MSG_RE = re.compile(r'^(\S+)\s+"(.*)"\s*$')
FUZZY_FLAGS_RE = re.compile(r'^#,\s*(.*)$')


def unescape_po(s: str) -> str:
    return s.replace('\\n', '\n').replace('\\"', '"').replace('\\\\', '\\')


def escape_po(s: str) -> str:
    return s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n')


def format_po_string(s: str, prefix: str) -> List[str]:
    escaped = escape_po(s)
    if len(escaped) <= 70:
        return [f'{prefix}"{escaped}"']
    lines = []
    rest = escaped
    while rest:
        cut = min(70, len(rest))
        if (cut - len(rest[:cut].rstrip('\\'))) % 2:
            cut -= 1
        lines.append(f'"{rest[:cut]}"')
        rest = rest[cut:]
    lines[0] = prefix + lines[0]
    return lines


def read_quoted_block(lines: List[str], idx: int):
    if idx >= len(lines):
        return None, None, idx
    m = MSG_RE.match(lines[idx])
    if not m:
        return None, None, idx
    key, val = m.group(1), m.group(2)
    idx += 1
    while idx < len(lines) and lines[idx].startswith('"') and not lines[idx].startswith('msg'):
        val += lines[idx].strip()[1:-1]
        idx += 1
    return key, unescape_po(val), idx


def strip_fuzzy_lines(comment_lines: List[str]) -> List[str]:
    out = []
    for line in comment_lines:
        m = FUZZY_FLAGS_RE.match(line)
        if m:
            flags = [f.strip() for f in m.group(1).split(',') if f.strip()]
            if 'fuzzy' in flags:
                flags = [f for f in flags if f != 'fuzzy']
                if flags:
                    out.append('#, ' + ', '.join(flags))
                continue
        out.append(line)
    return out


def parse_entries(lines: List[str]) -> List[dict]:
    entries = []
    i = 0
    n = len(lines)
    while i < n:
        if not lines[i].startswith('#') and not lines[i].startswith('msgctxt ') and not lines[i].startswith('msgid '):
            i += 1
            continue

        comments_start = i if lines[i].startswith('#') else None
        comments_end = i
        if comments_start is not None:
            while i < n and lines[i].startswith('#'):
                i += 1
            comments_end = i

        msgctxt = None
        if i < n and lines[i].startswith('msgctxt '):
            _, msgctxt, i = read_quoted_block(lines, i)

        if i >= n or not lines[i].startswith('msgid '):
            i = (comments_end if comments_start is not None else i) + 1
            continue

        _, msgid, i = read_quoted_block(lines, i)
        msgid_plural = None
        if i < n and lines[i].startswith('msgid_plural '):
            _, msgid_plural, i = read_quoted_block(lines, i)

        msgstr_start = i
        msgstr = None
        msgstrs = {}
        if msgid_plural:
            while i < n and lines[i].startswith('msgstr['):
                key, val, i = read_quoted_block(lines, i)
                n_idx = int(re.search(r'\[(\d+)\]', key).group(1))
                msgstrs[n_idx] = val
        elif i < n and lines[i].startswith('msgstr '):
            _, msgstr, i = read_quoted_block(lines, i)
        msgstr_end = i

        entries.append({
            'is_header': msgid == '',
            'comments_start': comments_start,
            'comments_end': comments_end,
            'msgid': msgid,
            'msgid_plural': msgid_plural,
            'msgstr': msgstr,
            'msgstrs': msgstrs,
            'msgstr_start': msgstr_start,
            'msgstr_end': msgstr_end,
            'msgctxt': msgctxt,
        })
    return entries


def msgstr_lines_for(entry: dict, singular: dict, plurals: dict) -> Optional[List[str]]:
    msgid = entry['msgid']
    if entry['msgid_plural']:
        if msgid not in plurals:
            return None
        s0, s1 = plurals[msgid]
        current0 = entry['msgstrs'].get(0, '')
        current1 = entry['msgstrs'].get(1, '')
        if current0 == s0 and current1 == s1:
            return None
        entry['msgstrs'] = {0: s0, 1: s1}
        return (
            format_po_string(s0, 'msgstr[0] ')
            + format_po_string(s1, 'msgstr[1] ')
        )
    if msgid not in singular:
        return None
    new = singular[msgid]
    if entry['msgstr'] == new:
        return None
    entry['msgstr'] = new
    return format_po_string(new, 'msgstr ')


def apply_to_po(path: Path, singular: dict, plurals: dict) -> Tuple[int, List[str]]:
    original = path.read_text(encoding='utf-8')
    newline = '\n'
    if original.endswith('\r\n'):
        newline = '\r\n'
    lines = original.splitlines()
    entries = parse_entries(lines)
    patches = []
    updated = 0
    missing = []

    for entry in entries:
        if entry['is_header']:
            continue
        msgid = entry['msgid']
        new_msgstr_lines = msgstr_lines_for(entry, singular, plurals)
        if new_msgstr_lines is not None:
            updated += 1
            patches.append((entry['msgstr_start'], entry['msgstr_end'], new_msgstr_lines))
            if entry['comments_start'] is not None:
                old_comments = lines[entry['comments_start']:entry['comments_end']]
                new_comments = strip_fuzzy_lines(old_comments)
                if new_comments != old_comments:
                    patches.append((entry['comments_start'], entry['comments_end'], new_comments))
        elif entry['msgid_plural']:
            if not entry['msgstrs'].get(0) or not entry['msgstrs'].get(1):
                missing.append(msgid)
        elif not entry['msgstr']:
            missing.append(msgid)

    patches.sort(key=lambda p: p[0], reverse=True)
    for start, end, new_lines in patches:
        lines[start:end] = new_lines

    path.write_text(newline.join(lines) + newline, encoding='utf-8')
    return updated, missing


def main():
    base = Path(__file__).resolve().parents[1]
    path = base / 'languages/cooked-fr_FR.po'
    if not path.exists():
        print(f'{path.name}: not found', file=sys.stderr)
        sys.exit(1)
    updated, missing = apply_to_po(path, CORE_SINGULAR, CORE_PLURALS)
    print(f'{path.name}: updated {updated}, still missing {len(missing)}')
    for m in missing:
        preview = m.replace('\n', '\\n')
        print(f'  MISSING: {preview[:100]}')


if __name__ == '__main__':
    main()
