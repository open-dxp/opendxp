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

use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\Fieldcollection;
use OpenDxp\Model\DataObject\Objectbrick;

afterEach(fn () => ini_restore('opcache.revalidate_freq'));

it('removes the compiled files of a saved definition from OPcache', function (
    ClassDefinition|Fieldcollection\Definition $definition,
) {
    $files = [
        $definition->getDefinitionFile(),
        $definition->getPhpClassFile(),
    ];
    foreach ($files as $file) {
        touch($file, time() - 60);
        opcache_compile_file($file);
    }
    ini_set('opcache.revalidate_freq', '60');

    $definition->save();

    expect(array_filter($files, opcache_is_script_cached(...)))->toBe([]);
})->with([
    'a class' => [fn () => ClassDefinition::getByName('TestFieldTypes')],
    'a field collection' => [fn () => Fieldcollection\Definition::getByKey('TestFeature')],
    'an object brick' => [fn () => Objectbrick\Definition::getByKey('TestFieldTypesBrick')],
])->skip(fn () => opcache_get_status() === false, 'OPcache does not run in this process');
