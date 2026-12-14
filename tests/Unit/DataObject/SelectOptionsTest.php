<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Unit\DataObject;

use InvalidArgumentException;
use OpenDxp\Model\DataObject\Service;
use SplFileObject;

it('rejects a class that is not a data object class before it constructs the class', function () {
    expect(fn () => Service::getOptionsForSelectField(SplFileObject::class, 'color'))
        ->toThrow(InvalidArgumentException::class, 'is not a data object class');
});
