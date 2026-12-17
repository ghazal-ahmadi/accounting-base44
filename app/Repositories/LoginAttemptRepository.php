<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Records authentication attempts so repeated failures can be rate limited.
 */
final class LoginAttemptRepository
{
    public function record(string $email, string $ip, bool $successful): void
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO login_attempts (email, ip_address, successful) VALUES (?, ?, ?)'
        );
        $statement->execute([$email, $ip, $successful ? 1 : 0]);
    }

    public function countRecentFailures(string $email, string $ip, int $minutes): int
    {
        $minutes = max(1, $minutes);

        $statement = Database::pdo()->prepare(
            'SELECT COUNT(*)
               FROM login_attempts
              WHERE successful = 0
                AND created_at >= (NOW() - INTERVAL ' . $minutes . ' MINUTE)
                AND (email = ? OR ip_address = ?)'
        );
        $statement->execute([$email, $ip]);

        return (int) $statement->fetchColumn();
    }

    public function clearFailures(string $email): void
    {
        $statement = Database::pdo()->prepare(
            'DELETE FROM login_attempts WHERE email = ? AND successful = 0'
        );
        $statement->execute([$email]);
    }
}
