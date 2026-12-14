<?php

declare(strict_types=1);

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
