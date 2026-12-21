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

namespace OpenDxp\Bundle\CustomReportsBundle\Tool\Adapter;

use OpenDxp\Bundle\CustomReportsBundle\Exception\InvalidQueryException;
use OpenDxp\Db;
use PDO;
use stdClass;

/**
 * @internal
 */
class Sql extends AbstractAdapter
{
    public function getData(?array $filters, ?string $sort, ?string $dir, ?int $offset, ?int $limit, ?array $fields = null, ?array $drillDownFilters = null): array
    {
        $baseQuery = $this->getBaseQuery($filters ?? [], $fields ?? [], false, $drillDownFilters ?? []);
        $data = [];
        $total = 0;

        if ($baseQuery) {
            $total = $this->loadRows($baseQuery['count'])[0]['total'] ?? 0;

            $order = '';
            if ($sort && $dir) {
                $dir = ((strtoupper($dir) === 'ASC') ? 'ASC' : 'DESC');
                $order = ' ORDER BY ' . Db::get()->quoteIdentifier($sort) . ' ' .$dir;
            }

            $sql = $baseQuery['data'] . $order;
            if ($offset !== null && $limit) {
                $sql .= " LIMIT $offset,$limit";
            }

            $data = $this->loadRows($sql);
        }

        return ['data' => $data, 'total' => $total];
    }

    public function getColumns(?stdClass $configuration): array
    {
        $sql = '';
        if ($configuration) {
            $sql = $this->buildQueryString($configuration);
        }

        $fileAccess = $configuration ? $this->findFileAccess($configuration) : null;
        if ($fileAccess !== null) {
            throw new InvalidQueryException("Only 'SELECT' statements are allowed! You've used '" . $fileAccess . "'");
        }

        if (!preg_match('/(ALTER|CREATE|DROP|RENAME|TRUNCATE|UPDATE|DELETE)\b/i', $sql, $matches)) {
            $rows = $this->loadRows(sprintf('SELECT * FROM (%s) AS somerandxyz LIMIT 0,1', $sql));
            if ($rows) {
                return array_keys($rows[0]);
            }

            return [];
        }

        throw new InvalidQueryException("Only 'SELECT' statements are allowed! You've used '" . $matches[0] . "'");
    }

    protected function buildQueryString(stdClass $config, bool $ignoreSelectAndGroupBy = false, ?array $drillDownFilters = null, ?string $selectField = null): string
    {
        $arguments = get_object_vars($config);
        $sql = '';

        if (!empty($arguments['sql']) && !$ignoreSelectAndGroupBy) {
            if (!str_starts_with(strtoupper(trim($arguments['sql'])), 'SELECT')) {
                $sql .= 'SELECT';
            }
            $sql .= "\n" . $arguments['sql'];
        } elseif ($selectField) {
            $db = Db::get();
            $sql .= 'SELECT ' . $db->quoteIdentifier($selectField);
        } else {
            $sql .= 'SELECT *';
        }

        if (!empty($arguments['from'])) {
            if (!str_starts_with(strtoupper(trim($arguments['from'])), 'FROM')) {
                $sql .= "\n" . 'FROM ';
            }
            $sql .= "\n" . $arguments['from'];
        }

        if (!empty($arguments['where'])) {
            if (str_starts_with(strtoupper(trim($arguments['where'])), 'WHERE')) {
                $arguments['where'] = preg_replace('/^\s*WHERE\s*/', '', $arguments['where']);
            }
            $sql .= "\n" . 'WHERE (' . $arguments['where'] . ')';
        }

        if (!empty($arguments['groupby']) && !$ignoreSelectAndGroupBy) {
            if (!str_starts_with(strtoupper(trim($arguments['groupby'])), 'GROUP BY')) {
                $sql .= ' GROUP BY ';
            }
            $sql .= "\n" . $arguments['groupby'];
        }

        if ($drillDownFilters) {
            $havingParts = [];
            $db = Db::get();
            foreach ($drillDownFilters as $field => $value) {
                if ($value !== '' && $value !== null) {
                    $havingParts[] = ($db->quoteIdentifier($field) .' = ' . $db->quote($value));
                }
            }

            if ($havingParts) {
                $sql .= ' HAVING ' . implode(' AND ', $havingParts);
            }
        }

        return $sql;
    }

    protected function getBaseQuery(array $filters, array $fields, bool $ignoreSelectAndGroupBy = false, ?array $drillDownFilters = null, ?string $selectField = null): ?array
    {
        $db = Db::get();
        $condition = ['1 = 1'];

        $sql = $this->buildQueryString($this->config, $ignoreSelectAndGroupBy, $drillDownFilters, $selectField);

        $extractAllFields = $fields === [];
        foreach ($filters as $filter) {
            $value = $filter['value'] ?? null;
            $type = $filter['type'];
            $operator = $filter['operator'];
            $maxValue = null;
            if ($type === 'date') {
                if ($operator === 'eq') {
                    $maxValue = strtotime($value . '+23 hours 59 minutes');
                }
                $value = strtotime($value);
            }

            switch ($operator) {
                case 'like':
                    $fields[] = $filter['property'];
                    $condition[] = $db->quoteIdentifier($filter['property']) . ' LIKE ' . $db->quote('%' . $value. '%');

                    break;
                case 'lt':
                case 'gt':
                case 'eq':
                    $compMapping = [
                        'lt' => '<',
                        'gt' => '>',
                        'eq' => '=',
                    ];

                    if ($type === 'date' && $operator === 'eq') {
                        $condition[] = $db->quoteIdentifier($filter['property']) . ' BETWEEN ' . $db->quote($value) . ' AND ' . $db->quote($maxValue);

                        break;
                    }
                    $fields[] = $filter['property'];
                    $condition[] = $db->quoteIdentifier($filter['property']) . ' ' . $compMapping[$operator] . ' ' . $db->quote($value);

                    break;
                case '=':
                    $fields[] = $filter['property'];
                    $condition[] = $db->quoteIdentifier($filter['property']) . ' = ' . $db->quote($value);

                    break;
            }
        }

        if (
            $this->findFileAccess($this->config) === null &&
            !preg_match('/(ALTER|CREATE|DROP|RENAME|TRUNCATE|UPDATE|DELETE)\b/i', $sql, $matches)
        ) {
            $condition = implode(' AND ', $condition);

            $total = sprintf('SELECT COUNT(*) AS total FROM (%s) AS somerandxyz WHERE %s', $sql, $condition);

            if ($fields && !$extractAllFields) {
                $data = sprintf(
                    'SELECT %s FROM (%s) AS somerandxyz WHERE %s',
                    implode(',', array_map($db->quoteIdentifier(...), $fields)),
                    $sql,
                    $condition,
                );
            } else {
                $data = sprintf('SELECT * FROM (%s) AS somerandxyz WHERE %s', $sql, $condition);
            }
        } else {
            return null;
        }

        return [
            'data' => $data,
            'count' => $total,
        ];
    }

    public function getAvailableOptions(array $filters, string $field, array $drillDownFilters): array
    {
        $db = Db::get();
        $baseQuery = $this->getBaseQuery($filters, [$field], false, $drillDownFilters);
        $data = [];
        if ($baseQuery) {
            $sql = $baseQuery['data'] . ' GROUP BY ' . $db->quoteIdentifier($field);
            $data = $this->loadRows($sql);
        }

        $filteredData = [];
        foreach ($data as $d) {
            if (!empty($d[$field]) || $d[$field] === 0) {
                $filteredData[] = ['name' => $d[$field], 'value' => $d[$field]];
            }
        }

        return [
            'data' => [['name' => 'empty', 'value' => null], ...$filteredData],
        ];
    }

    /**
     * Runs the query as a native prepared statement. MySQL prepares a single statement only.
     *
     * pdo_mysql reads the emulation from the connection, not from the options of a statement.
     *
     * @return list<array<string, mixed>>
     */
    private function loadRows(string $sql): array
    {
        $db = Db::get();
        $connection = $db->getNativeConnection();

        if (!$connection instanceof PDO) {
            return $db->fetchAllAssociative($sql);
        }

        $emulatesPrepares = $connection->getAttribute(PDO::ATTR_EMULATE_PREPARES);
        $connection->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

        try {
            return $db->fetchAllAssociative($sql);
        } finally {
            $connection->setAttribute(PDO::ATTR_EMULATE_PREPARES, $emulatesPrepares);
        }
    }

    /**
     * Returns the first keyword that reads or writes a file on the database server.
     *
     * A digit may precede the keyword, because MySQL reads it right after the version number of `/*!50000`.
     * A letter, `_` or `$` around it makes it part of a longer name such as `layoutFile`.
     */
    private function findFileAccess(stdClass $config): ?string
    {
        foreach (['sql', 'from', 'where', 'groupby'] as $part) {
            $value = $config->$part ?? null;

            if (
                is_string($value) &&
                preg_match('/(?<![a-z_$])(?:OUTFILE|DUMPFILE|LOAD_FILE)(?![a-z0-9_$])/i', $value, $matches)
            ) {
                return strtoupper($matches[0]);
            }
        }

        return null;
    }
}
