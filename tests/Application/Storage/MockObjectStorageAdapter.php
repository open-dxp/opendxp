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

namespace OpenDxp\Tests\Application\Storage;

use Closure;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;

/**
 * Keeps files under flat keys like league/flysystem-aws-s3-v3. A directory is a prefix or an empty key with a slash.
 */
final class MockObjectStorageAdapter implements FilesystemAdapter
{
    /** @var array<string, string> */
    private array $contents = [];

    /** @var list<string> */
    private array $uncopyablePaths = [];

    /** @var list<string> */
    private array $undeletablePaths = [];

    private bool $canMoveDirectories = false;

    private ?Closure $copyListener = null;

    private ?Closure $deleteListener = null;

    /**
     * @param Closure(): void $listener
     */
    public function onCopy(Closure $listener): void
    {
        $this->copyListener = $listener;
    }

    /**
     * @param Closure(): void $listener
     */
    public function onDelete(Closure $listener): void
    {
        $this->deleteListener = $listener;
    }

    /**
     * Moves directories like a local storage.
     */
    public function allowMovingDirectories(): void
    {
        $this->canMoveDirectories = true;
    }

    public function failToCopy(string ...$paths): void
    {
        $this->uncopyablePaths = $paths;
    }

    public function failToDelete(string ...$paths): void
    {
        $this->undeletablePaths = $paths;
    }

    /**
     * @return list<string>
     */
    public function getFiles(): array
    {
        $files = array_filter(
            array_map(strval(...), array_keys($this->contents)),
            fn (string $key) => !str_ends_with($key, '/'),
        );
        sort($files);

        return $files;
    }

    public function fileExists(string $path): bool
    {
        return isset($this->contents[$path]);
    }

    public function directoryExists(string $path): bool
    {
        return $this->getKeysBelow($path) !== [];
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->contents[$path] = $contents;
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->contents[$path] = stream_get_contents($contents);
    }

    public function read(string $path): string
    {
        return $this->contents[$path] ?? throw UnableToReadFile::fromLocation($path);
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        if (in_array($path, $this->undeletablePaths, true)) {
            throw UnableToDeleteFile::atLocation($path);
        }

        unset($this->contents[$path]);

        if ($this->deleteListener) {
            ($this->deleteListener)();
        }
    }

    public function deleteDirectory(string $path): void
    {
        foreach ($this->getKeysBelow($path) as $key) {
            unset($this->contents[$key]);
        }
    }

    public function createDirectory(string $path, Config $config): void
    {
        $this->contents[$path . '/'] = '';
    }

    public function setVisibility(string $path, string $visibility): void
    {
    }

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, visibility: 'private');
    }

    public function mimeType(string $path): FileAttributes
    {
        return new FileAttributes($path, mimeType: 'text/plain');
    }

    public function lastModified(string $path): FileAttributes
    {
        return new FileAttributes($path, lastModified: time());
    }

    public function fileSize(string $path): FileAttributes
    {
        return new FileAttributes($path, strlen($this->read($path)));
    }

    public function listContents(string $path, bool $deep): iterable
    {
        foreach ($this->getKeysBelow($path) as $key) {
            if ($key === $path . '/') {
                continue;
            }

            yield str_ends_with($key, '/') ? new DirectoryAttributes(rtrim($key, '/')) : new FileAttributes($key);
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        if ($this->canMoveDirectories && $this->directoryExists($source)) {
            foreach ($this->getKeysBelow($source) as $key) {
                $this->contents[$destination . substr($key, strlen($source))] = $this->contents[$key];
                unset($this->contents[$key]);
            }

            return;
        }

        try {
            $this->copy($source, $destination, $config);
        } catch (UnableToCopyFile $exception) {
            throw UnableToMoveFile::fromLocationTo($source, $destination, $exception);
        }

        $this->delete($source);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        if (!$this->fileExists($source) || in_array($source, $this->uncopyablePaths, true)) {
            throw UnableToCopyFile::fromLocationTo($source, $destination);
        }

        $this->contents[$destination] = $this->contents[$source];

        if ($this->copyListener) {
            ($this->copyListener)();
        }
    }

    /**
     * @return list<string>
     */
    private function getKeysBelow(string $path): array
    {
        return array_values(array_filter(
            array_map(strval(...), array_keys($this->contents)),
            fn (string $key) => str_starts_with($key, $path . '/'),
        ));
    }
}
