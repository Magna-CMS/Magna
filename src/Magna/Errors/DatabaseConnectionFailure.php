<?php

declare(strict_types=1);

namespace Magna\Errors;

use PDOException;
use Throwable;

/**
 * Tells "the database could not be reached" apart from every other database
 * error.
 *
 * A connection is opened lazily, inside the first query, so a server that is
 * down surfaces as a QueryException (itself a PDOException) wrapping the
 * driver's PDOException. The driver's error code is the reliable signal, and
 * PDO puts it in two places depending on when the failure happened:
 *
 * - while connecting: `SQLSTATE[HY000] [2002] Connection refused`, with the
 *   driver code as the exception code and no errorInfo;
 * - on an open connection that died: `SQLSTATE[HY000]: General error: 2006
 *   MySQL server has gone away`, with the driver code in errorInfo[1].
 *
 * Only codes that mean the server, the credentials or the database itself
 * are unavailable count. A syntax error, a missing table or a constraint
 * violation is a bug or a data problem, and keeps the ordinary 500.
 */
final class DatabaseConnectionFailure
{
    /**
     * MySQL / MariaDB client and server codes for an unreachable database:
     * 1044 access denied to the database, 1045 access denied for the user,
     * 1049 unknown database, 2002 cannot connect (socket or refused),
     * 2003 cannot connect (TCP), 2005 unknown host, 2006 server gone away,
     * 2013 connection lost during a query.
     */
    private const MYSQL_CODES = [1044, 1045, 1049, 2002, 2003, 2005, 2006, 2013];

    public static function matches(Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof PDOException && self::isConnectionLevel($current)) {
                return true;
            }
        }

        return false;
    }

    private static function isConnectionLevel(PDOException $e): bool
    {
        $message = $e->getMessage();

        // SQLSTATE class 08 is the standard's "connection exception"; it is
        // what PostgreSQL reports for a refused or dropped connection.
        if (preg_match('/^SQLSTATE\[08[0-9A-Z]{3}\]/', $message) === 1) {
            return true;
        }

        if (in_array(self::driverCode($e), self::MYSQL_CODES, true)) {
            return true;
        }

        // SQLite has no server; the equivalent is a file it cannot open.
        return str_contains($message, 'unable to open database file');
    }

    private static function driverCode(PDOException $e): ?int
    {
        $info = $e->errorInfo;

        if (is_array($info) && isset($info[1]) && is_numeric($info[1])) {
            return (int) $info[1];
        }

        $message = $e->getMessage();

        if (preg_match('/^SQLSTATE\[[0-9A-Z]{5}\] \[(\d+)\]/', $message, $match) === 1) {
            return (int) $match[1];
        }

        if (preg_match('/^SQLSTATE\[[0-9A-Z]{5}\]: [^:]+: (\d+)/', $message, $match) === 1) {
            return (int) $match[1];
        }

        return null;
    }
}
