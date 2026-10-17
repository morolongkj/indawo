<?php

namespace App\Core\Support;

/**
 * Runs a callback inside a database transaction. Nested calls join the outer
 * transaction (CodeIgniter tracks depth), so services can compose freely and
 * a failure anywhere rolls back the whole unit of work.
 */
final class Transaction
{
    private const DEADLOCK_RETRIES = 3;

    /**
     * Runs the callback in a transaction. The outermost transaction is
     * retried when InnoDB picks it as a deadlock / lock-wait victim, so
     * contention surfaces as a normal outcome rather than a server error.
     * Callbacks must therefore be safe to re-run (pure database work).
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function run(callable $callback): mixed
    {
        $db = db_connect();
        $outermost = $db->transDepth === 0;
        for ($attempt = 1; ; $attempt++) {
            $db->transException(true)->transStart();
            try {
                $result = $callback();
                $db->transComplete();

                return $result;
            } catch (\Throwable $e) {
                $db->transRollback();
                if (! $outermost || $attempt >= self::DEADLOCK_RETRIES || ! self::isRetryable($e)) {
                    throw $e;
                }
                $db->resetTransStatus();
                usleep(random_int(5_000, 40_000) * $attempt);
            }
        }
    }

    /** InnoDB deadlock (1213) or lock-wait timeout (1205). */
    public static function isRetryable(\Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            $message = $current->getMessage();
            if (in_array((int) $current->getCode(), [1213, 1205], true) || str_contains($message, 'Deadlock found') || str_contains($message, 'Lock wait timeout')) {
                return true;
            }
        }

        return false;
    }

    /** Appends FOR UPDATE on MySQL; SQLite serialises writers instead. */
    public static function lockClause(): string
    {
        return db_connect()->DBDriver === 'MySQLi' ? ' FOR UPDATE' : '';
    }
}
