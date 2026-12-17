# TableView

[Deutsch](README.de.md) | English

Module for the IP-Symcon tile visualization by Ueli Schweizer / Cassanis Automation.
Prefix: `TABVI`.

TableView shows a table in a tile, for example network devices with status, IP
and MAC, open windows by room or shutters. The columns are defined in the
instance configuration, the rows are filled by scripts.

- Data types String, Integer, Float, Bool and Badge (coloured dot)
- Substitutes per column, e.g. `0` → "Online" or `0` → `#E53935`
- Grouping: equal values in consecutive rows are merged
- Default sorting by several columns, re-sorting by click
- Columns shown only if there is space; detail view with all columns
- Invalid values are marked in the table

## Contents

1. [Requirements](#1-requirements)
2. [Installation and first test](#2-installation-and-first-test)
3. [Columns](#3-columns)
4. [Substitutes and badges](#4-substitutes-and-badges)
5. [Sorting](#5-sorting)
6. [Tile](#6-tile)
7. [Invalid values](#7-invalid-values)
8. [PHP API](#8-php-api)
9. [Limits](#9-limits)
10. [Support](#10-support)
11. [Changes](#11-changes)

## 1. Requirements

- IP-Symcon 8.2 or later.
- TableView is shown as a normal tile. From version 9.1 it can also be shown in
  fullscreen mode.

## 2. Installation and first test

1. Install the library via the Module Store or Module Control and create a
   TableView instance. It already has two columns: `id` (key, not shown) and
   `name`.
2. Show the instance as a tile in the visualization. Without rows it shows
   "No entries".
3. Insert rows in a script:

```php
$TableID = 12345; // ID of the TableView instance

TABVI_SetRow($TableID, ['id' => 'nas', 'name' => 'NAS']);
TABVI_SetRow($TableID, ['id' => 'router', 'name' => 'Router']);
```

4. Remove a row:

```php
TABVI_DeleteRow($TableID, 'nas');
```

## 3. Columns

Each entry of the "Columns" list is a table column, in display order.

| Setting | Meaning |
|---|---|
| ID | Unique name of the column. The rows use it as the name of the value; substitutes and sorting refer to it. Case matters. |
| Caption | Text in the column header and the detail view |
| Type | String, Integer, Float, Bool or Badge |
| Key | Exactly one column is the key (type String or Integer). It decides which row `SetRow` changes. |
| Display | Always, If space or Never. Columns with "Never" serve e.g. as sort column. |
| Prefix, Postfix | Text before or after the value, e.g. `h` or `Mbit/s`. String, Integer and Float only, not for substituted values. |
| Format | Integer only: number, date, time or date and time. For the last three the value is a Unix timestamp in seconds (e.g. `time()`). Sorting uses the timestamp. |
| Decimals | Float only |
| Sortable | A click on the header sorts by this column |
| Group | Equal values in consecutive rows are merged into one cell |
| Vertical | Alignment of merged cells: center or top |

The edit dialog shows only the settings that fit the type. In the list, the
column "Details" sums up prefix, postfix, format and decimals.

Numbers, dates and times are right-aligned and formatted in the browser's language. Bool without
substitutes is shown as ✓ or –.

**Grouping** is hierarchical: a second grouped column is only merged within a
group of the first. For a group to stay together, put the column first in the
sorting. When sorted by another column, the same value simply appears several
times.

## 4. Substitutes and badges

The "Substitutes" list replaces values of a column: column, value, substitute.
Bool values are written as `true` and `false`.

If a column has substitutes, **every** value needs one. Any other value is an
error (see [Invalid values](#7-invalid-values)).

A **Badge** column shows only a coloured dot. Its value is a colour code
(`#43A047` or `#4A4`), either directly or via a substitute:

| Column | Value | Substitute |
|---|---|---|
| status | 0 | #E53935 |
| status | 1 | #FDD835 |
| status | 2 | #43A047 |

Without substitutes the script must supply the colour code itself. Choose
colours that are visible in both the light and the dark theme.

To show the same value as a dot and as text, create two columns, e.g. `dot`
(Badge) and `state` (Integer with substitute `0` → "Open"), and send the value
in both: `['dot' => 0, 'state' => 0]`.

When the configuration is applied, the module checks the substitutes: in a
Badge column the substitute must be a colour code, a Bool column only has
`true` and `false`, and `true`/`false` only occur in Bool and Badge columns.

## 5. Sorting

The "Default sorting" list defines the order of the rows: first by the first
entry, for equal values by the second, and so on. Entries can be moved.

Sorting always uses the **original value**, not the substitute. A badge column
with the values 0 = error, 1 = warning, 2 = OK shows problems first when sorted
ascending. With texts like `OFFLINE` and `ONLINE` the alphabet decides. Empty
values are always last.

Texts are sorted alphabetically. IP addresses sort correctly if the parts have
three digits, e.g. `192.168.001.010`.

## 6. Tile

- **Re-sorting:** A click on a sortable header puts this column first in the
  sorting, a second click reverses the direction. The other sort keys keep their
  order. The ↺ button next to the arrow restores the default sorting. The chosen
  sorting is stored per device in the browser and dropped as soon as the
  default sorting in the configuration changes.
- **Narrow tile:** Columns with "If space" are hidden from right to left until
  the table fits. If it still does not fit, text columns wrap. As a last resort
  the table scrolls horizontally.
- **Detail view:** A click on a row shows all columns except those with
  "Never", including hidden ones. A click on a merged cell does nothing.
- **Display:** lines (none, between rows, grid), column headers on/off, text for
  an empty table. A line is always drawn between groups.

## 7. Invalid values

A value that does not fit is marked in the table, similar to a spreadsheet:

| Case | Shown as |
|---|---|
| Value without substitute in a column with substitutes | `#2?` (the raw value between `#` and `?`) |
| Value does not match the type, e.g. `"n/a"` in a Float column | `#n/a?` |
| Badge without a valid colour code | dashed circle with `?` |

The detail view names the reason. Missing or empty values are not an error; the
cell stays empty.

An invalid configuration (no or several key columns, empty or duplicate column
IDs, unknown columns in substitutes or sorting, unsuitable substitutes) puts the
instance into an error status. The tile and the message log name every reason.

If after `TABVI_SetRows` no row has a value for a column, the message log shows
a warning; usually the ID is misspelled. The same warning appears only once
until the finding changes.

## 8. PHP API

A row is a PHP array with the column IDs as keys. A value is a text, a number,
a bool or an array with a font colour: `['value' => 100, 'color' => '#FB8C00']`.
`null` means "no value"; the cell stays empty.

| Function | Effect |
|---|---|
| `TABVI_SetRows(int $InstanceID, array $Rows): bool` | Replaces all rows. `$Rows` is a list of rows. |
| `TABVI_SetRow(int $InstanceID, array $Row): bool` | Inserts a row or changes the existing one with the same key. Only the given values change; `null` clears a value. |
| `TABVI_DeleteRow(int $InstanceID, string $Key): bool` | Removes the row with this key. `false` if there is none. |
| `TABVI_Clear(int $InstanceID): void` | Removes all rows |
| `TABVI_GetRows(int $InstanceID): array` | Returns all rows |

Keys are compared as text: `5` and `"5"` are the same row. Values without a
column are stored but not shown. The rows survive a restart.

Example open windows:

```php
$TableID = 12345;

// Window opened
TABVI_SetRow($TableID, [
    'id'     => 'lr.east',
    'ord'    => 1,
    'room'   => 'Living room',
    'window' => 'Window east',
    'state'  => 0,
    'since'  => '08:12'
]);

// Window tilted: only the state changes, the time is cleared
TABVI_SetRow($TableID, ['id' => 'lr.east', 'state' => 1, 'since' => null]);

// Window closed
TABVI_DeleteRow($TableID, 'lr.east');
```

## 9. Limits

- Meant for up to about 50 rows. Every change sends the whole table to the tile.
- No search, no filter, no navigation to objects.

## 10. Support

This module is free of charge. Donations to support the author are gratefully
accepted: PayPal to ueli.schweizer@cassanis.fr

## 11. Changes

### 1.0 Build 6

- The badge is larger (18 px) and has the same glow as in the NoticeBoard
  module.

### 1.0 Build 5

- Fixed: clicking a row always showed the details of the top row.
- Integer columns have a format: number, date, time or date and time. The value
  is a Unix timestamp, so the column sorts correctly.
- Configuration: the edit dialog of a column shows only the settings that fit
  the type. The list sums them up in the column "Details".
- The note on the script functions now sits below the settings instead of in
  the action area.

### 1.0 Build 4

- Build 3 reverted: the tile again keeps exactly the margins Symcon sets.
- "Close" in the detail view sits at the bottom right, out of the way of the
  maximize button. Without a title, consider turning maximize off.

### 1.0 Build 3

- The tile always keeps the title area free at the top, also when the title is
  hidden: the maximize button is there.

### 1.0 Build 2

- Columns no longer have a separate field: the ID is the name of the value in
  the rows. Please check existing columns.
- `TABVI_SetRows` and `TABVI_SetRow` take PHP arrays instead of JSON texts.
- `TABVI_UpdateRow` is renamed to `TABVI_SetRow`.
- `null` clears a value, also in `TABVI_SetRows`.
- Substitutes are checked (colour code for Badge, `true`/`false` only for Bool).
- The tile names every configuration problem; warning for columns without values.
- The tile keeps the margins Symcon sets and no longer lies under the title.

### 1.0 Build 1

- First version.
