<?php

declare(strict_types=1);

/**
 * OpenDXP
 *
 * This source file is licensed under the GNU General Public License version 3 (GPLv3).
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

use OpenDxp\Db;

/**
 * Counts the statements the database connection executes while the callback runs. A statement that fails counts as well.
 *
 * @param string $counter a status variable of the session, for example "Questions" or "Com_insert"
 */
function countStatements(callable $callback, string $counter = 'Questions'): int
{
    $read = static fn (): int => (int) Db::get()->fetchNumeric('SHOW SESSION STATUS LIKE ' . Db::get()->quote($counter))[1];

    $before = $read();
    $callback();
    $executed = $read() - $before;

    // reading the counter is a statement as well
    return $counter === 'Questions' ? $executed - 1 : $executed;
}
