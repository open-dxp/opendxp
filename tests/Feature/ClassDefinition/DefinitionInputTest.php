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

namespace OpenDxp\Tests\Feature\ClassDefinition;

use Exception;
use InvalidArgumentException;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Classificationstore;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Date;
use OpenDxp\Model\DataObject\ClassDefinition\Data\DateRange;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Datetime;
use OpenDxp\Model\DataObject\Objectbrick;
use OpenDxp\Model\DataObject\SelectOptions\Config;

it('refuses a select options ID that is not a plain word', function () {
    $config = (new Config())->setId('Probe; phpinfo()');

    expect(fn () => $config->save())->toThrow(InvalidArgumentException::class);
});

it('refuses a classification store name that is not a plain word', function () {
    expect(fn () => (new Classificationstore())->setName('store */ phpinfo(); /*'))
        ->toThrow(InvalidArgumentException::class);
});

it('refuses a column type that is more than a SQL type', function (Date|Datetime|DateRange $field) {
    expect(fn () => $field->setColumnType('bigint(20); DROP TABLE objects'))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'date' => [fn () => new Date()],
    'date and time' => [fn () => new Datetime()],
    'date range' => [fn () => new DateRange()],
]);

it('deletes no file outside of the class folder when an object brick names an unknown field', function () {
    $brick = clone Objectbrick\Definition::getByKey('TestFieldTypesBrick');

    file_put_contents(OPENDXP_CLASS_DEFINITION_DIRECTORY . '/outside.php', '<?php');
    $brick->setClassDefinitions([
        ...$brick->getClassDefinitions(),
        ['classname' => 'TestFieldTypes', 'fieldname' => '../../outside'],
    ]);

    expect(fn () => $brick->save())->toThrow(Exception::class)
        ->and(OPENDXP_CLASS_DEFINITION_DIRECTORY . '/outside.php')->toBeFile();
})->after(fn () => unlink(OPENDXP_CLASS_DEFINITION_DIRECTORY . '/outside.php'));
