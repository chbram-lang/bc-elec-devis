<?php
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function secure_session(string $n): void { session_name($n); session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']); session_start(); }
function csrf(): string { if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); } return $_SESSION['csrf']; }
function csrf_ok(): bool { $t = (string)($_POST['csrf'] ?? ''); $s = (string)($_SESSION['csrf'] ?? ''); return $s !== '' && $t !== '' && hash_equals($s, $t); }
function ip_key(): string { return 'x'; } function rate_hit(string $k, int $m, int $w): bool { return true; } function cfg(): array { return ['salt' => 's']; }
