<?php

/**
 * New / draft sale invoice.
 *
 * @var array<string, mixed> $user
 * @var list<array<string, mixed>> $customers
 * @var list<array<string, mixed>> $accounts
 * @var string $defaultTaxRate
 * @var string $today
 */

$docType = 'sale';
$parties = $customers;
$editId = (int) ($_GET['edit'] ?? 0);

require __DIR__ . '/../partials/document-form.php';
