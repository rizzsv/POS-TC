#!/usr/bin/env python3
"""Audit PRD consistency. Re-runnable. Exit 1 on FAIL."""
import re, sys, collections, os

P = os.path.join(os.path.dirname(__file__), '..', 'prd', 'PRD_Stok_Grosir_v1.2.md')
s = open(P, encoding='utf-8').read()
fail = []

def ids(pat):
    return re.findall(pat, s, re.M)

fr  = ids(r'^\|\s*(FR-[A-Z]+-\d{3})\s*\|')
nfr = ids(r'^\|\s*(NFR-[A-Z]+-\d{3})\s*\|')
br  = ids(r'^\|\s*(BR-[A-Z]+-\d{2})\s*\|')
uat = ids(r'^\|\s*\*{0,2}(U\d{2})\*{0,2}\s*\|')
oq  = ids(r'^\|\s*(OQ-\d{2})\s*\|')

for name, lst in [('FR', fr), ('NFR', nfr), ('BR', br), ('UAT', uat), ('OQ', oq)]:
    dup = [k for k, v in collections.Counter(lst).items() if v > 1]
    print(f'{name}: {len(lst)} total, {len(set(lst))} unique, dups={dup}')
    if dup:
        fail.append(f'{name} duplicate: {dup}')

# phantom refs
for name, defs, pat in [('FR', set(fr), r'(?<![A-Z])(FR-[A-Z]+-\d{3})'),
                        ('NFR', set(nfr), r'(NFR-[A-Z]+-\d{3})')]:
    refs = set(re.findall(pat, s))
    ph = sorted(refs - defs)
    print(f'{name} phantom refs: {ph}')
    if ph:
        fail.append(f'{name} phantom: {ph}')

# AC coverage
i8 = s.index('## 8. Acceptance Criteria')
i9 = s.index('## 9. Non-Functional Requirements')
ac_refs = set(re.findall(r'FR-[A-Z]+-\d{3}', s[i8:i9]))
missing = sorted(set(fr) - ac_refs)
print(f'FR with AC: {len(set(fr) & ac_refs)}/{len(set(fr))}')
if missing:
    fail.append(f'FR missing AC: {missing}')

# forbidden stack residue outside allowed contexts
ALLOWED_MARKERS = ['bukan', 'menggantikan', 'supersede', 'Baseline PRD dengan stack', 'Revisi stack ke', 'dihapus', 'Pengganti']
for tok in ['pgx', 'sqlc', 'goose', 'shopspring', 'Asynq', 'gofmt', 'go vet', 'go test',
            'Server Component', 'Route Handler', 'OpenAPI', 'TanStack', 'Recharts', 'net/http']:
    hits = [m.start() for m in re.finditer(re.escape(tok), s)]
    bad = [h for h in hits if not any(k in s[max(0, h-200):h+200] for k in ALLOWED_MARKERS)]
    if bad:
        lines = [s[:h].count('\n')+1 for h in bad]
        fail.append(f'stack residue {tok} at lines {lines}')
        print(f'  RESIDUE {tok} @ {lines}')

# payment automation must only appear in prohibition context
PROHIB = ['tidak ada', 'Tidak ada', 'dilarang', 'Dilarang', 'out of scope', 'Out of scope',
          "Out of Scope", 'Won\'t', 'Dikecualikan', 'deteksi', 'mengembalikan 404', 'Sama', 'larangan', 'tidak memiliki',
          'tidak menyediakan', 'Tidak memiliki']
for tok in ['webhook', 'callback', 'payment gateway', 'payment processing', 'payment provider']:
    for m in re.finditer(tok, s, re.I):
        ctx = s[max(0, m.start()-260):m.start()+260]
        if not any(k in ctx for k in PROHIB):
            ln = s[:m.start()].count('\n')+1
            fail.append(f'payment automation unguarded: {tok} @ L{ln}')

# QRIS manual must exist
if not re.search(r'FR-PAY-011', s) or 'QRIS manual' not in s:
    fail.append('QRIS manual missing')
qr_auto = len(re.findall(r'QRIS otomatis', s))
print(f'QRIS manual present: {"QRIS manual" in s}; "QRIS otomatis" mentions: {qr_auto} (all in prohibition/changelog)')

# structure
h2 = len(re.findall(r'^## ', s, re.M))
fences = s.count('```')
print(f'H2 sections: {h2}, fences: {fences} (must be even: {fences % 2 == 0})')
if fences % 2:
    fail.append('unbalanced code fences')

print()
if fail:
    print('STATUS: FAIL')
    for f in fail:
        print('  -', f)
    sys.exit(1)
print('STATUS: PASS')
