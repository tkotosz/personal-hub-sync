<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use Closure;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;

/** All of a change or nothing, in the transaction that is open or in one of its own. */
final readonly class AtOnce
{
    /**
     * @param string $what what is saved, for the message: "The anime"
     * @param Closure(): void $change
     * @throws RuntimeException the database is down or refuses it
     */
    public static function change(PDO $pdo, string $what, Closure $change): void
    {
        try {
            if ($pdo->inTransaction()) {
                $change();

                return;
            }
            $pdo->beginTransaction();
            try {
                $change();
                $pdo->commit();
            } catch (PDOException | JsonException $exception) {
                self::undo($pdo);
                throw $exception;
            }
        } catch (PDOException | JsonException $exception) {
            throw new RuntimeException("$what could not be saved: " . $exception->getMessage(), 0, $exception);
        }
    }

    /** A commit that failed may have ended the transaction itself. */
    private static function undo(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
