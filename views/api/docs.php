<?php /** @var string $specUrl */ ?>
<!DOCTYPE html>
<html lang="hr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>API dokumentacija | <?= e(config('app.name')) ?></title>
    <!-- Swagger UI se učitava s CDN-a (kao i Quill). Stranica ne koristi style.css aplikacije jer bi njegovi stilovi obrazaca promijenili izgled Swagger UI-ja. -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5.17.14/swagger-ui.css">
    <style>
        body { margin: 0; background: #fafafa; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .docs-bar { position: sticky; top: 0; z-index: 10; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem 1rem;
            padding: .75rem max(1rem, calc((100% - 1460px) / 2 + 20px)); background: rgba(255, 255, 255, .9); border-bottom: 1px solid #e3e6ee;
            -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px); }
        .docs-brand { font-weight: 800; font-size: 1.15rem; letter-spacing: -.02em; color: #1f2430; text-decoration: none; }
        .docs-brand span { color: #4f46e5; font-weight: 600; }
        .docs-links { display: flex; flex-wrap: wrap; gap: .25rem .5rem; }
        .docs-links a { padding: .35rem .75rem; border-radius: 999px; color: #4b5563; text-decoration: none; font-weight: 500; font-size: .95rem; }
        .docs-links a:hover { background: #eeeeff; color: #1f2430; }
        .docs-fallback { max-width: 640px; margin: 3rem auto; padding: 0 1rem; color: #4b5563; }
        .swagger-ui .topbar { display: none; }
        .swagger-ui .info { margin: 30px 0; }
    </style>
</head>
<body>
<header class="docs-bar">
    <a class="docs-brand" href="<?= e(url('/')) ?>"><?= e(config('app.name')) ?> <span>API</span></a>
    <nav class="docs-links" aria-label="Poveznice">
        <a href="<?= e(url('/')) ?>">&larr; Natrag na aplikaciju</a>
        <a href="<?= e($specUrl) ?>">openapi.json</a>
        <a href="<?= e(url('/profil')) ?>">Moji API tokeni</a>
    </nav>
</header>

<div id="swagger-ui">
    <noscript><p class="docs-fallback">Za interaktivnu dokumentaciju potreban je JavaScript. Specifikacija je dostupna na <a href="<?= e($specUrl) ?>">openapi.json</a>, a opis s primjerima u <code>docs/API.md</code>.</p></noscript>
</div>

<script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5.17.14/swagger-ui-bundle.js"></script>
<script>
    (function () {
        var holder = document.getElementById('swagger-ui');
        if (typeof SwaggerUIBundle === 'undefined') {
            holder.innerHTML = '<p class="docs-fallback">Swagger UI se nije učitao (CDN nedostupan). Specifikacija je dostupna na ' +
                '<a href="<?= e($specUrl) ?>">openapi.json</a>, a opis s primjerima u <code>docs/API.md</code>.</p>';
            return;
        }
        SwaggerUIBundle({
            url: <?= json_encode($specUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>,
            dom_id: '#swagger-ui',
            deepLinking: true,
            persistAuthorization: true,   // token ostaje upisan i nakon osvježavanja stranice
            displayRequestDuration: true,
            defaultModelsExpandDepth: 0,
            docExpansion: 'list',
            tryItOutEnabled: true
        });
    })();
</script>
</body>
</html>
