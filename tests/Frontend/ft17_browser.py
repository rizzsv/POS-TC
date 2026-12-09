"""FT-17 frontend regression (Dashboard, Drilldown, AppShell Global Navigation, permissions, responsive).

Run with Playwright against local POS. Responses are fixtures for isolated UI verification.
"""
import os
import unittest
from pathlib import Path
from playwright.sync_api import expect

import ft01_browser as harness


class DashboardAndNavigationFrontend(unittest.TestCase):
    setUpClass = classmethod(harness.IdentityFrontend.setUpClass.__func__)
    tearDownClass = classmethod(harness.IdentityFrontend.tearDownClass.__func__)
    setUp = harness.IdentityFrontend.setUp
    mock_login = harness.IdentityFrontend.mock_login

    def _dashboard_props(self, permissions, *, low_stock=None, location=''):
        return dict(
            auth=dict(user=dict(name='Owner Uji'), permissions=permissions),
            summary=dict(
                period={'from': '2026-12-01', 'to': '2026-12-10'},
                location_id=location or None,
                sales=dict(gross='250000.0000', net='250000.0000', count=4),
                sales_hpp='150000.0000',
                gross_profit='100000.0000',
                operational_cost='25000.0000',
                operating_profit='75000.0000',
                purchases='180000.0000',
                stock_value='420000.0000',
                cash_flow=dict(
                    sales_in='250000.0000',
                    purchase_out='180000.0000',
                    expense_out='25000.0000',
                    net='45000.0000',
                ),
                low_stock=low_stock if low_stock is not None else [
                    dict(product_id='p1', location_id='l1', sku='SKU-01', name='Beras 5kg', quantity='2', minimum_stock='5'),
                    dict(product_id='p2', location_id='l1', sku='SKU-02', name='Gula 1kg', quantity='0', minimum_stock='3'),
                ],
            ),
            locations=[dict(id='l1', code='GDG', name='Gudang Utama')],
            filters={'from': '2026-12-01', 'to': '2026-12-10', 'location': location},
            timezone='Asia/Jakarta',
        )

    def test_owner_dashboard_metrics_navigation_filters_and_viewports(self):
        all_perms = [
            'dashboard.view', 'sales.manage', 'purchases.manage', 'expenses.manage',
            'products.view', 'categories.manage', 'units.manage', 'suppliers.manage',
            'accounts.manage', 'expense_categories.manage', 'payment_methods.manage', 'users.view',
        ]
        props = self._dashboard_props(all_perms)
        self.mock_login(payload=harness.inertia('dashboard/Index', '/dashboard', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        expect(self.page.get_by_role('heading', name='Dashboard', exact=True)).to_be_visible()
        sidebar = self.page.locator("[data-slot='app-sidebar']")
        expect(sidebar.get_by_role('button', name='Dashboard')).to_have_attribute('aria-current', 'page')
        for label in ('Kasir (POS)', 'Pembelian', 'Biaya Operasional', 'Stok Barang', 'Produk', 'Pemasok', 'Pengguna & Akses'):
            expect(sidebar.get_by_role('button', name=label)).to_be_visible()

        # Verify separated KPI values (Penjualan, Laba, Kas, Pembelian, Stok)
        expect(self.page.get_by_test_id('kpi-sales-gross-value')).to_have_text('250.000')
        expect(self.page.get_by_test_id('kpi-sales-hpp-value')).to_have_text('150.000')
        expect(self.page.get_by_test_id('kpi-gross-profit-value')).to_have_text('100.000')
        expect(self.page.get_by_test_id('kpi-operating-profit-value')).to_have_text('75.000')
        expect(self.page.get_by_test_id('kpi-cash-flow-value')).to_have_text('45.000')
        expect(self.page.get_by_test_id('kpi-purchases-value')).to_have_text('180.000')
        expect(self.page.get_by_test_id('kpi-stock-value-value')).to_have_text('420.000')
        expect(self.page.locator('#low-stock-table')).to_contain_text('Menipis')
        expect(self.page.locator('#low-stock-table')).to_contain_text('Habis')

        # Sidebar collapse / expand toggle
        sidebar.get_by_role('button', name='Perkecil navigasi').click()
        expect(sidebar.get_by_role('button', name='Perluas navigasi')).to_be_visible()
        sidebar.get_by_role('button', name='Perluas navigasi').click()

        # Responsive 6 viewports: zero horizontal overflow + capture 4 breakpoint screenshots
        for width, height in ((1920, 1080), (1280, 800), (1366, 768), (1024, 768), (768, 1024), (360, 800)):
            self.page.set_viewport_size(dict(width=width, height=height))
            self.assertEqual(self.page.evaluate('document.documentElement.scrollWidth'), width)
            if evidence := os.environ.get('E2E_SCREENSHOTS'):
                if width in (1280, 1024, 768, 360):
                    self.page.screenshot(path=Path(evidence) / f'ft17-dashboard-{width}x{height}.png')

        # Mobile drawer opens & closes with Escape
        self.page.set_viewport_size(dict(width=360, height=800))
        self.page.get_by_role('button', name='Buka menu navigasi').click()
        drawer = self.page.get_by_role('dialog', name='Menu navigasi')
        expect(drawer).to_be_visible()
        self.page.keyboard.press('Escape')
        expect(drawer).to_have_count(0)

        # Validation error on invalid period focuses first invalid input (#dash-to)
        self.page.set_viewport_size(dict(width=1280, height=800))
        self.page.route('**/dashboard?*', lambda route: route.fulfill(
            json=harness.inertia('dashboard/Index', '/dashboard', dict(
                props,
                errors={'to': 'Tanggal akhir harus setelah tanggal awal.'},
            )),
            headers={'X-Inertia': 'true'},
        ))
        self.page.locator('#dash-apply').click()
        to_input = self.page.locator('#dash-to')
        expect(to_input).to_be_focused()
        expect(to_input).to_have_attribute('aria-invalid', 'true')
        expect(to_input).to_have_accessible_description('Tanggal akhir harus setelah tanggal awal.')

    def test_limited_permissions_hide_unauthorized_nav_and_hpp(self):
        # User with ONLY sales.manage (no dashboard.view, no purchases, no users)
        props = self._dashboard_props(['sales.manage'])
        self.mock_login(payload=harness.inertia('dashboard/Index', '/dashboard', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        sidebar = self.page.locator("[data-slot='app-sidebar']")
        expect(sidebar.get_by_role('button', name='Kasir (POS)')).to_be_visible()
        expect(sidebar.get_by_role('button', name='Dashboard')).to_have_count(0)
        expect(sidebar.get_by_role('button', name='Pembelian')).to_have_count(0)
        expect(sidebar.get_by_role('button', name='Pengguna & Akses')).to_have_count(0)
        # Defense-in-depth: HPP & profit cards hidden without dashboard.view
        expect(self.page.locator('#kpi-sales-hpp')).to_have_count(0)
        expect(self.page.locator('#kpi-gross-profit')).to_have_count(0)
        expect(self.page.locator('#kpi-operating-profit')).to_have_count(0)

    def test_persistent_navigation_across_pages_active_state_collapse_and_mobile_drawer(self):
        all_perms = [
            'dashboard.view', 'sales.manage', 'purchases.manage', 'expenses.manage',
            'products.view', 'categories.manage', 'units.manage', 'suppliers.manage',
            'accounts.manage', 'expense_categories.manage', 'payment_methods.manage', 'users.view',
        ]
        auth = dict(user=dict(name='Owner Uji'), permissions=all_perms)

        self.page.route('**/pos', lambda route: route.fulfill(
            json=harness.inertia('sales/Index', '/pos', dict(
                auth=auth, locations=[], catalog=[], paymentMethods=[], accounts=[], recent=[],
            )),
            headers={'X-Inertia': 'true'},
        ))
        self.page.route('**/inventory', lambda route: route.fulfill(
            json=harness.inertia('inventory/Index', '/inventory', dict(
                auth=auth,
                balances=[],
                locations=[],
                categories=[],
                filters=dict(location='', search='', category=''),
                valuation=dict(inventory_value='0', total_quantity='0'),
                can=dict(view=True, manage=True),
            )),
            headers={'X-Inertia': 'true'},
        ))
        self.page.route('**/products', lambda route: route.fulfill(
            json=harness.inertia('products/Index', '/products', dict(
                auth=auth,
                products=dict(
                    data=[], current_page=1, last_page=1, per_page=15, total=0,
                    prev_page_url=None, next_page_url=None,
                ),
                categories=[],
                units=[],
                filters=dict(search='', category=None),
                can=dict(create=True, update=True, delete=True, manage_units=True, manage_categories=True),
            )),
            headers={'X-Inertia': 'true'},
        ))

        self.mock_login(
            payload=harness.inertia('dashboard/Index', '/dashboard', self._dashboard_props(all_perms)),
            headers={'X-Inertia': 'true'},
        )
        self.page.get_by_role('button', name='Masuk').click()

        sidebar = self.page.locator("[data-slot='app-sidebar']")
        expect(sidebar.get_by_role('button', name='Dashboard')).to_have_attribute('aria-current', 'page')

        # Collapse sidebar, then navigate directly to /pos -> collapsed state persists
        sidebar.get_by_role('button', name='Perkecil navigasi').click()
        expect(sidebar.get_by_role('button', name='Perluas navigasi')).to_be_visible()
        sidebar.get_by_role('button', name='Kasir (POS)').click()
        expect(self.page.get_by_role('heading', name='Kasir', exact=True)).to_be_visible()
        expect(sidebar.get_by_role('button', name='Kasir (POS)')).to_have_attribute('aria-current', 'page')
        expect(sidebar.get_by_role('button', name='Riwayat Penjualan')).not_to_have_attribute('aria-current', 'page')
        expect(sidebar.get_by_role('button', name='Perluas navigasi')).to_be_visible()

        # Expand sidebar, navigate directly to /inventory without returning to Dashboard
        sidebar.get_by_role('button', name='Perluas navigasi').click()
        sidebar.get_by_role('button', name='Stok Barang').click()
        expect(self.page.get_by_role('heading', name='Persediaan', exact=True)).to_be_visible()
        expect(sidebar.get_by_role('button', name='Stok Barang')).to_have_attribute('aria-current', 'page')
        expect(sidebar.get_by_role('button', name='Kartu Stok')).not_to_have_attribute('aria-current', 'page')

        # Mobile drawer: open, navigate to /products, drawer auto-closes
        self.page.set_viewport_size(dict(width=360, height=800))
        self.page.get_by_role('button', name='Buka menu navigasi').click()
        drawer = self.page.get_by_role('dialog', name='Menu navigasi')
        expect(drawer).to_be_visible()
        drawer.get_by_role('button', name='Produk').click()
        expect(self.page.get_by_role('heading', name='Produk', exact=True)).to_be_visible()
        expect(drawer).to_have_count(0)

        # Direct navigation back to /inventory from /products restores active state
        self.page.set_viewport_size(dict(width=1280, height=800))
        sidebar.get_by_role('button', name='Stok Barang').click()
        expect(self.page.get_by_role('heading', name='Persediaan', exact=True)).to_be_visible()
        expect(sidebar.get_by_role('button', name='Stok Barang')).to_have_attribute('aria-current', 'page')
        expect(sidebar.get_by_role('button', name='Produk')).not_to_have_attribute('aria-current', 'page')


if __name__ == '__main__':
    unittest.main(verbosity=2)
