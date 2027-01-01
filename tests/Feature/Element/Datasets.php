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
 * @copyright  Copyright (c) Pimcore GmbH (https://pimcore.com)
 * @copyright  Modification Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

use OpenDxp\Model\Asset;
use OpenDxp\Model\DataObject\AbstractObject;
use OpenDxp\Model\Document;
use OpenDxp\Test\Factory\AssetFolderFactory;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Factory\DataObjectFolderFactory;
use OpenDxp\Test\Factory\DocumentFolderFactory;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Tests\Factory\TestFieldTypesFactory;

dataset('elements', [
    'an asset' => [Asset::class, AssetImageFactory::class],
    'a document' => [Document::class, DocumentPageFactory::class],
    'an object' => [AbstractObject::class, TestFieldTypesFactory::class],
]);

dataset('elements with folders', [
    'an asset' => [AssetImageFactory::class, AssetFolderFactory::class],
    'a document' => [DocumentPageFactory::class, DocumentFolderFactory::class],
    'an object' => [TestFieldTypesFactory::class, DataObjectFolderFactory::class],
]);

dataset('element types', [
    'an asset' => [AssetImageFactory::class, 'asset'],
    'a document' => [DocumentPageFactory::class, 'document'],
    'an object' => [TestFieldTypesFactory::class, 'object'],
]);

dataset('elements to move', [
    'a document folder' => [DocumentFolderFactory::class, 'document'],
    'an object folder' => [DataObjectFolderFactory::class, 'object'],
    'an object' => [TestFieldTypesFactory::class, 'object'],
]);
