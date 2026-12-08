"""FT-01 frontend regression on a local POS instance; no real credentials or DB fixtures.

Run with the Playwright Python environment used by docs/evidence/ft01-tahap2.
E2E_BASE must serve the frontend build under test. Set E2E_BUILD to test a
fresh Vite output without replacing the app's published assets. Intercepted
responses test frontend handling, not Laravel authorization or authentication.
"""
import json
import os
import re
import unittest
from pathlib import Path
from urllib.parse import urlparse

from playwright.sync_api import expect, sync_playwright

BASE = os.environ.get('E2E_BASE', 'http://127.0.0.1:8081').rstrip('/')


def inertia(component, url, props):
    return dict(component=component, url=url, props=props, version=None)


class IdentityFrontend(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        if urlparse(BASE).hostname not in ('localhost', '127.0.0.1', '::1'):
            raise ValueError('FT-01 browser tests require a local POS instance')
        cls.playwright = sync_playwright().start()
        cls.browser = cls.playwright.chromium.launch()

    @classmethod
    def tearDownClass(cls):
        cls.browser.close()
        cls.playwright.stop()

    def setUp(self):
        self.context = self.browser.new_context()
        self.addCleanup(self.context.close)
        self.page = self.context.new_page()
        if build := os.environ.get('E2E_BUILD'):
            # Keep Laravel live; serve only manifest-listed files from the scratch build.
            build_dir = Path(build)
            manifest = json.loads((build_dir / 'manifest.json').read_text())
            published = json.loads((Path(__file__).resolve().parents[2] /
                                    'public/build/manifest.json').read_text())
            assets = {asset: asset for chunk in manifest.values()
                      for asset in [chunk['file'], *chunk.get('css', []), *chunk.get('assets', [])]}
            for key in ('resources/js/app.tsx', 'resources/css/app.css'):
                assets[published[key]['file']] = manifest[key]['file']
            for requested, asset in assets.items():
                self.page.route(f'{BASE}/build/{requested}',
                                lambda route, *, file=build_dir / asset: route.fulfill(path=file))
        self.page.goto(f'{BASE}/login')
        expect(self.page.get_by_role('heading', name='Masuk')).to_be_visible()

    def mock_login(self, *, status=200, payload=None, headers=None):
        requests = []

        def respond(route):
            if route.request.method != 'POST':
                route.continue_()
                return
            requests.append(route.request.post_data_json)
            if payload is None:
                route.fulfill(status=status, body='Synthetic HTTP response', headers=headers)
            else:
                route.fulfill(status=status, json=payload, headers=headers)

        self.page.route(f'{BASE}/login', respond)
        return requests

    def test_field_error_focus_and_duplicate_submit(self):
        errors = {'password': 'Pesan validasi password dari server.'}
        requests = self.mock_login(payload=inertia('auth/Login', '/login', {'errors': errors}),
                                   headers={'X-Inertia': 'true'})
        email = self.page.get_by_label('Email')
        password = self.page.get_by_label('Password')
        email.fill('ft01@example.invalid')
        password.fill('synthetic-test-value')
        self.page.locator('form').evaluate('(form) => { form.requestSubmit(); form.requestSubmit() }')
        expect(password).to_be_focused()
        expect(password).to_have_attribute('aria-invalid', 'true')
        expect(password).to_have_accessible_description(errors['password'])
        expect(self.page.get_by_role('alert')).to_have_text(errors['password'])
        expect(password).to_have_value('')
        expect(self.page.get_by_role('button', name='Masuk')).to_be_enabled()
        self.assertEqual(requests, [{'email': 'ft01@example.invalid', 'password': 'synthetic-test-value'}])

    def test_http_failures_release_processing(self):
        for status, message in ((403, 'Anda tidak memiliki izin untuk aksi ini.'),
                                (419, 'Halaman atau sesi telah kedaluwarsa.'),
                                (409, 'Aksi tidak dapat diselesaikan karena terjadi konflik.')):
            with self.subTest(status=status):
                self.page.goto(f'{BASE}/login')
                requests = self.mock_login(status=status)
                self.page.get_by_role('button', name='Masuk').click()
                expect(self.page.get_by_text(message, exact=True)).to_be_visible()
                expect(self.page.get_by_role('button', name='Masuk')).to_be_enabled()
                self.assertEqual(len(requests), 1)
                self.page.unroute(f'{BASE}/login')

    def test_protected_navigation_denial_and_network_error(self):
        page = inertia('categories/Index', '/categories', dict(categories=[], can={'manage': True}))
        self.mock_login(payload=page, headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Kategori', exact=True)).to_be_visible()
        self.page.route(f'{BASE}/products', lambda route: route.fulfill(status=403))
        self.page.get_by_role('button', name='Produk', exact=True).click()
        expect(self.page.get_by_text('Anda tidak memiliki izin untuk aksi ini.', exact=True)).to_be_visible()
        expect(self.page).to_have_url(f'{BASE}/categories')
        expect(self.page.get_by_role('heading', name='Produk', exact=True)).to_have_count(0)

        self.page.unroute(f'{BASE}/products')
        self.page.route(f'{BASE}/products', lambda route: route.abort('internetdisconnected'))
        self.page.get_by_role('button', name='Produk', exact=True).click()
        expect(self.page.get_by_text('Tidak dapat terhubung ke server.', exact=True)).to_be_visible()
        expect(self.page.get_by_role('button', name='Produk', exact=True)).to_be_enabled()
        expect(self.page).to_have_url(f'{BASE}/categories')

    def test_product_menu_follows_independent_server_flags(self):
        products = dict(data=[], current_page=1, last_page=1, per_page=15, total=0,
                        prev_page_url=None, next_page_url=None)
        for categories, units in ((True, False), (False, True), (False, False)):
            with self.subTest(categories=categories, units=units):
                self.page.goto(f'{BASE}/login')
                props = dict(products=products, categories=[], units=[], filters=dict(search='', category=None),
                             can=dict(create=False, update=False, delete=False,
                                      manage_categories=categories, manage_units=units))
                self.mock_login(payload=inertia('products/Index', '/products', props), headers={'X-Inertia': 'true'})
                self.page.get_by_role('button', name='Masuk').click()
                expect(self.page.get_by_role('heading', name='Produk', exact=True)).to_be_visible()
                expect(self.page.get_by_role('button', name='Kategori', exact=True)).to_have_count(int(categories))
                expect(self.page.get_by_role('button', name='Satuan', exact=True)).to_have_count(int(units))
                self.page.unroute(f'{BASE}/login')

    def test_user_actions_follow_server_flags_after_navigation(self):
        owner = {'id': 'owner', 'name': 'Fixture Owner', 'email': 'owner@example.invalid',
                 'is_active': True, 'roles': ['Owner'], 'locations': []}
        limited = dict(owner, id='viewer', name='Fixture Viewer', email='viewer@example.invalid',
                       roles=['Fixture read-only'])
        for row, can in ((owner, dict(create=True, update=True, manage_access=True)),
                         (limited, dict(create=False, update=False, manage_access=False))):
            with self.subTest(role=row['roles'][0]):
                self.page.goto(f'{BASE}/login')
                page = inertia('users/Index', '/users', dict(users=[row], roles=[], locations=[], can=can))
                self.mock_login(payload=page, headers={'X-Inertia': 'true'})
                self.page.get_by_role('button', name='Masuk').click()
                expect(self.page.get_by_text(row['name'], exact=True)).to_be_visible()
                for label, key in (('Ubah', 'update'), ('Akses', 'manage_access')):
                    expect(self.page.get_by_role('button', name=label, exact=True)).to_have_count(int(can[key]))
                expect(self.page.get_by_role('heading', name='Tambah pengguna')).to_have_count(int(can['create']))
                self.page.unroute(f'{BASE}/login')

    def test_laravel_blank_login_validation(self):
        self.page.get_by_role('button', name='Masuk').click()
        email = self.page.get_by_label('Email')
        password = self.page.get_by_label('Password')
        for field in (email, password):
            expect(field).to_have_attribute('aria-invalid', 'true')
            expect(field).to_have_accessible_description(re.compile(r'\S'))
        expect(email).to_be_focused()
        expect(self.page.get_by_role('button', name='Masuk')).to_be_enabled()

    def test_guest_direct_url_redirects(self):
        self.page.goto(f'{BASE}/users')
        expect(self.page).to_have_url(f'{BASE}/login')
        expect(self.page.get_by_role('heading', name='Pengguna')).to_have_count(0)

    def test_login_keyboard_and_viewports(self):
        email = self.page.get_by_label('Email')
        password = self.page.get_by_label('Password')
        submit = self.page.get_by_role('button', name='Masuk')
        expect(email).to_be_focused()
        self.page.keyboard.press('Tab')
        expect(password).to_be_focused()
        self.page.keyboard.press('Tab')
        expect(submit).to_be_focused()
        for width, height in ((1920, 1080), (1280, 800), (1366, 768), (1024, 768), (768, 1024), (360, 800)):
            with self.subTest(viewport=(width, height)):
                self.page.set_viewport_size({'width': width, 'height': height})
                self.assertEqual(self.page.evaluate('document.documentElement.scrollWidth'), width)
                for control in (email, password, submit):
                    box = control.bounding_box()
                    self.assertIsNotNone(box)
                    self.assertGreaterEqual(box['height'], 24)
                    self.assertGreaterEqual(box['width'], 24)
                    self.assertLessEqual(box['y'] + box['height'], height)
                if evidence := os.environ.get('E2E_SCREENSHOTS'):
                    self.page.screenshot(path=Path(evidence) / f'login-{width}x{height}.png')
        requests = self.mock_login(payload=inertia('auth/Login', '/login', {'errors': {'email': 'Email diperlukan.'}}),
                                   headers={'X-Inertia': 'true'})
        self.page.keyboard.press('Enter')
        expect(email).to_be_focused()
        expect(email).to_have_accessible_description('Email diperlukan.')
        self.assertEqual(len(requests), 1)

    def test_logout_history_revalidates_private_page(self):
        page = inertia('categories/Index', '/categories', dict(categories=[], can={'manage': True}))
        self.mock_login(payload=page, headers={'X-Inertia': 'true'})
        self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Kategori', exact=True)).to_be_visible()
        logouts = []

        def logout(route):
            logouts.append(route.request.method)
            route.fulfill(json=inertia('auth/Login', '/login', {}), headers={'X-Inertia': 'true'})

        self.page.route(f'{BASE}/logout', logout)
        self.page.get_by_role('button', name='Keluar').click()
        expect(self.page.get_by_role('heading', name='Masuk')).to_be_visible()
        with self.page.expect_request(lambda request: request.is_navigation_request() and request.url == f'{BASE}/categories'):
            self.page.go_back()
        expect(self.page).to_have_url(f'{BASE}/login')
        expect(self.page.get_by_role('heading', name='Kategori', exact=True)).to_have_count(0)
        self.assertEqual(logouts, ['POST'])

    def test_unauthorized_returns_to_login(self):
        requests = self.mock_login(status=401)
        with self.page.expect_navigation(url=f'{BASE}/login'):
            self.page.get_by_role('button', name='Masuk').click()
        expect(self.page.get_by_role('heading', name='Masuk')).to_be_visible()
        self.assertEqual(len(requests), 1)

    def test_inertia_location_conflict_still_navigates(self):
        requests = self.mock_login(status=409, headers={'X-Inertia-Location': f'{BASE}/'})
        with self.page.expect_navigation(url=f'{BASE}/'):
            self.page.get_by_role('button', name='Masuk').click()
        self.assertEqual(len(requests), 1)


if __name__ == '__main__':
    unittest.main(verbosity=2)
