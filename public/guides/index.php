<?php
// Редирект со старого адреса /guides/ на витрину /materials/
declare(strict_types=1);
$qs = (string)($_SERVER['QUERY_STRING'] ?? '');
$target = '/materials/' . ($qs !== '' ? '?' . $qs : '');
header('Location: ' . $target, true, 301);
exit;
