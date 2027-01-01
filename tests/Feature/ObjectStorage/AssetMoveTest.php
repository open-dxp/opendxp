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

namespace OpenDxp\Tests\Feature\ObjectStorage;

use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToMoveFile;
use OpenDxp;
use OpenDxp\Db;
use OpenDxp\Event\VersionEvents;
use OpenDxp\Model\Asset;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\AssetTextFactory;
use OpenDxp\TestFoundation\Concurrency;
use OpenDxp\Tool\Storage;
use RuntimeException;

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
    $exception = findException($this->folder->save(...));
    Db::get()->close();

    expect($exception)
        ->not->toBeNull()
        ->and($this->getAssetStorage()->getFiles())
        ->toContain('old/a.csv');
});

it('keeps every file of a folder when the database connection is lost while originals are deleted', function () {
    $files = [
        createFile($this->folder, 'a.csv'),
        createFile($this->folder, 'b.csv'),
    ];
    $connection = Db::get()->fetchOne('SELECT CONNECTION_ID()');
    $this->getAssetStorage()->onDelete(function () use ($connection) {
        $this->getAssetStorage()->onDelete(fn () => null);
        createConnection()->executeStatement(sprintf('KILL %d', $connection));
    });

    $this->folder->setFilename('new');
    $exception = findException($this->folder->save(...));
    Db::get()->close();

    $paths = Db::get()->fetchFirstColumn(
        'SELECT SUBSTRING(CONCAT(path, filename), 2) FROM assets WHERE id IN (?, ?)',
        array_map(fn (Asset $file) => $file->getId(), $files),
    );
    expect($exception)
        ->toBeNull()
        ->and($paths)
        ->toHaveCount(2)
        ->and($this->getAssetStorage()->getFiles())
        ->toContain(...$paths);
});

it('keeps the files of a new folder at the old path while the originals are deleted', function () {
    $folder = AssetFolderFactory::new()
        ->withParent($this->folder)
        ->create(['filename' => 'images']);
    createFile($folder, 'a.csv');
    createFile($folder, 'b.csv');
    $this->getAssetStorage()->onDelete(function () {
        $this->getAssetStorage()->onDelete(fn () => null);
        $newFolder = AssetFolderFactory::new()
            ->withParent($this->folder)
            ->create(['filename' => 'images']);
        createFile($newFolder, 'b.csv');
    });

    $folder->setFilename('photos')->save();

    expect($this->getAssetStorage()->getFiles())
        ->toBe([
            'old/images/b.csv',
            'old/photos/a.csv',
            'old/photos/b.csv',
        ]);
});

it('locks the old path while an original is deleted', function () {
    createFile($this->folder, 'a.csv');
    $exception = null;
    $this->getAssetStorage()->onDelete(function () use (&$exception) {
        $request = createConnection();
        $request->executeStatement('SET innodb_lock_wait_timeout = 1');
        $exception = findException(fn () => $request->insert('assets', [
            'parentId' => 1,
            'type' => 'folder',
            'path' => '/',
            'filename' => 'old',
        ]));
    });

    $this->folder->setFilename('new')->save();

    expect($exception)->toBe(LockWaitTimeoutException::class);
});

it('saves a file at the new path when its folder moves at the same time', function () {
    $file = createFile($this->folder, 'a.csv');
    $folderId = $this->folder->getId();

    [, $exception] = Concurrency::run(
        static function () use ($folderId): void {
            $db = Db::get();
            $db->beginTransaction();
            $db->update('assets', ['filename' => 'new'], ['id' => $folderId]);
            $db->update('assets', ['path' => '/new/'], ['parentId' => $folderId]);
            // The other process waits for the lock by then.
            sleep(1);
            $db->commit();
        },
        static function () use ($file, $folderId): ?string {
            $db = createConnection();
            $deadline = microtime(true) + 10;
            while (!isRowLocked($db, 'assets', $folderId) && microtime(true) < $deadline) {
                usleep(10_000);
            }

            return findException($file->setCustomSetting('processed', true)->save(...));
        },
    );

    expect($exception)
        ->toBeNull()
        ->and($file->getDao()->getCurrentFullPath())
        ->toBe('/new/a.csv');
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

it('keeps the thumbnails of a folder in place when its files cannot be copied', function () {
    $thumbnail = createThumbnail(createFile($this->folder, 'a.csv'));
    $this->getAssetStorage()->failToCopy('old/a.csv');

    findException($this->folder->setFilename('new')->save(...));

    expect($this->getThumbnailStorage()->getFiles())->toBe([$thumbnail]);
});

it('keeps the thumbnails of a file in place when the file cannot be moved', function () {
    $target = AssetFolderFactory::createOne(['filename' => 'new']);
    $file = createFile($this->folder, 'a.csv');
    $thumbnail = createThumbnail($file);
    $this->getAssetStorage()->failToCopy('old/a.csv');

    findException($file->setParentId($target->getId())->save(...));

    expect($this->getThumbnailStorage()->getFiles())->toBe([$thumbnail]);
});

it('keeps the thumbnails of a folder when the database connection is lost while they are copied', function () {
    $thumbnail = createThumbnail(createFile($this->folder, 'a.csv'));
    $connection = Db::get()->fetchOne('SELECT CONNECTION_ID()');
    $this->getThumbnailStorage()->onCopy(function () use ($connection) {
        createConnection()->executeStatement(sprintf('KILL %d', $connection));
    });

    $this->folder->setFilename('new');
    $exception = findException($this->folder->save(...));
    Db::get()->close();

    expect($exception)
        ->not->toBeNull()
        ->and($this->getThumbnailStorage()->getFiles())
        ->toContain($thumbnail);
});

it('keeps a file when the save fails after the move', function (?string $data) {
    $target = AssetFolderFactory::createOne(['filename' => 'new']);
    $file = createFile($this->folder, 'a.csv');
    $thumbnail = createThumbnail($file);
    if ($data !== null) {
        $file->setData($data);
    }
    OpenDxp::getEventDispatcher()->addListener(
        VersionEvents::PRE_SAVE,
        fn () => throw new RuntimeException('The version is refused.'),
    );

    $exception = findException($file->setParentId($target->getId())->save(...));

    expect($exception)
        ->toBe(RuntimeException::class)
        ->and($this->getAssetStorage()->getFiles())
        ->toBe(['old/a.csv'])
        ->and($this->getThumbnailStorage()->getFiles())
        ->toBe([$thumbnail]);
})->with([
    'with the same data' => [null],
    'with new data' => ['new'],
]);

it('keeps a file when the database connection is lost while it moves', function () {
    $file = createFile($this->folder, 'a.csv');
    $connection = Db::get()->fetchOne('SELECT CONNECTION_ID()');
    $this->getAssetStorage()->onCopy(function () use ($connection) {
        $this->getAssetStorage()->onCopy(fn () => null);
        createConnection()->executeStatement(sprintf('KILL %d', $connection));
    });

    $file->setFilename('b.csv');
    $exception = findException($file->save(...));
    Db::get()->close();

    expect($exception)
        ->not->toBeNull()
        ->and($this->getAssetStorage()->getFiles())
        ->toBe(['old/a.csv']);
});

it('replaces a file that gets new data and a new name', function () {
    $file = createFile($this->folder, 'a.csv');

    $file->setData('new')
        ->setFilename('b.csv')
        ->save();

    expect($this->getAssetStorage()->getFiles())
        ->toBe(['old/b.csv'])
        ->and(Storage::get('asset')->read('old/b.csv'))
        ->toBe('new');
});

it('clears the thumbnails of a renamed file', function () {
    $file = createFile($this->folder, 'a.csv');
    createThumbnail($file);

    $file->setFilename('b.csv')->save();

    expect($this->getThumbnailStorage()->getFiles())
        ->toBe([])
        ->and($file->getDao()->getCachedThumbnailModificationDate('preview', 'preview.png'))
        ->toBeNull();
});

it('keeps the thumbnails of a file that cannot be renamed', function () {
    $file = createFile($this->folder, 'a.csv');
    $thumbnail = createThumbnail($file);
    $this->getAssetStorage()->failToCopy('old/a.csv');

    findException($file->setFilename('b.csv')->save(...));

    expect($this->getThumbnailStorage()->getFiles())->toBe([$thumbnail]);
});

it('moves local thumbnails back when the files of a folder cannot be copied', function () {
    $this->getThumbnailStorage()->allowMovingDirectories();
    $thumbnail = createThumbnail(createFile($this->folder, 'a.csv'));
    $this->getAssetStorage()->failToCopy('old/a.csv');

    findException($this->folder->setFilename('new')->save(...));

    expect($this->getThumbnailStorage()->getFiles())->toBe([$thumbnail]);
});

it('keeps the file of another request at the new path when a save fails', function () {
    $file = createFile($this->folder, 'a.csv');
    $connection = Db::get()->fetchOne('SELECT CONNECTION_ID()');
    $this->getAssetStorage()->onDelete(function () use ($connection) {
        $this->getAssetStorage()->onDelete(fn () => null);
        $request = createConnection();
        $request->executeStatement(sprintf('KILL %d', $connection));
        $request->insert('assets', [
            'parentId' => $this->folder->getId(),
            'type' => 'text',
            'path' => '/old/',
            'filename' => 'b.csv',
        ]);
        Storage::get('asset')->write('old/b.csv', 'upload');
    });

    $file->setFilename('b.csv');
    $exception = findException($file->save(...));
    Db::get()->close();

    expect($exception)
        ->not->toBeNull()
        ->and($this->getAssetStorage()->getFiles())
        ->toContain('old/b.csv')
        ->and(Storage::get('asset')->read('old/b.csv'))
        ->toBe('upload');
});

it('moves a file when the save restarts after a deadlock', function (?string $data) {
    createDeadlockRows();
    $id = createFile($this->folder, 'a.csv')->getId();
    $storage = $this->getAssetStorage();

    $outcome = runIntoDeadlock(static function () use ($id, $data, $storage): array {
        OpenDxp::getContainer()->set('test.asset_storage_adapter', $storage);
        $file = Asset::getById($id)->setFilename('b.csv');
        if ($data !== null) {
            $file->setData($data);
        }
        $isFirst = true;
        OpenDxp::getEventDispatcher()->addListener(VersionEvents::PRE_SAVE, function () use (&$isFirst) {
            if ($isFirst) {
                $isFirst = false;
                writeIntoDeadlock();
            }
        });

        return [
            findException($file->save(...)),
            $storage->getFiles(),
        ];
    });

    expect($outcome)->toBe([
        null,
        ['old/b.csv'],
    ]);
})->with([
    'with the same data' => [null],
    'with new data' => ['new'],
]);

it('leaves the folder unlocked while a file in it is saved', function () {
    $file = createFile($this->folder, 'a.csv');
    $isLocked = null;
    OpenDxp::getEventDispatcher()->addListener(VersionEvents::PRE_SAVE, function () use (&$isLocked) {
        $isLocked = isRowLocked(createConnection(), 'assets', $this->folder->getId());
    });

    $file->setFilename('b.csv')->save();

    expect($isLocked)->toBeFalse();
});

it('clears the thumbnails of a file that moves with new data', function () {
    $target = AssetFolderFactory::createOne(['filename' => 'new']);
    $file = createFile($this->folder, 'a.csv');
    createThumbnail($file);

    $file->setData('new')
        ->setParentId($target->getId())
        ->save();

    expect($this->getThumbnailStorage()->getFiles())->toBe([]);
});
