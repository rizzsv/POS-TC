"""Verifikasi Swagger UI sungguhan memakai Playwright + Chromium.

Dijalankan:
    /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
        docs/evidence/api/swagger_ui_check.py

Hanya untuk environment local (docker compose, http://localhost:8081).
Hasil dicetak sebagai JSON dan disimpan ke swagger-results.json.
"""

import json
import pathlib

from playwright.sync_api import sync_playwright

BASE = "http://localhost:8081"
HERE = pathlib.Path(__file__).parent
results = []


def record(step, ok, note=""):
    results.append({"step": step, "ok": bool(ok), "note": note})
    print(f"[{'PASS' if ok else 'FAIL'}] {step} {note}")


with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_page()
    console_errors, failed = [], []
    page.on("console", lambda m: m.type == "error" and console_errors.append(m.text))
    page.on("requestfailed", lambda r: failed.append(f"{r.url} {r.failure}"))

    resp = page.goto(f"{BASE}/docs/api", wait_until="networkidle")
    record("Halaman /docs/api", resp.status == 200, f"status={resp.status}")

    try:
        page.wait_for_selector(".opblock-tag", timeout=15000)
        tags = page.locator(".opblock-tag").all_inner_texts()
        record("Tag OpenAPI ter-render", len(tags) >= 5, ",".join(t.strip().split("\n")[0] for t in tags))

        ops = page.locator(".opblock-summary-path").all_inner_texts()
        record("Operation ter-render", len(ops) >= 20, f"jumlah={len(ops)}")
        record("Swagger UI versi/title terlihat", "TC POS API" in page.content(), "")
    except Exception as exc:  # noqa: BLE001 - laporkan kegagalan apa adanya
        record("Swagger UI merender spec", False, type(exc).__name__)

    record("Tanpa console error", console_errors == [], "; ".join(console_errors[:3]))
    record("Tanpa request gagal", failed == [], "; ".join(failed[:3]))
    page.screenshot(path=str(HERE / "swagger-ui.png"), full_page=False)
    browser.close()

out = HERE / "swagger-results.json"
out.write_text(json.dumps(results, indent=2, ensure_ascii=False))
print("saved", out, "all_ok=", all(r["ok"] for r in results))
