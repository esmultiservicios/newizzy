<?php if (!isset($unavailable)) { http_response_code(404); exit; } ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Acceso privado · IZZY Demo</title>
    <style>
        body{margin:0;min-height:100vh;display:grid;place-items:center;background:#edf5fc;color:#12304e;font:1rem/1.5 system-ui,sans-serif}
        main{box-sizing:border-box;width:min(34rem,calc(100% - 2rem));text-align:center;background:white;border:1px solid #c5dbee;border-top:5px solid #1685bd;border-radius:1rem;padding:clamp(1.4rem,6vw,3rem);box-shadow:0 18px 48px #16395d18}
        img{width:min(10rem,65%);height:auto}
        h1{font-size:clamp(1.55rem,5vw,2rem);line-height:1.2;margin:.65rem 0}
        p{margin:0;color:#38546e}
        .access-icon{display:block;margin:1.3rem auto .75rem;width:3.5rem;height:3.5rem;border-radius:.85rem;background:#e0f0fc;color:#1766a7;font-size:1.65rem;line-height:3.5rem}
    </style>
</head>
<body>
    <main>
        <img src="data:image/svg+xml;base64,<?= base64_encode(file_get_contents(__DIR__.'/../plantilla/img/logo.svg')) ?>" alt="IZZY">
        <span class="access-icon" aria-hidden="true">&#128295;</span>
        <h1>Acceso privado a IZZY Demo</h1>
        <p>El entorno de demostración está reservado para pruebas autorizadas. Si tienes acceso, inicia sesión a través de la protección del servidor.</p>
    </main>
</body>
</html>
