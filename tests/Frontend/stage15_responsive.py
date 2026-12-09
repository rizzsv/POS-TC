"""Stage 15 Responsive Verification Matrix across all target pages & reference viewports:
- Desktop: 1920x1080, 1280x800, 1279x768 (xl - 1px), Desktop 200% zoom (640x400 CSS viewport)
- Laptop: 1024x768, 1023x768 (lg - 1px), Laptop 200% zoom (512x384 CSS viewport)
- Tablet: 768x1024 (portrait), 1024x768 (landscape), 767x1024 (md - 1px)
- Mobile: 639x800 (sm - 1px), 360x800

Verifies zero horizontal body overflow, visible <h1> (never crushed), sidebar breakpoint
transition (visible >= 1024px, drawer trigger <= 1023px), and modal fit within viewport.
"""
import os
import unittest
from pathlib import Path
from playwright.sync_api import expect

import ft01_browser as harness
import ft10_browser as pos_fixture
import ft17_browser as dash_fixture
import ft18_browser as rpt_fixture
import ft19_browser as imp_fixture


VIEWPORTS = (
    ('desktop-1920', 1920, 1080),
    ('desktop-1280', 1280, 800),
    ('desktop-1279', 1279, 768),
    ('laptop-1024', 1024, 768),
    ('laptop-1023', 1023, 768),
    ('tablet-768', 768, 1024),
    ('tablet-767', 767, 1024),
    ('mobile-639', 639, 800),
    ('zoom200-desktop-640', 640, 400),
    ('zoom200-laptop-512', 512, 384),
    ('mobile-360', 360, 800),
)


class Stage15ResponsiveMatrix(unittest.TestCase):
    setUpClass = classmethod(harness.IdentityFrontend.setUpClass.__func__)
    tearDownClass = classmethod(harness.IdentityFrontend.tearDownClass.__func__)
    setUp = harness.IdentityFrontend.setUp
    mock_login = harness.IdentityFrontend.mock_login

    def _assert_all_viewports(self, page_tag: str, has_shell: bool = True):
        for label, width, height in VIEWPORTS:
            self.page.set_viewport_size(dict(width=width, height=height))
            scroll_w = self.page.evaluate('document.documentElement.scrollWidth')
            self.assertLessEqual(
                scroll_w,
                width,
                f'[{page_tag} @ {label} ({width}x{height})] horizontal overflow: scrollWidth={scroll_w} > {width}',
            )
            h1 = self.page.locator('h1').first
            expect(h1).to_be_visible()
            box = h1.bounding_box()
            self.assertIsNotNone(box, f'[{page_tag} @ {label}] h1 has no bounding box')
            self.assertGreater(box['width'], 20, f'[{page_tag} @ {label}] h1 crushed: width={box["width"]}')

            if has_shell:
                sidebar = self.page.locator('[data-slot="app-sidebar"]')
                drawer_btn = self.page.get_by_role('button', name='Buka menu navigasi')
                if width >= 1024:
                    expect(sidebar).to_be_visible()
                    expect(drawer_btn).to_be_hidden()
                else:
                    expect(sidebar).to_be_hidden()
                    expect(drawer_btn).to_be_visible()

            if evidence := os.environ.get('E2E_SCREENSHOTS'):
                if label in ('desktop-1280', 'laptop-1024', 'tablet-768', 'zoom200-desktop-640', 'mobile-360'):
                    if page_tag in ('dashboard', 'pos', 'products', 'reports-show'):
                        self.page.screenshot(path=Path(evidence) / f's15-{page_tag}-{label}.png')

    def test_login_responsive_matrix(self):
        self.page.goto(f'{harness.BASE}/login')
        self._assert_all_viewports('login', has_shell=False)

    def test_dashboard_responsive_matrix(self):
        props = dash_fixture.DashboardAndNavigationFrontend._dashboard_props(
            None, ['dashboard.view', 'sales.manage', 'products.view', 'reports.view'],
        )
        self.mock_login(payload=harness.inertia('dashboard/Index', '/dashboard', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Dashboard', exact=True)).to_be_visible()
        self._assert_all_viewports('dashboard')

    def test_pos_responsive_matrix_and_modal_fit(self):
        props = pos_fixture.PosCheckoutFrontend._pos_props(None)
        self.mock_login(payload=harness.inertia('sales/Index', '/pos', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()
        self.page.get_by_test_id('catalog-SKU-01').click()
        self._assert_all_viewports('pos')

        # Verify confirmation AlertDialog fits inside mobile 360x800 and 200% zoom 640x400
        for w, h in ((360, 800), (640, 400), (1024, 768)):
            self.page.set_viewport_size(dict(width=w, height=h))
            self.page.locator('#pos-submit').click()
            dialog = self.page.locator('#pos-confirm-dialog')
            expect(dialog).to_be_visible()
            dbox = dialog.bounding_box()
            self.assertIsNotNone(dbox)
            self.assertLessEqual(dbox['width'], w)
            self.assertLessEqual(dbox['height'], h)
            self.page.keyboard.press('Escape')
            expect(dialog).to_have_count(0)

    def test_products_and_form_responsive_matrix(self):
        props = dict(
            auth=dict(user=dict(name='Owner Uji'), permissions=['products.view', 'products.create', 'products.update', 'categories.manage', 'units.manage']),
            products=dict(
                data=[dict(
                    id='p1', sku='SKU-01', name='Beras 5kg', description=None, minimum_stock='5.000000', is_active=True,
                    category=dict(id='c1', name='Sembako'),
                    base_unit=dict(id='u1', code='SAK', name='Sak'),
                    product_units=[dict(
                        id='pu1', unit_id='u1', conversion_factor='1.000000', is_base_unit=True,
                        purchase_price='50000.0000', sale_price='60000.0000',
                        unit=dict(id='u1', code='SAK', name='Sak'),
                    )],
                )],
                current_page=1, last_page=1, per_page=20, total=1, prev_page_url=None, next_page_url=None,
            ),
            categories=[dict(id='c1', name='Sembako')],
            units=[dict(id='u1', code='SAK', name='Sak')],
            filters=dict(search='', category=None),
            can=dict(create=True, update=True, delete=True, manage_categories=True, manage_units=True),
        )
        self.mock_login(payload=harness.inertia('products/Index', '/products', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Produk', exact=True)).to_be_visible()
        self._assert_all_viewports('products')

    def test_import_and_preview_responsive_matrix(self):
        imp_props = imp_fixture.ProductImportFrontend._import_props(None, with_history=True)
        self.mock_login(payload=harness.inertia('products/Import', '/products/import', imp_props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Impor Barang', exact=True)).to_be_visible()
        self._assert_all_viewports('import')

        prev_props = imp_fixture.ProductImportFrontend._preview_props(None, valid=False, posted=False)
        self.mock_login(payload=harness.inertia('products/ImportPreview', '/products/import/batch-1', prev_props), headers={'X-Inertia': 'true'})
        self.page.goto(f'{harness.BASE}/login')
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Pratinjau Impor', exact=True)).to_be_visible()
        self._assert_all_viewports('import-preview')

    def test_reports_index_and_show_responsive_matrix(self):
        idx_props = rpt_fixture.ReportsFrontend._index_props(None, include_hpp=True, can_export=True)
        self.mock_login(payload=harness.inertia('reports/Index', '/reports', idx_props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Laporan', exact=True)).to_be_visible()
        self._assert_all_viewports('reports-index')

        show_props = rpt_fixture.ReportsFrontend._fix_from_key(
            None,
            rpt_fixture.ReportsFrontend._show_props(None, include_hpp=True, can_export=True, page_num=1),
        )
        self.mock_login(payload=harness.inertia('reports/Show', '/reports/penjualan', show_props), headers={'X-Inertia': 'true'})
        self.page.goto(f'{harness.BASE}/login')
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Penjualan dan Rinciannya', exact=True)).to_be_visible()
        self._assert_all_viewports('reports-show')

    def test_suppliers_master_data_responsive_matrix(self):
        props = dict(
            auth=dict(user=dict(name='Owner Uji'), permissions=['suppliers.manage']),
            suppliers=[dict(id='s1', code='SUP-01', name='PT Sumber Grosir', phone='08123456789', email='cs@grosir.id', is_active=True)],
            can=dict(manage=True),
        )
        self.mock_login(payload=harness.inertia('partners/Suppliers', '/suppliers', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Pemasok', exact=True)).to_be_visible()
        self._assert_all_viewports('suppliers')


if __name__ == '__main__':
    unittest.main(verbosity=2)
