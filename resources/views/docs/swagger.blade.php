<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TC POS — API Documentation</title>
    {{-- Swagger UI dipuat dari CDN hanya pada halaman dokumentasi development.
         Aplikasi sendiri tidak menambah dependency runtime untuk dokumentasi. --}}
    <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui.css">
    <style>
        body { margin: 0; background: #fafafa; }
        .docs-banner {
            font: 13px/1.5 system-ui, sans-serif; padding: 8px 16px;
            background: #0f172a; color: #e2e8f0;
        }
        .docs-banner a { color: #7dd3fc; }
    </style>
</head>
<body>
<div class="docs-banner">
    Environment <strong>development</strong> — route ini tidak terdaftar di luar
    <code>APP_ENV=local</code>. Spesifikasi:
    <a href="{{ $specUrl }}">{{ $specUrl }}</a>
</div>
<div id="swagger-ui"></div>
<script src="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui-bundle.js"></script>
<script>
    window.ui = SwaggerUIBundle({
        url: @json($specUrl),
        dom_id: '#swagger-ui',
        deepLinking: true,
        withCredentials: true,
        persistAuthorization: true,
        displayRequestDuration: true,
    });
</script>
</body>
</html>
