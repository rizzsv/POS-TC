"""Membandingkan tiga sumber kebenaran route API TC POS.

1. Route aktual  : `php artisan route:list --json` di container app.
2. OpenAPI       : docs/api/openapi.yaml (`paths`), kecuali route dokumentasi.
3. Postman       : docs/api/postman/collection.json (method + path tiap request).

Dijalankan dari root repo (butuh docker CLI + container pos-tc-app):

    python3 docs/evidence/api/route_contract_check.py

Exit 1 bila ada ketidaksesuaian. Hasil ditulis ke route-contract-report.json.
"""

import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parents[3]
OPENAPI = ROOT / "docs/api/openapi.yaml"
POSTMAN = ROOT / "docs/api/postman/collection.json"
OUT = pathlib.Path(__file__).parent / "route-contract-report.json"

# Route dokumentasi didaftarkan lewat bootstrap/app.php (`env:local`), bukan
# bagian kontrak API aplikasi, jadi tidak dibandingkan.
DOC_ROUTES = {"/docs/api", "/docs/api/openapi.yaml"}

DOCKER = ["docker.exe", "exec", "pos-tc-app"]


UUID = re.compile(
    r"[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}"
)


def indexed(path):
    """`{x}`/UUID → `{param0}` supaya posisi parameter ikut dibandingkan.

    Request Postman yang sengaja memakai UUID nol untuk menguji 404
    (`PUT /users/0000…/access`) harus dianggap memakai parameter, bukan route lain.
    """
    n = [0]

    def repl(_m):
        out = "{param%d}" % n[0]
        n[0] += 1
        return out

    return re.sub(r"\{[^}]+\}", repl, UUID.sub("{uuid}", path))


def actual_routes():
    raw = subprocess.run(
        DOCKER + ["php", "artisan", "route:list", "--json"],
        capture_output=True, text=True, check=True,
    ).stdout
    # Buang noise baris di luar JSON (mis. peringatan artisan).
    raw = raw[raw.index("[") :]
    pairs = set()
    for r in json.loads(raw):
        # `/up` didaftarkan lewat `health:` di bootstrap/app.php tanpa grup `web`.
        if "web" not in (r.get("middleware") or []) and r["uri"] != "up":
            continue
        if r["uri"] in DOC_ROUTES:
            continue
        # Route devtools Inertia dipasang framework saat APP_DEBUG, bukan kontrak API.
        if r["uri"].startswith("_inertia/"):
            continue
        uri = "/" + indexed(r["uri"].lstrip("/"))
        for method in re.split(r"\|", r["method"]):
            if method in ("HEAD",):
                continue
            pairs.add((method, uri))
    return pairs


def openapi_paths():
    """Parser YAML minimal: hanya `paths:` + method satu level indentasi."""
    text = OPENAPI.read_text(encoding="utf-8").splitlines()
    pairs = set()
    in_paths = False
    current = None
    for line in text:
        if re.match(r"^paths:\s*$", line):
            in_paths = True
            continue
        if in_paths and re.match(r"^\S", line):
            break
        if not in_paths:
            continue
        m = re.match(r"^  (/\S*):\s*$", line)
        if m:
            current = m.group(1)
            continue
        m = re.match(r"^    (get|post|put|patch|delete):\s*$", line)
        if m and current:
            pairs.add((m.group(1).upper(), indexed(current)))
    return pairs


def postman_paths():
    def norm(raw):
        p = re.sub(r"\{\{base_url\}\}", "", raw).strip()
        p = p or "/"
        # Placeholder Postman (`{{product_id}}`) sejajar dengan `{paramN}`.
        return indexed(re.sub(r"\{\{[^}]+\}\}", "{p}", p))

    pairs = set()

    def walk(items):
        for it in items:
            if it.get("item"):
                walk(it["item"])
                continue
            req = it.get("request") or {}
            url = req.get("url") or {}
            raw = url.get("raw") if isinstance(url, dict) else url
            if not raw:
                continue
            pairs.add((req.get("method", "GET").upper(), norm(raw)))

    walk(json.loads(POSTMAN.read_text(encoding="utf-8"))["item"])
    return pairs


actual = actual_routes()
spec = openapi_paths()
postman = postman_paths()

missing_in_spec = sorted(actual - spec)
missing_in_postman = sorted(actual - postman)
extra_in_spec = sorted(spec - actual)
extra_in_postman = sorted(postman - actual)

report = {
    "actual_routes": len(actual),
    "openapi_paths": len(spec),
    "postman_requests": len(postman),
    "routes_without_openapi": [f"{m} {p}" for m, p in missing_in_spec],
    "routes_without_postman": [f"{m} {p}" for m, p in missing_in_postman],
    "openapi_not_in_routes": [f"{m} {p}" for m, p in extra_in_spec],
    "postman_not_in_routes": [f"{m} {p}" for m, p in extra_in_postman],
}
report["ok"] = not any(
    report[k]
    for k in (
        "routes_without_openapi",
        "routes_without_postman",
        "openapi_not_in_routes",
        "postman_not_in_routes",
    )
)
OUT.write_text(json.dumps(report, indent=2, ensure_ascii=False), encoding="utf-8")
print(json.dumps(report, indent=2, ensure_ascii=False))
sys.exit(0 if report["ok"] else 1)
