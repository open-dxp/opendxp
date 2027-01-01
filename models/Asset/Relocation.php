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

namespace OpenDxp\Model\Asset;

use Closure;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\StorageAttributes;
use League\Flysystem\UnableToMoveFile;
use OpenDxp\Logger;
use OpenDxp\Tool\Storage;

/**
 * Moves the files of an asset. The move can be reverted until the originals are deleted.
 *
 * @internal
 */
final class Relocation
{
    /** @var array<string, array<string, string>> */
    private array $movedPaths = [];

    /** @var array<string, array<string, string>> */
    private array $copiedPaths = [];

    /**
     * @throws FilesystemException
     */
    public function moveFile(string $storageName, string $oldPath, string $newPath): void
    {
        $storage = Storage::get($storageName);

        try {
            $storage->move($oldPath, $newPath);
            $this->movedPaths[$storageName][$oldPath] = $newPath;
        } catch (UnableToMoveFile $exception) {
            // An asset can lack its file, and a restarted transaction has already moved it.
            if ($storage->fileExists($oldPath)) {
                throw $exception;
            }
        }
    }

    /**
     * @throws FilesystemException
     */
    public function moveDirectory(string $storageName, string $oldPath, string $newPath): void
    {
        $storage = Storage::get($storageName);

        try {
            $storage->move($oldPath, $newPath);
            $this->movedPaths[$storageName][$oldPath] = $newPath;
        } catch (UnableToMoveFile) {
            // Object storages such as S3 have no directories to move.
            $this->copyDirectory($storageName, $oldPath, $newPath);
        }
    }

    /**
     * Registers a file whose new content is already written to the new path.
     *
     * @throws FilesystemException
     */
    public function replaceFile(string $storageName, string $oldPath, string $newPath): void
    {
        if (Storage::get($storageName)->fileExists($oldPath)) {
            $this->copiedPaths[$storageName][$oldPath] = $newPath;
        }
    }

    public function isEmpty(): bool
    {
        return $this->movedPaths === [] && $this->copiedPaths === [];
    }

    /**
     * Moves files back and deletes copies one by one.
     *
     * @param Closure(Closure(): void): bool $runWhenPathIsFree
     */
    public function revert(Closure $runWhenPathIsFree): void
    {
        foreach ($this->movedPaths as $storageName => $paths) {
            foreach ($paths as $oldPath => $newPath) {
                if (!$runWhenPathIsFree(fn () => $this->moveBack($storageName, $oldPath, $newPath))) {
                    return;
                }
            }
        }

        foreach ($this->copiedPaths as $storageName => $paths) {
            foreach ($paths as $copy) {
                if (!$runWhenPathIsFree(fn () => $this->deleteFiles(Storage::get($storageName), [$copy]))) {
                    return;
                }
            }
        }
    }

    /**
     * Deletes the originals of the copies one by one.
     *
     * @param Closure(Closure(): void): bool $runWhenPathIsFree
     */
    public function deleteOriginals(Closure $runWhenPathIsFree): void
    {
        foreach ($this->copiedPaths as $storageName => $paths) {
            foreach (array_keys($paths) as $original) {
                if (!$runWhenPathIsFree(fn () => $this->deleteFiles(Storage::get($storageName), [$original]))) {
                    return;
                }
            }
        }
    }

    private function moveBack(string $storageName, string $oldPath, string $newPath): void
    {
        try {
            Storage::get($storageName)->move($newPath, $oldPath);
        } catch (FilesystemException $exception) {
            Logger::error(sprintf(
                'Unable to move %s back to %s: %s',
                $newPath,
                $oldPath,
                $exception->getMessage(),
            ));
        }
    }

    /**
     * @throws FilesystemException
     */
    private function copyDirectory(string $storageName, string $oldPath, string $newPath): void
    {
        $storage = Storage::get($storageName);
        $files = $storage->listContents($oldPath, FilesystemOperator::LIST_DEEP)
            ->filter(fn (StorageAttributes $attributes) => $attributes->isFile());
        $copies = [];

        try {
            foreach ($files as $file) {
                $original = '/' . $file->path();
                $copies[$original] = $newPath . substr($original, strlen($oldPath));
                $storage->copy($original, $copies[$original]);
            }
        } catch (FilesystemException $exception) {
            $this->deleteFiles($storage, array_values($copies));

            throw $exception;
        }

        $this->copiedPaths[$storageName] = $copies + ($this->copiedPaths[$storageName] ?? []);
    }

    /**
     * @param list<string> $paths
     */
    private function deleteFiles(FilesystemOperator $storage, array $paths): void
    {
        foreach ($paths as $path) {
            try {
                $storage->delete($path);
            } catch (FilesystemException $exception) {
                Logger::error(sprintf('Unable to delete %s: %s', $path, $exception->getMessage()));
            }
        }
    }
}
