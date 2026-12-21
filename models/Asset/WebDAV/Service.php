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

use OpenDxp;
use OpenDxp\Db;
use OpenDxp\Model\Asset;
use OpenDxp\Tool\Serialize;
use PDO;
use Sabre\DAV;
use Symfony\Component\Filesystem\Filesystem;

/**
 * @internal
 */
class Service
{
    public static function createServer(string $baseUri): DAV\Server
    {
        $server = new DAV\Server(new Tree(new Folder(Asset::getById(1))));
        $server->setBaseUri($baseUri);

        /** @var PDO $pdo */
        $pdo = Db::get()->getNativeConnection();
        $lockBackend = new DAV\Locks\Backend\PDO($pdo);
        $lockBackend->tableName = 'webdav_locks';

        $server->addPlugin(new DAV\Locks\Plugin($lockBackend));
        $server->addPlugin(new DAV\Browser\Plugin());
        $server->on('beforeLock', static function (string $uri) use ($server): void {
            $node = $server->tree->getNodeForPath($uri);

            if (($node instanceof File || $node instanceof Folder) && !$node->getAsset()->isAllowed('publish')) {
                throw new DAV\Exception\Forbidden('Missing "publish" permission');
            }
        });

        return $server;
    }

    public static function getDeleteLogFile(): string
    {
        return OPENDXP_SYSTEM_TEMP_DIRECTORY . '/webdav-delete.dat';
    }

    public static function getDeleteLog(): array
    {
        if (!file_exists(self::getDeleteLogFile())) {
            return [];
        }

        $log = Serialize::unserialize(
            file_get_contents(self::getDeleteLogFile()),
            ['allowed_classes' => false]
        );

        if (!is_array($log)) {
            return [];
        }

        $cutoff = time() - 30;

        return array_filter($log, static fn (array $data) => $data['timestamp'] > $cutoff);
    }

    public static function saveDeleteLog(array $log): void
    {
        $cutoff = time() - 30;
        $log = array_filter($log, static fn (array $data) => $data['timestamp'] > $cutoff);

        $filesystem = new Filesystem();
        $filesystem->dumpFile(self::getDeleteLogFile(), Serialize::serialize($log));
    }

    public static function getDeleteLogSignature(string $data): string
    {
        return hash_hmac('sha256', $data, OpenDxp::getContainer()->getParameter('kernel.secret'));
    }

    /**
     * Restores the asset of a delete log entry. It returns null unless the signature belongs to the data.
     *
     * The data holds the whole asset, so its classes depend on the project. The signature proves
     * that File::delete() wrote the data.
     */
    public static function restoreDeletedAsset(string $data, string $signature): ?Asset
    {
        if (!hash_equals(self::getDeleteLogSignature($data), $signature)) {
            return null;
        }

        $asset = Serialize::unserialize($data, ['allowed_classes' => true]);

        return $asset instanceof Asset ? $asset : null;
    }
}
