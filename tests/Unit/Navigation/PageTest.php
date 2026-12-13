<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Unit\Navigation;

use Exception;
use OpenDxp\Navigation\Page;
use SplFileObject;

it('rejects a type that does not extend Page before it constructs the type', function () {
    expect(fn () => Page::factory(['type' => SplFileObject::class]))
        ->toThrow(Exception::class, 'which is not an instance of Page');
});
