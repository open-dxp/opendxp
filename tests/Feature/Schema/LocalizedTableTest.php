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

use Doctrine\DBAL\Exception\TableNotFoundException;
use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Db;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Tests\Support\MissingTableInput;

afterEach(function () {
    foreach (Db::get()->fetchFirstColumn("SELECT id FROM objects WHERE classId IN ('LT', 'LM')") as $id) {
        Concrete::getById($id, ['force' => true])?->delete();
    }
    ClassDefinition::getById('LT')?->delete();
    ClassDefinition::getById('LM')?->delete();
});

it('creates the missing table of a language while saving', function (bool $inheritance, bool $update) {
    $class = createSchemaClass('LT', 'LanguageTable');
    $class->setAllowInherit($inheritance);
    $class->save();
    $object = new ('OpenDxp\\Model\\DataObject\\LanguageTable')();
    $object->setParentId(1);
    $object->setKey('language-table');
    if ($update) {
        $object->setText('before', 'de');
        $object->save();
    }
    Db::get()->executeStatement('DROP TABLE object_localized_query_LT_de');
    // the process that adds the language has not seen the table
    RuntimeCache::clear();

    $object->setText('after', 'de');
    $object->save();

    expect(Db::get()->fetchOne('SELECT text FROM object_localized_query_LT_de WHERE ooo_id = ?', [$object->getId()]))->toBe('after')
        ->and(Db::get()->fetchOne("SELECT text FROM object_localized_data_LT WHERE ooo_id = ? AND language = 'de'", [$object->getId()]))->toBe('after');
})->with([
    'without inheritance' => [false],
    'with inheritance' => [true],
])->with([
    'for a new object' => [false],
    'for an existing object' => [true],
]);

it('throws the original error when the table of a localized field type is missing', function () {
    $class = createSchemaClass('LM', 'LanguageMissingTable');
    $field = new MissingTableInput();
    $field->setName('custom');
    $class->getFieldDefinition('localizedfields')->addChild($field);
    $class->save();
    $object = new ('OpenDxp\\Model\\DataObject\\LanguageMissingTable')();
    $object->setParentId(1);
    $object->setKey('language-missing-table');
    $object->setText('text', 'de');

    expect(fn () => $object->save())->toThrow(TableNotFoundException::class, MissingTableInput::TABLE);
});
