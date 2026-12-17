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

namespace OpenDxp\Bundle\CoreBundle\Command;

use OpenDxp\Console\AbstractCommand;
use OpenDxp\Model\User;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @internal
 */
#[AsCommand(
    name:'opendxp:user:reset-2fa',
    description: 'Reset a user\'s two-factor authentication',
    aliases: ['reset-2fa']
)]
class ResetTwoFactorAuthenticationCommand extends AbstractCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument(
                'user',
                InputArgument::REQUIRED,
                'Username or ID of user'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $userArgument = $input->getArgument('user');

        if (is_numeric($userArgument)) {
            $user = User::getById((int) $userArgument);
        } else {
            $user = User::getByName($userArgument);
        }

        if (!$user) {
            $this->writeError('User with name/ID ' . $userArgument . ' could not be found. Exiting');

            return 1;
        }

        $user->setTwoFactorAuthentication('enabled', false);
        $user->setTwoFactorAuthentication('secret', '');
        $user->save();

        $this->output->writeln('Two-factor authentication for user ' . $user->getName() . ' reset successfully.');

        return 0;
    }
}
