<?php

declare(strict_types=1);

class TableView extends IPSModuleStrict
{
    private const TYPES = ['String', 'Integer', 'Float', 'Bool', 'Badge'];
    private const KEY_TYPES = ['String', 'Integer'];
    private const FORMATS = ['Number', 'Date', 'Time', 'DateTime'];

    private const DISPLAY_ALWAYS = 0;
    private const DISPLAY_IF_SPACE = 1;
    private const DISPLAY_NEVER = 2;

    private const STATUS_ACTIVE = 102;
    private const STATUS_INVALID_CONFIGURATION = 201;

    private const COLOR_PATTERN = '/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/';

    // ------------------------------------------------------------------
    // Lifecycle
    // ------------------------------------------------------------------

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Columns', json_encode([
            $this->DefaultColumn('id', 'ID', 'String', true, self::DISPLAY_NEVER),
            $this->DefaultColumn('name', $this->Translate('Name'), 'String', false, self::DISPLAY_ALWAYS)
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->RegisterPropertyString('Substitutes', '[]');
        $this->RegisterPropertyString('Sorting', '[]');
        $this->RegisterPropertyInteger('Borders', 1);
        $this->RegisterPropertyBoolean('ShowHeader', true);
        $this->RegisterPropertyString('EmptyText', $this->Translate('No entries'));

        $this->RegisterAttributeString('Rows', '[]');

        $this->ConfigureVisualization();
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        // Every column gets its summary for the list and the settings added in
        // later builds. Stored, then applied once more.
        $columns = $this->ReadList('Columns');
        $completed = array_map(fn(array $column): array => $this->CompleteColumn($column), $columns);
        if ($completed !== $columns) {
            IPS_SetProperty($this->InstanceID, 'Columns', json_encode($completed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            IPS_ApplyChanges($this->InstanceID);
            return;
        }

        $this->ConfigureVisualization();

        $problems = [];
        $this->ReadConfiguration($problems);
        foreach ($problems as $problem) {
            $this->LogMessage($problem, KL_WARNING);
        }
        $this->SetStatus($problems === [] ? self::STATUS_ACTIVE : self::STATUS_INVALID_CONFIGURATION);

        $this->Render(true);
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'Refresh':
                $this->Render(true);
                break;

            case 'UpdateColumnOptions':
                $this->UpdateColumnOptions((string) $Value);
                break;

            case 'Dialog':
                foreach ($this->DialogVisibility((string) $Value) as $name => $visible) {
                    $this->UpdateFormField($name, 'visible', $visible);
                }
                break;

            default:
                throw new InvalidArgumentException('Invalid Ident');
        }
    }

    public function GetConfigurationForm(): string
    {
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true, 512, JSON_THROW_ON_ERROR);
        $form['elements'] = $this->ApplyColumnOptions($form['elements'], $this->ColumnIDs($this->ReadList('Columns')));
        foreach ($form['elements'] as &$element) {
            if (($element['name'] ?? '') === 'Columns') {
                $element['form'] = $this->DialogCode($element['columns']);
            }
        }
        unset($element);

        return json_encode($form, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function GetVisualizationTile(): string
    {
        $json = json_encode(
            $this->BuildRenderData(),
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PRESERVE_ZERO_FRACTION
        );

        $html = (string) file_get_contents(__DIR__ . '/assets/index.html');
        return str_replace('/*DATA*/', 'let data = ' . $json . ';', $html);
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Replaces all rows. $Rows is a list of rows; each row is an array that
     * maps column IDs to values. A missing value and null both leave the
     * cell empty.
     */
    public function SetRows(array $Rows): bool
    {
        $key = $this->KeyField();
        if ($key === null) {
            return $this->ReportError('The column configuration is invalid.');
        }

        if (!array_is_list($Rows)) {
            return $this->ReportError('Rows must be a list of rows.');
        }

        $rows = [];
        $keys = [];
        foreach ($Rows as $row) {
            $row = $this->CleanRow($row);
            if ($row === null) {
                return $this->ReportError('Each row must be an array of column IDs and valid values.');
            }
            $value = $this->KeyValue($row, $key);
            if ($value === null) {
                return $this->ReportError('Each row needs a value in the key field.');
            }
            if (isset($keys[$value])) {
                return $this->ReportError('Duplicate key.');
            }
            $keys[$value] = true;
            $rows[] = $row;
        }

        $result = $this->ModifyRows(fn(array $current): array => $rows);
        $this->WarnUnusedColumns($rows);
        return $result;
    }

    /**
     * Inserts a row, or changes the given values of the existing row with the
     * same key. Values that are not given stay unchanged; null clears a value.
     */
    public function SetRow(array $Row): bool
    {
        $key = $this->KeyField();
        if ($key === null) {
            return $this->ReportError('The column configuration is invalid.');
        }

        $row = $this->CleanRow($Row, true);
        if ($row === null) {
            return $this->ReportError('The row must be an array of column IDs and valid values.');
        }
        $value = $this->KeyValue($row, $key);
        if ($value === null) {
            return $this->ReportError('The row needs a value in the key field.');
        }

        return $this->ModifyRows(function (array $rows) use ($row, $key, $value): array {
            foreach ($rows as &$existing) {
                if ($this->KeyValue($existing, $key) === $value) {
                    foreach ($row as $field => $fieldValue) {
                        if ($fieldValue === null) {
                            unset($existing[$field]);
                        } else {
                            $existing[$field] = $fieldValue;
                        }
                    }
                    return $rows;
                }
            }
            unset($existing);

            $rows[] = array_filter($row, fn(mixed $fieldValue): bool => $fieldValue !== null);
            return $rows;
        });
    }

    /** Removes the row with this key. Returns false if there is none. */
    public function DeleteRow(string $Key): bool
    {
        $key = $this->KeyField();
        if ($key === null) {
            return $this->ReportError('The column configuration is invalid.');
        }

        $found = false;
        $this->ModifyRows(function (array $rows) use ($key, $Key, &$found): array {
            $remaining = array_values(array_filter($rows, fn(array $row): bool => $this->KeyValue($row, $key) !== $Key));
            $found = count($remaining) !== count($rows);
            return $remaining;
        });

        return $found;
    }

    public function Clear(): void
    {
        $this->ModifyRows(fn(array $rows): array => []);
    }

    public function GetRows(): array
    {
        return $this->LoadRows();
    }

    // ------------------------------------------------------------------
    // Rows
    // ------------------------------------------------------------------

    private function ModifyRows(callable $Change): bool
    {
        if (!IPS_SemaphoreEnter('TABVI.Rows.' . $this->InstanceID, 5000)) {
            throw new RuntimeException($this->Translate('The table is busy. Please retry.'));
        }
        try {
            $rows = $Change($this->LoadRows());
            $json = $this->EncodeJSON(array_values($rows));
            if ($json !== $this->ReadAttributeString('Rows')) {
                $this->WriteAttributeString('Rows', $json);
            }
        } finally {
            IPS_SemaphoreLeave('TABVI.Rows.' . $this->InstanceID);
        }

        $this->Render(false);
        return true;
    }

    /**
     * Writes a warning to the message log when a column ID occurs in none of
     * the rows, typically a misspelled ID. Only when the set changes, so a
     * script that sets the rows regularly does not flood the log.
     */
    private function WarnUnusedColumns(array $Rows): void
    {
        $config = $this->ReadConfiguration();
        if ($config === null) {
            return;
        }
        $unused = [];
        if ($Rows !== []) {
            foreach (array_column($config['Columns'], 'ID') as $id) {
                $used = false;
                foreach ($Rows as $row) {
                    if (array_key_exists($id, $row)) {
                        $used = true;
                        break;
                    }
                }
                if (!$used) {
                    $unused[] = $id;
                }
            }
        }

        $signature = implode("\n", $unused);
        if ($signature === $this->GetBuffer('UnusedColumns')) {
            return;
        }
        $this->SetBuffer('UnusedColumns', $signature);
        if ($unused !== []) {
            $this->LogMessage(sprintf($this->Translate('No row has a value for the column(s) %s'), implode(', ', $unused)), KL_WARNING);
        }
    }

    private function LoadRows(): array
    {
        $rows = json_decode($this->ReadAttributeString('Rows'), true);
        return is_array($rows) && array_is_list($rows) ? $rows : [];
    }

    /**
     * Accepts scalars and value arrays ['value' => scalar, 'color' => '#hex'].
     * Null is kept only for SetRow, where it removes the value.
     */
    private function CleanRow(mixed $Row, bool $AllowNull = false): ?array
    {
        if (!is_array($Row) || ($Row !== [] && array_is_list($Row))) {
            return null;
        }

        $clean = [];
        foreach ($Row as $field => $value) {
            $field = (string) $field;
            if ($field === '') {
                return null;
            }
            if ($value === null) {
                if (!$AllowNull) {
                    continue;
                }
            } elseif (is_array($value)) {
                if (!array_key_exists('value', $value) || !$this->IsScalarValue($value['value'])) {
                    return null;
                }
                $color = $value['color'] ?? null;
                if ($color !== null && (!is_string($color) || preg_match(self::COLOR_PATTERN, $color) !== 1)) {
                    return null;
                }
                $value = $color === null ? $value['value'] : ['value' => $value['value'], 'color' => $color];
            } elseif (!is_scalar($value)) {
                return null;
            }
            $clean[$field] = $value;
        }

        return $clean;
    }

    private function IsScalarValue(mixed $Value): bool
    {
        return $Value === null || is_scalar($Value);
    }

    /** Key as string, or null if the row has no usable key. */
    private function KeyValue(array $Row, string $Field): ?string
    {
        $value = $Row[$Field] ?? null;
        if (is_array($value)) {
            $value = $value['value'] ?? null;
        }
        if (is_bool($value) || $value === null || !is_scalar($value)) {
            return null;
        }
        $value = (string) $value;
        return $value === '' ? null : $value;
    }

    // ------------------------------------------------------------------
    // Configuration
    // ------------------------------------------------------------------

    /**
     * Normalized configuration, or null with the problems listed.
     */
    private function ReadConfiguration(array &$Problems = []): ?array
    {
        $columns = [];
        $keyField = null;
        $keys = 0;

        foreach ($this->ReadList('Columns') as $index => $entry) {
            $row = $index + 1;
            $id = trim((string) ($entry['ID'] ?? ''));
            $type = (string) ($entry['Type'] ?? '');

            if ($id === '') {
                $Problems[] = sprintf($this->Translate('Column %d: ID is empty'), $row);
                continue;
            }
            if (isset($columns[$id])) {
                $Problems[] = sprintf($this->Translate('Column %d: ID "%s" is used twice'), $row, $id);
                continue;
            }
            if (!in_array($type, self::TYPES, true)) {
                $Problems[] = sprintf($this->Translate('Column %d: invalid type'), $row);
                continue;
            }
            $isKey = (bool) ($entry['Key'] ?? false);
            if ($isKey) {
                $keys++;
                $keyField = $id;
                if (!in_array($type, self::KEY_TYPES, true)) {
                    $Problems[] = sprintf($this->Translate('Column %d: the key must be of type String or Integer'), $row);
                }
            }

            $columns[$id] = [
                'ID'       => $id,
                'Caption'  => (string) ($entry['Caption'] ?? ''),
                'Type'     => $type,
                'Key'      => $isKey,
                'Display'  => max(self::DISPLAY_ALWAYS, min(self::DISPLAY_NEVER, (int) ($entry['Display'] ?? 0))),
                'Prefix'   => (string) ($entry['Prefix'] ?? ''),
                'Postfix'  => (string) ($entry['Postfix'] ?? ''),
                'Decimals' => max(0, min(10, (int) ($entry['Decimals'] ?? 0))),
                'Format'   => $type === 'Integer' && in_array($entry['Format'] ?? '', self::FORMATS, true) ? $entry['Format'] : 'Number',
                'Sortable' => (bool) ($entry['Sortable'] ?? true),
                'Group'    => (bool) ($entry['Group'] ?? false),
                'Top'      => (int) ($entry['VAlign'] ?? 0) === 1
            ];
        }

        if ($keys !== 1) {
            $Problems[] = $this->Translate('Exactly one column must be the key');
        }

        $substitutes = [];
        foreach ($this->ReadList('Substitutes') as $index => $entry) {
            $column = (string) ($entry['Column'] ?? '');
            $source = (string) ($entry['Source'] ?? '');
            if (!isset($columns[$column])) {
                $Problems[] = sprintf($this->Translate('Substitute %d: unknown column'), $index + 1);
                continue;
            }
            if (isset($substitutes[$column][$source])) {
                $Problems[] = sprintf($this->Translate('Substitute %d: value "%s" is defined twice'), $index + 1, $source);
                continue;
            }
            $substitute = (string) ($entry['Substitute'] ?? '');
            $type = $columns[$column]['Type'];
            if ($type === 'Badge' && preg_match(self::COLOR_PATTERN, $substitute) !== 1) {
                $Problems[] = sprintf($this->Translate('Substitute %d: "%s" is not a colour code like #43A047'), $index + 1, $substitute);
                continue;
            }
            $isBool = in_array($source, ['true', 'false'], true);
            if ($type === 'Bool' && !$isBool) {
                $Problems[] = sprintf($this->Translate('Substitute %d: a Bool column only has the values true and false'), $index + 1);
                continue;
            }
            if ($type !== 'Bool' && $type !== 'Badge' && $isBool) {
                $Problems[] = sprintf($this->Translate('Substitute %d: true and false only occur in Bool columns'), $index + 1);
                continue;
            }
            $substitutes[$column][$source] = $substitute;
        }

        $sorting = [];
        foreach ($this->ReadList('Sorting') as $index => $entry) {
            $column = (string) ($entry['Column'] ?? '');
            if (!isset($columns[$column])) {
                $Problems[] = sprintf($this->Translate('Sorting %d: unknown column'), $index + 1);
                continue;
            }
            foreach ($sorting as $existing) {
                if ($existing['Column'] === $column) {
                    $Problems[] = sprintf($this->Translate('Sorting %d: column is used twice'), $index + 1);
                    continue 2;
                }
            }
            $sorting[] = ['Column' => $column, 'Descending' => (int) ($entry['Direction'] ?? 0) === 1];
        }

        if ($Problems !== []) {
            return null;
        }

        return [
            'Columns'     => array_values($columns),
            'KeyField'    => $keyField,
            'Substitutes' => (object) array_map(fn(array $map): object => (object) $map, $substitutes),
            'Sorting'     => $sorting
        ];
    }

    private function KeyField(): ?string
    {
        return $this->ReadConfiguration()['KeyField'] ?? null;
    }

    private function ReadList(string $Property): array
    {
        $decoded = json_decode($this->ReadPropertyString($Property), true);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            return [];
        }
        return array_values(array_filter($decoded, 'is_array'));
    }

    private function DefaultColumn(string $ID, string $Caption, string $Type, bool $Key, int $Display): array
    {
        return [
            'ID' => $ID, 'Caption' => $Caption, 'Type' => $Type, 'Key' => $Key,
            'Display' => $Display, 'Prefix' => '', 'Postfix' => '', 'Format' => 'Number', 'Decimals' => 0,
            'Sortable' => true, 'Group' => false, 'VAlign' => 0, 'Details' => ''
        ];
    }

    /** Column with the settings of later builds and its summary for the list. */
    private function CompleteColumn(array $Column): array
    {
        $Column['Format'] = in_array($Column['Format'] ?? '', self::FORMATS, true) ? $Column['Format'] : 'Number';
        $Column['Details'] = $this->Details($Column);
        return $Column;
    }

    /** Short description of the type dependent settings for the column list. */
    private function Details(array $Column): string
    {
        $type = (string) ($Column['Type'] ?? '');
        $visible = $this->DialogVisibility($type);
        $parts = [];
        if ($visible['Format'] && ($Column['Format'] ?? 'Number') !== 'Number') {
            $parts[] = $this->Translate(['Date' => 'Date', 'Time' => 'Time', 'DateTime' => 'Date and time'][$Column['Format']] ?? 'Number');
        }
        if ($visible['Decimals']) {
            $parts[] = sprintf($this->Translate('%d decimals'), (int) ($Column['Decimals'] ?? 0));
        }
        $prefix = trim((string) ($Column['Prefix'] ?? ''));
        $postfix = trim((string) ($Column['Postfix'] ?? ''));
        if ($visible['Prefix'] && ($prefix !== '' || $postfix !== '')) {
            $parts[] = trim($prefix . ' … ' . $postfix);
        }
        return implode(' · ', $parts);
    }

    // ------------------------------------------------------------------
    // Visualization
    // ------------------------------------------------------------------

    private function BuildRenderData(): array
    {
        $problems = [];
        $config = $this->ReadConfiguration($problems);
        $data = [
            'InstanceID' => $this->InstanceID,
            'Borders'    => max(0, min(2, $this->ReadPropertyInteger('Borders'))),
            'Header'     => $this->ReadPropertyBoolean('ShowHeader'),
            'EmptyText'  => $this->ReadPropertyString('EmptyText'),
            'Error'      => $problems === [] ? '' : $this->Translate('Invalid configuration') . "\n" . implode("\n", $problems),
            'Columns'    => [],
            'Substitutes' => (object) [],
            'Sorting'    => [],
            'Rows'       => []
        ];
        if ($config === null) {
            return $data;
        }

        $fields = array_column($config['Columns'], 'ID');
        $data['Columns'] = $config['Columns'];
        $data['Substitutes'] = $config['Substitutes'];
        $data['Sorting'] = $config['Sorting'];
        foreach ($this->LoadRows() as $row) {
            $data['Rows'][] = (object) array_intersect_key($row, array_flip($fields));
        }

        return $data;
    }

    private function Render(bool $Force): void
    {
        $render = $this->EncodeJSON(['Type' => 'Render', 'Data' => $this->BuildRenderData()]);
        $hash = md5($render);
        if ($Force || $this->GetBuffer('RenderHash') !== $hash) {
            $this->SetBuffer('RenderHash', $hash);
            $this->UpdateVisualizationValue($render);
        }
    }

    private function ConfigureVisualization(): void
    {
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN')
            ? constant('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') : 1);
    }

    // ------------------------------------------------------------------
    // Form
    // ------------------------------------------------------------------

    /**
     * Called by the column list while the form is open, so new or renamed
     * columns can be chosen in the substitute and sorting lists before the
     * changes are applied.
     */
    private function UpdateColumnOptions(string $Columns): void
    {
        $decoded = json_decode($Columns, true);
        if (!is_array($decoded)) {
            return;
        }

        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true, 512, JSON_THROW_ON_ERROR);
        $elements = $this->ApplyColumnOptions($form['elements'], $this->ColumnIDs($decoded));
        foreach (['Substitutes', 'Sorting'] as $name) {
            $list = $this->FindElement($elements, $name);
            if ($list !== null) {
                $this->UpdateFormField($name, 'columns', json_encode($list['columns'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            }
        }
    }

    /** Settings of the column dialog that apply to the type. */
    private function DialogVisibility(string $Type): array
    {
        $affixes = in_array($Type, ['String', 'Integer', 'Float'], true);
        return [
            'Prefix'   => $affixes,
            'Postfix'  => $affixes,
            'Format'   => $Type === 'Integer',
            'Decimals' => $Type === 'Float'
        ];
    }

    /**
     * PHP code for the list parameter "form": Symcon runs it when the edit
     * dialog of a column opens, with the row in $Columns. It returns the edit
     * elements (translated here) with the visibility that fits the type; a
     * change of type follows via RequestAction 'Dialog'. Symcon only stores
     * list columns that have their own edit element, so every column keeps
     * one (Details a hidden one), although the dialog comes from "form".
     */
    private function DialogCode(array $Columns): string
    {
        $elements = [];
        foreach ($Columns as $column) {
            if (!isset($column['edit']) || $column['name'] === 'Details') {
                continue;
            }
            $element = $column['edit'];
            unset($element['visible']);
            $element['name'] = $column['name'];
            $element['caption'] = $this->Translate($column['caption']);
            if (isset($element['options'])) {
                foreach ($element['options'] as &$option) {
                    $option['caption'] = $this->Translate($option['caption']);
                }
                unset($option);
            }
            $elements[] = $element;
        }
        $table = [];
        foreach (self::TYPES as $type) {
            $table[$type] = $this->DialogVisibility($type);
        }

        // Symcon passes the row in the variable named like the list; it is no
        // plain array (see DataTable), an object without array access is cast.
        return '$R = isset($Columns) ? $Columns : [];' . "\n"
            . 'if (is_object($R) && !($R instanceof ArrayAccess)) { $R = (array)$R; }' . "\n"
            . '$T = isset($R[\'Type\']) ? (string)$R[\'Type\'] : \'String\';' . "\n"
            . '$Table = ' . var_export($table, true) . ';' . "\n"
            . '$V = isset($Table[$T]) ? $Table[$T] : $Table[\'String\'];' . "\n"
            . '$E = ' . var_export($elements, true) . ';' . "\n"
            . 'foreach ($E as &$X) {' . "\n"
            . '    if (isset($V[$X[\'name\']])) { $X[\'visible\'] = $V[$X[\'name\']]; }' . "\n"
            . '    if ($X[\'name\'] === \'Type\') { $X[\'onChange\'] = "IPS_RequestAction(\\$id, \'Dialog\', \\$Type);"; }' . "\n"
            . '}' . "\n"
            . 'return $E;';
    }

    private function ColumnIDs(array $Columns): array
    {
        $ids = [];
        foreach ($Columns as $column) {
            if (!is_array($column)) {
                continue;
            }
            $id = trim((string) ($column['ID'] ?? ''));
            if ($id !== '' && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    private function ApplyColumnOptions(array $Elements, array $IDs): array
    {
        $options = array_map(fn(string $id): array => ['caption' => $id, 'value' => $id], $IDs);

        foreach ($Elements as &$element) {
            if (isset($element['items']) && is_array($element['items'])) {
                $element['items'] = $this->ApplyColumnOptions($element['items'], $IDs);
            }
            if (($element['type'] ?? '') !== 'List' || !in_array($element['name'] ?? '', ['Substitutes', 'Sorting'], true)) {
                continue;
            }
            foreach ($element['columns'] as &$column) {
                if ($column['name'] === 'Column') {
                    $column['add'] = $IDs[0] ?? '';
                    $column['edit']['options'] = $options;
                }
            }
            unset($column);
        }
        unset($element);

        return $Elements;
    }

    private function FindElement(array $Elements, string $Name): ?array
    {
        foreach ($Elements as $element) {
            if (($element['name'] ?? '') === $Name) {
                return $element;
            }
            if (isset($element['items']) && is_array($element['items'])) {
                $found = $this->FindElement($element['items'], $Name);
                if ($found !== null) {
                    return $found;
                }
            }
        }
        return null;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function EncodeJSON(array|object $Value): string
    {
        return json_encode(
            $Value,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
    }

    private function ReportError(string $Message): bool
    {
        trigger_error($this->Translate($Message), E_USER_WARNING);
        return false;
    }
}
