<?php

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

namespace OpenDxp\Bundle\CoreBundle\Controller;

use Exception;
use OpenDxp\Logger;
use OpenDxp\Model\Asset\WebDAV\Service;
use OpenDxp\Tool\Admin;
use OpenDxp\Tool\Authentication;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * @internal
 */
class WebDavController extends AbstractController
{
    public function webdavAction(): void
    {
        // A project firewall without OpenDXP's user checker lets inactive users in.
        if (!Authentication::isValidUser(Admin::getCurrentUser())) {
            throw new UnauthorizedHttpException('Basic realm="Secured Area"');
        }

        try {
            Service::createServer($this->generateUrl('opendxp_webdav', ['path' => '/']))->start();
        } catch (Exception $e) {
            Logger::error((string)$e);
        }

        exit;
    }
}
