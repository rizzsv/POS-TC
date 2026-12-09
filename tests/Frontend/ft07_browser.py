"""FT-07 & FT-08 frontend regression (Saldo Stok, Kartu Stok, HPP permission gating, Combobox, responsive).

Run with Playwright against local POS. Responses are fixtures for isolated UI verification.
"""
import os
import unittest
from pathlib import Path
from playwright.sync_api import expect

import ft01_browser as harness


class InventoryAndCostingFrontend(unittest.TestCase):
    setUpClass = classmethod(harness.IdentityFrontend.setUpClass.__func__)
    tearDownClass = classmethod(harness.IdentityFrontend.tearDownClass.__func__)
    setUp = harness.IdentityFrontend.setUp
    mock_login = harness.IdentityFrontend.mock_login

    def _inventory_props(self, permissions, *, include_cost=True, balances=None, search='', category=''):
        default_balances = [
            dict(
                id='b1', product_id='p1', sku='SKU-01', name='Beras 5kg',
                minimum_stock='5.000000', quantity='12.000000', is_low=False,
                **(dict(inventory_value='600000.0000', average_unit_cost='50000.00000000') if include_cost else {}),
            ),
            dict(
                id='b2', product_id='p2', sku='SKU-02', name='Gula 1kg',
                minimum_stock='5.000000', quantity='3.000000', is_low=True,
                **(dict(inventory_value='45000.0000', average_unit_cost='15000.00000000') if include_cost else {}),
            ),
            dict(
                id='b3', product_id='p3', sku='SKU-03', name='Minyak 1L',
                minimum_stock='4.000000', quantity='0.000000', is_low=True,
                **(dict(inventory_value='0.0000', average_unit_cost='0.00000000') if include_cost else {}),
            ),
        ]
        valuation = dict(total_quantity='15.000000')
        if include_cost:
            valuation['inventory_value'] = '645000.0000'

        return dict(
            auth=dict(user=dict(name='Owner Uji'), permissions=permissions),
            balances=default_balances if balances is None else balances,
            locations=[dict(id='l1', code='GDG', name='Gudang Utama')],
            categories=[dict(id='c1', name='Sembako')],
            filters=dict(location='l1', search=search, category=category),
            valuation=valuation,
            can=dict(view=True, manage='products.update' in permissions),
        )

    def _card_props(self, permissions, *, include_cost=True):
        balance = dict(quantity='8.000000')
        if include_cost:
            balance['inventory_value'] = '400000.0000'
            balance['average_unit_cost'] = '50000.00000000'

        movements = [
            dict(
                id='m1', movement_type='opening', source_reference='OPENING:SKU-01',
                physical_date='2026-12-01', posted_at='2026-12-01T08:00:00Z',
                quantity_delta='10.000000', quantity_after='10.000000',
                **(dict(value_delta='500000.0000', inventory_value_after='500000.0000', average_cost_after='50000.00000000') if include_cost else {}),
            ),
            dict(
                id='m2', movement_type='issue', source_reference='SL-2026-0001:SKU-01',
                physical_date='2026-12-02', posted_at='2026-12-02T10:15:00Z',
                quantity_delta='-2.000000', quantity_after='8.000000',
                **(dict(value_delta='-100000.0000', inventory_value_after='400000.0000', average_cost_after='50000.00000000') if include_cost else {}),
            ),
        ]
        cost_events = [
            dict(
                id='ce1', event_type='opening', posted_at='2026-12-01T08:00:00Z',
                average_cost_before='0.00000000', unit_cost_snapshot='50000.00000000',
                inventory_value_before='0.0000', inventory_value_after='500000.0000', value_delta='500000.0000',
            ),
        ] if include_cost else []

        return dict(
            auth=dict(user=dict(name='Owner Uji'), permissions=permissions),
            locations=[dict(id='l1', code='GDG', name='Gudang Utama')],
            products=[
                dict(id='p1', sku='SKU-01', name='Beras 5kg'),
                dict(id='p2', sku='SKU-02', name='Gula 1kg'),
            ],
            filters=dict(location='l1', product='p1'),
            product=dict(id='p1', sku='SKU-01', name='Beras 5kg'),
            balance=balance,
            movements=movements,
            costEvents=cost_events,
        )

    def test_owner_inventory_balances_filters_status_and_viewports(self):
        perms = ['dashboard.view', 'products.view', 'products.update']
        props = self._inventory_props(perms, include_cost=True)
        self.mock_login(payload=harness.inertia('inventory/Index', '/inventory', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        expect(self.page.get_by_role('heading', name='Persediaan', exact=True)).to_be_visible()
        expect(self.page.get_by_test_id('valuation-inventory-value')).to_have_text('645.000')
        expect(self.page.get_by_test_id('valuation-total-quantity')).to_have_text('15')

        table = self.page.locator('#inventory-table')
        expect(table).to_contain_text('Cukup')
        expect(table).to_contain_text('Menipis')
        expect(table).to_contain_text('Habis')
        expect(table).to_contain_text('HPP / unit')
        expect(table).to_contain_text('50.000')

        # Forbidden features must not exist
        body_text = self.page.locator('main').inner_text().lower()
        for forbidden in ('opname', 'adjustment', 'transfer stok', 'inisialisasi saldo awal'):
            self.assertNotIn(forbidden, body_text)

        # Search filter submits query string and shows Reset button
        self.page.route('**/inventory?*', lambda route: route.fulfill(
            json=harness.inertia('inventory/Index', '/inventory?location=l1&search=Beras&category=', self._inventory_props(
                perms, include_cost=True, balances=[props['balances'][0]], search='Beras',
            )),
            headers={'X-Inertia': 'true'},
        ))
        self.page.locator('#inv-search').fill('Beras')
        self.page.locator('#inv-search-submit').click()
        expect(self.page.locator('#inv-filter-reset')).to_be_visible()
        expect(self.page.locator('#inventory-table tbody tr')).to_have_count(1)

        # Responsive 6 viewports: zero horizontal overflow + capture 4 breakpoint screenshots
        for width, height in ((1920, 1080), (1366, 768), (1280, 800), (1024, 768), (768, 1024), (360, 800)):
            self.page.set_viewport_size(dict(width=width, height=height))
            self.assertEqual(self.page.evaluate('document.documentElement.scrollWidth'), width)
            if evidence := os.environ.get('E2E_SCREENSHOTS'):
                if width in (1280, 1024, 768, 360):
                    self.page.screenshot(path=Path(evidence) / f'ft07-inventory-{width}x{height}.png')

    def test_non_cost_user_hides_hpp_and_valuation_on_inventory_and_card(self):
        perms = ['products.view']
        inv_props = self._inventory_props(perms, include_cost=False)
        card_props = self._card_props(perms, include_cost=False)

        self.page.route('**/inventory/card?*', lambda route: route.fulfill(
            json=harness.inertia('inventory/Card', '/inventory/card?location=l1&product=p1', card_props),
            headers={'X-Inertia': 'true'},
        ))
        self.mock_login(payload=harness.inertia('inventory/Index', '/inventory', inv_props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        expect(self.page.locator('#valuation-inventory-value')).to_have_count(0)
        expect(self.page.locator('#inventory-table')).not_to_contain_text('HPP / unit')
        expect(self.page.locator('#inventory-table')).not_to_contain_text('600.000')
        expect(self.page.get_by_test_id('valuation-total-quantity')).to_have_text('15')

        # Open Kartu Stok -> HPP & Histori HPP remain completely hidden
        self.page.locator('#inventory-table tbody tr').first.get_by_role('button', name='Kartu stok').click()
        expect(self.page.get_by_role('heading', name='Kartu Stok', exact=True)).to_be_visible()
        expect(self.page.locator('#card-balance-value')).to_have_count(0)
        expect(self.page.locator('#card-balance-hpp')).to_have_count(0)
        expect(self.page.locator('#cost-history')).to_have_count(0)
        expect(self.page.locator('#card-table')).not_to_contain_text('500.000')

    def test_owner_stock_card_combobox_movements_and_cost_history(self):
        perms = ['dashboard.view', 'products.view']
        card_props = self._card_props(perms, include_cost=True)

        self.mock_login(
            payload=harness.inertia('inventory/Card', '/inventory/card?location=l1&product=p1', card_props),
            headers={'X-Inertia': 'true'},
        )
        self.page.get_by_role('button', name='Masuk').click()

        expect(self.page.get_by_role('heading', name='Kartu Stok', exact=True)).to_be_visible()
        expect(self.page.locator('#card-balance-value')).to_contain_text('400.000')
        expect(self.page.locator('#card-balance-hpp')).to_contain_text('50.000')

        card_table = self.page.locator('#card-table')
        expect(card_table).to_contain_text('Saldo awal')
        expect(card_table).to_contain_text('Keluar')
        expect(card_table).to_contain_text('SL-2026-0001:SKU-01')
        expect(self.page.locator('#cost-table')).to_contain_text('50.000')

        # WAI-ARIA Combobox keyboard search & select
        self.page.route('**/inventory/card?*', lambda route: route.fulfill(
            json=harness.inertia('inventory/Card', '/inventory/card?location=l1&product=p2', dict(
                card_props,
                filters=dict(location='l1', product='p2'),
                product=dict(id='p2', sku='SKU-02', name='Gula 1kg'),
                movements=[],
                costEvents=[],
            )),
            headers={'X-Inertia': 'true'},
        ))
        self.page.locator('#card-product').click()
        search_box = self.page.get_by_placeholder('Cari SKU atau nama produk…')
        expect(search_box).to_be_visible()
        search_box.fill('Gula')
        self.page.keyboard.press('Enter')
        expect(self.page.locator('#card-empty')).to_contain_text('Belum ada mutasi stok')


if __name__ == '__main__':
    unittest.main(verbosity=2)
