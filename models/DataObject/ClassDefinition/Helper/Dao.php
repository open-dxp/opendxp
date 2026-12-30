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

namespace OpenDxp\Model\DataObject\ClassDefinition\Helper;

use OpenDxp\Model\DataObject;

/**
 * @internal
 */
trait Dao
{
    /**
     * Returns the columns of a field, in the query table or in the store table.
     *
     * @return array<string, array{type: string, indexed: bool}>
     */
    protected function getFieldColumns(DataObject\ClassDefinition\Data $field, bool $query = false): array
    {
        $type = match (true) {
            $query && $field instanceof DataObject\ClassDefinition\Data\QueryResourcePersistenceAwareInterface => $field->getQueryColumnType(),
            !$query && $field instanceof DataObject\ClassDefinition\Data\ResourcePersistenceAwareInterface => $field->getColumnType(),
            default => null,
        };
        if (!$type) {
            return [];
        }

        $indexed = $query ? $field->getIndex() : $field->getUnique();
        if (!is_array($type)) {
            return [$field->getName() => ['type' => $type, 'indexed' => $indexed]];
        }

        $columns = [];
        foreach ($type as $key => $columnType) {
            $columns[$field->getName() . '__' . $key] = ['type' => $columnType, 'indexed' => $indexed];
        }

        return $columns;
    }

    /**
     * Adds and changes columns and their indexes with one statement per kind of change. The kinds stay separate,
     * because MySQL rebuilds the whole table when a statement combines a new column with another change.
     *
     * @param array<string, array{type: string, indexed: bool}> $columns
     * @param string[] $uniqueWith further columns of the unique indexes
     */
    protected function updateColumns(string $table, array $columns, bool $query = false, array $uniqueWith = []): void
    {
        // the runtime cache can hold the columns of a deleted table with the same name
        $this->resetValidTableColumnsCache($table);
        $existingColumns = [];
        foreach ($this->getValidTableColumns($table, false) as $column) {
            $existingColumns[strtolower($column)] = $column;
        }
        $existingIndexes = $this->getIndexNames($table);

        $dropIndexes = $addColumns = $changeColumns = $addIndexes = [];
        foreach ($columns as $name => ['type' => $type, 'indexed' => $indexed]) {
            $column = $this->db->quoteIdentifier($name);
            // case-insensitive, e.g. for a rename from myInput to myinput
            $existingColumn = $existingColumns[strtolower($name)] ?? null;
            if ($existingColumn === null) {
                $addColumns[] = sprintf('ADD COLUMN %s %s NULL', $column, $type);
            } elseif (!DataObject\ClassDefinition\Service::skipColumn($this->tableDefinitions, $table, $name, $type, '', 'NULL')) {
                $changeColumns[] = sprintf('CHANGE COLUMN %s %s %s NULL', $this->db->quoteIdentifier($existingColumn), $column, $type);
            }

            $indexName = ($query ? 'p_index_' : 'u_index_') . $name;
            $indexExists = in_array(strtolower($indexName), $existingIndexes, true);
            if ($indexed && !$indexExists) {
                $addIndexes[] = sprintf(
                    'ADD %s %s (%s)',
                    $query ? 'INDEX' : 'UNIQUE INDEX',
                    $this->db->quoteIdentifier($indexName),
                    implode(',', [$column, ...array_map($this->db->quoteIdentifier(...), $uniqueWith)])
                );
            } elseif (!$indexed && $indexExists) {
                $dropIndexes[] = 'DROP INDEX ' . $this->db->quoteIdentifier($indexName);
            }
        }

        // an index has to go first, a column with an index cannot become a text column
        $this->alterTable($table, $dropIndexes);
        // smaller columns make room for new ones in a table close to the row size limit
        $this->alterTable($table, $changeColumns);
        $this->alterTable($table, $addColumns);
        $this->alterTable($table, $addIndexes);
    }

    /**
     * @param string[] $changes
     */
    private function alterTable(string $table, array $changes): void
    {
        if ($changes) {
            $this->db->executeStatement(sprintf('ALTER TABLE %s %s', $this->db->quoteIdentifier($table), implode(', ', $changes)));
            $this->resetValidTableColumnsCache($table);
        }
    }

    /**
     * @param string[] $columnsToRemove
     * @param string[] $protectedColumns
     */
    protected function removeUnusedColumns(string $table, array $columnsToRemove, array $protectedColumns): void
    {
        $columns = array_udiff($columnsToRemove, $protectedColumns, strcasecmp(...));
        if (!$columns) {
            return;
        }

        $indexes = [];
        foreach ($columns as $column) {
            $indexes[] = 'p_index_' . $column;
            $indexes[] = 'u_index_' . $column;
        }
        $indexes = array_uintersect($indexes, $this->getIndexNames($table), strcasecmp(...));

        // separate statements, MySQL rebuilds the whole table to drop a column together with its index
        $this->alterTable($table, array_map(fn (string $index) => 'DROP INDEX ' . $this->db->quoteIdentifier($index), $indexes));
        $this->alterTable($table, array_map(fn (string $column) => 'DROP COLUMN ' . $this->db->quoteIdentifier($column), $columns));
    }

    /**
     * @param string[] $tables
     */
    protected function handleEncryption(DataObject\ClassDefinition $classDefinition, array $tables): void
    {
        if ($classDefinition->getEncryption()) {
            $this->encryptTables($tables);
            $classDefinition->addEncryptedTables($tables);
        } elseif ($classDefinition->hasEncryptedTables()) {
            $this->decryptTables($classDefinition, $tables);
            $classDefinition->removeEncryptedTables($tables);
        }
    }

    /**
     * @param string[] $tables
     */
    protected function encryptTables(array $tables): void
    {
        foreach ($tables as $table) {
            $this->db->executeQuery('ALTER TABLE ' . $this->db->quoteIdentifier($table) . ' ENCRYPTED=YES;');
        }
    }

    /**
     * @param string[] $tables
     */
    protected function decryptTables(DataObject\ClassDefinition $classDefinition, array $tables): void
    {
        foreach ($tables as $table) {
            if ($classDefinition->isEncryptedTable($table)) {
                $this->db->executeQuery('ALTER TABLE ' . $this->db->quoteIdentifier($table) . ' ENCRYPTED=NO;');
            }
        }
    }

    /**
     * @return string[] in lower case
     */
    private function getIndexNames(string $table): array
    {
        return array_map(strtolower(...), $this->db->fetchFirstColumn(
            'SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        ));
    }
}
