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

namespace OpenDxp\Tests\Feature\Maintenance;

use OpenDxp\Bundle\SimpleBackendSearchBundle\Task\Maintenance\FullTextIndexOptimizeTask;
use OpenDxp\Db;
use OpenDxp\TestFoundation\Container;
use Symfony\Component\Lock\LockFactory;

function fullTextIndexOptimizeTask(): FullTextIndexOptimizeTask
{
    return new FullTextIndexOptimizeTask(Container::get(LockFactory::class));
}

function optimizedTables(): int
{
    return (int) Db::get()->fetchAssociative("SHOW SESSION STATUS LIKE 'Com_optimize'")['Value'];
}

it('optimizes the search and email log tables', function () {
    $before = optimizedTables();

    fullTextIndexOptimizeTask()->execute();

    expect(optimizedTables() - $before)->toBe(2);
});

// A messenger consumer keeps one task for its whole life and executes it on every maintenance run.
it('optimizes once a week when the same task is executed again', function () {
    $task = fullTextIndexOptimizeTask();
    $task->execute();
    $before = optimizedTables();

    $task->execute();

    expect(optimizedTables())->toBe($before);
});
