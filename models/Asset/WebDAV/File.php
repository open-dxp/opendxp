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

namespace OpenDxp\Model\Asset\WebDAV;

use Exception;
use OpenDxp\File as FileHelper;
use OpenDxp\Model\Asset;
use OpenDxp\Model\Element;
use OpenDxp\Tool\Admin as AdminTool;
use Override;
use Sabre\DAV;

/**
 * @internal
 */
class File extends DAV\File
{
    public function __construct(private readonly Asset $asset)
    {
    }

    public function getAsset(): Asset
    {
        return $this->asset;
    }

    public function getName(): string
    {
        return $this->asset->getFilename();
    }

    /**
     * @param string $name
     *
     * @return $this
     *
     * @throws DAV\Exception\Forbidden
     * @throws Exception
     */
    public function setName($name): static
    {
        if ($this->asset->isAllowed('rename')) {
            $user = AdminTool::getCurrentUser();
            $this->asset->setUserModification($user->getId());

            $this->asset->setFilename(Element\Service::getValidKey($name, 'asset'));
            $this->asset->save();
        } else {
            throw new DAV\Exception\Forbidden();
        }

        return $this;
    }

    /**
     * @throws DAV\Exception\Forbidden
     * @throws Exception
     */
    public function delete(): void
    {
        if ($this->asset->isAllowed('delete')) {
            Asset\Service::loadAllFields($this->asset);
            $this->asset->delete();

            // add the asset to the delete history, this is used so come over problems with programs like photoshop
            // (delete, create instead of replace => move). for more details @see Asset\WebDAV\Tree::move()
            $log = Asset\WebDAV\Service::getDeleteLog();

            $this->asset->setInDumpState(true);
            $data = \OpenDxp\Tool\Serialize::serialize($this->asset);
            $log[$this->asset->getRealFullPath()] = [
                'id'        => $this->asset->getId(),
                'timestamp' => time(),
                'data'      => $data,
                'signature' => Asset\WebDAV\Service::getDeleteLogSignature($data),
            ];

            $this->asset->setInDumpState(false);

            Asset\WebDAV\Service::saveDeleteLog($log);
        } else {
            throw new DAV\Exception\Forbidden();
        }
    }

    public function getLastModified(): int
    {
        return $this->asset->getModificationDate();
    }

    /**
     * @param resource $data
     *
     * @throws DAV\Exception\Forbidden
     * @throws Exception
     */
    public function put($data)
    {
        if ($this->asset->isAllowed('publish')) {
            // read from resource -> default for SabreDAV
            $tmpFile = OPENDXP_SYSTEM_TEMP_DIRECTORY . '/asset-dav-tmp-file-' . uniqid();
            file_put_contents($tmpFile, $data);
            $file = fopen($tmpFile, 'r+', false, FileHelper::getContext());

            $user = AdminTool::getCurrentUser();
            $this->asset->setUserModification($user->getId());

            $this->asset->setStream($file);
            $this->asset->save();

            if (is_resource($file)) {
                fclose($file);
            }
            unlink($tmpFile);

            return null;
        }

        throw new DAV\Exception\Forbidden();
    }

    /**
     * @return resource|null
     *
     * @throws DAV\Exception\Forbidden
     */
    public function get()
    {
        if ($this->asset->isAllowed('view')) {
            return $this->asset->getStream();
        }

        throw new DAV\Exception\Forbidden();
    }

    /**
     * Get a hash of the file for an unique identifier
     */
    public function getETag(): string
    {
        return '"' . md5($this->asset->getRealFullPath() . $this->asset->getModificationDate()) . '"';
    }

    /**
     * Returns the mimetype of the asset
     */
    public function getContentType(): string
    {
        return $this->asset->getMimeType();
    }

    /**
     * Get size of file in bytes
     */
    #[Override]
    public function getSize(): int
    {
        return $this->asset->getFileSize();
    }
}
