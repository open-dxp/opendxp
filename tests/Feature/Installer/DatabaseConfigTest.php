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

namespace OpenDxp\Tests\Feature\Installer;

use OpenDxp\Bundle\InstallBundle\Installer;
use OpenDxp\Db;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->databaseConfigFile = OPENDXP_PROJECT_ROOT . '/config/local/database.yaml';
    $this->originalDatabaseConfig = is_file($this->databaseConfigFile)
        ? file_get_contents($this->databaseConfigFile)
        : null;
});

afterEach(function () {
    $filesystem = new Filesystem();

    if (null === $this->originalDatabaseConfig) {
        $filesystem->remove($this->databaseConfigFile);
    } else {
        $filesystem->dumpFile($this->databaseConfigFile, $this->originalDatabaseConfig);
    }
});

it('writes the server version together with the database connection', function () {
    $connection = Db::get()->getParams();
    $installer = new Installer(
        new NullLogger(),
        new EventDispatcher()
    );
    $installer->setRunInstallSteps(['write_database_config']);

    $errors = $installer->install([
        'admin_username' => 'admin',
        'admin_password' => 'admin',
        'mysql_host_socket' => $connection['host'],
        'mysql_port' => $connection['port'],
        'mysql_username' => $connection['user'],
        'mysql_password' => $connection['password'],
        'mysql_database' => $connection['dbname'],
        'mysql_ssl_cert_path' => '',
    ]);

    $config = Yaml::parseFile($this->databaseConfigFile);

    expect($errors)
        ->toBe([])
        ->and($config['doctrine']['dbal']['connections']['default']['server_version'])
        ->toBe(Db::get()->fetchOne('SELECT VERSION()'));
});
