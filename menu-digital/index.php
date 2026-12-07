<?php
declare(strict_types=1);
require_once __DIR__.'/../core/configGenerales.php';
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
$base = htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Menú digital | IZZY</title>
<link rel="stylesheet" href="<?= $base ?>fontawesome/css/all.min.css">
<link rel="stylesheet" href="<?= $base ?>vistas/plantilla/css/izzy-pos-visual.css?v=<?= filemtime(__DIR__.'/../vistas/plantilla/css/izzy-pos-visual.css') ?>">
<link rel="stylesheet" href="menu.css?v=<?= filemtime(__DIR__.'/menu.css') ?>">
<script defer src="menu.js?v=<?= filemtime(__DIR__.'/menu.js') ?>"></script>
</head>
<body data-base="<?= $base ?>">
<header class="marca"><img src="<?= $base ?>vistas/plantilla/img/logos/logo.svg" alt="IZZY"><div class="marca-restaurante"><i class="fas fa-store" aria-hidden="true"></i><span><strong>Restaurante</strong><small id="empresa"></small></span></div></header>
<main>
    <div class="contexto">
        <label id="selector-mesa" hidden><i class="fas fa-chair" aria-hidden="true"></i> Mesa
            <select id="mesa" aria-label="Número de mesa"></select>
        </label>
        <div class="mesa-individual" data-mesa-individual hidden><i class="fas fa-chair" aria-hidden="true"></i><strong id="mesa-individual"></strong></div>
        <div><h1><i class="fas fa-utensils" aria-hidden="true"></i> Menú digital</h1><p>Explora el menú y realiza tu pedido.</p></div>
    </div>
    <p id="estado" role="status">Cargando menú…</p>
    <section id="catalogo" hidden aria-label="Catálogo">
        <nav id="categorias" aria-label="Categorías"></nav>
        <div class="filtros">
            <label class="buscar"><i class="fas fa-search" aria-hidden="true"></i><input id="buscar" type="search" placeholder="Buscar producto…" aria-label="Buscar producto"></label>
            <select id="categoria" aria-label="Filtrar por categoría"></select>
        </div>
        <div id="productos" class="productos"></div>
        <p id="sin-resultados" role="status" hidden>No hay productos que coincidan.</p>
    </section>
</main>
<div class="menu-inferior"><div class="barra" id="barra" hidden>
    <span><i class="fas fa-shopping-cart" aria-hidden="true"></i> <strong>Mi pedido</strong><small id="cantidad" aria-live="polite"></small></span>
    <strong id="total"></strong>
    <button type="button" id="ver-pedido">Ver pedido <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
</div>
<footer><img src="<?= $base ?>vistas/plantilla/img/logos/logo.svg" alt="IZZY"><span>Menú digital QR</span><span id="empresa-pie"></span></footer></div>
<dialog id="pedido" aria-labelledby="pedido-titulo">
    <header><h2 id="pedido-titulo"><i class="fas fa-shopping-cart" aria-hidden="true"></i> Mi pedido</h2><button type="button" data-cerrar aria-label="Cerrar" title="Cerrar"><i class="fas fa-times" aria-hidden="true"></i></button></header>
    <form id="form-pedido">
        <div id="lineas"></div>
        <label for="notas">Observaciones</label>
        <textarea id="notas" rows="3" maxlength="500" placeholder="Indicaciones para tu pedido"></textarea>
        <p role="status" id="pedido-estado"></p>
        <strong id="pedido-total"></strong>
        <button id="enviar" type="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> Enviar pedido</button>
    </form>
</dialog>
</body>
</html>
