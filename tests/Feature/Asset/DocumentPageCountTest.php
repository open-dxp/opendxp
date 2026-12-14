<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Feature\Asset;

use OpenDxp\Document\Adapter\Ghostscript;
use OpenDxp\Test\Factory\AssetDocumentFactory;

it('counts the pages of a PDF whose filename closes a parenthesis', function () {
    $document = AssetDocumentFactory::createOne([
        'filename' => 'report).pdf',
        'data' => file_get_contents(dirname(__DIR__, 2) . '/Fixtures/cropbox.pdf'),
    ]);

    expect((new Ghostscript())->load($document)->getPageCount())->toBe(1);
});
