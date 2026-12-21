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

namespace OpenDxp\Model\Document\Editable;

use OpenDxp\Model;

/**
 * @method \OpenDxp\Model\Document\Editable\Dao getDao()
 */
class Table extends Model\Document\Editable implements EditmodeDataInterface
{
    private const OPTION_KEY_PATTERN = '/^[a-zA-Z0-9_-]+$/';

    private const BUILT_IN_OPTIONS = [
        'tableOptions' => [
            'caption' => ['type' => 'input', 'label' => 'table_caption'],
        ],
        'rowOptions' => [
            'header' => ['type' => 'checkbox', 'label' => 'table_header_row'],
        ],
        'columnOptions' => [
            'header' => ['type' => 'checkbox', 'label' => 'table_column_header'],
        ],
    ];

    /**
     * Contains the rows of the table, each a list of cell texts
     *
     * @internal
     */
    protected array $data = [];

    /**
     * @internal
     *
     * @var array<string, string|true>
     */
    protected array $tableOptions = [];

    /**
     * Options of the rows by row index, only rows with options are present
     *
     * @internal
     *
     * @var array<int, array<string, string|true>>
     */
    protected array $rowOptions = [];

    /**
     * Options of the columns by column index, only columns with options are present
     *
     * @internal
     *
     * @var array<int, array<string, string|true>>
     */
    protected array $columnOptions = [];

    public function getType(): string
    {
        return 'table';
    }

    public function getData(): mixed
    {
        return $this->data;
    }

    /**
     * Stays the plain list of rows until an option is set, as an admin bundle without table options reads nothing else
     */
    public function getDataEditmode(): array
    {
        $options = array_filter([
            'tableOptions' => $this->tableOptions,
            'rowOptions' => $this->rowOptions,
            'columnOptions' => $this->columnOptions,
        ]);

        return $options === [] ? $this->data : ['data' => $this->data, ...$options];
    }

    public function getDataForResource(): mixed
    {
        $this->checkValidity();

        return $this->getDataEditmode();
    }

    /**
     * @return array<string, string|true>
     */
    public function getTableOptions(): array
    {
        return $this->tableOptions;
    }

    public function getTableOption(string $key): string|bool|null
    {
        return $this->tableOptions[$key] ?? null;
    }

    /**
     * @return array<string, string|true>
     */
    public function getRowOptions(int $index): array
    {
        return $this->rowOptions[$index] ?? [];
    }

    public function getRowOption(int $index, string $key): string|bool|null
    {
        return $this->rowOptions[$index][$key] ?? null;
    }

    public function isHeaderRow(int $index): bool
    {
        return (bool) $this->getRowOption($index, 'header');
    }

    /**
     * @return array<string, string|true>
     */
    public function getColumnOptions(int $index): array
    {
        return $this->columnOptions[$index] ?? [];
    }

    public function getColumnOption(int $index, string $key): string|bool|null
    {
        return $this->columnOptions[$index][$key] ?? null;
    }

    public function isHeaderColumn(int $index): bool
    {
        return (bool) $this->getColumnOption($index, 'header');
    }

    public function getEditmodeDefinition(): array
    {
        $definition = parent::getEditmodeDefinition();
        $definition['config']['tableOptions'] = $this->getOptionDefinitions('tableOptions');
        $definition['config']['rowOptions'] = $this->getOptionDefinitions('rowOptions');
        $definition['config']['columnOptions'] = $this->getOptionDefinitions('columnOptions');

        return $definition;
    }

    public function frontend()
    {
        if ($this->data === []) {
            return '';
        }

        $tableOptionDefinitions = $this->getOptionDefinitions('tableOptions');
        $rowOptionDefinitions = $this->getOptionDefinitions('rowOptions');
        $columnOptionDefinitions = $this->getOptionDefinitions('columnOptions');
        $tableOptions = array_intersect_key($this->tableOptions, $tableOptionDefinitions);

        $html = '<table border="0" cellpadding="0" cellspacing="0"' . $this->buildClassAttribute($tableOptions, $tableOptionDefinitions) . '>';

        if ((string) ($tableOptions['caption'] ?? '') !== '') {
            $html .= '<caption>' . htmlspecialchars((string) $tableOptions['caption']) . '</caption>';
        }

        $rows = array_values($this->data);
        $headRowCount = $this->countLeadingHeaderRows($rowOptionDefinitions);

        foreach ($rows as $index => $row) {
            if ($headRowCount > 0 && $index === 0) {
                $html .= '<thead>';
            } elseif ($headRowCount > 0 && $index === $headRowCount) {
                $html .= '<tbody>';
            }

            $rowOptions = array_intersect_key($this->getRowOptions($index), $rowOptionDefinitions);
            $isHeaderRow = (bool) ($rowOptions['header'] ?? false);

            $html .= '<tr' . $this->buildClassAttribute($rowOptions, $rowOptionDefinitions) . '>';
            foreach (array_values($row) as $column => $cell) {
                $columnOptions = array_intersect_key($this->getColumnOptions($column), $columnOptionDefinitions);
                $isHeaderColumn = (bool) ($columnOptions['header'] ?? false);
                $classAttribute = $this->buildClassAttribute($columnOptions, $columnOptionDefinitions);
                $content = htmlspecialchars((string) $cell);

                $html .= match (true) {
                    $isHeaderRow => '<th scope="col"' . $classAttribute . '>' . $content . '</th>',
                    $isHeaderColumn => '<th scope="row"' . $classAttribute . '>' . $content . '</th>',
                    default => '<td' . $classAttribute . '>' . $content . '</td>',
                };
            }
            $html .= '</tr>';

            if ($headRowCount > 0 && $index === $headRowCount - 1) {
                $html .= '</thead>';
            }
        }

        if ($headRowCount > 0 && $headRowCount < count($rows)) {
            $html .= '</tbody>';
        }

        $html .= '</table>';

        return $html;
    }

    public function setDataFromResource(mixed $data): static
    {
        $this->applyData($this->getUnserializedData($data) ?? []);

        return $this;
    }

    public function setDataFromEditmode(mixed $data): static
    {
        $this->applyData($data);

        return $this;
    }

    public function isEmpty(): bool
    {
        return $this->data === [];
    }

    /**
     * Accepts the plain list of rows as well as the format with options
     */
    private function applyData(mixed $data): void
    {
        if (!is_array($data) || !array_key_exists('data', $data)) {
            $this->data = $data;
            $this->tableOptions = [];
            $this->rowOptions = [];
            $this->columnOptions = [];

            return;
        }

        $this->data = is_array($data['data']) ? array_values($data['data']) : [];
        $this->tableOptions = $this->normalizeOptions($data['tableOptions'] ?? []);
        $this->rowOptions = $this->normalizeIndexedOptions($data['rowOptions'] ?? [], count($this->data));
        $this->columnOptions = $this->normalizeIndexedOptions($data['columnOptions'] ?? [], $this->countColumns());
    }

    private function countColumns(): int
    {
        $rowLengths = array_map(static fn (mixed $row) => is_array($row) ? count($row) : 0, $this->data);

        return $rowLengths === [] ? 0 : max($rowLengths);
    }

    /**
     * @return array<int, array<string, string|true>>
     */
    private function normalizeIndexedOptions(mixed $indexedOptions, int $count): array
    {
        if (!is_array($indexedOptions)) {
            return [];
        }

        $normalized = [];
        foreach ($indexedOptions as $index => $options) {
            if (!is_int($index) || $index < 0 || $index >= $count) {
                continue;
            }

            $options = $this->normalizeOptions($options);
            if ($options !== []) {
                $normalized[$index] = $options;
            }
        }

        return $normalized;
    }

    /**
     * Keeps valid keys with a value that is set, so an unchecked option leaves no trace
     *
     * @return array<string, string|true>
     */
    private function normalizeOptions(mixed $options): array
    {
        if (!is_array($options)) {
            return [];
        }

        return array_filter(
            $options,
            static fn (mixed $value, int|string $key) => is_string($key)
                && preg_match(self::OPTION_KEY_PATTERN, $key) === 1
                && ($value === true || (is_string($value) && $value !== '')),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Resolves the options the editable offers in the editmode:
     * true means all built-in options, and true in a list the built-in definition of that option.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getOptionDefinitions(string $level): array
    {
        $configured = $this->config[$level] ?? false;
        if ($configured === true) {
            $configured = self::BUILT_IN_OPTIONS[$level];
        }

        if (!is_array($configured)) {
            return [];
        }

        $definitions = [];
        foreach ($configured as $key => $definition) {
            if (!is_string($key) || preg_match(self::OPTION_KEY_PATTERN, $key) !== 1) {
                continue;
            }

            $builtIn = self::BUILT_IN_OPTIONS[$level][$key] ?? null;
            $definition = match (true) {
                $definition === true => $builtIn,
                is_array($definition) => [...($builtIn ?? []), ...$definition],
                default => null,
            };

            if ($definition !== null) {
                $definitions[$key] = [...['type' => 'checkbox', 'label' => $key], ...$definition];
            }
        }

        return $definitions;
    }

    /**
     * @param array<string, string|true> $values
     * @param array<string, array<string, mixed>> $definitions
     */
    private function buildClassAttribute(array $values, array $definitions): string
    {
        $classes = [];
        foreach (array_keys($values) as $key) {
            if (is_string($definitions[$key]['class'] ?? null) && $definitions[$key]['class'] !== '') {
                $classes[] = $definitions[$key]['class'];
            }
        }

        return $classes === [] ? '' : ' class="' . htmlspecialchars(implode(' ', $classes)) . '"';
    }

    /**
     * @param array<string, array<string, mixed>> $rowOptionDefinitions
     */
    private function countLeadingHeaderRows(array $rowOptionDefinitions): int
    {
        if (!isset($rowOptionDefinitions['header'])) {
            return 0;
        }

        $count = 0;
        while ($count < count($this->data) && $this->isHeaderRow($count)) {
            $count++;
        }

        return $count;
    }
}
