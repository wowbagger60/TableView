<?php

declare(strict_types=1);

class TableView extends IPSModuleStrict
{
    private const TYPES = ['String', 'Integer', 'Float', 'Bool', 'Badge'];
    private const KEY_TYPES = ['String', 'Integer'];
    private const FORMATS = ['Number', 'Date', 'Time', 'DateTime'];
    private const FUNCTIONS = ['Max' => 'Highest value', 'Min' => 'Lowest value', 'Sum' => 'Sum', 'Count' => 'Count'];
    private const SUMMARY_PREFIX = 'Summary_';

    private const DISPLAY_ALWAYS = 0;
    private const DISPLAY_IF_SPACE = 1;
    private const DISPLAY_NEVER = 2;

    private const STATUS_ACTIVE = 102;
    private const STATUS_INVALID_CONFIGURATION = 201;

    // #RGB and #RRGGBB, with alpha #RGBA and #RRGGBBAA.
    private const COLOR_PATTERN = '/^#([0-9A-Fa-f]{3,4}|[0-9A-Fa-f]{6}|[0-9A-Fa-f]{8})$/';

    private const BADGE_DOT = 0;
    private const BADGE_ROW = 1;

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
        $this->RegisterPropertyString('Summaries', '[]');
        $this->RegisterPropertyInteger('ChangeScript', 0);

        $this->RegisterAttributeString('Rows', '[]');
        $this->RegisterAttributeString('Bindings', '[]');
        $this->RegisterAttributeString('Targets', '[]');

        $this->ConfigureVisualization();
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        // If lists are still to be completed, ApplyChanges runs once more;
        // problems are logged only then.
        $pending = $this->CompleteLists();
        $this->ConfigureVisualization();

        $problems = [];
        $config = $this->ReadConfiguration($problems);
        foreach ($pending ? [] : $problems as $problem) {
            $this->LogMessage($problem, KL_WARNING);
        }
        $script = $this->ReadPropertyInteger('ChangeScript');
        if (!$pending && $script > 0 && !IPS_ScriptExists($script)) {
            $this->LogMessage($this->Translate('The script on change does not exist'), KL_WARNING);
        }
        $this->SetStatus($problems === [] ? self::STATUS_ACTIVE : self::STATUS_INVALID_CONFIGURATION);

        // Bindings of deleted variables end; the others are registered again
        // and catch up on changes made while the instance was not running.
        $bindings = array_values(array_filter($this->LoadBindings(), fn(array $binding): bool => IPS_VariableExists($binding['VariableID'])));
        $this->SaveBindings($bindings);

        if ($config !== null) {
            $this->MaintainSummaries($config['Summaries']);
            if ($bindings !== []) {
                $this->ApplyBindings($bindings, false);
            }
            $this->UpdateSummaries();
        }

        $this->Render(true);
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        $bindings = $this->LoadBindings();
        if ($Message === VM_DELETE) {
            $this->SaveBindings(array_values(array_filter($bindings, fn(array $binding): bool => $binding['VariableID'] !== $SenderID)));
            return;
        }
        if ($Message !== VM_UPDATE || !($Data[1] ?? false)) {
            return;
        }
        $affected = array_values(array_filter($bindings, fn(array $binding): bool => $binding['VariableID'] === $SenderID));
        if ($affected !== [] && $this->KeyField() !== null) {
            $this->ApplyBindings($affected, false);
        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'Refresh':
                $this->Render(true);
                break;

            case 'Click':
                $this->HandleClick((string) $Value);
                break;

            case 'UpdateColumnOptions':
                $this->UpdateColumnOptions((string) $Value);
                break;

            case 'SubstituteDialog':
                $column = $this->FormColumnInfo()[(string) $Value] ?? null;
                foreach ($this->SubstituteVisibility($column) as $name => $visible) {
                    $this->UpdateFormField($name, 'visible', $visible);
                }
                $this->UpdateFormField('SourceNumber', 'digits', $this->SubstituteDigits($column));
                break;

            case 'RefreshSubstitutes':
                $this->RefreshSubstitutes((string) $Value);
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
        $this->SetBuffer('FormColumns', '');
        $form['elements'] = $this->ApplyColumnOptions($form['elements'], $this->ColumnInfo($this->ReadList('Columns')));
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
        $this->PruneRowData();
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

        $newKey = $row[$key];
        unset($row[$key]);
        return $this->ModifyRows(fn(array $rows): array => $this->MergeRow($rows, $key, $value, $row, $newKey));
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
        $this->PruneRowData();

        return $found;
    }

    public function Clear(): void
    {
        $this->ModifyRows(fn(array $rows): array => []);
        $this->PruneRowData();
    }

    public function GetRows(): array
    {
        return $this->LoadRows();
    }

    /**
     * Shows the value of a variable in the cell $Column of the row $Key and
     * keeps it current. $ChangedColumn, if not empty, gets the time of the
     * last change as Unix timestamp. A missing row is created. The binding
     * ends with the row (DeleteRow, SetRows without it, Clear), with the
     * variable or with UnbindVariable.
     */
    public function BindVariable(string $Key, string $Column, int $VariableID, string $ChangedColumn): bool
    {
        $key = $this->KeyField();
        if ($key === null) {
            return $this->ReportError('The column configuration is invalid.');
        }
        $Key = trim($Key);
        $Column = trim($Column);
        $ChangedColumn = trim($ChangedColumn);
        if ($Key === '' || $Column === '') {
            return $this->ReportError('Key and column must not be empty.');
        }
        if ($Column === $key || $ChangedColumn === $key || $Column === $ChangedColumn) {
            return $this->ReportError('The key column cannot be bound, and the two columns must differ.');
        }
        if (!IPS_VariableExists($VariableID)) {
            return $this->ReportError('The variable does not exist.');
        }

        $binding = ['Key' => $Key, 'Column' => $Column, 'VariableID' => $VariableID, 'ChangedColumn' => $ChangedColumn];
        $bindings = array_values(array_filter($this->LoadBindings(),
            fn(array $existing): bool => $existing['Key'] !== $Key || $existing['Column'] !== $Column));
        $bindings[] = $binding;
        $this->SaveBindings($bindings);
        $this->ApplyBindings([$binding], true);
        return true;
    }

    /** Ends the binding of this cell. Returns false if there is none. */
    public function UnbindVariable(string $Key, string $Column): bool
    {
        $bindings = $this->LoadBindings();
        $remaining = array_values(array_filter($bindings,
            fn(array $binding): bool => $binding['Key'] !== trim($Key) || $binding['Column'] !== trim($Column)));
        if (count($remaining) === count($bindings)) {
            return false;
        }
        $this->SaveBindings($remaining);
        return true;
    }

    /** All bindings: Key, Column, VariableID, ChangedColumn. */
    public function GetBindings(): array
    {
        return $this->LoadBindings();
    }

    /**
     * Sets what a click on the cell $Column of the row $Key does; with $Column
     * '' a click anywhere in the row, unless the cell has its own target.
     * A script (or a link to one) is run with TABVI_INSTANCE, TABVI_KEY and
     * TABVI_COLUMN; any other object is opened on the clicking client.
     * $TargetID 0 or 1 removes the target. The target ends with the row.
     */
    public function SetTarget(string $Key, string $Column, int $TargetID): bool
    {
        $config = $this->ReadConfiguration();
        if ($config === null) {
            return $this->ReportError('The column configuration is invalid.');
        }
        $Key = trim($Key);
        $Column = trim($Column);
        if ($Column !== '' && !in_array($Column, array_column($config['Columns'], 'ID'), true)) {
            return $this->ReportError('The column does not exist.');
        }
        $keyField = $config['KeyField'];
        $exists = false;
        foreach ($this->LoadRows() as $row) {
            if ($this->KeyValue($row, $keyField) === $Key) {
                $exists = true;
                break;
            }
        }
        if (!$exists) {
            return $this->ReportError('The row does not exist.');
        }
        if ($TargetID > 1 && !IPS_ObjectExists($TargetID)) {
            return $this->ReportError('The target object does not exist.');
        }

        $targets = array_values(array_filter($this->LoadTargets(),
            fn(array $target): bool => $target['Key'] !== $Key || $target['Column'] !== $Column));
        if ($TargetID > 1) {
            $targets[] = ['Key' => $Key, 'Column' => $Column, 'TargetID' => $TargetID];
        }
        $this->SaveTargets($targets);
        $this->Render(false);
        return true;
    }

    /** All targets: Key, Column ('' for the whole row), TargetID. */
    public function GetTargets(): array
    {
        return $this->LoadTargets();
    }

    // ------------------------------------------------------------------
    // Rows
    // ------------------------------------------------------------------

    private function ModifyRows(callable $Change, bool $FromBinding = false): bool
    {
        if (!IPS_SemaphoreEnter('TABVI.Rows.' . $this->InstanceID, 5000)) {
            throw new RuntimeException($this->Translate('The table is busy. Please retry.'));
        }
        try {
            $old = $this->LoadRows();
            $rows = array_values($Change($old));
            $json = $this->EncodeJSON($rows);
            $changed = $json !== $this->ReadAttributeString('Rows');
            if ($changed) {
                $this->WriteAttributeString('Rows', $json);
            }
        } finally {
            IPS_SemaphoreLeave('TABVI.Rows.' . $this->InstanceID);
        }

        $this->Render(false);
        if ($changed) {
            $this->UpdateSummaries();
            $this->RunChangeScript($old, $rows, $FromBinding);
        }
        return true;
    }

    /**
     * Changes the given values of the row with key $Key: null removes a
     * value. A missing row is added with $NewKey in the key field, unless
     * $NewKey is null. The key value of an existing row stays as it is.
     */
    private function MergeRow(array $Rows, string $KeyField, string $Key, array $Values, mixed $NewKey): array
    {
        foreach ($Rows as &$existing) {
            if ($this->KeyValue($existing, $KeyField) === $Key) {
                foreach ($Values as $field => $value) {
                    if ($value === null) {
                        unset($existing[$field]);
                    } else {
                        $existing[$field] = $value;
                    }
                }
                return $Rows;
            }
        }
        unset($existing);

        if ($NewKey !== null) {
            $Rows[] = [$KeyField => $NewKey] + array_filter($Values, fn(mixed $value): bool => $value !== null);
        }
        return $Rows;
    }

    /** Value without its colour. */
    private function Plain(mixed $Value): mixed
    {
        return is_array($Value) ? ($Value['value'] ?? null) : $Value;
    }

    // ------------------------------------------------------------------
    // Script on change
    // ------------------------------------------------------------------

    /**
     * Runs the script on change once with all changed values. Changes the
     * script makes itself do not run it again; neither do changes by other
     * scripts made while it runs. Changes of bound variables made meanwhile
     * are collected and given to the script in a further run, because the
     * script itself never writes through a binding.
     */
    private function RunChangeScript(array $Old, array $New, bool $FromBinding): void
    {
        $script = $this->ReadPropertyInteger('ChangeScript');
        if ($script <= 0 || !IPS_ScriptExists($script)) {
            return;
        }
        $key = $this->KeyField();
        if ($key === null) {
            return;
        }
        $changes = $this->Changes($Old, $New, $key);
        if ($changes === []) {
            return;
        }

        $lock = 'TABVI.Script.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            return;
        }
        $running = $this->GetBuffer('ScriptRunning') === '1';
        if ($running && $FromBinding) {
            $pending = json_decode($this->GetBuffer('PendingChanges'), true);
            $this->SetBuffer('PendingChanges', $this->EncodeJSON(array_merge(is_array($pending) ? $pending : [], $changes)));
        }
        if (!$running) {
            $this->SetBuffer('ScriptRunning', '1');
        }
        IPS_SemaphoreLeave($lock);
        if ($running) {
            return;
        }

        try {
            while ($changes !== []) {
                IPS_RunScriptWaitEx($script, ['INSTANCE' => $this->InstanceID, 'CHANGES' => $this->EncodeJSON($changes)]);

                // Collected changes run the script once more; checked and
                // cleared under the lock, so none is lost in between.
                IPS_SemaphoreEnter($lock, 5000);
                $pending = json_decode($this->GetBuffer('PendingChanges'), true);
                $changes = is_array($pending) ? $pending : [];
                $this->SetBuffer('PendingChanges', '');
                if ($changes === []) {
                    $this->SetBuffer('ScriptRunning', '');
                }
                IPS_SemaphoreLeave($lock);
            }
        } finally {
            if ($changes !== []) {
                $this->SetBuffer('ScriptRunning', '');
                $this->SetBuffer('PendingChanges', '');
            }
        }
    }

    /**
     * Changed values as a list of key, column, old and new value, with the
     * whole row after the change (a removed row as it was before).
     */
    private function Changes(array $Old, array $New, string $KeyField): array
    {
        $index = function (array $rows) use ($KeyField): array {
            $indexed = [];
            foreach ($rows as $row) {
                $indexed['k' . $this->KeyValue($row, $KeyField)] = $row;
            }
            return $indexed;
        };
        $before = $index($Old);
        $after = $index($New);

        $changes = [];
        foreach (array_keys($after + $before) as $k) {
            $a = $before[$k] ?? [];
            $b = $after[$k] ?? [];
            $row = array_map(fn(mixed $value): mixed => $this->Plain($value), $after[$k] ?? $a);
            foreach (array_keys($b + $a) as $field) {
                if (($a[$field] ?? null) !== ($b[$field] ?? null)) {
                    $changes[] = [
                        'key'    => substr((string) $k, 1),
                        'column' => (string) $field,
                        'old'    => $this->Plain($a[$field] ?? null),
                        'new'    => $this->Plain($b[$field] ?? null),
                        'row'    => $row
                    ];
                }
            }
        }
        return $changes;
    }

    // ------------------------------------------------------------------
    // Bound variables
    // ------------------------------------------------------------------

    private function LoadBindings(): array
    {
        $bindings = json_decode($this->ReadAttributeString('Bindings'), true);
        return is_array($bindings) && array_is_list($bindings) ? $bindings : [];
    }

    /** Stores the bindings and registers exactly the bound variables. */
    private function SaveBindings(array $Bindings): void
    {
        $json = $this->EncodeJSON($Bindings);
        if ($json !== $this->ReadAttributeString('Bindings')) {
            $this->WriteAttributeString('Bindings', $json);
        }

        $wanted = array_values(array_unique(array_column($Bindings, 'VariableID')));
        $registered = $this->GetMessageList();
        foreach ($registered as $sender => $messages) {
            if (!in_array($sender, $wanted, true)) {
                foreach ($messages as $message) {
                    $this->UnregisterMessage($sender, $message);
                }
            }
        }
        foreach ($wanted as $variable) {
            foreach ([VM_UPDATE, VM_DELETE] as $message) {
                if (!in_array($message, $registered[$variable] ?? [], true)) {
                    $this->RegisterMessage($variable, $message);
                }
            }
        }
    }

    /** Writes the current values of the bound variables into the rows. */
    private function ApplyBindings(array $Bindings, bool $Create): void
    {
        $config = $this->ReadConfiguration();
        if ($config === null) {
            return;
        }
        $keyField = $config['KeyField'];
        $integerKey = false;
        foreach ($config['Columns'] as $column) {
            if ($column['ID'] === $keyField) {
                $integerKey = $column['Type'] === 'Integer';
            }
        }

        $this->ModifyRows(function (array $rows) use ($Bindings, $Create, $keyField, $integerKey): array {
            foreach ($Bindings as $binding) {
                $variable = $binding['VariableID'];
                if (!IPS_VariableExists($variable)) {
                    continue;
                }
                $values = [$binding['Column'] => GetValue($variable)];
                if ($binding['ChangedColumn'] !== '') {
                    // 0: never changed since it was created; the cell stays empty.
                    $changed = IPS_GetVariable($variable)['VariableChanged'];
                    $values[$binding['ChangedColumn']] = $changed > 0 ? $changed : null;
                }
                $key = $binding['Key'];
                $newKey = $integerKey && preg_match('/^-?\d+$/', $key) === 1 ? (int) $key : $key;
                $rows = $this->MergeRow($rows, $keyField, $key, $values, $Create ? $newKey : null);
            }
            return $rows;
        }, true);
    }

    /** Ends the bindings and targets of rows that no longer exist. */
    private function PruneRowData(): void
    {
        $bindings = $this->LoadBindings();
        $targets = $this->LoadTargets();
        if ($bindings === [] && $targets === []) {
            return;
        }
        $rows = $this->LoadRows();
        $key = $rows === [] ? null : $this->KeyField();
        $keys = $key === null ? [] : array_map(fn(array $row): ?string => $this->KeyValue($row, $key), $rows);
        $exists = fn(array $entry): bool => in_array($entry['Key'], $keys, true);

        $remaining = array_values(array_filter($bindings, $exists));
        if (count($remaining) !== count($bindings)) {
            $this->SaveBindings($remaining);
        }
        $remaining = array_values(array_filter($targets, $exists));
        if (count($remaining) !== count($targets)) {
            $this->SaveTargets($remaining);
            $this->Render(false);
        }
    }

    // ------------------------------------------------------------------
    // Targets
    // ------------------------------------------------------------------

    private function LoadTargets(): array
    {
        $targets = json_decode($this->ReadAttributeString('Targets'), true);
        return is_array($targets) && array_is_list($targets) ? $targets : [];
    }

    private function SaveTargets(array $Targets): void
    {
        $json = $this->EncodeJSON($Targets);
        if ($json !== $this->ReadAttributeString('Targets')) {
            $this->WriteAttributeString('Targets', $json);
        }
    }

    /** Target of a cell: its own, else the one of the row; 0 if none. */
    private function FindTarget(string $Key, string $Column): int
    {
        $row = 0;
        foreach ($this->LoadTargets() as $target) {
            if ($target['Key'] !== $Key) {
                continue;
            }
            if ($target['Column'] === $Column && $Column !== '') {
                return $target['TargetID'];
            }
            if ($target['Column'] === '') {
                $row = $target['TargetID'];
            }
        }
        return $row;
    }

    /** Script to run for a target: the script itself or the one a link points to; 0 otherwise. */
    private function ResolveScriptTarget(int $ID): int
    {
        if ($ID <= 1 || !IPS_ObjectExists($ID)) {
            return 0;
        }
        if (IPS_LinkExists($ID)) {
            $ID = (int) IPS_GetLink($ID)['TargetID'];
        }
        return ($ID > 1 && IPS_ScriptExists($ID)) ? $ID : 0;
    }

    /**
     * Click on a cell whose target is a script. Other targets are opened by
     * the tile itself, on the clicking client only.
     */
    private function HandleClick(string $Value): void
    {
        $click = json_decode($Value, true);
        if (!is_array($click) || !is_string($click['key'] ?? null) || !is_string($click['column'] ?? null)) {
            return;
        }
        $script = $this->ResolveScriptTarget($this->FindTarget($click['key'], $click['column']));
        if ($script > 0) {
            IPS_RunScriptEx($script, [
                'TABVI_INSTANCE' => (string) $this->InstanceID,
                'TABVI_KEY'      => $click['key'],
                'TABVI_COLUMN'   => $click['column']
            ]);
        }
    }

    // ------------------------------------------------------------------
    // Summaries
    // ------------------------------------------------------------------

    /** Creates, renames and removes the summary variables. */
    private function MaintainSummaries(array $Summaries): void
    {
        $active = [];
        foreach ($Summaries as $position => $summary) {
            $this->MaintainVariable($summary['Ident'], $summary['DefaultName'], $summary['VariableType'], '', $position + 1, true);
            if ($summary['Name'] !== '') {
                $id = $this->GetIDForIdent($summary['Ident']);
                if (IPS_GetName($id) !== $summary['Name']) {
                    IPS_SetName($id, $summary['Name']);
                }
            }
            $active[] = $summary['Ident'];
        }
        foreach (IPS_GetChildrenIDs($this->InstanceID) as $child) {
            $ident = IPS_GetObject($child)['ObjectIdent'];
            if (str_starts_with($ident, self::SUMMARY_PREFIX) && !in_array($ident, $active, true)) {
                $this->UnregisterVariable($ident);
            }
        }
    }

    /** Writes the summary variables whose value has changed. */
    private function UpdateSummaries(): void
    {
        $config = $this->ReadConfiguration();
        if ($config === null || $config['Summaries'] === []) {
            return;
        }
        $rows = $this->LoadRows();
        foreach ($config['Summaries'] as $summary) {
            if (@IPS_GetObjectIDByIdent($summary['Ident'], $this->InstanceID) === false) {
                continue;
            }
            $value = $this->SummaryValue($summary, $rows);
            if ($this->GetValue($summary['Ident']) !== $value) {
                $this->SetValue($summary['Ident'], $value);
            }
        }
    }

    /**
     * Highest and lowest value: for Bool "at least one true" and "all true".
     * Sum: for Bool the number of true. Count: values that are true or not 0.
     * In a Badge column true counts as 1 and false as 0. Values that do not
     * fit the type are skipped; without values the result is 0 or false.
     */
    private function SummaryValue(array $Summary, array $Rows): bool|int|float
    {
        $bool = $Summary['ColumnType'] === 'Bool';
        $values = [];
        foreach ($Rows as $row) {
            $value = $this->Plain($row[$Summary['Column']] ?? null);
            if ($Summary['ColumnType'] === 'Badge' && is_bool($value)) {
                $value = (int) $value;
            }
            if ($bool ? is_bool($value) : (is_int($value) || is_float($value))) {
                $values[] = $value;
            }
        }

        $result = match ($Summary['Function']) {
            'Max'   => $bool ? in_array(true, $values, true) : ($values === [] ? 0 : max($values)),
            'Min'   => $bool ? $values !== [] && !in_array(false, $values, true) : ($values === [] ? 0 : min($values)),
            'Sum'   => $bool ? count(array_filter($values)) : array_sum($values),
            'Count' => count(array_filter($values, fn(mixed $value): bool => $value === true || (!is_bool($value) && $value != 0)))
        };

        return match ($Summary['VariableType']) {
            VARIABLETYPE_BOOLEAN => (bool) $result,
            VARIABLETYPE_FLOAT   => (float) $result,
            default              => (int) round((float) $result)
        };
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
                'Top'      => (int) ($entry['VAlign'] ?? 0) === 1,
                'Divider'  => (bool) ($entry['Divider'] ?? false),
                'Row'      => $type === 'Badge' && (int) ($entry['BadgeStyle'] ?? self::BADGE_DOT) === self::BADGE_ROW
            ];
        }

        if ($keys !== 1) {
            $Problems[] = $this->Translate('Exactly one column must be the key');
        }

        $substitutes = [];
        foreach ($this->ReadList('Substitutes') as $index => $entry) {
            $column = (string) ($entry['Column'] ?? '');
            if (!isset($columns[$column])) {
                $Problems[] = sprintf($this->Translate('Substitute %d: unknown column'), $index + 1);
                continue;
            }
            $type = $columns[$column]['Type'];
            [$source, $substitute] = $this->SubstituteValues($entry, $type, $columns[$column]['Row']);
            if (isset($substitutes[$column][$source])) {
                $Problems[] = sprintf($this->Translate('Substitute %d: value "%s" is defined twice'), $index + 1, $source);
                continue;
            }
            // A colour picked as transparent ('') shows no colour.
            $transparent = $substitute === '' && $this->IsPickerSubstitute($entry);
            if ($type === 'Badge' && !$transparent && preg_match(self::COLOR_PATTERN, $substitute) !== 1) {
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

        $summaries = [];
        foreach ($this->ReadList('Summaries') as $index => $entry) {
            $column = (string) ($entry['Column'] ?? '');
            $function = (string) ($entry['Function'] ?? '');
            if (!isset($columns[$column])) {
                $Problems[] = sprintf($this->Translate('Summary %d: unknown column'), $index + 1);
                continue;
            }
            $type = $columns[$column]['Type'];
            if ($type === 'String') {
                $Problems[] = sprintf($this->Translate('Summary %d: a String column has no summary'), $index + 1);
                continue;
            }
            if (!isset(self::FUNCTIONS[$function])) {
                $Problems[] = sprintf($this->Translate('Summary %d: invalid function'), $index + 1);
                continue;
            }
            // The ident stays when the list is reordered, so events on the
            // variable keep working.
            $ident = self::SUMMARY_PREFIX . (preg_match('/^[A-Za-z0-9_]+$/', $column) === 1 ? $column : substr(md5($column), 0, 8)) . '_' . $function;
            if (isset($summaries[$ident])) {
                $Problems[] = sprintf($this->Translate('Summary %d: defined twice'), $index + 1);
                continue;
            }
            $caption = $columns[$column]['Caption'] !== '' ? $columns[$column]['Caption'] : $column;
            $summaries[$ident] = [
                'Ident'        => $ident,
                'Column'       => $column,
                'ColumnType'   => $type,
                'Function'     => $function,
                'Name'         => trim((string) ($entry['Name'] ?? '')),
                'DefaultName'  => $caption . ': ' . $this->Translate(self::FUNCTIONS[$function]),
                'VariableType' => match (true) {
                    $function === 'Count', $type === 'Bool' && $function === 'Sum' => VARIABLETYPE_INTEGER,
                    $type === 'Bool'  => VARIABLETYPE_BOOLEAN,
                    $type === 'Float' => VARIABLETYPE_FLOAT,
                    default           => VARIABLETYPE_INTEGER
                }
            ];
        }

        if ($Problems !== []) {
            return null;
        }

        return [
            'Columns'     => array_values($columns),
            'KeyField'    => $keyField,
            'Substitutes' => (object) array_map(fn(array $map): object => (object) $map, $substitutes),
            'Sorting'     => $sorting,
            'Summaries'   => array_values($summaries)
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
            'Sortable' => true, 'Group' => false, 'VAlign' => 0, 'BadgeStyle' => self::BADGE_DOT,
            'Divider' => false, 'Details' => ''
        ];
    }

    /**
     * Every column gets its summary for the list and the settings added in
     * later builds. Substitutes get the fields of the dialog (entries of
     * earlier builds are converted) and their value and substitute as text for
     * the list. The configuration is valid without them, so the instance works
     * right away. Symcon refuses IPS_ApplyChanges of an instance within its own
     * ApplyChanges, so a timer stores the lists afterwards, unless they have
     * been changed again meanwhile. Returns whether that is pending.
     */
    private function CompleteLists(): bool
    {
        $columns = $this->ReadList('Columns');
        $completed = array_map(fn(array $column): array => $this->CompleteColumn($column), $columns);
        $info = $this->ColumnInfo($completed);
        $substitutes = $this->ReadList('Substitutes');
        $completedSubstitutes = array_map(fn(array $entry): array => $this->CompleteSubstitute($entry, $info), $substitutes);

        $conditions = [];
        $changes = [];
        foreach (['Columns' => [$columns, $completed], 'Substitutes' => [$substitutes, $completedSubstitutes]] as $property => [$old, $new]) {
            if ($new === $old) {
                continue;
            }
            $conditions[] = sprintf("IPS_GetProperty(%d, '%s') === %s", $this->InstanceID, $property, var_export($this->ReadPropertyString($property), true));
            $changes[] = sprintf("IPS_SetProperty(%d, '%s', %s);", $this->InstanceID, $property, var_export(json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), true));
        }
        if ($changes !== []) {
            $this->RegisterOnceTimer('CompleteLists', sprintf(
                'if (%s) { %s IPS_ApplyChanges(%d); }',
                implode(' && ', $conditions),
                implode(' ', $changes),
                $this->InstanceID
            ));
        }
        return $changes !== [];
    }

    /** Column with the settings of later builds and its summary for the list. */
    private function CompleteColumn(array $Column): array
    {
        $Column['Format'] = in_array($Column['Format'] ?? '', self::FORMATS, true) ? $Column['Format'] : 'Number';
        $Column['BadgeStyle'] = (int) ($Column['BadgeStyle'] ?? self::BADGE_DOT) === self::BADGE_ROW ? self::BADGE_ROW : self::BADGE_DOT;
        $Column['Divider'] = (bool) ($Column['Divider'] ?? false);
        $Column['Details'] = $this->Details($Column);
        return $Column;
    }

    /** Short description of the settings that have no column of their own in the list. */
    private function Details(array $Column): string
    {
        $type = (string) ($Column['Type'] ?? '');
        $visible = $this->DialogVisibility($type);
        $parts = [];
        if ($visible['Format'] && ($Column['Format'] ?? 'Number') !== 'Number') {
            $parts[] = $this->Translate(['Date' => 'Date', 'Time' => 'Time', 'DateTime' => 'Date and time'][$Column['Format']] ?? 'Number');
        }
        if ($visible['BadgeStyle'] && (int) ($Column['BadgeStyle'] ?? 0) === self::BADGE_ROW) {
            $parts[] = $this->Translate('Row background');
        }
        if ($visible['Decimals']) {
            $parts[] = sprintf($this->Translate('%d decimals'), (int) ($Column['Decimals'] ?? 0));
        }
        $prefix = trim((string) ($Column['Prefix'] ?? ''));
        $postfix = trim((string) ($Column['Postfix'] ?? ''));
        if ($visible['Prefix'] && ($prefix !== '' || $postfix !== '')) {
            $parts[] = trim($prefix . ' … ' . $postfix);
        }
        if ($Column['Divider'] ?? false) {
            $parts[] = $this->Translate('Divider on the left');
        }
        return implode(' · ', $parts);
    }

    // ------------------------------------------------------------------
    // Substitutes
    // ------------------------------------------------------------------

    /** Type, row background and decimals per column ID, from the column list. */
    private function ColumnInfo(array $Columns): array
    {
        $info = [];
        foreach ($Columns as $column) {
            if (!is_array($column)) {
                continue;
            }
            $id = trim((string) ($column['ID'] ?? ''));
            if ($id === '' || isset($info[$id])) {
                continue;
            }
            $type = (string) ($column['Type'] ?? 'String');
            $info[$id] = [
                'Type'     => $type,
                'Row'      => $type === 'Badge' && (int) ($column['BadgeStyle'] ?? self::BADGE_DOT) === self::BADGE_ROW,
                'Decimals' => max(0, min(10, (int) ($column['Decimals'] ?? 0)))
            ];
        }
        return $info;
    }

    /** Columns while the form is open: unsaved changes if any, else the saved ones. */
    private function FormColumnInfo(): array
    {
        $buffered = json_decode($this->GetBuffer('FormColumns'), true);
        return is_array($buffered) ? $buffered : $this->ColumnInfo($this->ReadList('Columns'));
    }

    /** Entries of the dialog have a colour field; those of builds before 10 only Source and Substitute. */
    private function IsPickerSubstitute(array $Entry): bool
    {
        return array_key_exists('Color', $Entry);
    }

    /**
     * Value and substitute as compared and shown: the value from the field
     * that fits the type, for a Badge the colour code ('' = transparent),
     * with the opacity only for a row background.
     */
    private function SubstituteValues(array $Entry, string $Type, bool $Row): array
    {
        if (!$this->IsPickerSubstitute($Entry)) {
            return [(string) ($Entry['Source'] ?? ''), (string) ($Entry['Substitute'] ?? '')];
        }
        $number = $Entry['SourceNumber'] ?? 0;
        $number = is_numeric($number) ? $number + 0 : 0;
        $source = match ($Type) {
            'Bool'    => ($Entry['SourceBool'] ?? 'true') === 'false' ? 'false' : 'true',
            'Integer' => (string) (int) round((float) $number),
            'Float'   => (string) (float) $number,
            default   => (string) ($Entry['SourceText'] ?? '')
        };
        if ($Type !== 'Badge') {
            return [$source, (string) ($Entry['Text'] ?? '')];
        }
        $color = (int) ($Entry['Color'] ?? -1);
        if ($color < 0) {
            return [$source, ''];
        }
        $code = sprintf('#%06X', $color & 0xFFFFFF);
        $opacity = max(0, min(100, (int) ($Entry['Opacity'] ?? 100)));
        if ($Row && $opacity < 100) {
            $code .= sprintf('%02X', (int) round($opacity * 255 / 100));
        }
        return [$source, $code];
    }

    /**
     * Substitute with all fields of the dialog and Source and Substitute as
     * text for the list. Entries of earlier builds are converted when their
     * value fits the type of the column; the others stay as they are, so the
     * problem is still reported.
     */
    private function CompleteSubstitute(array $Entry, array $Info): array
    {
        $column = $Info[(string) ($Entry['Column'] ?? '')] ?? null;
        if (!$this->IsPickerSubstitute($Entry)) {
            if ($column === null) {
                return $Entry;
            }
            $source = (string) ($Entry['Source'] ?? '');
            $substitute = (string) ($Entry['Substitute'] ?? '');
            $type = $column['Type'];
            if (($type === 'Badge' && preg_match(self::COLOR_PATTERN, $substitute) !== 1)
                || (in_array($type, ['Integer', 'Float'], true) && !is_numeric($source))
                || ($type === 'Bool' && !in_array($source, ['true', 'false'], true))) {
                return $Entry;
            }
            $Entry['SourceText'] = $source;
            $Entry['SourceBool'] = $source === 'false' ? 'false' : 'true';
            $Entry['SourceNumber'] = is_numeric($source) ? $source + 0 : 0;
            if ($type === 'Badge') {
                [$Entry['Color'], $Entry['Opacity']] = $this->ParseColor($substitute);
                $Entry['Text'] = '';
            } else {
                $Entry['Text'] = $substitute;
                $Entry['Color'] = -1;
                $Entry['Opacity'] = 100;
            }
        }
        $Entry += ['SourceText' => '', 'SourceBool' => 'true', 'SourceNumber' => 0, 'Text' => '', 'Color' => -1, 'Opacity' => 100];

        $type = $column['Type'] ?? 'String';
        [$source, $substitute] = $this->SubstituteValues($Entry, $type, $column['Row'] ?? false);
        if ($type === 'Badge') {
            $opacity = max(0, min(100, (int) $Entry['Opacity']));
            $substitute = (int) $Entry['Color'] < 0 ? $this->Translate('Transparent')
                : substr($substitute, 0, 7) . (($column['Row'] ?? false) && $opacity < 100 ? ' · ' . $opacity . ' %' : '');
        }
        $Entry['Source'] = $source;
        $Entry['Substitute'] = $substitute;
        return $Entry;
    }

    /** Colour code as colour (integer) and opacity in percent. */
    private function ParseColor(string $Code): array
    {
        $hex = substr($Code, 1);
        if (strlen($hex) <= 4) {
            $hex = implode('', array_map(fn(string $digit): string => $digit . $digit, str_split($hex)));
        }
        $opacity = strlen($hex) === 8 ? (int) round(hexdec(substr($hex, 6, 2)) * 100 / 255) : 100;
        return [(int) hexdec(substr($hex, 0, 6)), $opacity];
    }

    /** Fields of the substitute dialog that apply to the column. */
    private function SubstituteVisibility(?array $Column): array
    {
        $type = $Column['Type'] ?? 'String';
        $number = in_array($type, ['Integer', 'Float'], true);
        return [
            'SourceText'   => !$number && $type !== 'Bool',
            'SourceBool'   => $type === 'Bool',
            'SourceNumber' => $number,
            'Text'         => $type !== 'Badge',
            'Color'        => $type === 'Badge',
            'Opacity'      => $type === 'Badge' && ($Column['Row'] ?? false)
        ];
    }

    private function SubstituteDigits(?array $Column): int
    {
        return ($Column['Type'] ?? '') === 'Float' ? (int) $Column['Decimals'] : 0;
    }

    /** Updates the text of value and substitute in the open list after an edit. */
    private function RefreshSubstitutes(string $Rows): void
    {
        $rows = json_decode($Rows, true);
        if (!is_array($rows) || !array_is_list($rows)) {
            return;
        }
        $info = $this->FormColumnInfo();
        $rows = array_map(fn(mixed $row): array => $this->CompleteSubstitute(is_array($row) ? $row : [], $info), $rows);
        $this->UpdateFormField('Substitutes', 'values', json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * PHP code for the "form" of the substitute list: the dialog asks for the
     * value in the type of the chosen column (text, true/false, number) and
     * for a Badge column for a colour instead of a text, with the opacity for
     * a row background. A change of column follows via 'SubstituteDialog'.
     */
    private function SubstituteDialogCode(array $ListColumns, array $Info): string
    {
        $elements = [];
        foreach ($ListColumns as $column) {
            if (!isset($column['edit']) || in_array($column['name'], ['Source', 'Substitute'], true)) {
                continue;
            }
            $element = $column['edit'];
            unset($element['visible']);
            $element['name'] = $column['name'];
            $element['caption'] = $this->Translate($column['caption']);
            if ($column['name'] === 'Column') {
                $element['options'] = array_map(fn(string $id): array => ['caption' => $id, 'value' => $id], array_map('strval', array_keys($Info)));
            } elseif (isset($element['options'])) {
                foreach ($element['options'] as &$option) {
                    $option['caption'] = $this->Translate($option['caption']);
                }
                unset($option);
            }
            $elements[] = $element;
        }
        $table = ['' => $this->SubstituteVisibility(null) + ['Digits' => 0]];
        foreach ($Info as $id => $column) {
            $table['c' . $id] = $this->SubstituteVisibility($column) + ['Digits' => $this->SubstituteDigits($column)];
        }

        return '$R = isset($Substitutes) ? $Substitutes : [];' . "\n"
            . 'if (is_object($R) && !($R instanceof ArrayAccess)) { $R = (array)$R; }' . "\n"
            . '$C = isset($R[\'Column\']) ? \'c\' . $R[\'Column\'] : \'\';' . "\n"
            . '$Table = ' . var_export($table, true) . ';' . "\n"
            . '$V = isset($Table[$C]) ? $Table[$C] : $Table[\'\'];' . "\n"
            . '$E = ' . var_export($elements, true) . ';' . "\n"
            . 'foreach ($E as &$X) {' . "\n"
            . '    if (isset($V[$X[\'name\']])) { $X[\'visible\'] = $V[$X[\'name\']]; }' . "\n"
            . '    if ($X[\'name\'] === \'SourceNumber\') { $X[\'digits\'] = $V[\'Digits\']; }' . "\n"
            . '    if ($X[\'name\'] === \'Column\') { $X[\'onChange\'] = "IPS_RequestAction(\\$id, \'SubstituteDialog\', \\$Column);"; }' . "\n"
            . '}' . "\n"
            . 'return $E;';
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
            'Rows'       => [],
            'Targets'    => []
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
        // Deleted target objects are left out; scripts are run by the module.
        foreach ($this->LoadTargets() as $target) {
            if (IPS_ObjectExists($target['TargetID'])) {
                $data['Targets'][] = $target + ['Script' => $this->ResolveScriptTarget($target['TargetID']) > 0];
            }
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

        // The substitute dialog needs the types of the unsaved columns, also
        // for a change of column in the open dialog.
        $info = $this->ColumnInfo($decoded);
        $this->SetBuffer('FormColumns', json_encode($info, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true, 512, JSON_THROW_ON_ERROR);
        $elements = $this->ApplyColumnOptions($form['elements'], $info);
        foreach (['Substitutes', 'Sorting', 'Summaries'] as $name) {
            $list = $this->FindElement($elements, $name);
            if ($list !== null) {
                $this->UpdateFormField($name, 'columns', json_encode($list['columns'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                if (isset($list['form'])) {
                    $this->UpdateFormField($name, 'form', $list['form']);
                }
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
            'Decimals' => $Type === 'Float',
            'BadgeStyle' => $Type === 'Badge'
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

    private function ApplyColumnOptions(array $Elements, array $Info): array
    {
        $IDs = array_map('strval', array_keys($Info));
        $options = array_map(fn(string $id): array => ['caption' => $id, 'value' => $id], $IDs);

        foreach ($Elements as &$element) {
            if (isset($element['items']) && is_array($element['items'])) {
                $element['items'] = $this->ApplyColumnOptions($element['items'], $Info);
            }
            if (($element['type'] ?? '') === 'List' && ($element['name'] ?? '') === 'Substitutes') {
                $element['form'] = $this->SubstituteDialogCode($element['columns'], $Info);
            }
            if (($element['type'] ?? '') !== 'List' || !in_array($element['name'] ?? '', ['Substitutes', 'Sorting', 'Summaries'], true)) {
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
