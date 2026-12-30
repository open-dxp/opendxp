<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Feature\ObjectStorage;

use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToMoveFile;
use OpenDxp\Db;
use OpenDxp\Model\Asset;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\AssetTextFactory;
use OpenDxp\Tool\Storage;

function createFile(Asset $folder, string $filename): Asset
{
    return AssetTextFactory::new()
        ->withParent($folder)
        ->create(['filename' => $filename]);
}

function createThumbnail(Asset $asset): string
{
    $path = ltrim(sprintf('%s%d/preview.png', $asset->getRealPath(), $asset->getId()), '/');
    Storage::get('thumbnail')->write($path, 'png');
    $asset->getDao()->addToThumbnailCache('preview', 'preview.png', 3, 1, 1);
    // A page that shows the thumbnail keeps the entry in memory.
    $asset->getDao()->getCachedThumbnailModificationDate('preview', 'preview.png');

    return $path;
}

beforeEach(function () {
    $this->folder = AssetFolderFactory::createOne(['filename' => 'old']);
});

it('moves every file of a folder and its subfolders', function () {
    $subfolder = AssetFolderFactory::new()
        ->withParent($this->folder)
        ->create(['filename' => 'old']);
    createFile($this->folder, 'a.csv');
    createFile($subfolder, 'b.csv');

    $this->folder->setFilename('new')->save();

    expect($this->getAssetStorage()->getFiles())
        ->toBe([
            'new/a.csv',
            'new/old/b.csv',
        ]);
});

it('keeps every file in place when one file of a folder cannot be copied', function () {
    createFile($this->folder, 'a.csv');
    createFile($this->folder, 'b.csv');
    $this->getAssetStorage()->failToCopy('old/b.csv');

    expect(fn () => $this->folder->setFilename('new')->save())
        ->toThrow(UnableToCopyFile::class)
        ->and($this->getAssetStorage()->getFiles())
        ->toBe([
            'old/a.csv',
            'old/b.csv',
        ]);
});

it('deletes the other copies when one copy cannot be deleted', function () {
    createFile($this->folder, 'a.csv');
    createFile($this->folder, 'b.csv');
    createFile($this->folder, 'c.csv');
    $this->getAssetStorage()->failToCopy('old/c.csv');
    $this->getAssetStorage()->failToDelete('new/a.csv');

    expect(fn () => $this->folder->setFilename('new')->save())
        ->toThrow(UnableToCopyFile::class)
        ->and($this->getAssetStorage()->getFiles())
        ->toBe([
            'new/a.csv',
            'old/a.csv',
            'old/b.csv',
            'old/c.csv',
        ]);
});

it('moves a folder when an old file cannot be deleted', function () {
    $file = createFile($this->folder, 'a.csv');
    $this->getAssetStorage()->failToDelete('old/a.csv');

    $this->folder->setFilename('new')->save();

    expect($file->getDao()->getCurrentFullPath())
        ->toBe('/new/a.csv')
        ->and($this->getAssetStorage()->getFiles())
        ->toContain('new/a.csv');
});

it('keeps the files of a folder when the database connection is lost while they are copied', function () {
    createFile($this->folder, 'a.csv');
    $connection = Db::get()->fetchOne('SELECT CONNECTION_ID()');
    $this->getAssetStorage()->onCopy(function () use ($connection) {
        createConnection()->executeStatement(sprintf('KILL %d', $connection));
    });

    $this->folder->setFilename('new');
    findException($this->folder->save(...));

    expect($this->getAssetStorage()->getFiles())->toContain('old/a.csv');
});

it('keeps a file that another request writes into the folder while it moves', function () {
    createFile($this->folder, 'a.csv');
    $this->getAssetStorage()->onCopy(function () {
        Storage::get('asset')->write('old/restored.csv', 'csv');
    });

    $this->folder->setFilename('new')->save();

    expect($this->getAssetStorage()->getFiles())
        ->toBe([
            'new/a.csv',
            'old/restored.csv',
        ]);
});

it('moves the files and thumbnails of a new folder', function () {
    $folder = new Asset();
    $folder->setParentId(1)
        ->setFilename('uploads')
        ->setType('folder')
        ->save();
    $file = createFile($folder, 'a.csv');
    createThumbnail($file);

    $folder->setFilename('new')->save();

    $thumbnail = sprintf('new/%d/preview.png', $file->getId());
    expect($this->getAssetStorage()->getFiles())
        ->toBe(['new/a.csv'])
        ->and($this->getThumbnailStorage()->getFiles())
        ->toBe([$thumbnail]);
});

it('refuses to move a file that stays in the storage', function () {
    $file = createFile($this->folder, 'a.csv');
    $this->getAssetStorage()->failToCopy('old/a.csv');

    expect(fn () => $file->setFilename('b.csv')->save())
        ->toThrow(UnableToMoveFile::class)
        ->and($file->getDao()->getCurrentFullPath())
        ->toBe('/old/a.csv');
});

it('moves an asset without a file in the storage', function () {
    $file = createFile($this->folder, 'a.csv');
    Storage::get('asset')->delete('old/a.csv');

    $file->setFilename('b.csv')->save();

    expect($file->getDao()->getCurrentFullPath())->toBe('/old/b.csv');
});

it('moves the thumbnails of a file', function (string $source) {
    $target = AssetFolderFactory::createOne(['filename' => 'new']);
    $file = createFile(Asset::getByPath($source), 'a.csv');
    createThumbnail($file);

    $file->setParentId($target->getId())->save();

    $thumbnail = sprintf('new/%d/preview.png', $file->getId());
    expect($this->getThumbnailStorage()->getFiles())->toBe([$thumbnail]);
})->with([
    'from the root folder' => ['/'],
    'from another folder' => ['/old'],
]);

it('moves the thumbnails of a folder', function () {
    $file = createFile($this->folder, 'a.csv');
    createThumbnail($file);

    $this->folder->setFilename('new')->save();

    $thumbnail = sprintf('new/%d/preview.png', $file->getId());
    expect($this->getThumbnailStorage()->getFiles())->toBe([$thumbnail]);
});

it('forgets the thumbnails of a folder that cannot be copied', function () {
    $file = createFile($this->folder, 'a.csv');
    $this->getThumbnailStorage()->failToCopy(createThumbnail($file));

    $this->folder->setFilename('new')->save();

    expect($this->getAssetStorage()->getFiles())
        ->toBe(['new/a.csv'])
        ->and($file->getDao()->getCachedThumbnailModificationDate('preview', 'preview.png'))
        ->toBeNull();
});

it('keeps the thumbnails of a folder with a similar name', function () {
    $sibling = AssetFolderFactory::createOne(['filename' => 'newx']);
    $kept = createFile($sibling, 'a.csv');
    createThumbnail($kept);
    $file = createFile($this->folder, 'a.csv');
    $this->getThumbnailStorage()->failToCopy(createThumbnail($file));

    $this->folder->setFilename('new_')->save();

    expect($kept->getDao()->getCachedThumbnailModificationDate('preview', 'preview.png'))->not->toBeNull();
});

it('forgets the thumbnails of a file that cannot be copied', function () {
    $target = AssetFolderFactory::createOne(['filename' => 'new']);
    $file = createFile($this->folder, 'a.csv');
    $this->getThumbnailStorage()->failToCopy(createThumbnail($file));

    $file->setParentId($target->getId())->save();

    expect($file->getDao()->getCachedThumbnailModificationDate('preview', 'preview.png'))->toBeNull();
});
