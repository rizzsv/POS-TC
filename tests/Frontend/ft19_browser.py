"""FT-19 frontend regression (Import Master Barang CSV upload, preview, per-row errors,
disabled post on invalid batch, AlertDialog confirmation, atomic posting, double-submit guard,
network error/retry, empty state, and 6-viewport zero overflow + 4 breakpoint screenshots).

Run with Playwright against local POS. Responses are fixtures for isolated UI verification.
"""
import os
import unittest
from pathlib import Path
from playwright.sync_api import expect

import ft01_browser as harness


class ProductImportFrontend(unittest.TestCase):
    setUpClass = classmethod(harness.IdentityFrontend.setUpClass.__func__)
    tearDownClass = classmethod(harness.IdentityFrontend.tearDownClass.__func__)
    setUp = harness.IdentityFrontend.setUp
    mock_login = harness.IdentityFrontend.mock_login

    def _import_props(self, with_history=False):
        batches = [
            dict(
                id='batch-1', original_name='katalog.csv', status='validated',
                total_rows=2, valid_rows=2, invalid_rows=0, created_at='2026-12-09 23:00:00',
            ),
        ] if with_history else []
        return dict(
            auth=dict(user=dict(name='Owner Uji'), permissions=['products.view', 'products.create']),
            columns=[
                dict(key='sku', header='sku', required=True, note='Kode unik barang.'),
                dict(key='nama', header='nama', required=True, note='Nama barang.'),
                dict(key='kategori', header='kategori', required=False, note='Kode kategori master.'),
                dict(key='satuan_dasar', header='satuan_dasar', required=True, note='Kode satuan dasar.'),
                dict(key='satuan_kemasan', header='satuan_kemasan', required=False, note='Kode satuan kemasan.'),
                dict(key='faktor_konversi', header='faktor_konversi', required=False, note='Angka > 0.'),
                dict(key='harga_beli_acuan', header='harga_beli_acuan', required=True, note='Harga beli >= 0.'),
                dict(key='harga_jual', header='harga_jual', required=True, note='Harga jual >= 0.'),
                dict(key='stok_minimum', header='stok_minimum', required=False, note='Stok minimum >= 0.'),
            ],
            max_rows=5000,
            max_bytes=5242880,
            precision=dict(price=4, quantity=6),
            references=dict(
                categories=[dict(id='c1', code='SMB', name='Sembako')],
                units=[dict(id='u1', code='PCS', name='Pcs'), dict(id='u2', code='DUS', name='Dus')],
            ),
            batch=None,
            batches=batches,
        )

    def _preview_props(self, valid=True, posted=False):
        status = 'posted' if posted else ('validated' if valid else 'rejected')
        return dict(
            auth=dict(user=dict(name='Owner Uji'), permissions=['products.view', 'products.create']),
            batch=dict(
                id='batch-1',
                original_name='katalog.csv',
                status=status,
                total_rows=2,
                valid_rows=2 if valid else 1,
                invalid_rows=0 if valid else 1,
                failure_reason=None if valid else 'Terdapat 1 baris tidak valid. Perbaiki berkas lalu unggah ulang.',
                created_at='2026-12-09 23:00:00',
                posted_at='2026-12-09 23:05:00' if posted else None,
                postable=valid and not posted,
            ),
            errors=[] if valid else [
                dict(
                    id='row-2',
                    line=3,
                    errors=[
                        dict(
                            line=3,
                            column='kategori',
                            value='TIDAK-ADA',
                            code='CATEGORY_NOT_FOUND',
                            message='Kategori TIDAK-ADA tidak ditemukan pada master.',
                        ),
                    ],
                ),
            ],
            error_total=0 if valid else 1,
            error_page=1,
            error_per_page=50,
            samples=[
                dict(id='row-1', line=2, valid=True, values=dict(sku='SKU-01', nama='Beras 5kg')),
                dict(id='row-2', line=3, valid=valid, values=dict(sku='SKU-02', nama='Gula 1kg')),
            ],
        )

    def test_import_upload_error_retry_valid_preview_confirm_post_and_viewports(self):
        import_props = self._import_props(with_history=False)
        preview_valid = self._preview_props(valid=True, posted=False)
        preview_posted = self._preview_props(valid=True, posted=True)

        self.mock_login(payload=harness.inertia('products/Import', '/products/import', import_props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        expect(self.page.get_by_role('heading', name='Impor Barang', exact=True)).to_be_visible()
        expect(self.page.locator('#import-empty')).to_be_visible()
        expect(self.page.locator('#import-submit')).to_be_disabled()
        expect(self.page.locator('#import-template-download')).to_have_attribute('href', '/products/import/template')

        # Responsive 4 breakpoints on Import page (0 horizontal overflow + screenshots)
        for width, height in ((1280, 800), (1024, 768), (768, 1024), (360, 800)):
            self.page.set_viewport_size(dict(width=width, height=height))
            self.assertEqual(self.page.evaluate('document.documentElement.scrollWidth'), width)
            if evidence := os.environ.get('E2E_SCREENSHOTS'):
                self.page.screenshot(path=Path(evidence) / f'ft19-upload-{width}x{height}.png')
        self.page.set_viewport_size(dict(width=1280, height=800))

        # Select CSV file -> upload fails with network error -> error alert + retry recovers to preview
        self.page.locator('#import-file').set_input_files(dict(
            name='katalog.csv',
            mimeType='text/csv',
            buffer=b'sku;nama;kategori;satuan_dasar;satuan_kemasan;faktor_konversi;harga_beli_acuan;harga_jual;stok_minimum\nSKU-01;Beras 5kg;SMB;PCS;;1;10000;12000;5\n',
        ))
        expect(self.page.locator('#import-submit')).to_be_enabled()

        attempts = {'upload': 0}

        def flaky_upload(route):
            if route.request.method == 'POST':
                attempts['upload'] += 1
                if attempts['upload'] == 1:
                    route.abort('internetdisconnected')
                else:
                    route.fulfill(
                        json=harness.inertia('products/ImportPreview', '/products/import/batch-1', preview_valid),
                        headers={'X-Inertia': 'true'},
                    )
            else:
                route.continue_()

        self.page.route('**/products/import', flaky_upload)
        self.page.locator('#import-submit').click()
        expect(self.page.locator('#import-upload-error')).to_be_visible()
        self.page.locator('#import-upload-retry').click()

        # Preview page renders valid batch & 6 viewports zero overflow + 4 breakpoint screenshots
        expect(self.page.get_by_role('heading', name='Pratinjau Impor', exact=True)).to_be_visible()
        expect(self.page.locator('#import-no-errors')).to_contain_text('2 baris siap diposting')
        expect(self.page.locator('#import-post')).to_be_enabled()

        for width, height in ((1920, 1080), (1366, 768), (1280, 800), (1024, 768), (768, 1024), (360, 800)):
            self.page.set_viewport_size(dict(width=width, height=height))
            self.assertEqual(self.page.evaluate('document.documentElement.scrollWidth'), width)
            if evidence := os.environ.get('E2E_SCREENSHOTS'):
                if width in (1280, 1024, 768, 360):
                    self.page.screenshot(path=Path(evidence) / f'ft19-import-{width}x{height}.png')
        self.page.set_viewport_size(dict(width=1280, height=800))

        # AlertDialog confirmation + Escape + confirm atomic post (single POST)
        self.page.locator('#import-post').click()
        dialog = self.page.locator('#import-confirm-dialog')
        expect(dialog).to_be_visible()
        expect(dialog).to_contain_text('2 barang')
        self.page.keyboard.press('Escape')
        expect(dialog).to_have_count(0)

        post_count = 0

        def handle_post(route):
            nonlocal post_count
            if route.request.method == 'POST':
                post_count += 1
                route.fulfill(
                    json=harness.inertia('products/ImportPreview', '/products/import/batch-1', preview_posted),
                    headers={'X-Inertia': 'true'},
                )
            else:
                route.continue_()

        self.page.route('**/products/import/batch-1/post', handle_post)
        self.page.locator('#import-post').click()
        self.page.locator('#import-confirm-submit').click()
        expect(self.page.locator('#import-posted')).to_contain_text('2 barang dibuat')
        expect(self.page.locator('#import-post')).to_be_disabled()
        self.assertEqual(post_count, 1)

    def test_invalid_rows_show_line_column_message_and_disable_posting(self):
        preview_invalid = self._preview_props(valid=False, posted=False)
        self.mock_login(
            payload=harness.inertia('products/ImportPreview', '/products/import/batch-1', preview_invalid),
            headers={'X-Inertia': 'true'},
        )
        self.page.get_by_role('button', name='Masuk').click()

        expect(self.page.locator('#import-failure')).to_contain_text('1 baris tidak valid')
        expect(self.page.locator('#import-errors')).to_contain_text('kategori')
        expect(self.page.locator('#import-errors')).to_contain_text('TIDAK-ADA')
        expect(self.page.locator('#import-errors')).to_contain_text('CATEGORY_NOT_FOUND')
        expect(self.page.locator('#import-post')).to_be_disabled()


if __name__ == '__main__':
    unittest.main(verbosity=2)
