<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Feature\Routing;

it('redirects a path behind the front controller to the same host', function (string $path) {
    expect(answerTo($path)->headers->get('Location'))->toBe('/evil.test');
})->with([
    'a backslash' => ['/app.php/%5Cevil.test'],
    'a tab before a backslash' => ['/app.php/%09%5Cevil.test'],
]);
