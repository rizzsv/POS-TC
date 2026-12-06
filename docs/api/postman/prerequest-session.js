// Postman collection-level pre-request script.
//
// Memasang header yang dibutuhkan aplikasi dari cookie jar Postman:
//   - X-XSRF-TOKEN : cookie 'XSRF-TOKEN' (nilai ter-encode URL) → di-decode
//   - Cookie       : cookie session 'tc-pos-session' (HttpOnly, tidak terbaca
//                    dari document.cookie, jadi dipasang eksplisit oleh script)
//
// Cookie jar terisi oleh request sebelumnya (GET /login → Login).
//
// JANGAN mengganti ini dengan request bootstrap di collection-level script:
// di Newman 6.x request bootstrap ke server yang sama membuat Exchange
// memakai session yang sudah dirotasi, sehingga login selalu 419/401.
//
// Keterbatasan Newman (terverifikasi): `pm.cookies.get()` tetap kosong walau
// respons GET /login mengirim Set-Cookie, sehingga semua request non-GET
// berakhir 419 di Newman. Itu limitasi tool, bukan bug aplikasi. Padanan
// verifikasi otomatis yang berjalan nyata: docs/evidence/api/api_check.py.
(function () {
    if (typeof pm.cookies === 'undefined' || !pm.cookies) {
        return;
    }

    const xsrf = pm.cookies.get('XSRF-TOKEN');
    const session = pm.cookies.get('tc-pos-session');

    if (xsrf) {
        pm.request.headers.upsert({ key: 'X-XSRF-TOKEN', value: decodeURIComponent(xsrf) });
    }

    if (session) {
        pm.request.headers.upsert({ key: 'Cookie', value: `tc-pos-session=${session}` });
    }
})();
