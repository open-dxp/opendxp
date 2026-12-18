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

use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Fieldcollections;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Input;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Localizedfields;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Objectbricks;
use OpenDxp\Model\DataObject\ClassDefinition\Layout\Panel;
use OpenDxp\Model\DataObject\Objectbrick;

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
function createSchemaClass(string $id, string $name, array $bricks = []): ClassDefinition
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

function createSchemaBrick(string $key, string ...$classNames): Objectbrick\Definition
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

/**
 * Writes another spelling of a class into the stored brick, like a brick from before a class changed its case.
 */
function storeBrickClassSpelling(string $key, string $className, string $fieldName, string $spelling): void
{
    $file = Objectbrick\Definition::getByKey($key)->getDefinitionFile();
    $pattern = sprintf("/'classname' => '%s',(\\s*)'fieldname' => '%s',/", $className, $fieldName);
    $replacement = sprintf("'classname' => '%s',\$1'fieldname' => '%s',", $spelling, $fieldName);

    $definition = preg_replace($pattern, $replacement, file_get_contents($file), 1, $count);
    if ($count !== 1) {
        throw new RuntimeException(sprintf('The brick %s names no class %s in the field %s.', $key, $className, $fieldName));
    }

    file_put_contents($file, $definition);
    RuntimeCache::set('objectbrick_' . $key, null);
}
