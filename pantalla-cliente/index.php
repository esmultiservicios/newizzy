<?php
declare(strict_types=1);

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'");
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pantalla de cliente | IZZY</title>
  <link rel="stylesheet" href="../vistas/plantilla/css/pantalla-cliente.css">
  <script defer src="../vistas/plantilla/js/pantalla-cliente-receptor.js?v=<?= filemtime(__DIR__.'/../vistas/plantilla/js/pantalla-cliente-receptor.js') ?>"></script>
</head>
<body>
  <main>
    <header>
      <img src="../vistas/plantilla/img/logos/logo.svg" alt="IZZY">
      <h1>Pantalla de cliente</h1>
      <p id="pantalla-estado" role="status">Conectando con la caja…</p>
    </header>
    <form id="pantalla-vinculacion" hidden>
      <p>Genera un código y escríbelo en Pantalla de cliente desde la caja.</p>
      <output id="pantalla-codigo" aria-live="polite" hidden></output>
      <button type="submit">Generar código</button>
    </form>
    <section id="pantalla-venta" aria-label="Detalle de la venta" hidden>
      <table>
        <thead><tr><th scope="col">Producto</th><th scope="col">Cantidad</th><th scope="col">Descuento</th><th scope="col">Importe</th></tr></thead>
        <tbody id="pantalla-productos"></tbody>
      </table>
      <dl>
        <div><dt>Subtotal</dt><dd id="pantalla-subtotal"></dd></div>
        <div><dt>Descuento</dt><dd id="pantalla-descuento"></dd></div>
        <div><dt>ISV (15 %)</dt><dd id="pantalla-isv15"></dd></div>
        <div><dt>ISV (18 %)</dt><dd id="pantalla-isv18"></dd></div>
        <div class="pantalla-total"><dt>Total a pagar</dt><dd id="pantalla-total"></dd></div>
      </dl>
    </section>
  </main>
</body>
</html>
