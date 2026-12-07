<?php
$_SESSION['izzy_salon_csrf'] ??= bin2hex(random_bytes(32));
?>
<input type="hidden" id="izzy-salon-csrf" value="<?= htmlspecialchars($_SESSION['izzy_salon_csrf'],ENT_QUOTES,'UTF-8') ?>">
