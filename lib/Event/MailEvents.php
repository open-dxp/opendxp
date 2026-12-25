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

namespace OpenDxp\Event;

final class MailEvents
{
    /**
     * Arguments:
     *  - mailer | \OpenDxp\Mail\Mailer | contains the mailer object. Modify (or unset) this parameter if you want to implement a custom mail sending method
     *
     * A listener that unsets the mailer sends the mail itself and has to respect the email blocklist, see
     * \OpenDxp\Mail::isOnBlocklist().
     *
     * @Event("OpenDxp\Event\Model\MailEvent")
     */
    public const string PRE_SEND = 'opendxp.mail.preSend';

    public const string PRE_LOG = 'opendxp.mail.preLog';
}
