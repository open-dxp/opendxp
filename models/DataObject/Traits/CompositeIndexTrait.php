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

namespace OpenDxp\Model\DataObject\Traits;

use Doctrine\DBAL\Connection;

/**
 * @internal
 *
 * @property Connection $db
 */
trait CompositeIndexTrait
{
    /**
     * @internal
     */
    public function updateCompositeIndices(string $table, string $type, array $compositeIndices): void
    {
        $this->removeOutdatedCompositeIndices($table, $type, $compositeIndices);

        $columnsToAdd = array_diff_key(
            $this->getCompositeIndexColumns($type, $compositeIndices),
            $this->getExistingCompositeIndexColumns($table)
        );

        foreach ($columnsToAdd as $key => $columns) {
            $this->db->executeStatement(sprintf(
                'ALTER TABLE %s ADD INDEX %s (%s)',
                $this->db->quoteIdentifier($table),
                $this->db->quoteIdentifier($key),
                implode(', ', array_map($this->db->quoteIdentifier(...), $columns))
            ));
        }
    }

    /**
     * Removes the composite indexes that the class no longer has or that have other columns now.
     */
    protected function removeOutdatedCompositeIndices(string $table, string $type, array $compositeIndices): void
    {
        $newColumns = $this->getCompositeIndexColumns($type, $compositeIndices);

        foreach ($this->getExistingCompositeIndexColumns($table) as $key => $columns) {
            // column names are case-insensitive, and a field that changes its case keeps its index
            if (strcasecmp(implode(',', $columns), implode(',', $newColumns[$key] ?? [])) !== 0) {
                $this->db->executeStatement(sprintf(
                    'ALTER TABLE %s DROP INDEX %s',
                    $this->db->quoteIdentifier($table),
                    $this->db->quoteIdentifier($key)
                ));
            }
        }
    }

    /**
     * @return array<string, string[]> columns by index name
     */
    private function getCompositeIndexColumns(string $type, array $compositeIndices): array
    {
        $columns = [];
        foreach ($compositeIndices as $index) {
            if ($index['index_type'] === $type && !empty($index['index_columns'])) {
                $columns['c_' . $index['index_key']] = $index['index_columns'];
            }
        }

        return $columns;
    }

    /**
     * @return array<string, string[]> columns by index name
     */
    private function getExistingCompositeIndexColumns(string $table): array
    {
        $indexes = $this->db->fetchAllAssociative(
            sprintf('SHOW INDEXES FROM %s WHERE Key_Name LIKE "c\\_%%"', $this->db->quoteIdentifier($table))
        );

        $columns = [];
        foreach ($indexes as $index) {
            $columns[$index['Key_name']][] = $index['Column_name'];
        }

        return $columns;
    }
}
