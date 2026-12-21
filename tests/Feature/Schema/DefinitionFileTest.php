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

afterEach(function () {
    $class = ClassDefinition::getByName('TestFieldTypes');
    $class->setTitle('');
    $class->save();
});

it('keeps the class title inside the comment of the definition file', function () {
    $class = ClassDefinition::getByName('TestFieldTypes');
    $class->setTitle('*/ phpinfo(); /*');

    $class->save();

    $code = (string) file_get_contents($class->getDefinitionFile());
    expect(getCodeIdentifiers($code))->not->toContain('phpinfo');
});
