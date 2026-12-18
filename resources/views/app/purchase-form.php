<?php

/**
 * New / draft purchase invoice.
 *
 * @var array<string, mixed> $user
 * @var list<array<string, mixed>> $suppliers
 * @var list<array<string, mixed>> $accounts
 * @var string $today
 */

$docType = 'purchase';
$parties = $suppliers;
$defaultTaxRate = '0';
$editId = (int) ($_GET['edit'] ?? 0);

require __DIR__ . '/../partials/document-form.php';
