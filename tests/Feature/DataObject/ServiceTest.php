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

namespace OpenDxp\Tests\Feature\DataObject;

use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Model\DataObject\Service;
use OpenDxp\Model\Schedule\Task;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\TestCategoryFactory;
use OpenDxp\Test\Factory\UserFactory;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;
use OpenDxp\Tests\Factory\TestLazyRelationsFactory;

it('finds an object that names the user in only one of its user fields', function (string $field) {
    $user = UserFactory::createOne();
    $object = TestFieldTypesFactory::createOne([$field => (string) $user->getId()]);

    $referencing = Service::getObjectsReferencingUser($user->getId());

    expect(array_map(static fn (Concrete $found) => $found->getId(), $referencing))->toBe([$object->getId()]);
})->with([
    'user',
    'user2',
]);

it('copies the contents with each relation once', function () {
    $related = TestCategoryFactory::createOne();
    $source = TestLazyRelationsFactory::createOne(['objects' => [$related]]);
    $target = TestLazyRelationsFactory::createOne(['objects' => [TestCategoryFactory::createOne()]]);

    (new Service())->copyContents($target, Elements::refresh($source));

    $objects = Elements::refresh($target)->getObjects();

    expect($objects)
        ->toHaveCount(1)
        ->and($objects[0]->getId())
        ->toBe($related->getId());
});

it('keeps the scheduled tasks of the target and of the source', function () {
    $source = TestLazyRelationsFactory::new()
        ->withScheduledTask(new Task([
            'action' => 'publish',
            'date' => 1_893_456_000,
            'active' => true,
        ]))
        ->create();
    $target = TestLazyRelationsFactory::new()
        ->withScheduledTask(new Task([
            'action' => 'unpublish',
            'date' => 1_893_456_000,
            'active' => true,
        ]))
        ->create();

    (new Service())->copyContents($target, Elements::refresh($source));

    $targetTasks = Elements::refresh($target)->getScheduledTasks();
    $sourceTasks = Elements::refresh($source)->getScheduledTasks();

    expect($targetTasks)
        ->toHaveCount(1)
        ->and($targetTasks[0]->getAction())
        ->toBe('unpublish')
        ->and($sourceTasks)
        ->toHaveCount(1)
        ->and($sourceTasks[0]->getAction())
        ->toBe('publish');
});

it('keeps the state of the target in the tree', function () {
    $source = TestLazyRelationsFactory::createOne([
        'published' => false,
        'index' => 7,
        'locked' => null,
        'userOwner' => 2,
        'creationDate' => 1_700_000_000,
    ]);
    $target = TestLazyRelationsFactory::createOne([
        'published' => true,
        'index' => 3,
        'locked' => 'self',
        'userOwner' => 5,
        'creationDate' => 1_600_000_000,
    ]);

    (new Service())->copyContents($target, Elements::refresh($source));

    $copied = Elements::refresh($target);

    expect([
        $copied->isPublished(),
        $copied->getIndex(),
        $copied->getLocked(),
        $copied->getUserOwner(),
        $copied->getCreationDate(),
    ])->toBe([true, 3, 'self', 5, 1_600_000_000]);
});
