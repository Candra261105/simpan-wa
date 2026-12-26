"""Smoke test UI baca-saja. Jalankan hanya pada fixture lokal sintetis.

Prasyarat: Python Playwright dan Chromium yang sudah tersedia.
SIMPAN_UI_USERNAME, SIMPAN_UI_PASSWORD, SIMPAN_UI_CONTACT wajib diisi lewat env.
Tidak mengirim WA, menyimpan template, mengubah akun, atau memanggil tombol AI.
"""

import json
import os
from pathlib import Path
from urllib.parse import urlparse

from playwright.sync_api import expect, sync_playwright


def main():
    base = os.environ.get("SIMPAN_UI_URL", "http://127.0.0.1:18765").rstrip("/")
    if urlparse(base).hostname not in {"127.0.0.1", "localhost", "::1"}:
        raise SystemExit("Uji ini hanya diizinkan pada server fixture loopback lokal.")
    username = os.environ["SIMPAN_UI_USERNAME"]
    password = os.environ["SIMPAN_UI_PASSWORD"]
    contact = os.environ["SIMPAN_UI_CONTACT"]
    output = Path(os.environ.get("SIMPAN_UI_OUTPUT", "/tmp/opencode/simpan-ui-test"))
    output.mkdir(parents=True, exist_ok=True)
    report = {"pages": [], "checks": [], "page_errors": [], "http_errors": []}
    paths = [
        "/dashboard", "/chat", "/knowledge", "/laporan", "/tts", "/whatsapp",
        "/analisis", "/monitoring", "/monitoring/pengawasan", "/data-explorer",
        "/bot-chat", "/ai-settings", "/settings/templates", "/users",
    ]
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        context = browser.new_context(viewport={"width": 1440, "height": 1000}, locale="id-ID")
        page = context.new_page()
        page.on("pageerror", lambda error: report["page_errors"].append({"page": page.url, "error": str(error)}))
        page.on("response", lambda response: report["http_errors"].append({
            "url": response.url, "status": response.status,
        }) if response.status >= 400 and response.url.startswith(base + "/") else None)
        try:
            page.goto(base + "/chat", wait_until="networkidle")
            page.get_by_label("Username", exact=True).fill(username)
            page.get_by_label("Kata sandi", exact=True).fill(password)
            page.get_by_role("button", name="Tampilkan kata sandi").click()
            expect(page.locator("#password")).to_have_attribute("type", "text")
            page.get_by_role("button", name="Sembunyikan kata sandi").click()
            page.get_by_role("button", name="Masuk", exact=True).click()
            page.wait_for_url("**/chat")
            report["checks"].append("Login dan pengalih visibilitas kata sandi")

            for width in [1440, 390]:
                page.set_viewport_size({"width": width, "height": 1000 if width == 1440 else 844})
                for path in paths:
                    response = page.goto(base + path, wait_until="networkidle")
                    assert response.status == 200, (path, response.status)
                    expect(page.get_by_role("main")).to_be_visible()
                    sizes = page.evaluate("({document: document.documentElement.scrollWidth, viewport: innerWidth})")
                    assert sizes["document"] <= sizes["viewport"] + 1, (path, sizes)
                    report["pages"].append({"path": path, "width": width, "status": response.status, **sizes})

            for width in [320, 390, 768, 1024, 1440]:
                page.set_viewport_size({"width": width, "height": 900})
                page.goto(base + "/chat", wait_until="networkidle")
                page.locator(".contact-row").filter(has=page.get_by_text(contact, exact=True)).click()
                expect(page.locator("#thread-content > div").first).to_be_visible()
                expect(page.get_by_label("Balasan untuk pemohon")).to_be_visible()
                if width < 768:
                    expect(page.locator(".inbox-contacts")).to_be_hidden()
                    page.get_by_role("button", name="Daftar percakapan", exact=True).click()
                    expect(page.locator(".inbox-contacts")).to_be_visible()
                    page.get_by_role("button", name="Buka navigasi", exact=True).click()
                    expect(page.locator("#main-content")).to_have_js_property("inert", True)
                    page.keyboard.press("Escape")
                    expect(page.locator("#sidebar")).to_have_js_property("inert", True)
                    expect(page.get_by_role("button", name="Buka navigasi", exact=True)).to_be_focused()
                else:
                    expect(page.locator("#sidebar")).to_have_js_property("inert", False)
                sizes = page.evaluate("({document: document.documentElement.scrollWidth, viewport: innerWidth})")
                assert sizes["document"] <= sizes["viewport"] + 1, (width, sizes)
            report["checks"].append("Inbox 320/390/768/1024/1440; navigasi mobile dan fokus")

            page.locator('button[aria-label="Ganti tema terang atau gelap"]:visible').click()
            expect(page.locator("html")).to_have_class("h-full dark")
            page.locator('button[aria-label="Ganti tema terang atau gelap"]:visible').click()
            report["checks"].append("Peralihan tema gelap dan terang")
            page.goto(base + "/settings/templates", wait_until="networkidle")
            opener = page.get_by_role("button", name="+ Tambah Template", exact=True)
            opener.click()
            dialog = page.get_by_role("dialog")
            expect(dialog.get_by_label("Judul template")).to_be_focused()
            dialog.get_by_role("button", name="Simpan", exact=True).focus()
            page.keyboard.press("Tab")
            expect(dialog.get_by_role("button", name="Tutup formulir template")).to_be_focused()
            page.keyboard.press("Escape")
            expect(dialog).to_be_hidden()
            expect(opener).to_be_focused()
            report["checks"].append("Dialog template: fokus awal, pembatasan Tab, Escape, fokus kembali")
            assert not report["page_errors"], report["page_errors"]
            assert not report["http_errors"], report["http_errors"]
            report["passed"] = True
        finally:
            (output / "report.json").write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n")
            browser.close()
    print(json.dumps(report, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
