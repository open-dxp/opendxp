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

namespace OpenDxp\Tests\Feature\CustomReports;

use OpenDxp\Db;
use OpenDxp\Test\Factory\CustomReportFactory;
use OpenDxp\Test\Factory\UserFactory;
use OpenDxp\TestFoundation\Browser;

function countStoredRows(string $id): int
{
    return (int) Db::get()->fetchOne('SELECT COUNT(*) FROM tmp_store WHERE id = ?', [$id]);
}

function getColumnConfig(string $reportName, string $sql): array
{
    $configurator = UserFactory::new()->withPermissions('reports_config')->create();

    $browser = Browser::actingAs($configurator)
        ->post('/admin/bundle/customreports/custom-report/column-config', [
            'body' => [
                'name' => $reportName,
                'configuration' => json_encode([['type' => 'sql', 'sql' => $sql]], JSON_THROW_ON_ERROR),
            ],
        ]);

    return json_decode($browser->content(), true, flags: JSON_THROW_ON_ERROR);
}

beforeEach(function () {
    $this->report = CustomReportFactory::new()
        ->withSqlDataSource("SELECT 'Ada' AS person UNION SELECT 'Grace'", ['person'])
        ->create();
});

it('reads the columns of a select', function () {
    expect(getColumnConfig($this->report->getName(), "SELECT 'Ada' AS person, 1 AS place"))
        ->toMatchArray(['success' => true, 'columns' => ['person', 'place']]);
});

it('runs no further statement when it reads the columns', function () {
    getColumnConfig(
        $this->report->getName(),
        "SELECT 1 AS a) AS s; INSERT INTO tmp_store (id) VALUES ('report-sql-columns'); SELECT * FROM (SELECT 1 AS a",
    );

    expect(countStoredRows('report-sql-columns'))->toBe(0);
});

it('runs no further statement when it reads the data', function () {
    $report = CustomReportFactory::new()
        ->withSqlDataSource(
            "SELECT 1 AS a) AS s; INSERT INTO tmp_store (id) VALUES ('report-sql-data'); SELECT * FROM (SELECT 1 AS a",
            ['a'],
        )
        ->create();
    $reader = UserFactory::new()->withPermissions('reports')->create();

    Browser::actingAs($reader)
        ->post('/admin/bundle/customreports/custom-report/data', [
            'body' => ['name' => $report->getName()],
        ]);

    expect(countStoredRows('report-sql-data'))->toBe(0);
});

it('runs no further statement when it lists the options of a drill-down filter', function () {
    $report = CustomReportFactory::new()
        ->withSqlDataSource(
            "SELECT 1 AS a) AS s; INSERT INTO tmp_store (id) VALUES ('report-options'); SELECT * FROM (SELECT 1 AS a",
            ['a'],
        )
        ->create();
    $reader = UserFactory::new()->withPermissions('reports')->create();

    Browser::actingAs($reader)
        ->post('/admin/bundle/customreports/custom-report/drill-down-options', [
            'body' => [
                'name' => $report->getName(),
                'field' => 'a',
            ],
        ]);

    expect(countStoredRows('report-options'))->toBe(0);
});

it('refuses a query that writes a file', function () {
    expect(getColumnConfig($this->report->getName(), "SELECT 1 AS a) AS s INTO OUTFILE '/tmp/opendxp-report' #"))
        ->toMatchArray([
            'success' => false,
            'errorMessage' => "Only 'SELECT' statements are allowed! You've used 'OUTFILE'",
        ]);
});

it('refuses a query that writes a file behind a version comment', function () {
    $sql = "SELECT 1 AS a) AS s INTO /*!50000DUMPFILE*/ '/tmp/opendxp-report' #";

    expect(getColumnConfig($this->report->getName(), $sql))
        ->toMatchArray([
            'success' => false,
            'errorMessage' => "Only 'SELECT' statements are allowed! You've used 'DUMPFILE'",
        ]);
});

it('refuses a query that reads a file', function () {
    expect(getColumnConfig($this->report->getName(), "SELECT LOAD_FILE('/etc/hostname') AS f"))
        ->toMatchArray([
            'success' => false,
            'errorMessage' => "Only 'SELECT' statements are allowed! You've used 'LOAD_FILE'",
        ]);
});

it('refuses a query that reads a file behind a version comment', function () {
    expect(getColumnConfig($this->report->getName(), "SELECT /*!50000LOAD_FILE*/('/etc/hostname') AS f"))
        ->toMatchArray([
            'success' => false,
            'errorMessage' => "Only 'SELECT' statements are allowed! You've used 'LOAD_FILE'",
        ]);
});

it('reads the columns of names that contain the words of a file access', function () {
    $sql = "SELECT 'a' AS layoutFile, 'b' AS download_file, 'c' AS dumpfile_name";

    expect(getColumnConfig($this->report->getName(), $sql))
        ->toMatchArray([
            'success' => true,
            'columns' => ['layoutFile', 'download_file', 'dumpfile_name'],
        ]);
});

it('lists the data of names that contain the words of a file access', function () {
    $report = CustomReportFactory::new()
        ->withSqlDataSource("SELECT 'a' AS layoutFile, 'b' AS download_file", ['layoutFile', 'download_file'])
        ->create();
    $reader = UserFactory::new()->withPermissions('reports')->create();

    $browser = Browser::actingAs($reader)
        ->post('/admin/bundle/customreports/custom-report/data', [
            'body' => ['name' => $report->getName()],
        ]);

    expect(json_decode($browser->content(), true, flags: JSON_THROW_ON_ERROR))
        ->toMatchArray([
            'success' => true,
            'total' => 1,
        ]);
});

it('reads no data of a query that writes a file', function () {
    $report = CustomReportFactory::new()
        ->withSqlDataSource("SELECT 1 AS a) AS s INTO OUTFILE '/tmp/opendxp-report' #", ['a'])
        ->create();
    $reader = UserFactory::new()->withPermissions('reports')->create();

    $browser = Browser::actingAs($reader)
        ->post('/admin/bundle/customreports/custom-report/data', [
            'body' => ['name' => $report->getName()],
        ]);

    expect(json_decode($browser->content(), true, flags: JSON_THROW_ON_ERROR))
        ->toMatchArray([
            'success' => true,
            'data' => [],
            'total' => 0,
        ]);
});

it('lists the data of a select', function () {
    $reader = UserFactory::new()->withPermissions('reports')->create();

    $browser = Browser::actingAs($reader)
        ->post('/admin/bundle/customreports/custom-report/data', [
            'body' => ['name' => $this->report->getName()],
        ]);

    expect(json_decode($browser->content(), true, flags: JSON_THROW_ON_ERROR))
        ->toMatchArray(['success' => true, 'total' => 2]);
});
