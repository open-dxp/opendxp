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

use OpenDxp\DataObject\ClassBuilder\ClassBuilderInterface;
use OpenDxp\DataObject\ClassBuilder\SelectOptionsEnumBuilderInterface;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Input;
use OpenDxp\Model\DataObject\ClassDefinition\Data\ManyToOneRelation;
use OpenDxp\Model\DataObject\SelectOptions\Config;
use OpenDxp\Model\DataObject\SelectOptions\Data\SelectOption;
use OpenDxp\TestFoundation\Container;

function createProbeClass(): ClassDefinition
{
    $class = new ClassDefinition();
    $class->setName('Probe');

    return $class;
}

it('keeps the class description inside the comment of the generated class', function () {
    $class = createProbeClass();
    $class->setDescription('**// phpinfo(); /*');

    $code = Container::get(ClassBuilderInterface::class)->buildClass($class);

    expect(getCodeIdentifiers($code))->not->toContain('phpinfo');
});

it('keeps the title of a field inside the comments of the generated class', function () {
    $field = new Input();
    $field->setName('text');
    $field->setTitle('**// phpinfo(); /*');
    $class = createProbeClass();
    $class->addFieldDefinition('text', $field);

    $code = Container::get(ClassBuilderInterface::class)->buildClass($class);

    expect(getCodeIdentifiers($code))->not->toContain('phpinfo');
});

it('keeps the allowed classes of a relation inside the comments of the generated class', function () {
    $relation = new ManyToOneRelation();
    $relation->setName('relation');
    $relation->setObjectsAllowed(true);
    $relation->setClasses([['classes' => 'Probe */ phpinfo(); /*']]);
    $class = createProbeClass();
    $class->addFieldDefinition('relation', $relation);

    $code = Container::get(ClassBuilderInterface::class)->buildClass($class);

    expect(getCodeIdentifiers($code))->not->toContain('phpinfo');
});

it('keeps a select option value inside its string in the generated enum', function () {
    $config = (new Config())
        ->setId('Probe')
        ->setSelectOptions(
            new SelectOption('first\\', 'First', 'first'),
            new SelectOption('); phpinfo(); //', 'Second', 'second'),
        );

    $code = Container::get(SelectOptionsEnumBuilderInterface::class)->buildEnum($config);

    expect(getCodeIdentifiers($code))->not->toContain('phpinfo');
});
