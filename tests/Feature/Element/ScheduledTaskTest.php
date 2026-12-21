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

namespace OpenDxp\Tests\Feature\Element;

use OpenDxp\Maintenance\Tasks\ScheduledTasksTask;
use OpenDxp\Model\Schedule\Task;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Test\Factory\UserFactory;
use OpenDxp\TestFoundation\Container;

function createDueTask(string $action, ?int $userId, ?int $version = null): Task
{
    return new Task([
        'action' => $action,
        'date' => time() - 60,
        'active' => true,
        'userId' => $userId,
        'version' => $version,
    ]);
}

it('publishes no version of another element', function () {
    $other = DocumentPageFactory::createOne(['title' => 'Old']);
    $version = $other->saveVersion();
    $other->setTitle('New')->save();
    $admin = UserFactory::new()->admin()->create();
    $task = createDueTask('publish-version', $admin->getId(), $version->getId());
    DocumentPageFactory::new()->withScheduledTask($task)->create();

    Container::get(ScheduledTasksTask::class)->execute();

    expect(Elements::refresh($other)->getTitle())->toBe('New');
});

it('runs no task of a deleted user', function () {
    $user = UserFactory::new()->admin()->create();
    $page = DocumentPageFactory::new()
        ->withScheduledTask(createDueTask('unpublish', $user->getId()))
        ->create();
    $user->delete();

    Container::get(ScheduledTasksTask::class)->execute();

    expect(Elements::refresh($page)->isPublished())->toBeTrue();
});

it('runs a task without a user', function () {
    $page = DocumentPageFactory::new()
        ->withScheduledTask(createDueTask('unpublish', null))
        ->create();

    Container::get(ScheduledTasksTask::class)->execute();

    expect(Elements::refresh($page)->isPublished())->toBeFalse();
});
