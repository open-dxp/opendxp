# Table Editable

## General

The table editable provides the ability to edit a table structure.

## Configuration

| Name            | Type        | Description                                                                        |
|-----------------|-------------|------------------------------------------------------------------------------------|
| `defaults`      | array       | Array can have the following properties: rows, cols, data (see example)            |
| `width`         | integer     | Width of the field in pixel                                                        |
| `class`         | string      | A CSS class that is added to the surrounding container of this element in editmode |
| `tableOptions`  | array, bool | Options of the whole table, see [Table, Row and Column Options](#table-row-and-column-options). Default: none |
| `rowOptions`    | array, bool | Options of a row. Default: none                                                    |
| `columnOptions` | array, bool | Options of a column. Default: none                                                 |

## Methods

| Name                                    | Return | Description                                                   |
|-----------------------------------------|--------|---------------------------------------------------------------|
| `getData()`                             | array  | Get the data of the table as array (rows of cell texts)       |
| `isEmpty()`                             | bool   | Whether the editable is empty or not.                         |
| `getTableOptions()`                     | array  | All table options that are set                                |
| `getTableOption(string $key)`           | string, bool, null | The value of a table option, `null` if it is not set          |
| `getRowOptions(int $index)`             | array  | All options that are set on the row with the given index      |
| `getRowOption(int $index, string $key)` | string, bool, null | The value of a row option, `null` if it is not set            |
| `isHeaderRow(int $index)`               | bool   | Whether the row with the given index is marked as header row  |
| `getColumnOptions(int $index)`          | array  | All options that are set on the column with the given index   |
| `getColumnOption(int $index, string $key)` | string, bool, null | The value of a column option, `null` if it is not set       |
| `isHeaderColumn(int $index)`            | bool   | Whether the column with the given index is marked as header column |

# Examples

### Basic usage

```twig
{{ opendxp_table("productProperties", {
    "width": 700,
    "defaults": {
        "cols": 3,
        "rows": 4,
        "data": [
            ["Attribute name", "Value", "Additional column"],
            ["Color", "Black", ""],
            ["Size", "Large", ""],
            ["Availability", "Out of stock", ""]
        ]
    }
}) }}
```

You're now able to change columns and the predefined data in the editmode.

![Table editable rendered in the editmode](../../img/editables_table_editmode.png)

### Processing the Data

Sometimes you need use only the data from a filled table. 
You would just use the `getData()` method instead of rendering the entire HTML of the table.

```twig
{% if editmode %}
    {{ opendxp_table("productProperties", {
        "width": 700,
        "defaults": {
            "cols": 3,
            "rows": 4,
            "data": [
                ["Attribute name", "Value", "Additional column"],
                ["Color", "Black", ""],
                ["Size", "Large", ""],
                ["Availability", "Out of stock", ""]
            ]
        }
    }) }}
{% else %}
    {% set data = opendxp_table("productProperties").getData() %}
    
    {# returns the data as an array #}
    {# do something with it ;-) #}
{% endif %}
```

The output from `getData()`:

```
array(4) {
  [0] => array(3) {
    [0] => string(14) "Attribute name"
    [1] => string(5) "Value"
    [2] => string(17) "Additional column"
  }
  [1] => array(3) {
    [0] => string(5) "Color"
    [1] => string(5) "Black"
    [2] => string(0) ""
  }
  [2] => array(3) {
    [0] => string(4) "Size"
    [1] => string(5) "Large"
    [2] => string(0) ""
  }
  [3] => array(3) {
    [0] => string(12) "Availability"
    [1] => string(12) "Out of stock"
    [2] => string(0) ""
  }
}
```

## Table, Row and Column Options

Besides the cell texts, the editor can set options on the whole table, on single rows and on single columns.
A table offers no options until they are configured. Each of `tableOptions`, `rowOptions` and `columnOptions` accepts:

| Value                | Options the editor can set            |
|----------------------|---------------------------------------|
| not set, `false`     | None                                  |
| `true`               | All [built-in options](#built-in-options) of that level |
| a list of options    | Exactly the options in the list       |

```twig
{{ opendxp_table("productProperties", {
    "tableOptions": true,
    "rowOptions": true,
    "columnOptions": true
}) }}
```

In the editmode, a row is selected with the handle left of it and a column with the handle above it.
The handles are only present when row or column options are configured.

### Built-in Options

| Level           | Key       | Type       | Rendering                                                                   |
|-----------------|-----------|------------|-----------------------------------------------------------------------------|
| `tableOptions`  | `caption` | `input`    | Rendered as `<caption>`                                                     |
| `rowOptions`    | `header`  | `checkbox` | Cells become `<th scope="col">`, header rows at the top go into a `<thead>` |
| `columnOptions` | `header`  | `checkbox` | Cells of the column become `<th scope="row">`                               |

### Custom Options

In a list, each option is a definition, or `true` for a built-in option.
This example adds a table style and highlighted rows:

```twig
{% set table = opendxp_table("productProperties", {
    "tableOptions": {
        "caption": true,
        "style": {
            "type": "select",
            "label": "Table style",
            "store": [["", "Default"], ["table-striped", "Striped"], ["table-bordered", "Bordered"]]
        }
    },
    "rowOptions": {
        "header": true,
        "highlighted": { "type": "checkbox", "label": "Highlighted", "class": "is-highlighted" }
    }
}) %}
```

| Key     | Description                                                                                  |
|---------|----------------------------------------------------------------------------------------------|
| `type`  | `checkbox` (default), `input` or `select`                                                    |
| `label` | Label of the field in the editmode, translated as admin translation. Default: the option key |
| `store` | Choices of a `select` as a list of `[value, label]` pairs                                    |
| `class` | CSS class the default rendering adds to the `<table>`, the `<tr>` or all `<td>` and `<th>` elements of the column when the option is set |

| Type       | Value                                 |
|------------|---------------------------------------|
| `checkbox` | bool, `true` when checked             |
| `input`    | string                                |
| `select`   | string, the value of the chosen entry |

An option that is not set is not stored, its getter returns `null`.
Option keys may contain letters, digits, `-` and `_`.
A definition of a built-in option overrides single keys of it, e.g. `"header": { "label": "Title row" }`.

The default rendering outputs the built-in options and the `class` of the options that are set.
It does not output the value of a custom option. Read it with the methods above to build your own markup,
here with the table style as CSS class:

```twig
{% if editmode %}
    {{ table|raw }}
{% else %}
    <table class="{{ table.tableOption('style') }}">
        {% for index, row in table.data %}
            <tr class="{{ table.rowOption(index, 'highlighted') ? 'is-highlighted' }}">
                {% for cell in row %}
                    {% if table.headerRow(index) %}<th scope="col">{{ cell }}</th>{% else %}<td>{{ cell }}</td>{% endif %}
                {% endfor %}
            </tr>
        {% endfor %}
    </table>
{% endif %}
```

A table without any options set is stored as the plain list of rows.
