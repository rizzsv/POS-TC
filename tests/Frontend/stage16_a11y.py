"""Stage 16 Accessibility & Interaction Quality Suite:
1. Automated DOM/ARIA/Landmark/Heading/Label/Accessible-Name/TabIndex/Contrast (WCAG 2.2 AA)
   checks across Login, Dashboard, POS, Products, Import, ImportPreview (error state), Reports.
2. Manual Keyboard E2E workflows:
   - Skip link ('Langsung ke konten utama' -> #main-content)
   - Mobile drawer keyboard focus entry + Escape focus restoration
   - Login -> POS -> keyboard Combobox add -> cash received -> AlertDialog Escape + confirm
   - Reports export button keyboard reachability
"""
import unittest
from playwright.sync_api import expect

import ft01_browser as harness
import ft10_browser as pos_fixture
import ft17_browser as dash_fixture
import ft18_browser as rpt_fixture
import ft19_browser as imp_fixture


A11Y_AUDIT_JS = """
() => {
  const issues = [];

  // 1. Exactly 1 <h1> and sequential heading hierarchy (no skipped levels)
  const headings = [...document.querySelectorAll('h1, h2, h3, h4, h5, h6')]
    .filter((el) => el.offsetParent !== null);
  const h1Count = headings.filter((h) => h.tagName === 'H1').length;
  if (h1Count !== 1) issues.push(`Expected 1 visible h1, got ${h1Count}`);
  let prevLevel = 0;
  for (const h of headings) {
    const level = Number(h.tagName.slice(1));
    if (prevLevel > 0 && level > prevLevel + 1) {
      issues.push(`Skipped heading level: h${prevLevel} -> h${level} (${h.textContent?.trim()})`);
    }
    prevLevel = level;
  }

  // 2. Main landmark present
  if (!document.querySelector('main')) {
    issues.push('Missing <main> landmark');
  }

  // 3. No positive tabIndex
  const badTab = [...document.querySelectorAll('[tabindex]')]
    .filter((el) => Number(el.getAttribute('tabindex')) > 0);
  if (badTab.length > 0) {
    issues.push(`Found ${badTab.length} elements with tabindex > 0`);
  }

  // 4. Every visible button/link has accessible name
  const controls = [...document.querySelectorAll('button, a[href]')].filter((el) => el.offsetParent !== null);
  for (const el of controls) {
    const name = (el.getAttribute('aria-label') || el.textContent || el.getAttribute('title') || '').trim();
    if (!name) issues.push(`Unnamed interactive element: ${el.tagName}#${el.id}`);
  }

  // 5. Every visible input/select/textarea has associated label or aria-label
  const inputs = [...document.querySelectorAll('input:not([type="hidden"]), select, textarea')]
    .filter((el) => el.offsetParent !== null);
  for (const el of inputs) {
    const hasAria = Boolean(el.getAttribute('aria-label') || el.getAttribute('aria-labelledby'));
    const hasFor = el.id ? Boolean(document.querySelector(`label[for="${CSS.escape(el.id)}"]`)) : false;
    const wrapped = Boolean(el.closest('label'));
    if (!hasAria && !hasFor && !wrapped) {
      issues.push(`Unlabeled form control: ${el.tagName}#${el.id || el.name || 'anon'}`);
    }
  }

  // 6. Every aria-invalid="true" has valid aria-describedby target
  const invalids = [...document.querySelectorAll('[aria-invalid="true"]')].filter((el) => el.offsetParent !== null);
  for (const el of invalids) {
    const descId = el.getAttribute('aria-describedby');
    if (!descId || !document.getElementById(descId)) {
      issues.push(`aria-invalid without valid aria-describedby: ${el.id || el.tagName}`);
    }
  }

  // 7. WCAG 2.2 AA contrast ratio check on primary buttons and h1
  const parseRgb = (s) => {
    const m = s.match(/rgba?\\((\\d+),\\s*(\\d+),\\s*(\\d+)(?:,\\s*([\\d.]+))?\\)/);
    return m ? [Number(m[1]), Number(m[2]), Number(m[3]), m[4] === undefined ? 1 : Number(m[4])] : null;
  };
  const lum = ([r, g, b]) => {
    const ch = [r, g, b].map((v) => {
      const n = v / 255;
      return n <= 0.03928 ? n / 12.92 : Math.pow((n + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
  };
  const ratio = (c1, c2) => {
    const l1 = lum(c1), l2 = lum(c2);
    return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
  };
  const effectiveBg = (el) => {
    let cur = el;
    while (cur) {
      const bg = parseRgb(getComputedStyle(cur).backgroundColor);
      if (bg && bg[3] > 0.5) return bg;
      cur = cur.parentElement;
    }
    return [255, 255, 255, 1];
  };
  for (const sel of ['h1', 'button[type="submit"]:not(:disabled)']) {
    for (const el of document.querySelectorAll(sel)) {
      if (el.offsetParent === null) continue;
      const fg = parseRgb(getComputedStyle(el).color);
      const bg = effectiveBg(el);
      if (fg && bg) {
        const cr = ratio(fg, bg);
        const fs = parseFloat(getComputedStyle(el).fontSize);
        const minCr = fs >= 18.66 ? 3.0 : 4.5;
        if (cr < minCr) {
          issues.push(`Low contrast (${cr.toFixed(2)} < ${minCr}) on ${sel}: ${el.textContent?.trim()}`);
        }
      }
    }
  }

  return issues;
}
"""


class Stage16AccessibilityAndInteraction(unittest.TestCase):
    setUpClass = classmethod(harness.IdentityFrontend.setUpClass.__func__)
    tearDownClass = classmethod(harness.IdentityFrontend.tearDownClass.__func__)
    setUp = harness.IdentityFrontend.setUp
    mock_login = harness.IdentityFrontend.mock_login

    def _assert_a11y_clean(self, tag: str):
        issues = self.page.evaluate(A11Y_AUDIT_JS)
        self.assertEqual(issues, [], f'[{tag}] Accessibility issues found: {issues}')

    def test_automated_a11y_scan_across_core_pages(self):
        # 1. Login
        self.page.goto(f'{harness.BASE}/login')
        self._assert_a11y_clean('login')

        # 2. Dashboard + Skip link keyboard test + Mobile drawer Escape focus restoration
        dash_props = dash_fixture.DashboardAndNavigationFrontend._dashboard_props(
            None, ['dashboard.view', 'sales.manage', 'products.view', 'reports.view'],
        )
        self.mock_login(payload=harness.inertia('dashboard/Index', '/dashboard', dash_props), headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Dashboard', exact=True)).to_be_visible()
        self._assert_a11y_clean('dashboard')

        # Skip link reachable via Tab and moves focus to #main-content
        skip_link = self.page.get_by_role('link', name='Langsung ke konten utama')
        skip_link.focus()
        expect(skip_link).to_be_focused()
        self.page.keyboard.press('Enter')
        expect(self.page.locator('#main-content')).to_be_focused()

        # Mobile drawer keyboard open -> close button focused -> Escape restores focus to trigger
        self.page.set_viewport_size(dict(width=360, height=800))
        trigger = self.page.get_by_role('button', name='Buka menu navigasi')
        trigger.focus()
        self.page.keyboard.press('Enter')
        close_btn = self.page.get_by_role('button', name='Tutup menu navigasi')
        expect(close_btn).to_be_focused()
        self.page.keyboard.press('Escape')
        expect(trigger).to_be_focused()
        self.page.set_viewport_size(dict(width=1280, height=800))

        # 3. POS (with shortage error state -> aria-invalid + aria-describedby check!)
        pos_props = pos_fixture.PosCheckoutFrontend._pos_props(None)
        self.mock_login(payload=harness.inertia('sales/Index', '/pos', pos_props), headers={'X-Inertia': 'true'})
        self.page.goto(f'{harness.BASE}/login')
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Kasir', exact=True)).to_be_visible()
        self.page.get_by_test_id('catalog-SKU-01').click()
        self.page.locator('#pay-cash-0').fill('10000')
        expect(self.page.locator('#pay-cash-0')).to_have_attribute('aria-invalid', 'true')
        self._assert_a11y_clean('pos-error-state')

        # 4. Import & ImportPreview (error state)
        imp_props = imp_fixture.ProductImportFrontend._import_props(None, with_history=True)
        self.mock_login(payload=harness.inertia('products/Import', '/products/import', imp_props), headers={'X-Inertia': 'true'})
        self.page.goto(f'{harness.BASE}/login')
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Impor Barang', exact=True)).to_be_visible()
        self._assert_a11y_clean('import')

        prev_props = imp_fixture.ProductImportFrontend._preview_props(None, valid=False, posted=False)
        self.mock_login(payload=harness.inertia('products/ImportPreview', '/products/import/batch-1', prev_props), headers={'X-Inertia': 'true'})
        self.page.goto(f'{harness.BASE}/login')
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Pratinjau Impor', exact=True)).to_be_visible()
        self._assert_a11y_clean('import-preview-error')

        # 5. Reports Index & Show
        rpt_idx = rpt_fixture.ReportsFrontend._index_props(None, include_hpp=True, can_export=True)
        self.mock_login(payload=harness.inertia('reports/Index', '/reports', rpt_idx), headers={'X-Inertia': 'true'})
        self.page.goto(f'{harness.BASE}/login')
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Laporan', exact=True)).to_be_visible()
        self._assert_a11y_clean('reports-index')

        rpt_show = rpt_fixture.ReportsFrontend._fix_from_key(
            None, rpt_fixture.ReportsFrontend._show_props(None, include_hpp=True, can_export=True),
        )
        self.mock_login(payload=harness.inertia('reports/Show', '/reports/penjualan', rpt_show), headers={'X-Inertia': 'true'})
        self.page.goto(f'{harness.BASE}/login')
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Penjualan dan Rinciannya', exact=True)).to_be_visible()
        self._assert_a11y_clean('reports-show')
        # Export button keyboard focusable
        self.page.locator('#export-csv').focus()
        expect(self.page.locator('#export-csv')).to_be_focused()

    def test_keyboard_only_login_to_pos_checkout_and_dialog_focus(self):
        pos_props = pos_fixture.PosCheckoutFrontend._pos_props(None)
        receipt_props = pos_fixture.PosCheckoutFrontend._receipt_props(None)
        self.mock_login(payload=harness.inertia('sales/Index', '/pos', pos_props), headers={'X-Inertia': 'true'})

        # Keyboard login
        self.page.locator('#email').focus()
        self.page.keyboard.type('kasir@example.test')
        self.page.keyboard.press('Tab')
        self.page.keyboard.type('password')
        self.page.keyboard.press('Enter')
        expect(self.page.get_by_role('heading', name='Kasir', exact=True)).to_be_visible()

        # Keyboard quick-add via Combobox
        self.page.locator('#pos-quick-add').focus()
        self.page.keyboard.press('Enter')
        self.page.keyboard.type('Beras')
        self.page.keyboard.press('Enter')
        expect(self.page.locator('#pos-total')).to_have_text('20.000')

        # Select account & type cash received via keyboard
        self.page.locator('#pay-account-0').select_option('acc-cash')
        self.page.locator('#pay-cash-0').focus()
        self.page.keyboard.type('50000')
        expect(self.page.locator('#pos-change')).to_have_text('Rp30.000')

        # Open AlertDialog via keyboard, Escape restores focus to #pos-submit, reopen & confirm
        submit_btn = self.page.locator('#pos-submit')
        submit_btn.focus()
        self.page.keyboard.press('Enter')
        dialog = self.page.locator('#pos-confirm-dialog')
        expect(dialog).to_be_visible()
        self.page.keyboard.press('Escape')
        expect(dialog).to_have_count(0)
        expect(submit_btn).to_be_focused()

        self.page.route('**/pos', lambda route: route.fulfill(
            json=harness.inertia('sales/Receipt', '/pos/sales/sale-1', receipt_props),
            headers={'X-Inertia': 'true'},
        ) if route.request.method == 'POST' else route.continue_())
        self.page.keyboard.press('Enter')
        expect(dialog).to_be_visible()
        self.page.locator('#pos-confirm-submit').focus()
        self.page.keyboard.press('Enter')
        expect(self.page.locator('#receipt-number')).to_have_text('SJ-20261209-0001')


if __name__ == '__main__':
    unittest.main(verbosity=2)
