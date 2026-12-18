<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Per-tenant document numbering. Must be called inside the same transaction
 * that inserts the document so numbers are never reused.
 */
final class SequenceRepository
{
    public function next(int $tenantId, string $docType, string $prefix): string
    {
        $pdo = Database::pdo();
        $select = $pdo->prepare(
            'SELECT next_number FROM document_sequences WHERE tenant_id = ? AND doc_type = ? FOR UPDATE'
        );
        $select->execute([$tenantId, $docType]);
        $current = $select->fetchColumn();

        if ($current === false) {
            $insert = $pdo->prepare('INSERT INTO document_sequences (tenant_id, doc_type, next_number) VALUES (?, ?, 2)');
            $insert->execute([$tenantId, $docType]);
            $number = 1;
        } else {
            $number = (int) $current;
            $update = $pdo->prepare('UPDATE document_sequences SET next_number = next_number + 1 WHERE tenant_id = ? AND doc_type = ?');
            $update->execute([$tenantId, $docType]);
        }

        return sprintf('%s-%05d', $prefix, $number);
    }
}
