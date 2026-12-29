<?php
// Lokaal draaien zonder Apache (vanuit de repo-root):
//   LAADVRIJ_BEHEER_PRIVATE=/tmp/btb php beheer/tests/seed.php
//   LAADVRIJ_BEHEER_PRIVATE=/tmp/btb php -S localhost:8099 -t website beheer/tests/router.php   → http://localhost:8099/beheer/
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/beheer/api(/|$)#', $p)) { require __DIR__ . '/../../website/beheer/api/index.php'; return true; }
return false;
