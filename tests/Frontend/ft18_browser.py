"""FT-18 frontend regression (7-report catalog, AppShell navigation, HPP vs non-HPP views,
export buttons, date-range validation, pagination, network error/retry, responsive 6 viewports).

Run with Playwright against local POS. Responses are fixtures for isolated UI verification.
"""
import os
import unittest
from pathlib import Path
from playwright.sync_api import expect

import ft01_browser as harness


class ReportsFrontend(unittest.TestCase):
    setUpClass = classmethod(harness.IdentityFrontend.setUpClass.__func__)
    tearDownClass = classmethod(harness.IdentityFrontend.tearDownClass.__func__)
    setUp = harness.IdentityFrontend.setUp
    mock_login = harness.IdentityFrontend.mock_login

    def _index_props(self, include_hpp=True, can_export=True):
        all_reports = [
            dict(key='penjualan', title='Penjualan dan Rinciannya', note='Snapshot harga dan satuan.'),
            dict(key='pembelian', title='Pembelian / Barang Masuk', note='Nilai perolehan termasuk ongkir.'),
            dict(key='stok', title='Saldo dan Nilai Stok', note='Nilai Stok Saat Ini.'),
            dict(key='kartu-stok', title='Kartu Stok', note='Mutasi pembelian dan penjualan.'),
            dict(key='laba', title='Laba Kotor dan Laba Operasional', note='Penjualan neto - HPP.'),
            dict(key='biaya', title='Biaya Operasional', note='Biaya operasional dibayar.'),
            dict(key='kas', title='Mutasi Kas / Bank', note='Arus masuk dan keluar kas/bank.'),
        ]
        reports = all_reports if include_hpp else [r for r in all_reports if r['key'] != 'laba']
        perms = ['reports.view']
        if include_hpp:
            perms.append('dashboard.view')
        if can_export:
            perms.append('reports.export')
        return dict(
            auth=dict(user=dict(name='Owner Uji' if include_hpp else 'Staf Laporan'), permissions=perms),
            reports=reports,
            can_export=can_export,
            exports=[
                dict(
                    id='exp-1', report='penjualan', report_title='Penjualan dan Rinciannya',
                    format='xlsx', status='completed', row_count=120, size=24576,
                    file_name='penjualan_2026-12-01_2026-12-31_semua-lokasi.xlsx',
                    expires_at='2026-12-10 23:00:00', created_at='2026-12-09 23:00:00', downloadable=True,
                ),
            ] if can_export else [],
            timezone='Asia/Jakarta',
        )

    def _show_props(self, include_hpp=True, can_export=True, page_num=1):
        base_cols = [
            dict(key='document_number', label='Nomor', align='left', hpp=False),
            dict(key='transaction_date', label='Tanggal', align='left', hpp=False),
            dict(key='product_name', label='Barang', align='left', hpp=False),
            dict(key='quantity', label='Qty', align='right', hpp=False),
            dict(key='line_total', label='Nilai baris', align='right', hpp=False),
        ]
        hpp_cols = [
            dict(key='hpp_total', label='HPP', align='right', hpp=True),
            dict(key='margin', label='Margin', align='right', hpp=True),
        ]
        row = dict(
            id='r1', document_number='SJ-20261209-0001', transaction_date='2026-12-09',
            product_name='Beras 5kg', quantity='2.000000', line_total='125000.0000',
        )
        if include_hpp:
            row['hpp_total'] = '73456.0000'
            row['margin'] = '51544.0000'
        totals = [dict(label='Total penjualan', value='125000.0000')]
        if include_hpp:
            totals.extend([
                dict(label='Total HPP', value='73456.0000'),
                dict(label='Laba kotor', value='51544.0000'),
            ])
        perms = ['reports.view']
        if include_hpp:
            perms.append('dashboard.view')
        if can_export:
            perms.append('reports.export')
        return dict(
            auth=dict(user=dict(name='Owner Uji' if include_hpp else 'Staf Laporan'), permissions=perms),
            report='penjualan',
            title='Penjualan dan Rinciannya',
            note='Nilai dari transaksi tersimpan beserta snapshot harga dan satuan.',
            location_wide_note=None,
            requires_product=False,
            columns=base_cols + (hpp_cols if include_hpp else []),
            rows=[row],
            pagination=dict(current_page=page_num, last_page=2, per_page=50, total=55),
            totals=totals,
            filters=dict(
                from_='2026-12-01', to='2027-01-01', location='', product='',
                category='', supplier='', account='', cashier='', payment_method='',
            ),
            filter_values={},
            options=dict(
                locations=[dict(id='l1', code='GDG', name='Gudang Utama')],
                products=[dict(id='p1', sku='SKU-01', name='Beras 5kg')],
                categories=[dict(id='c1', name='Sembako')],
                cashiers=[dict(id='u1', name='Kasir Uji')],
                payment_methods=[dict(id='pm1', name='Tunai')],
            ),
            active_filters=['location', 'product', 'category', 'cashier', 'payment_method'],
            capabilities=dict(include_hpp=include_hpp, can_export=can_export),
            exports=[],
            timezone='Asia/Jakarta',
        )

    def _fix_from_key(self, d):
        d['filters'] = {('from' if k == 'from_' else k): v for k, v in d['filters'].items()}
        return d

    def test_owner_reports_index_show_filters_pagination_error_retry_and_viewports(self):
        index_props = self._index_props(include_hpp=True, can_export=True)
        show_p1 = self._fix_from_key(self._show_props(include_hpp=True, can_export=True, page_num=1))
        show_p2 = self._fix_from_key(self._show_props(include_hpp=True, can_export=True, page_num=2))

        self.mock_login(payload=harness.inertia('reports/Index', '/reports', index_props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        expect(self.page.get_by_role('heading', name='Laporan', exact=True)).to_be_visible()
        expect(self.page.locator('#report-list > div')).to_have_count(7)
        expect(self.page.locator('#report-laba')).to_be_visible()
        expect(self.page.locator('#exports-table')).to_contain_text('Penjualan dan Rinciannya')

        # Open Penjualan report
        self.page.route('**/reports/penjualan', lambda route: route.fulfill(
            json=harness.inertia('reports/Show', '/reports/penjualan', show_p1),
            headers={'X-Inertia': 'true'},
        ))
        self.page.locator('#report-penjualan').get_by_role('button', name='Buka laporan').click()
        expect(self.page.get_by_role('heading', name='Penjualan dan Rinciannya', exact=True)).to_be_visible()
        expect(self.page.locator('#report-table')).to_contain_text('73.456')
        expect(self.page.locator('#report-totals')).to_contain_text('Laba kotor')
        expect(self.page.locator('#export-csv')).to_be_visible()
        expect(self.page.locator('#export-xlsx')).to_be_visible()
        expect(self.page.locator('#export-pdf')).to_be_visible()

        # Client date-range validation rejects from >= to
        self.page.locator('#filter-from').fill('2027-01-05')
        self.page.locator('#filter-apply').click()
        expect(self.page.locator('#report-range-error')).to_contain_text('Tanggal akhir harus setelah tanggal awal.')
        self.page.locator('#filter-from').fill('2026-12-01')

        # Pagination Next -> page 2
        self.page.route('**/reports/penjualan?*', lambda route: route.fulfill(
            json=harness.inertia('reports/Show', '/reports/penjualan?page=2', show_p2),
            headers={'X-Inertia': 'true'},
        ))
        self.page.locator('#report-page-next').click()
        expect(self.page.locator('#report-pagination')).to_contain_text('Halaman 2 dari 2')

        # Network error shows error alert + retry recovers
        fail_once = {'failed': False}

        def flaky_report(route):
            if not fail_once['failed']:
                fail_once['failed'] = True
                route.abort('internetdisconnected')
            else:
                route.fulfill(
                    json=harness.inertia('reports/Show', '/reports/penjualan', show_p1),
                    headers={'X-Inertia': 'true'},
                )

        self.page.unroute('**/reports/penjualan?*')
        self.page.route('**/reports/penjualan?*', flaky_report)
        self.page.locator('#filter-apply').click()
        expect(self.page.locator('#report-load-error')).to_be_visible()
        self.page.locator('#report-retry').click()
        expect(self.page.locator('#report-load-error')).to_have_count(0)

        # 6 viewports zero horizontal overflow + 4 breakpoint screenshots
        for width, height in ((1920, 1080), (1366, 768), (1280, 800), (1024, 768), (768, 1024), (360, 800)):
            self.page.set_viewport_size(dict(width=width, height=height))
            self.assertEqual(self.page.evaluate('document.documentElement.scrollWidth'), width)
            if evidence := os.environ.get('E2E_SCREENSHOTS'):
                if width in (1280, 1024, 768, 360):
                    self.page.screenshot(path=Path(evidence) / f'ft18-reports-{width}x{height}.png')

    def test_non_hpp_user_hides_profit_report_hpp_columns_and_export(self):
        index_props = self._index_props(include_hpp=False, can_export=False)
        show_props = self._fix_from_key(self._show_props(include_hpp=False, can_export=False, page_num=1))

        self.mock_login(payload=harness.inertia('reports/Index', '/reports', index_props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        # Non-HPP sees 6 reports (no `laba`), no exports section
        expect(self.page.locator('#report-list > div')).to_have_count(6)
        expect(self.page.locator('#report-laba')).to_have_count(0)
        expect(self.page.locator('#exports-table')).to_have_count(0)

        self.page.route('**/reports/penjualan', lambda route: route.fulfill(
            json=harness.inertia('reports/Show', '/reports/penjualan', show_props),
            headers={'X-Inertia': 'true'},
        ))
        self.page.locator('#report-penjualan').get_by_role('button', name='Buka laporan').click()
        expect(self.page.locator('#report-table')).to_be_visible()
        body = self.page.locator('main').inner_text()
        self.assertNotIn('73.456', body)
        self.assertNotIn('Total HPP', body)
        self.assertNotIn('Laba kotor', body)
        expect(self.page.locator('#report-export')).to_have_count(0)


if __name__ == '__main__':
    unittest.main(verbosity=2)
