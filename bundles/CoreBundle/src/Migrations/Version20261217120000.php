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

namespace OpenDxp\Bundle\CoreBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217120000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        if (
            !$schema->hasTable('redirects') ||
            $schema->getTable('redirects')->hasColumn('includeSubdomains')
        ) {
            return;
        }

        $this->addSql(
            'ALTER TABLE `redirects` ADD `includeSubdomains` TINYINT(1) NOT NULL DEFAULT 0 AFTER `passThroughPath`'
        );
    }

    public function down(Schema $schema): void
    {
    }
}
