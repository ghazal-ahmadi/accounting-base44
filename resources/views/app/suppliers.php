<?php

/**
 * Suppliers page.
 *
 * @var array<string, mixed> $user
 */

$partyType = 'supplier';
$entityLabel = 'تأمین‌کنندگان';
$search = (string) ($_GET['search'] ?? '');

require __DIR__ . '/../partials/party-page.php';
