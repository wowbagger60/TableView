# TableView

[Deutsch](README.de.md) | English

Module for the IP-Symcon tile visualization by Ueli Schweizer / Cassanis Automation.
Prefix: `TABVI`.

TableView shows a table in a tile, for example network devices with status, IP
and MAC, open windows by room or shutters. The columns are defined in the
instance configuration, the rows are filled by scripts or bound directly to
variables.

- Data types String, Integer, Float, Bool and Badge (coloured dot or coloured row)
- Substitutes per column, e.g. `0` → "Online" or `0` → `#E53935`
- Grouping: equal values in consecutive rows are merged
- Default sorting by several columns, re-sorting by click
- Columns shown only if there is space; detail view with all columns
- Invalid values are marked in the table
- Bind cells to variables: they follow the variable without events
- Summaries as status variables (e.g. "at least one light on") for alarms
- A script on every change, with old and new values
- Click targets per cell or row: run a script or open an object

## Contents

1. [Requirements](#1-requirements)
2. [Installation and first test](#2-installation-and-first-test)
3. [Columns](#3-columns)
4. [Substitutes and badges](#4-substitutes-and-badges)
5. [Sorting](#5-sorting)
6. [Tile](#6-tile)
7. [Invalid values](#7-invalid-values)
8. [PHP API](#8-php-api)
9. [Binding variables](#9-binding-variables)
10. [Summaries](#10-summaries)
11. [Script on change](#11-script-on-change)
12. [Click targets](#12-click-targets)
13. [Limits](#13-limits)
14. [Support](#14-support)
15. [Changes](#15-changes)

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
| Divider on the left | Sets the column apart from its left neighbour with a stronger line, to group columns visually |
| Badge display | Badge only: dot or row background, see [badges](#4-substitutes-and-badges) |

The edit dialog shows only the settings that fit the type. In the list, the
column "Details" sums up prefix, postfix, format, decimals, row background and
divider.

Numbers, dates and times are right-aligned and formatted in the browser's language. Bool without
substitutes is shown as ✓ or –.

**Divider on the left** works with every setting of "Lines"; in a grid it is also
wider. If there is no space for the column, the line moves to the next column
shown. There is no line left of the first column.

**Grouping** is hierarchical: a second grouped column is only merged within a
group of the first. For a group to stay together, put the column first in the
sorting. When sorted by another column, the same value simply appears several
times.

## 4. Substitutes and badges

The "Substitutes" list replaces values of a column: column, value, substitute.
The edit dialog asks for the value in the type of the chosen column: text for
String and Badge, `true`/`false` for Bool, a number for Integer and Float (with
the decimals of the column). In a Badge column the substitute is a colour from
the colour picker instead of a text, see below.

If a column has substitutes, **every** value needs one. Any other value is an
error (see [Invalid values](#7-invalid-values)).

A **Badge** column shows only a coloured dot. The colour comes from a substitute
or directly as a colour code from the script (`#43A047` or `#4A4`):

| Column | Value | Colour |
|---|---|---|
| status | 0 | red |
| status | 1 | yellow |
| status | 2 | green |

In a substitute the colour **Transparent** means no colour: no dot, the row
stays neutral, and it is no error. Choose colours that are visible in both the
light and the dark theme.

**Opacity in scripts:** A colour code can have two more digits for the opacity, from `00`
(transparent) to `FF` (opaque): `#RRGGBBAA`, short `#RGBA`. Without them the
colour is opaque, so `#E53935` is the same as `#E53935FF`. Some values:

| Opacity | Digits | Example |
|---|---|---|
| 100 % | `FF` (or leave out) | `#E53935` |
| 75 % | `C0` | `#E53935C0` |
| 50 % | `80` | `#E5393580` |
| 25 % | `40` | `#E5393540` |
| 12 % | `20` | `#E5393520` |

A partly transparent colour mixes with the background of the tile and so fits
both the light and the dark theme. This applies to badges and to the text colour
of values (`['value' => …, 'color' => …]`).

**Row background:** With "Badge display: Row background" the Badge column shows
no dot but colours the background of the whole row. The column itself is then
not shown, only in the detail view. Important rows are marked without making the
table colourful. Only here the dialog also asks for the **opacity** (100 % =
full colour):

| Column | Value | Colour | Opacity |
|---|---|---|---|
| alarm | 0 | red | 100 % |
| alarm | 1 | yellow | 100 % |
| alarm | 2 | blue | 25 % |
| alarm | 3 | Transparent | |

Rows without a value in the column or with a transparent colour stay neutral. The text keeps the colour of
the theme if it is readable on the row colour, otherwise it becomes black or
white. If several Badge columns use this display, the first one that gives the
row a colour wins; this sets priorities, e.g. alarm before warning. Sorting and
summaries work with the value as usual.

To show the same value as a dot and as text, create two columns, e.g. `dot`
(Badge) and `state` (Integer with substitute `0` → "Open"), and send the value
in both: `['dot' => 0, 'state' => 0]`.

When the configuration is applied, the module checks the substitutes: each value
may occur only once per column, and `true`/`false` only occur in Bool and Badge
columns. Substitutes of build 9 and earlier (substitute as text or colour code)
are taken over into the dialog on the first apply; the list shows them as
before.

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
  "Never", including hidden ones. A click on a merged cell does nothing. If the
  cell or the row has a [click target](#12-click-targets), the target applies
  instead of the detail view.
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
| `TABVI_BindVariable(int $InstanceID, string $Key, string $Column, int $VariableID, string $ChangedColumn): bool` | Binds a cell to a variable, see [Binding variables](#9-binding-variables) |
| `TABVI_UnbindVariable(int $InstanceID, string $Key, string $Column): bool` | Ends the binding of this cell. `false` if there is none. |
| `TABVI_GetBindings(int $InstanceID): array` | Returns all bindings |
| `TABVI_SetTarget(int $InstanceID, string $Key, string $Column, int $TargetID): bool` | Sets the click target of a cell, with `$Column = ''` of the whole row; `0` removes it. See [click targets](#12-click-targets) |
| `TABVI_GetTargets(int $InstanceID): array` | Returns all click targets (Key, Column, TargetID) |

Keys are compared as text: `5` and `"5"` are the same row. The key value of an
existing row stays as it is. Values without a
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

## 9. Binding variables

Instead of an event with a script for every variable, the cell is bound to the
variable. The module writes the current value at once and then on every change.

```php
TABVI_BindVariable($TableID, $Key, $Column, $VariableID, $ChangedColumn);
```

- `$Key`: key of the row, as text. A missing row is created.
- `$Column`: column that gets the value of the variable.
- `$ChangedColumn`: column that gets the time of the last change (Unix
  timestamp, fits an Integer column with format "Date and time"), or `''`. If
  the variable was never changed since it was created, the cell stays empty.

The value is taken as it is; substitutes turn it into texts like "Open". A
binding ends with its row (`TABVI_DeleteRow`, `TABVI_SetRows` without the row,
`TABVI_Clear`), with the variable or with `TABVI_UnbindVariable`. Binding the
same cell again replaces the old binding. Bindings survive a restart; changes in
the meantime are caught up at start.

So the table is built once by an initialization script that only needs to run
again when the list changes:

```php
$TableID = 12345;

$lights = [
    ['id' => 11111, 'room' => 'Kitchen', 'name' => 'Ceiling'],
    ['id' => 22222, 'room' => 'Office',  'name' => 'Floor lamp']
];

TABVI_SetRows($TableID, $lights);
foreach ($lights as $light) {
    TABVI_BindVariable($TableID, (string) $light['id'], 'status', $light['id'], 'since');
}
```

## 10. Summaries

In the "Evaluation" section, the list "Summaries" creates status variables
below the instance. The module recalculates them after every change and writes
them only when the value changes. For alarms, attach an event to the variable
like to any other.

| Function | Integer, Float, Badge | Bool |
|---|---|---|
| Highest value | maximum | at least one true |
| Lowest value | minimum | all true |
| Sum | sum | number of true |
| Count (true or not 0) | number of values not 0 | number of true |

- The variable has the type of the column (Bool, Integer, Float); Count and the
  sum of a Bool column are Integer. If the column type changes, the variable is
  created anew.
- Values that do not fit the type and empty values do not count. Without values
  the summary is 0 or false. For badges numbers count, and `true` as 1 and
  `false` as 0; colour codes do not count.
- Without a name the variable is called like column and function, e.g.
  "Status: Highest value", and can be renamed in the object tree. A name in the
  list is set on every apply.
- The order of the list can change without the variables being created anew.
  Changing the column ID gives a new variable.
- A String column has no summary.

## 11. Script on change

In the "Evaluation" section a script can be chosen. It runs once after every
change of the rows, whether it comes from `TABVI_SetRow`, `TABVI_SetRows`,
`TABVI_DeleteRow`, `TABVI_Clear` or a bound variable. The summaries are already
updated by then.

| `$_IPS` | Content |
|---|---|
| `INSTANCE` | ID of the TableView instance |
| `CHANGES` | JSON list of the changed values: `key`, `column`, `old`, `new` and `row` |

`row` is the whole row after the change, including the columns that are not
shown. So the script has all values at hand without `TABVI_GetRows`. For a new
row `old` is `null`, for a removed row `new`; `row` is then the row before it was
removed. Values come without font colour; if only the colour changes, the value
is still listed.

The script may write to the table itself. These changes do not run it again,
nor do changes other scripts make at exactly that time. If a bound variable
changes while the script runs, however, nothing is lost: the script runs once
more afterwards, with exactly these changes. The module waits until the script
has finished, so it should be short.

If the script writes back to a bound column, for example to turn `true`/`false`
into a number, it should check `is_bool($change['new'])`. Then it reacts only to
values of the variable and not to `null` when a row is removed.

Example: counting switch-ons.

```php
<?php
$TableID = (int) $_IPS['INSTANCE'];
foreach (json_decode($_IPS['CHANGES'], true) as $change) {
    if ($change['column'] === 'status' && $change['old'] === false && $change['new'] === true) {
        $row = $change['row'];
        TABVI_SetRow($TableID, ['id' => $row['id'], 'count' => ($row['count'] ?? 0) + 1]);
    }
}
```

## 12. Click targets

`TABVI_SetTarget` sets what a click on a cell does:

- **Script** (or a link to a script): the module runs it. It gets
  `$_IPS['TABVI_INSTANCE']` (the table), `$_IPS['TABVI_KEY']` (the key of the row)
  and `$_IPS['TABVI_COLUMN']` (the clicked column).
- **Any other object**, e.g. a variable or category: the tile opens it, only on
  the device where it was clicked. A logged variable shows its history this way.

With `$Column = ''` the target applies to the whole row, that is to all cells
without a target of their own. Cells and rows with a target show a hover; there
the click replaces the detail view. The row must exist. Its targets end with it
(`DeleteRow`, `SetRows` without it, `Clear`). Targets on deleted objects do
nothing.

Example: a click on the status switches the light, a click on the rest of the
row opens the history.

```php
// Initialization
TABVI_SetRow($TableID, ['id' => 'kitchen', 'name' => 'Kitchen']);
TABVI_BindVariable($TableID, 'kitchen', 'status', $LightID, 'since');
TABVI_SetTarget($TableID, 'kitchen', 'status', $ToggleScriptID);
TABVI_SetTarget($TableID, 'kitchen', '', $LightID);
```

```php
// Script $ToggleScriptID
$table = (int) $_IPS['TABVI_INSTANCE'];
foreach (TABVI_GetBindings($table) as $binding) {
    if ($binding['Key'] === $_IPS['TABVI_KEY'] && $binding['Column'] === $_IPS['TABVI_COLUMN']) {
        RequestAction($binding['VariableID'], !GetValue($binding['VariableID']));
    }
}
```

The binding shows the new value without the script writing to the table.

## 13. Limits

- Meant for up to about 50 rows. Every change sends the whole table to the tile.
- No search, no filter.

## 14. Support

This module is free of charge. Donations to support the author are gratefully
accepted: PayPal to ueli.schweizer@cassanis.fr

## 15. Changes

### 1.0 Build 11

- New setting "Divider on the left" per column, to group columns visually.
- Fixed: applying the configuration reported that the instance is busy with an
  operation it started itself (re-entrant call refused).

### 1.0 Build 10

- The substitute dialog asks for the value in the type of the column (text,
  true/false, number). Badge columns get a colour picker instead of the colour
  code, with Transparent for "no colour", and for a row background the opacity
  in percent. Existing substitutes are taken over.

### 1.0 Build 9

- Badge display "Row background": the Badge column colours the whole row and is
  not shown itself. The text becomes black or white where needed.
- Colour codes with opacity: `#RRGGBBAA` and `#RGBA`.
- Click targets: `TABVI_SetTarget` and `TABVI_GetTargets`. A click on a cell or
  row runs a script or opens an object.

- Script on change: if a bound variable changes while the script runs, the
  script runs once more with that change. Before, it was lost, e.g. when a door
  and a motion detector switched almost at the same time.
- Summaries of a Badge column count `true` as 1 and `false` as 0. Before, only
  numbers counted, so "Highest value" was always 0 with `true`/`false`.

### 1.0 Build 8

- Bound variable never changed since it was created: the column for the time
  of change stays empty instead of 01.01.1970.
- Script on change: every entry in `CHANGES` contains the whole row in `row`.

### 1.0 Build 7

- `TABVI_BindVariable` binds a cell to a variable; it follows the variable
  without an event. Also `TABVI_UnbindVariable` and `TABVI_GetBindings`.
- Summaries: highest and lowest value, sum or count of a column as a status
  variable, e.g. for alarms.
- Script on change: runs once after every change, with old and new values.
  What it writes itself does not run it again.
- `TABVI_SetRow` keeps the key value of an existing row.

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
