<?php

/**
 * Customers page.
 *
 * @var array<string, mixed> $user
 */

$partyType = 'customer';
$entityLabel = 'مشتریان';
$search = (string) ($_GET['search'] ?? '');

require __DIR__ . '/../partials/party-page.php';
