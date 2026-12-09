"""FT-10 frontend regression (POS split-view, Combobox, BigInt decimal preview, stock warning,
split payment, AlertDialog confirmation, double-submit guard, timeout + idempotency lookup, responsive).

Run with Playwright against local POS. Responses are fixtures for isolated UI verification.
"""
import os
import unittest
from pathlib import Path
from playwright.sync_api import expect

import ft01_browser as harness


class PosCheckoutFrontend(unittest.TestCase):
    setUpClass = classmethod(harness.IdentityFrontend.setUpClass.__func__)
    tearDownClass = classmethod(harness.IdentityFrontend.tearDownClass.__func__)
    setUp = harness.IdentityFrontend.setUp
    mock_login = harness.IdentityFrontend.mock_login

    def _pos_props(self):
        return dict(
            auth=dict(user=dict(name='Kasir Uji'), permissions=['sales.manage']),
            locations=[dict(id='l1', code='GDG', name='Gudang Utama')],
            catalog=[
                dict(
                    product_unit_id='pu1', product_id='p1', sku='SKU-01', name='Beras 5kg',
                    unit='Sak', conversion_factor='1.000000', sale_price='20000.0000',
                ),
                dict(
                    product_unit_id='pu2', product_id='p2', sku='SKU-02', name='Gula 1kg',
                    unit='Kg', conversion_factor='1.000000', sale_price='10000.0000',
                ),
            ],
            stockByLocation=dict(l1=dict(p1='5.000000', p2='20.000000')),
            paymentMethods=[
                dict(id='pm-cash', code='TUNAI', name='Tunai', method_type='cash', is_cash=True),
                dict(id='pm-qris', code='QRIS', name='QRIS Manual', method_type='qris_manual', is_cash=False),
            ],
            accounts=[
                dict(id='acc-cash', code='KAS', name='Kas Toko', account_type='cash'),
                dict(id='acc-bank', code='BNK', name='Bank BCA', account_type='bank'),
            ],
            recent=[],
        )

    def _receipt_props(self):
        return dict(
            auth=dict(user=dict(name='Kasir Uji'), permissions=['sales.manage']),
            sale=dict(
                id='sale-1',
                document_number='SJ-20261209-0001',
                transaction_date='2026-12-09',
                total_amount='50000.0000',
                paid_amount='50000.0000',
                change_amount='20000.0000',
                cashier='Kasir Uji',
                items=[
                    dict(sku='SKU-01', name='Beras 5kg', unit='Sak', quantity='1.500000', unit_price='20000.0000', line_total='30000.0000'),
                    dict(sku='SKU-02', name='Gula 1kg', unit='Kg', quantity='2.000000', unit_price='10000.0000', line_total='20000.0000'),
                ],
                payments=[
                    dict(method='Tunai', method_type='cash', account='Kas Toko', amount='30000.0000', cash_received='50000.0000', change_amount='20000.0000'),
                    dict(method='QRIS Manual', method_type='qris_manual', account='Bank BCA', amount='20000.0000', cash_received=None, change_amount='0.0000'),
                ],
            ),
        )

    def test_pos_search_combobox_cart_decimal_stock_split_payment_confirm_and_viewports(self):
        self.mock_login(payload=harness.inertia('sales/Index', '/pos', self._pos_props()), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        expect(self.page.get_by_role('heading', name='Kasir', exact=True)).to_be_visible()
        expect(self.page.get_by_test_id('catalog-SKU-01')).to_contain_text('Stok 5')

        # Forbidden features check
        body_text = self.page.locator('main').inner_text().lower()
        for forbidden in ('shift kasir', 'hold cart', 'pelanggan', 'diskon', 'barcode', 'verifikasi pembayaran'):
            self.assertNotIn(forbidden, body_text)

        # Quick-add SKU-01 via WAI-ARIA Combobox + keyboard Enter
        self.page.locator('#pos-quick-add').click()
        search_box = self.page.get_by_placeholder('Ketik SKU atau nama lalu Enter…')
        search_box.fill('Beras')
        self.page.keyboard.press('Enter')

        # Trigger insufficient stock warning (qty 8 > stock 5), then set decimal qty 1.5
        qty0 = self.page.locator('#cart-qty-0')
        qty0.fill('8')
        expect(self.page.get_by_test_id('stock-warning-SKU-01')).to_contain_text('Stok tidak cukup')
        qty0.fill('1.5')
        expect(self.page.get_by_test_id('stock-warning-SKU-01')).to_have_count(0)

        # Add SKU-02 twice via catalog button -> qty 2 -> total 1.5*20.000 + 2*10.000 = 50.000
        self.page.get_by_test_id('catalog-SKU-02').click()
        self.page.get_by_test_id('catalog-SKU-02').click()
        expect(self.page.locator('#pos-total')).to_have_text('50.000')

        # Split payment: Row 0 Tunai 30.000 (received 50.000 -> change 20.000) -> remaining warning appears
        self.page.locator('#pay-method-0').select_option('pm-cash')
        self.page.locator('#pay-account-0').select_option('acc-cash')
        self.page.locator('#pay-amount-0').fill('30000')
        self.page.locator('#pay-cash-0').fill('50000')
        expect(self.page.locator('#pos-payment-remaining')).to_contain_text('20.000')
        expect(self.page.locator('#pos-change')).to_have_text('Rp20.000')

        # Add Row 1 QRIS Manual -> automatically pre-filled with remaining 20.000 (formatted "20.000")
        self.page.get_by_role('button', name='Tambah pembayaran').click()
        self.page.locator('#pay-method-1').select_option('pm-qris')
        self.page.locator('#pay-account-1').select_option('acc-bank')
        expect(self.page.locator('#pay-amount-1')).to_have_value('20.000')
        expect(self.page.locator('#pos-payment-remaining')).to_have_count(0)

        # Responsive 6 viewports zero overflow + capture 4 breakpoint screenshots
        for width, height in ((1920, 1080), (1366, 768), (1280, 800), (1024, 768), (768, 1024), (360, 800)):
            self.page.set_viewport_size(dict(width=width, height=height))
            self.assertEqual(self.page.evaluate('document.documentElement.scrollWidth'), width)
            if evidence := os.environ.get('E2E_SCREENSHOTS'):
                if width in (1280, 1024, 768, 360):
                    self.page.screenshot(path=Path(evidence) / f'ft10-pos-{width}x{height}.png')
        self.page.set_viewport_size(dict(width=1280, height=800))

        # Open confirmation AlertDialog, Escape closes it, reopen and submit
        self.page.locator('#pos-submit').click()
        dialog = self.page.locator('#pos-confirm-dialog')
        expect(dialog).to_be_visible()
        self.page.keyboard.press('Escape')
        expect(dialog).to_have_count(0)

        post_count = 0

        def handle_post(route):
            nonlocal post_count
            if route.request.method == 'POST':
                post_count += 1
                route.fulfill(
                    json=harness.inertia('sales/Receipt', '/pos/sales/sale-1', self._receipt_props()),
                    headers={'X-Inertia': 'true'},
                )
            else:
                route.continue_()

        self.page.route('**/pos', handle_post)
        self.page.locator('#pos-submit').click()
        expect(dialog).to_be_visible()
        self.page.locator('#pos-confirm-submit').click()

        expect(self.page.locator('#receipt-number')).to_have_text('SJ-20261209-0001')
        expect(self.page.locator('#receipt-total')).to_have_text('50.000')
        expect(self.page.locator('#receipt-change')).to_have_text('20.000')
        self.assertEqual(post_count, 1)

    def test_pos_backend_error_preserves_cart_and_focuses_invalid_field(self):
        props = self._pos_props()
        self.mock_login(payload=harness.inertia('sales/Index', '/pos', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        self.page.get_by_test_id('catalog-SKU-01').click()
        self.page.locator('#pay-method-0').select_option('pm-cash')
        self.page.locator('#pay-account-0').select_option('acc-cash')
        self.page.locator('#pay-amount-0').fill('1000')

        self.page.route('**/pos', lambda route: route.fulfill(
            json=harness.inertia('sales/Index', '/pos', dict(
                props,
                errors={'payments.0.amount': 'Total pembayaran harus sama dengan total penjualan.'},
            )),
            headers={'X-Inertia': 'true'},
        ) if route.request.method == 'POST' else route.continue_())

        self.page.locator('#pos-submit').click()
        self.page.locator('#pos-confirm-submit').click()

        # Cart preserved & first invalid field focused
        expect(self.page.locator('#pos-cart tbody tr')).to_have_count(1)
        amt = self.page.locator('#pay-amount-0')
        expect(amt).to_be_focused()
        expect(amt).to_have_attribute('aria-invalid', 'true')
        expect(amt).to_have_accessible_description('Total pembayaran harus sama dengan total penjualan.')

    def test_pos_timeout_preserves_cart_and_idempotency_lookup_recovers_receipt(self):
        props = self._pos_props()
        self.mock_login(payload=harness.inertia('sales/Index', '/pos', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        self.page.get_by_test_id('catalog-SKU-01').click()
        self.page.locator('#pay-method-0').select_option('pm-cash')
        self.page.locator('#pay-account-0').select_option('acc-cash')
        self.page.locator('#pay-amount-0').fill('20000')

        self.page.route('**/pos', lambda route: route.abort('internetdisconnected') if route.request.method == 'POST' else route.continue_())
        self.page.route('**/pos/idempotency/*', lambda route: route.fulfill(
            json=dict(
                found=True,
                status='completed',
                sale=dict(
                    id='sale-1',
                    document_number='SJ-20261209-0001',
                    transaction_date='2026-12-09',
                    total_amount='20000.0000',
                    change_amount='0.0000',
                    receipt_url='/pos/sales/sale-1',
                ),
            ),
        ))
        self.page.route('**/pos/sales/sale-1', lambda route: route.fulfill(
            json=harness.inertia('sales/Receipt', '/pos/sales/sale-1', self._receipt_props()),
            headers={'X-Inertia': 'true'},
        ))

        self.page.locator('#pos-submit').click()
        self.page.locator('#pos-confirm-submit').click()

        # Timeout shows uncertain alert AND preserves cart
        expect(self.page.locator('#pos-uncertain-alert')).to_be_visible()
        expect(self.page.locator('#pos-cart tbody tr')).to_have_count(1)

        # Explicit status check via GET /pos/idempotency/{key} recovers receipt
        self.page.locator('#pos-check-status').click()
        expect(self.page.locator('#receipt-number')).to_have_text('SJ-20261209-0001')

    def test_payment_amount_auto_sync_rupiah_formatting_and_split_preservation(self):
        props = self._pos_props()
        props['catalog'].append(dict(
            product_unit_id='pu3', product_id='p3', sku='SKU-BIG', name='Karton Grosir',
            unit='Dus', conversion_factor='1.000000', sale_price='10000000.0000',
        ))
        props['stockByLocation']['l1']['p3'] = '10.000000'

        self.mock_login(payload=harness.inertia('sales/Index', '/pos', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        amt0 = self.page.locator('#pay-amount-0')
        cash0 = self.page.locator('#pay-cash-0')

        # 1. Add item -> single payment auto-syncs & formats Rupiah (10.000.000)
        self.page.get_by_test_id('catalog-SKU-BIG').click()
        expect(amt0).to_have_value('10.000.000')

        # 2. Change qty -> auto-updates to 20.000.000
        self.page.locator('#cart-qty-0').fill('2')
        expect(amt0).to_have_value('20.000.000')

        # 3. Typing, backspace & paste Rupiah formatting on cash_received & amount
        self.page.locator('#pay-method-0').select_option('pm-cash')
        self.page.locator('#pay-account-0').select_option('acc-cash')
        cash0.fill('25000000')
        expect(cash0).to_have_value('25.000.000')
        cash0.press('Backspace')
        expect(cash0).to_have_value('2.500.000')
        # Paste formatted Rupiah value
        amt0.fill('15.000.000')
        expect(amt0).to_have_value('15.000.000')
        expect(self.page.locator('#pos-payment-remaining')).to_contain_text('5.000.000')

        # 4. Split payment: add row 1 -> auto fills remaining 5.000.000; manual row 0 is preserved on cart change
        self.page.get_by_role('button', name='Tambah pembayaran').click()
        amt1 = self.page.locator('#pay-amount-1')
        expect(amt1).to_have_value('5.000.000')

        # Add another item (SKU-02 = 10.000): manual row 0 stays 15.000.000, auto row 1 updates to 5.010.000
        self.page.get_by_test_id('catalog-SKU-02').click()
        expect(amt0).to_have_value('15.000.000')
        expect(amt1).to_have_value('5.010.000')

        # 5. Clear row 1 & test "Isi sisa" button still fills 5.010.000
        amt1.fill('')
        expect(self.page.locator('#pos-payment-remaining')).to_contain_text('5.010.000')
        self.page.get_by_role('button', name='Isi sisa').nth(1).click()
        expect(amt1).to_have_value('5.010.000')

        # 6. Verify payload sent to backend contains RAW numeric strings (NO thousand dots!)
        captured_payloads = []

        def capture_post(route):
            if route.request.method == 'POST':
                captured_payloads.append(route.request.post_data_json)
                route.fulfill(
                    json=harness.inertia('sales/Receipt', '/pos/sales/sale-1', self._receipt_props()),
                    headers={'X-Inertia': 'true'},
                )
            else:
                route.continue_()

        self.page.locator('#pay-method-1').select_option('pm-qris')
        self.page.locator('#pay-account-1').select_option('acc-bank')
        cash0.fill('15000000')
        self.page.route('**/pos', capture_post)
        self.page.locator('#pos-submit').click()
        self.page.locator('#pos-confirm-submit').click()
        expect(self.page.locator('#receipt-number')).to_have_text('SJ-20261209-0001')

        self.assertEqual(len(captured_payloads), 1)
        self.assertEqual(captured_payloads[0]['payments'][0]['amount'], '15000000')
        self.assertEqual(captured_payloads[0]['payments'][0]['cash_received'], '15000000')
        self.assertEqual(captured_payloads[0]['payments'][1]['amount'], '5010000')

        # 7. Removing product updates single payment back to remaining total (or empty when cart cleared)
        self.mock_login(payload=harness.inertia('sales/Index', '/pos', props), headers={'X-Inertia': 'true'})
        self.page.goto(f'{harness.BASE}/login')
        self.page.get_by_role('button', name='Masuk').click()
        self.page.get_by_test_id('catalog-SKU-01').click()
        self.page.get_by_test_id('catalog-SKU-02').click()
        expect(self.page.locator('#pay-amount-0')).to_have_value('30.000')
        self.page.locator('#pos-cart tbody tr').first.get_by_role('button', name='Hapus').click()
        expect(self.page.locator('#pay-amount-0')).to_have_value('10.000')
        self.page.locator('#pos-cart tbody tr').first.get_by_role('button', name='Hapus').click()
        expect(self.page.locator('#pay-amount-0')).to_have_value('')

    def test_cash_received_editable_change_breakdown_shortage_and_split_compatibility(self):
        props = self._pos_props()
        self.mock_login(payload=harness.inertia('sales/Index', '/pos', props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()

        # 1. Default cash method is active -> #pay-cash-0 is immediately editable without extra dropdown click
        cash0 = self.page.locator('#pay-cash-0')
        expect(self.page.locator('#pay-method-0')).to_have_value('pm-cash')
        expect(cash0).to_be_enabled()

        # Add 1x SKU-01 (20.000) -> single payment auto-syncs to 20.000
        self.page.get_by_test_id('catalog-SKU-01').click()
        expect(self.page.locator('#pos-total')).to_have_text('20.000')
        expect(self.page.locator('#pos-allocated')).to_have_text('Rp20.000')

        # 2 & 3 & 4. Keyboard typing, Backspace, replace, paste, Rupiah formatting & caret
        cash0.click()
        cash0.press_sequentially('50000')
        expect(cash0).to_have_value('50.000')
        cash0.press('Backspace')
        expect(cash0).to_have_value('5.000')

        # 7. Insufficient cash (5.000 < 20.000) -> "Uang kurang", shortage Rp15.000, NO negative change, submit disabled
        expect(self.page.locator('#pos-cash-shortage')).to_have_text('Kurang Rp15.000')
        expect(self.page.locator('#pos-change')).to_have_count(0)
        expect(self.page.locator('#pos-cash-insufficient-alert')).to_contain_text('Rp15.000')
        expect(self.page.locator('#pos-submit')).to_be_disabled()
        expect(cash0).to_have_attribute('aria-invalid', 'true')

        # 5. Exact cash (paste "20.000") -> change Rp0, breakdown complete, submit enabled
        cash0.fill('20.000')
        expect(cash0).to_have_value('20.000')
        expect(self.page.locator('#pos-cash-received')).to_have_text('Rp20.000')
        expect(self.page.locator('#pos-change')).to_have_text('Rp0')
        expect(self.page.locator('#pos-cash-shortage')).to_have_count(0)
        expect(self.page.locator('#pos-submit')).to_be_enabled()

        # 6. Overpaid cash (replace with keyboard -> 50.000) -> change Rp30.000 highlighted
        cash0.click()
        self.page.keyboard.press('Control+a')
        self.page.keyboard.type('50000')
        expect(cash0).to_have_value('50.000')
        expect(self.page.locator('#pos-cash-received')).to_have_text('Rp50.000')
        expect(self.page.locator('#pos-change')).to_have_text('Rp30.000')

        # 8. Cart total changes (add 2x SKU-01 -> total 60.000) -> cash_received 50.000 is PRESERVED & becomes shortage Rp10.000
        self.page.get_by_test_id('catalog-SKU-01').click()
        self.page.get_by_test_id('catalog-SKU-01').click()
        expect(self.page.locator('#pos-total')).to_have_text('60.000')
        expect(self.page.locator('#pay-amount-0')).to_have_value('60.000')
        expect(cash0).to_have_value('50.000')
        expect(self.page.locator('#pos-cash-shortage')).to_have_text('Kurang Rp10.000')
        expect(self.page.locator('#pos-submit')).to_be_disabled()

        # 10. Split payment: Row 0 Tunai 40.000 (cash_received 50.000 -> change Rp10.000, NOT compared against 60.000!)
        self.page.locator('#pay-amount-0').fill('40000')
        self.page.get_by_role('button', name='Tambah pembayaran').click()
        self.page.locator('#pay-method-1').select_option('pm-qris')
        self.page.locator('#pay-account-1').select_option('acc-bank')
        expect(self.page.locator('#pay-amount-1')).to_have_value('20.000')
        expect(self.page.locator('#pay-cash-1')).to_be_disabled()
        expect(self.page.locator('#pos-cash-allocated')).to_have_text('Rp40.000')
        expect(self.page.locator('#pos-cash-received')).to_have_text('Rp50.000')
        expect(self.page.locator('#pos-change')).to_have_text('Rp10.000')
        expect(self.page.locator('#pos-submit')).to_be_enabled()

        # Split payment shortage on cash leg (35.000 < 40.000) -> blocks checkout with Rp5.000 shortage
        cash0.fill('35000')
        expect(self.page.locator('#pos-cash-shortage')).to_have_text('Kurang Rp5.000')
        expect(self.page.locator('#pos-submit')).to_be_disabled()

        # Fix cash_received to 50.000, verify payload contract & double-submit guard
        cash0.fill('50000')
        self.page.locator('#pay-account-0').select_option('acc-cash')
        expect(self.page.locator('#pos-change')).to_have_text('Rp10.000')

        captured = []

        def handle_post(route):
            if route.request.method == 'POST':
                captured.append(route.request.post_data_json)
                route.fulfill(
                    json=harness.inertia('sales/Receipt', '/pos/sales/sale-1', self._receipt_props()),
                    headers={'X-Inertia': 'true'},
                )
            else:
                route.continue_()

        self.page.route('**/pos', handle_post)
        self.page.locator('#pos-submit').click()
        dialog = self.page.locator('#pos-confirm-dialog')
        expect(dialog).to_be_visible()
        expect(dialog).to_contain_text('Rp60.000')
        expect(dialog).to_contain_text('Rp50.000')
        expect(dialog).to_contain_text('Rp10.000')
        self.page.locator('#pos-confirm-submit').click()
        expect(self.page.locator('#receipt-number')).to_have_text('SJ-20261209-0001')

        # 11 & 12. Single POST sent with exact backend payload contract
        self.assertEqual(len(captured), 1)
        self.assertEqual(captured[0]['payments'][0]['amount'], '40000')
        self.assertEqual(captured[0]['payments'][0]['cash_received'], '50000')
        self.assertEqual(captured[0]['payments'][1]['amount'], '20000')
        self.assertNotIn('cash_received', captured[0]['payments'][1])


if __name__ == '__main__':
    unittest.main(verbosity=2)
