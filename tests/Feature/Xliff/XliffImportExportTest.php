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

namespace OpenDxp\Tests\Feature\Xliff;

use OpenDxp\Bundle\XliffBundle\AttributeSet\Attribute;
use OpenDxp\Bundle\XliffBundle\AttributeSet\AttributeSet;
use OpenDxp\Bundle\XliffBundle\ImporterService\Importer\DataObjectImporter;
use OpenDxp\Bundle\XliffBundle\TranslationItemCollection\TranslationItem;
use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Model\Document\Page;
use OpenDxp\Model\User;
use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Test\Factory\UserFactory;
use OpenDxp\TestFoundation\Browser;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;

function xliffFilePath(string $id): string
{
    return OPENDXP_SYSTEM_TEMP_DIRECTORY . '/' . $id . '.xliff';
}

/**
 * @param list<Page> $pages
 */
function exportPagesAs(User $user, array $pages): string
{
    $id = 'permissionexport';
    $data = array_map(static fn (Page $page): array => ['type' => 'document', 'id' => $page->getId()], $pages);

    try {
        Browser::actingAs($user)
            ->post('/admin/bundle/xliff/translation/xliff-export', [
                'body' => [
                    'id' => $id,
                    'data' => json_encode($data, JSON_THROW_ON_ERROR),
                    'source' => 'en',
                    'target' => 'de',
                ],
            ])
            ->assertSuccessful();

        return (string) file_get_contents(xliffFilePath($id));
    } finally {
        @unlink(xliffFilePath($id));
    }
}

function importPageTitleAs(User $user, Page $page, string $title): void
{
    $id = 'permissionimport';
    file_put_contents(xliffFilePath($id), sprintf(
        '<?xml version="1.0" encoding="UTF-8"?>'
        . '<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">'
        . '<file original="document-%d" source-language="en" target-language="de" datatype="html" tool="opendxp" category="document">'
        . '<header/><body><trans-unit id="settings~-~title"><source>x</source><target>%s</target></trans-unit></body>'
        . '</file></xliff>',
        $page->getId(),
        htmlspecialchars($title),
    ));

    try {
        Browser::actingAs($user)
            ->post('/admin/bundle/xliff/translation/xliff-import-element', [
                'body' => [
                    'id' => $id,
                    'step' => 0,
                ],
            ]);
    } finally {
        @unlink(xliffFilePath($id));
    }
}

function germanPage(string $title): Page
{
    $page = DocumentPageFactory::new()->create(['title' => $title]);
    $page->setProperty('language', 'text', 'de');
    $page->save();

    return $page;
}

function importLocalizedField(Concrete $object, string $name, string $content): void
{
    $attributeSet = (new AttributeSet(new TranslationItem('object', (string) $object->getId(), $object)))
        ->setSourceLanguage('en')
        ->setTargetLanguages(['de'])
        ->addAttribute(Attribute::TYPE_LOCALIZED_FIELD, $name, $content);

    (new DataObjectImporter())->import($attributeSet);
}

it('imports localized field of xliff file', function () {
    $object = TestFieldTypesFactory::new()->create();

    importLocalizedField($object, 'linput', 'Deutscher Text');

    expect(Elements::refresh($object))
        ->toCarryLocalizedField('linput', 'Deutscher Text', 'de');
});

it('ignores xliff attribute without localized field definition', function () {
    $object = TestFieldTypesFactory::new()->create();
    $key = $object->getKey();

    importLocalizedField($object, 'key', 'renamed');

    expect(Elements::refresh($object)->getKey())->toBe($key);
});

it('rejects xliff file id outside temp directory', function (string $method, string $url) {
    $admin = UserFactory::new()
        ->admin()
        ->create();

    Browser::actingAs($admin)
        ->request($method, sprintf('%s?id=%s', $url, rawurlencode('../escape')), [
            'body' => [
                'id' => '../escape',
            ],
        ])
        ->assertStatus(400);
})->with([
    'export' => ['POST', '/admin/bundle/xliff/translation/xliff-export'],
    'download' => ['GET', '/admin/bundle/xliff/translation/xliff-export-download'],
    'import' => ['POST', '/admin/bundle/xliff/translation/xliff-import-element'],
]);

it('exports only the documents the user may view', function () {
    $hidden = DocumentPageFactory::new()->create(['title' => 'hidden page title']);
    $visible = DocumentPageFactory::new()->create(['title' => 'visible page title']);
    $user = UserFactory::new()
        ->withPermissions('xliff_import_export', 'documents')
        ->withDocumentWorkspace($visible, 'list', 'view')
        ->create();

    expect(exportPagesAs($user, [$hidden, $visible]))
        ->toContain('visible page title')
        ->not->toContain('hidden page title');
});

it('exports every requested document for an administrator', function () {
    $page = DocumentPageFactory::new()->create(['title' => 'admin page title']);
    $admin = UserFactory::new()
        ->admin()
        ->create();

    expect(exportPagesAs($admin, [$page]))->toContain('admin page title');
});

it('does not import into a document the user may not save', function () {
    $page = germanPage('original title');
    $user = UserFactory::new()
        ->withPermissions('xliff_import_export', 'documents')
        ->withDocumentWorkspace($page, 'list', 'view')
        ->create();

    importPageTitleAs($user, $page, 'imported title');

    expect(Elements::refresh($page)->getTitle())->toBe('original title');
});

it('imports into a new version of a published document the user may not publish', function () {
    $page = germanPage('original title');
    $user = UserFactory::new()
        ->withPermissions('xliff_import_export', 'documents')
        ->withDocumentWorkspace($page, 'list', 'view', 'save')
        ->create();

    importPageTitleAs($user, $page, 'imported title');

    $page = Elements::refresh($page);

    expect($page->getTitle())->toBe('original title')
        ->and($page->getLatestVersion()->loadData()->getTitle())->toBe('imported title');
});

it('imports into a document the user may save and publish', function () {
    $page = germanPage('original title');
    $user = UserFactory::new()
        ->withPermissions('xliff_import_export', 'documents')
        ->withDocumentWorkspace($page, 'list', 'view', 'save', 'publish')
        ->create();

    importPageTitleAs($user, $page, 'imported title');

    expect(Elements::refresh($page)->getTitle())->toBe('imported title');
});
