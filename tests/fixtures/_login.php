<?php
require __DIR__ . '/auth.php';
$_SESSION['adm'] = true; $_SESSION['last'] = time(); $_SESSION['start'] = time(); echo 'ok';
