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

namespace OpenDxp\Tests\Feature\Schema;

use OpenDxp\Bundle\CoreBundle\Command\DeleteUnusedLocaleDataCommand;
use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Db;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Fieldcollections;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Input;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Localizedfields;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Objectbricks;
use OpenDxp\Model\DataObject\ClassDefinition\Layout\Panel;
use OpenDxp\Model\DataObject\Objectbrick;
use Symfony\Component\Console\Tester\CommandTester;

function localizedTextLayout(): Panel
{
    $text = new Input();
    $text->setName('text');
    $localizedFields = new Localizedfields();
    $localizedFields->setName('localizedfields');
    $localizedFields->addChild($text);
    $layout = new Panel();
    $layout->setName('layout');
    $layout->addChild($localizedFields);

    return $layout;
}

/**
 * @param list<string> $bricks
 */
function createDeletableClass(string $id, string $name, array $bricks = []): ClassDefinition
{
    $collections = new Fieldcollections();
    $collections->setName('collections');
    $collections->setAllowedTypes(['TestFeature']);
    $brickField = new Objectbricks();
    $brickField->setName('bricks');
    $brickField->setAllowedTypes($bricks);
    $layout = localizedTextLayout();
    $layout->addChild($collections);
    $layout->addChild($brickField);

    $class = new ClassDefinition();
    $class->setId($id);
    $class->setName($name);
    $class->setLayoutDefinitions($layout);
    $class->save(true);

    return $class;
}

function createDeletableBrick(string $key, string ...$classNames): Objectbrick\Definition
{
    $brick = new Objectbrick\Definition();
    $brick->setKey($key);
    $brick->setLayoutDefinitions(localizedTextLayout());
    $brick->save();

    $brick->setClassDefinitions(array_map(
        fn (string $className) => [
            'classname' => $className,
            'fieldname' => 'bricks',
        ],
        $classNames,
    ));
    $brick->save();

    return $brick;
}

function tableOrViewExists(string $table): bool
{
    return Db::get()->fetchOne(
        'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$table],
    ) !== false;
}

afterEach(function () {
    $classNames = [
        'DeleteBike',
        'DeleteScooter',
        'DeleteAccount',
        'DeleteAccountGerman',
        'DeleteGermanAccount',
    ];
    foreach ($classNames as $name) {
        ClassDefinition::getByName($name)?->delete();
    }

    $brickKeys = [
        'DeleteElectric',
    ];
    foreach ($brickKeys as $key) {
        Objectbrick\Definition::getByKey($key)?->delete();
    }
});

it('removes a deleted class from its object bricks', function () {
    $class = createDeletableClass('DELBIKE', 'DeleteBike', ['DeleteElectric']);
    createDeletableBrick('DeleteElectric', 'DeleteBike');

    $class->delete();

    expect(Objectbrick\Definition::getByKey('DeleteElectric')->getClassDefinitions())->toBe([]);
});

it('leaves no class folder of a deleted class with an object brick', function () {
    $class = createDeletableClass('DELBIKE', 'DeleteBike', ['DeleteElectric']);
    createDeletableBrick('DeleteElectric', 'DeleteBike');

    $class->delete();

    expect(ClassDefinition::getByName('DeleteBike'))->toBeNull()
        ->and(OPENDXP_CLASS_DEFINITION_DIRECTORY . '/DataObject/DeleteBike')->not->toBeDirectory();
});

it('deletes a class when its object brick still lists a class that no longer exists', function () {
    $otherClass = createDeletableClass('DELSCOOT', 'DeleteScooter', ['DeleteElectric']);
    $class = createDeletableClass('DELBIKE', 'DeleteBike', ['DeleteElectric']);
    createDeletableBrick('DeleteElectric', 'DeleteScooter', 'DeleteBike');
    $otherClass->getDao()->delete();

    $class->delete();

    expect(ClassDefinition::getByName('DeleteBike'))->toBeNull();
});

it('keeps the brick tables of another class whose brick field was renamed', function () {

    $otherClass = createDeletableClass('DELSCOOT', 'DeleteScooter', ['DeleteElectric']);
    $class = createDeletableClass('DELBIKE', 'DeleteBike', ['DeleteElectric']);

    createDeletableBrick('DeleteElectric', 'DeleteScooter', 'DeleteBike');

    $withoutBrickField = new ClassDefinition();
    $withoutBrickField->setId($otherClass->getId());
    $withoutBrickField->setName($otherClass->getName());
    $withoutBrickField->setLayoutDefinitions(localizedTextLayout());
    $withoutBrickField->save();
    // The class is deleted in a later request, which loads the saved definition.
    RuntimeCache::clear();

    $class->delete();

    expect(ClassDefinition::getByName('DeleteBike'))->toBeNull()
        ->and(tableOrViewExists('object_brick_store_DeleteElectric_DELSCOOT'))->toBeTrue();
});

it('does not drop tables of other classes whose id contains the id of the deleted class', function () {
    $class = createDeletableClass('DELACC', 'DeleteAccount');
    createDeletableClass('DELACC_de', 'DeleteAccountGerman');
    createDeletableClass('DE_DELACC', 'DeleteGermanAccount');

    $class->delete();

    expect(tableOrViewExists('object_localized_query_DELACC_de_en'))->toBeTrue()
        ->and(tableOrViewExists('object_collection_TestFeature_DE_DELACC'))->toBeTrue()
        ->and(tableOrViewExists('object_localized_query_DELACC_en'))->toBeFalse()
        ->and(tableOrViewExists('object_collection_TestFeature_DELACC'))->toBeFalse();
});

it('drops the field collection tables of a deleted class whose field collection is gone', function () {
    $class = createDeletableClass('DELACC', 'DeleteAccount');
    Db::get()->executeStatement('CREATE TABLE object_collection_DeleteGone_DELACC (id int)');

    $class->delete();

    expect(tableOrViewExists('object_collection_DeleteGone_DELACC'))->toBeFalse();
});

it('drops only the tables of unused languages when cleaning up locales', function () {
    createDeletableClass('DELACC', 'DeleteAccount');
    createDeletableClass('DELACC_de', 'DeleteAccountGerman');
    Db::get()->executeStatement('CREATE TABLE object_localized_query_DELACC_xx (id int)');

    (new CommandTester(new DeleteUnusedLocaleDataCommand()))->execute([]);

    expect(tableOrViewExists('object_localized_query_DELACC_xx'))->toBeFalse()
        ->and(tableOrViewExists('object_localized_query_DELACC_de_en'))->toBeTrue()
        ->and(tableOrViewExists('object_localized_DELACC_de_en'))->toBeTrue();
});
