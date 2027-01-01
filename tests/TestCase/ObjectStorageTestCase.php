<?php

declare(strict_types=1);

namespace OpenDxp\Tests\TestCase;

use OpenDxp\TestFoundation\Container;
use OpenDxp\TestFoundation\WithoutRollbackTestCase;
use OpenDxp\Tests\Application\Storage\MockObjectStorageAdapter;
use Symfony\Component\HttpKernel\KernelInterface;

// A test that loses its database connection loses the transaction of the rollback with it.
abstract class ObjectStorageTestCase extends WithoutRollbackTestCase
{
    /**
     * @param array<string, mixed> $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return parent::createKernel(['environment' => 'object_storage'] + $options);
    }

    protected function getAssetStorage(): MockObjectStorageAdapter
    {
        return Container::get('test.asset_storage_adapter');
    }

    protected function getThumbnailStorage(): MockObjectStorageAdapter
    {
        return Container::get('test.thumbnail_storage_adapter');
    }
}
