<?php
// Standalone behavioural tests, not a substitute for the Symcon kernel.
declare(strict_types=1);

const KL_WARNING = 10206;
const VM_DELETE = 10602;
const VM_UPDATE = 10603;
const VARIABLETYPE_BOOLEAN = 0;
const VARIABLETYPE_INTEGER = 1;
const VARIABLETYPE_FLOAT = 2;

// Variables, objects and scripts of a minimal kernel.
$GLOBALS['vars'] = [];      // id => ['value' => ..., 'changed' => ts]
$GLOBALS['objects'] = [];   // id => ['parent' => id, 'ident' => ..., 'name' => ...]
$GLOBALS['scripts'] = [];   // id => callable(array $ips)
$GLOBALS['nextID'] = 90000;
function IPS_VariableExists(int $id): bool { return isset($GLOBALS['vars'][$id]); }
function GetValue(int $id): mixed { return $GLOBALS['vars'][$id]['value']; }
function IPS_GetVariable(int $id): array { return ['VariableChanged' => $GLOBALS['vars'][$id]['changed']]; }
function IPS_ScriptExists(int $id): bool { return isset($GLOBALS['scripts'][$id]); }
function IPS_RunScriptWaitEx(int $id, array $params): string { ($GLOBALS['scripts'][$id])($params); return ''; }
function IPS_RunScriptEx(int $id, array $params): bool { $GLOBALS['started'][] = [$id, $params]; return true; }
function IPS_ObjectExists(int $id): bool { return isset($GLOBALS['vars'][$id]) || isset($GLOBALS['scripts'][$id]) || isset($GLOBALS['links'][$id]) || isset($GLOBALS['objects'][$id]); }
function IPS_LinkExists(int $id): bool { return isset($GLOBALS['links'][$id]); }
function IPS_GetLink(int $id): array { return ['TargetID' => $GLOBALS['links'][$id]]; }
function IPS_GetChildrenIDs(int $id): array { return array_keys(array_filter($GLOBALS['objects'], fn($o) => $o['parent'] === $id)); }
function IPS_GetObject(int $id): array { return ['ObjectIdent' => $GLOBALS['objects'][$id]['ident']]; }
function IPS_GetName(int $id): string { return $GLOBALS['objects'][$id]['name']; }
function IPS_SetName(int $id, string $name): bool { $GLOBALS['objects'][$id]['name'] = $name; return true; }
function IPS_GetObjectIDByIdent(string $ident, int $parent): int|false {
    foreach ($GLOBALS['objects'] as $id => $o) { if ($o['parent'] === $parent && $o['ident'] === $ident) { return $id; } }
    trigger_error('ident not found', E_USER_WARNING); return false;
}
/** Sets a kernel variable and notifies the instances that registered it. */
function setVariable(int $id, mixed $value, int $changed): void {
    $old = $GLOBALS['vars'][$id]['value'] ?? null;
    $GLOBALS['vars'][$id] = ['value' => $value, 'changed' => $changed];
    foreach ($GLOBALS['instances'] as $instance) {
        if (in_array(VM_UPDATE, $instance->messages[$id] ?? [], true)) { $instance->MessageSink(0, $id, VM_UPDATE, [$value, $old !== $value, $old, $changed]); }
    }
}

$GLOBALS['locks'] = [];

function IPS_SemaphoreEnter(string $name, int $timeout): bool {
    if (isset($GLOBALS['locks'][$name])) { return false; }
    $GLOBALS['locks'][$name] = true;
    return true;
}
function IPS_SemaphoreLeave(string $name): void { unset($GLOBALS['locks'][$name]); }
function IPS_SetProperty(int $id, string $name, mixed $value): bool { $GLOBALS['instances'][$id]->properties[$name] = $value; return true; }
function IPS_GetProperty(int $id, string $name): mixed { return $GLOBALS['instances'][$id]->properties[$name]; }
function IPS_ApplyChanges(int $id): bool { $GLOBALS['instances'][$id]->applies++; apply($GLOBALS['instances'][$id]); return true; }
/** Like the kernel: refuses a nested call; once timers run after ApplyChanges. */
function apply(IPSModuleStrict $m): void {
    if ($GLOBALS['applying'][$m->InstanceID] ?? false) { throw new RuntimeException('FAIL: re-entrant IPS_ApplyChanges'); }
    $GLOBALS['applying'][$m->InstanceID] = true;
    try { $m->ApplyChanges(); } finally { $GLOBALS['applying'][$m->InstanceID] = false; }
    $timers = $m->onceTimers;
    $m->onceTimers = [];
    if ($m->holdTimers) { $m->heldTimers = $timers; return; }
    foreach ($timers as $code) { eval($code); }
}

class IPSModuleStrict {
    public int $InstanceID;
    public array $properties = [], $attributes = [], $buffers = [], $log = [], $formFields = [], $messages = [];
    public int $visualization = 0, $status = 0, $renders = 0, $applies = 0;
    public array $onceTimers = [], $heldTimers = [];
    public bool $holdTimers = false;
    public string $renderData = '';
    public function __construct(int $id) { $this->InstanceID = $id; $GLOBALS['instances'][$id] = $this; }
    public function Create(): void {}
    public function ApplyChanges(): void {}
    protected function RegisterPropertyString(string $id, string $value): void { $this->properties[$id] ??= $value; }
    protected function RegisterPropertyInteger(string $id, int $value): void { $this->properties[$id] ??= $value; }
    protected function RegisterPropertyBoolean(string $id, bool $value): void { $this->properties[$id] ??= $value; }
    protected function RegisterAttributeString(string $id, string $value): void { $this->attributes[$id] ??= $value; }
    protected function ReadPropertyString(string $id): string { return $this->properties[$id]; }
    protected function ReadPropertyInteger(string $id): int { return $this->properties[$id]; }
    protected function ReadPropertyBoolean(string $id): bool { return $this->properties[$id]; }
    protected function ReadAttributeString(string $id): string { return $this->attributes[$id]; }
    protected function WriteAttributeString(string $id, string $value): void { $this->attributes[$id] = $value; }
    protected function RegisterOnceTimer(string $ident, string $code): void { $this->onceTimers[$ident] = $code; }
    protected function SetStatus(int $value): void { $this->status = $value; }
    protected function SetVisualizationType(int $value): void { $this->visualization = $value; }
    protected function GetBuffer(string $id): string { return $this->buffers[$id] ?? ''; }
    protected function SetBuffer(string $id, string $value): void { $this->buffers[$id] = $value; }
    protected function LogMessage(string $message, int $type): void { $this->log[] = $message; }
    protected function UpdateVisualizationValue(string $value): void { $this->renderData = $value; $this->renders++; }
    protected function Translate(string $value): string { return $value; }
    protected function RegisterMessage(int $sender, int $message): void { $this->messages[$sender][] = $message; }
    protected function UnregisterMessage(int $sender, int $message): void {
        $this->messages[$sender] = array_values(array_diff($this->messages[$sender] ?? [], [$message]));
        if ($this->messages[$sender] === []) { unset($this->messages[$sender]); }
    }
    protected function GetMessageList(): array { return $this->messages; }
    protected function MaintainVariable(string $ident, string $name, int $type, string $profile, int $position, bool $keep): void {
        $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        if ($id !== false && $GLOBALS['objects'][$id]['type'] !== $type) { unset($GLOBALS['objects'][$id], $GLOBALS['vars'][$id]); $id = false; }
        if ($id === false) {
            $id = $GLOBALS['nextID']++;
            $GLOBALS['objects'][$id] = ['parent' => $this->InstanceID, 'ident' => $ident, 'name' => $name, 'type' => $type];
            $GLOBALS['vars'][$id] = ['value' => [false, 0, 0.0][$type], 'changed' => 0];
        }
    }
    protected function UnregisterVariable(string $ident): void { $id = IPS_GetObjectIDByIdent($ident, $this->InstanceID); unset($GLOBALS['objects'][$id], $GLOBALS['vars'][$id]); }
    protected function GetIDForIdent(string $ident): int { return IPS_GetObjectIDByIdent($ident, $this->InstanceID); }
    protected function GetValue(string $ident): mixed { return GetValue($this->GetIDForIdent($ident)); }
    protected function SetValue(string $ident, mixed $value): bool { setVariable($this->GetIDForIdent($ident), $value, time()); return true; }
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void {}
    protected function UpdateFormField(string $field, string $parameter, mixed $value): void { $this->formFields[$field][$parameter] = $value; }
}
require __DIR__ . '/../TableView/module.php';

$checks = 0;
function check(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $message); }
    $GLOBALS['checks']++;
}
function column(string $id, string $type = 'String', array $extra = []): array {
    return array_merge(['ID' => $id, 'Caption' => ucfirst($id), 'Type' => $type, 'Key' => false,
        'Display' => 0, 'Prefix' => '', 'Postfix' => '', 'Decimals' => 1, 'Sortable' => true, 'Group' => false, 'VAlign' => 0], $extra);
}
function instance(int $id, array $properties = []): TableView {
    $m = new TableView($id); $m->Create();
    foreach ($properties as $key => $value) { $m->properties[$key] = is_array($value) ? json_encode($value) : $value; }
    apply($m); return $m;
}
function render(TableView $m): array { return json_decode($m->renderData, true)['Data']; }
function expectWarning(callable $call, mixed $expected, string $message): void {
    $warnings = 0;
    set_error_handler(function () use (&$warnings) { $warnings++; return true; });
    try { check($call() === $expected && $warnings === 1, $message); }
    finally { restore_error_handler(); }
}

$windows = [
    column('id', 'String', ['Key' => true, 'Display' => 2]),
    column('room', 'String', ['Group' => true, 'VAlign' => 1]),
    column('dot', 'Badge', ['Caption' => '']),
    column('stateText', 'Integer', ['Display' => 1]),
    column('since', 'String', ['Display' => 1])
];
$substitutes = [
    ['Column' => 'dot', 'Source' => '0', 'Substitute' => '#FB8C00'],
    ['Column' => 'stateText', 'Source' => '0', 'Substitute' => 'Open']
];
$sorting = [['Column' => 'room', 'Direction' => 0], ['Column' => 'since', 'Direction' => 1]];

// ---------------------------------------------------------------- defaults and configuration
$m = instance(10);
check($m->status === 102 && $m->visualization === 1, 'default configuration is valid, legacy HTML fallback');
check(render($m)['Rows'] === [] && render($m)['Error'] === '', 'empty table renders');
check(array_column(render($m)['Columns'], 'ID') === ['id', 'name'], 'default columns');
define('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN', 2);

$m = instance(11, ['Columns' => $windows, 'Substitutes' => $substitutes, 'Sorting' => $sorting]);
check($m->status === 102 && $m->visualization === 2, 'window configuration is valid, fullscreen tile');
$data = render($m);
check(array_column($data['Columns'], 'ID') === ['id', 'room', 'dot', 'stateText', 'since'], 'columns in order');
check(!array_key_exists('Field', $data['Columns'][0]), 'no separate field any more');
check(array_column($data['Columns'], 'Key') === [true, false, false, false, false], 'key flag reaches the tile');
check($data['Columns'][1]['Top'] === true && $data['Columns'][1]['Group'] === true, 'grouping and vertical alignment passed');
check($data['Substitutes'] === ['dot' => ['0' => '#FB8C00'], 'stateText' => ['0' => 'Open']], 'substitutes per column ID');
check($data['Sorting'] === [['Column' => 'room', 'Descending' => false], ['Column' => 'since', 'Descending' => true]], 'default sorting in order');

$bad = instance(12, ['Columns' => [column('a'), column('a'), column(''), column('b', 'Date')]]);
check($bad->status === 201, 'invalid configuration sets error status');
check(count($bad->log) === 4, 'every problem logged: duplicate ID, empty ID, invalid type, no key');
$error = render($bad)['Error'];
check(substr_count($error, "\n") === 4 && str_contains($error, 'Column 3: ID is empty') && render($bad)['Rows'] === [], 'tile lists every configuration problem');
expectWarning(fn() => $bad->SetRow(['a' => 'x']), false, 'API rejected while the configuration is invalid');

$bad = instance(13, ['Columns' => [column('a', 'Float', ['Key' => true])]]);
check($bad->status === 201, 'key must be String or Integer');
$bad = instance(14, ['Columns' => [column('a', 'String', ['Key' => true]), column('b', 'String', ['Key' => true])]]);
check($bad->status === 201, 'only one key column');
$bad = instance(15, ['Columns' => $windows, 'Substitutes' => [['Column' => 'nope', 'Source' => '1', 'Substitute' => 'x'],
    ['Column' => 'dot', 'Source' => '0', 'Substitute' => '#000'], ['Column' => 'dot', 'Source' => '0', 'Substitute' => '#111']],
    'Sorting' => [['Column' => 'room', 'Direction' => 0], ['Column' => 'room', 'Direction' => 1], ['Column' => 'x', 'Direction' => 0]]]);
check($bad->status === 201 && count($bad->log) === 4, 'unknown and duplicate substitutes and sort columns reported');

// Substitute checks.
$typed = [column('id', 'String', ['Key' => true]), column('dot', 'Badge'), column('ok', 'Bool'), column('n', 'Integer')];
$bad = instance(16, ['Columns' => $typed, 'Substitutes' => [['Column' => 'dot', 'Source' => '1', 'Substitute' => 'E90107']]]);
check($bad->status === 201 && str_contains($bad->log[0], '"E90107" is not a colour code'), 'badge substitute must be a colour code');
$bad = instance(17, ['Columns' => $typed, 'Substitutes' => [['Column' => 'ok', 'Source' => '1', 'Substitute' => 'Yes']]]);
check($bad->status === 201 && str_contains($bad->log[0], 'only has the values true and false'), 'Bool substitute needs true or false');
$bad = instance(18, ['Columns' => $typed, 'Substitutes' => [['Column' => 'id', 'Source' => 'false', 'Substitute' => 'No'], ['Column' => 'n', 'Source' => 'true', 'Substitute' => 'x']]]);
check($bad->status === 201 && count($bad->log) === 2, 'true and false only in Bool columns');
$good = instance(19, ['Columns' => $typed, 'Substitutes' => [['Column' => 'dot', 'Source' => 'true', 'Substitute' => '#43A047'],
    ['Column' => 'ok', 'Source' => 'false', 'Substitute' => 'No'], ['Column' => 'n', 'Source' => '2', 'Substitute' => 'Two']]]);
check($good->status === 102, 'valid substitutes, a badge may map true and false');

// ---------------------------------------------------------------- API
$m = instance(20, ['Columns' => $windows, 'Substitutes' => $substitutes, 'Sorting' => $sorting]);
check($m->SetRow(['id' => 'w1', 'room' => 'Living', 'dot' => 0, 'since' => '08:12']), 'row inserted');
check($m->SetRow(['id' => 'w2', 'room' => 'Living', 'dot' => 1]), 'second row inserted');
check(count($m->GetRows()) === 2, 'two rows');
check($m->SetRow(['id' => 'w1', 'dot' => 1, 'since' => null]), 'partial update');
check($m->GetRows()[0] === ['id' => 'w1', 'room' => 'Living', 'dot' => 1], 'only given values changed, null clears a value');
check($m->SetRow(['id' => 'w3', 'room' => null, 'extra' => 'kept']), 'insert ignores null values');
check($m->GetRows()[2] === ['id' => 'w3', 'extra' => 'kept'], 'values without a column are stored');
check(!isset(render($m)['Rows'][2]['extra']), 'values without a column are not sent to the tile');
check($m->SetRow(['id' => 'w4', 'since' => ['value' => '3 days', 'color' => '#E53935']]), 'value array with colour accepted');
check($m->GetRows()[3]['since'] === ['value' => '3 days', 'color' => '#E53935'], 'value array stored');
check($m->SetRow(['id' => 'w5', 'since' => ['value' => 'x']]) && $m->GetRows()[4]['since'] === 'x', 'value array without colour stored as plain value');
expectWarning(fn() => $m->SetRow(['id' => 'w6', 'since' => ['value' => 'x', 'color' => 'red']]), false, 'invalid colour rejected');
expectWarning(fn() => $m->SetRow(['id' => 'w6', 'since' => [1, 2]]), false, 'nested list rejected');
expectWarning(fn() => $m->SetRow(['room' => 'x']), false, 'row without key rejected');
expectWarning(fn() => $m->SetRow(['id' => '']), false, 'empty key rejected');
expectWarning(fn() => $m->SetRow([1, 2]), false, 'list rejected');
check($m->DeleteRow('w2') && !$m->DeleteRow('w2'), 'delete once');
check(array_column($m->GetRows(), 'id') === ['w1', 'w3', 'w4', 'w5'], 'order kept after delete');

check($m->SetRows([['id' => 'a', 'room' => 'R'], ['id' => 'b', 'since' => null]]) && count($m->GetRows()) === 2, 'set rows replaces all');
check($m->GetRows()[1] === ['id' => 'b'], 'null in SetRows means no value');
expectWarning(fn() => $m->SetRows([['id' => 'a'], ['id' => 'a']]), false, 'duplicate keys rejected');
expectWarning(fn() => $m->SetRows(['id' => 'a']), false, 'single row instead of a list rejected');
expectWarning(fn() => $m->SetRows([['room' => 'x']]), false, 'row without key rejected in set');
check(count($m->GetRows()) === 2, 'rejected set changes nothing');
check($m->SetRows([]) && $m->GetRows() === [], 'empty set allowed');

$m->SetRows([['id' => 'a']]);
$m->Clear();
check($m->GetRows() === [], 'clear');
check($GLOBALS['locks'] === [], 'locks released');

// Columns without a value in any row are reported once per change.
$m = instance(22, ['Columns' => $windows]);
$m->SetRows([['id' => 'a', 'room' => 'R', 'dot' => 0, 'stateText' => 0, 'Since' => 'x']]);
check($m->log === ['No row has a value for the column(s) since'], 'misspelled column reported');
$m->SetRows([['id' => 'b', 'room' => 'R', 'dot' => 0, 'stateText' => 0, 'Since' => 'y']]);
check(count($m->log) === 1, 'same finding not logged again');
$m->SetRows([['id' => 'b', 'room' => 'R', 'dot' => 0, 'stateText' => 0, 'since' => 'y']]);
$m->SetRows([['id' => 'b', 'room' => 'R', 'dot' => 0, 'since' => 'y']]);
check(count($m->log) === 2 && str_ends_with($m->log[1], 'stateText'), 'new finding logged after a clean set');
$m->SetRows([]);
check(count($m->log) === 2, 'empty table is no finding');

// Integer key: 5 and "5" are the same row.
$m = instance(21, ['Columns' => [column('n', 'Integer', ['Key' => true]), column('v')]]);
$m->SetRow(['n' => 5, 'v' => 'a']);
$m->SetRow(['n' => '5', 'v' => 'b']);
check(count($m->GetRows()) === 1 && $m->GetRows()[0]['v'] === 'b', 'key compared as text');
check($m->DeleteRow('5'), 'delete by integer key as text');

// ---------------------------------------------------------------- rendering
$m = instance(30, ['Columns' => $windows]);
$renders = $m->renders;
$m->SetRow(['id' => 'a', 'room' => 'R']);
check($m->renders === $renders + 1, 'change renders');
$m->SetRow(['id' => 'a', 'room' => 'R']);
check($m->renders === $renders + 1, 'unchanged data does not render again');
$m->SetRow(['id' => 'a', 'extra' => 'x']);
check($m->renders === $renders + 1, 'change of an unshown value does not render');
check(render($m)['Rows'][0] === ['id' => 'a', 'room' => 'R'], 'tile gets the values by column ID');
$m->RequestAction('Refresh', 0);
check($m->renders === $renders + 2, 'refresh always renders');
$html = $m->GetVisualizationTile();
check(str_contains($html, 'let data = {') && !str_contains($html, '/*DATA*/'), 'tile contains initial data');
$m->SetRow(['id' => 'x', 'room' => '</script><script>alert(1)</script>']);
check(!str_contains($m->GetVisualizationTile(), '</script><script>alert'), 'initial data cannot close the script');

$restored = new TableView(30); $restored->properties = $m->properties; $restored->attributes = $m->attributes; $restored->Create(); apply($restored);
check($restored->GetRows() === $m->GetRows(), 'rows survive a restart');

// ---------------------------------------------------------------- form
$m = instance(40, ['Columns' => $windows]);
$form = json_decode($m->GetConfigurationForm(), true);
$find = function (array $elements, string $name) use (&$find): ?array {
    foreach ($elements as $e) {
        if (($e['name'] ?? '') === $name) { return $e; }
        if (isset($e['items'])) { $r = $find($e['items'], $name); if ($r) { return $r; } }
    }
    return null;
};
check(!in_array('Field', array_column($find($form['elements'], 'Columns')['columns'], 'name'), true), 'form has no field column');
$options = array_column($find($form['elements'], 'Substitutes')['columns'][0]['edit']['options'], 'value');
check($options === ['id', 'room', 'dot', 'stateText', 'since'], 'column options in substitutes');
check($find($form['elements'], 'Sorting')['columns'][0]['add'] === 'id', 'first column is the default for sorting');
$m->RequestAction('UpdateColumnOptions', json_encode([['ID' => ''], ['ID' => 'y'], ['ID' => 'x'], ['ID' => 'y']]));
check(array_column(json_decode($m->formFields['Sorting']['columns'], true)[0]['edit']['options'], 'value') === ['y', 'x'], 'unsaved columns update the options');

// Type dependent settings: details in the list, dialog shows only what applies.
$d = instance(40, ['Columns' => [
    column('id', 'String', ['Key' => true, 'Prefix' => 'Nr. ']),
    column('t', 'Integer', ['Format' => 'DateTime']),
    column('f', 'Float', ['Decimals' => 2, 'Postfix' => 'h']),
    column('b', 'Bool', ['Decimals' => 3, 'Prefix' => 'x']),
    column('old', 'Integer')
]]);
$stored = json_decode($d->properties['Columns'], true);
check(array_column($stored, 'Details') === ['Nr. …', 'Date and time', '2 decimals · … h', '', ''], 'details summarize only the settings that apply');
check($stored[4]['Format'] === 'Number' && $d->applies === 1 && $d->status === 102, 'missing settings are added once, then applied again');
check(array_column(render($d)['Columns'], 'Format') === ['Number', 'DateTime', 'Number', 'Number', 'Number'], 'format reaches the tile, only for Integer');
apply($d);
check($d->applies === 1, 'complete columns are not stored again');

// The completion is stored after ApplyChanges; the instance works before that.
$h = new TableView(95); $h->Create();
$h->properties['Columns'] = json_encode([column('id', 'String', ['Key' => true, 'Caption' => "It's \\ \$x"])]);
$h->holdTimers = true;
apply($h);
check($h->status === 102 && $h->renders === 1 && $h->applies === 0, 'instance works before the completion is stored');
$code = $h->heldTimers['CompleteLists'];
$before = $h->properties['Columns'];
$h->properties['Columns'] = json_encode([column('other', 'String', ['Key' => true])]);
eval($code);
check($h->applies === 0 && json_decode($h->properties['Columns'], true)[0]['ID'] === 'other', 'columns changed meanwhile are kept');
$h->properties['Columns'] = $before;
eval($code);
check($h->applies === 1 && $h->heldTimers === [] && json_decode($h->properties['Columns'], true)[0]['Caption'] === "It's \\ \$x", 'completion stored once, special characters kept');
$dform = json_decode($d->GetConfigurationForm(), true);
$list = $find($dform['elements'], 'Columns');
check(array_column(array_filter($list['columns'], fn($c) => ($c['visible'] ?? true) === false), 'name') === ['Prefix', 'Postfix', 'Format', 'Decimals', 'BadgeStyle', 'Divider'], 'type dependent columns hidden in the list');
$dialog = function (string $code, $row) { $Columns = $row; return eval($code); };
$visible = fn(array $e) => array_column(array_map(fn($x) => ['n' => $x['name'], 'v' => $x['visible'] ?? true], $e), 'v', 'n');
$e = $dialog($list['form'], ['Type' => 'Integer']);
check(!in_array('Details', array_column($e, 'name'), true) && $visible($e)['Format'] && !$visible($e)['Decimals'] && $visible($e)['Prefix'], 'Integer dialog: format, no decimals');
$e = $dialog($list['form'], new ArrayObject(['Type' => 'Badge']));
check(!$visible($e)['Format'] && !$visible($e)['Decimals'] && !$visible($e)['Prefix'] && $visible($e)['BadgeStyle'], 'Badge dialog: no number settings, badge display');
check(!$dialog($list['form'], ['Type' => 'Float'])[array_search('BadgeStyle', array_column($e, 'name'))]['visible'], 'badge display only for Badge');
foreach (['String', 'Integer', 'Float', 'Bool', 'Badge'] as $each) {
    check($visible($dialog($list['form'], ['Type' => $each]))['Divider'] === true, 'divider offered for ' . $each);
}
$v = instance(96, ['Columns' => [column('id', 'String', ['Key' => true]), column('f', 'Float', ['Decimals' => 2, 'Divider' => true])]]);
$stored = json_decode($v->properties['Columns'], true);
check($stored[0]['Divider'] === false && $stored[1]['Details'] === '2 decimals · Divider on the left', 'divider completed and summarized');
check(array_column(render($v)['Columns'], 'Divider') === [false, true], 'divider reaches the tile');
$type = array_values(array_filter($e, fn($x) => $x['name'] === 'Type'))[0];
check($type['onChange'] === "IPS_RequestAction(\$id, 'Dialog', \$Type);", 'type change reported to the module');
$d->RequestAction('Dialog', 'Float');
check($d->formFields['Decimals']['visible'] === true && $d->formFields['Format']['visible'] === false, 'type change in the open dialog');
check($dform['actions'] === [] && str_starts_with(end($dform['elements'])['caption'], 'Script functions'), 'script functions not in the action area');

check($find($dform['elements'], 'Summaries')['columns'][0]['edit']['options'][1]['value'] === 't', 'column options in summaries');

// ---------------------------------------------------------------- summaries
$sensors = [column('id', 'String', ['Key' => true]), column('on', 'Bool'), column('level', 'Integer'), column('temp', 'Float'), column('name')];
$summaryList = [['Column' => 'on', 'Function' => 'Max', 'Name' => ''], ['Column' => 'on', 'Function' => 'Min', 'Name' => ''],
    ['Column' => 'on', 'Function' => 'Sum', 'Name' => ''], ['Column' => 'level', 'Function' => 'Max', 'Name' => 'Highest level'],
    ['Column' => 'temp', 'Function' => 'Min', 'Name' => ''], ['Column' => 'temp', 'Function' => 'Count', 'Name' => '']];
$s = instance(50, ['Columns' => $sensors, 'Summaries' => $summaryList]);
$var = fn(string $ident) => $GLOBALS['vars'][IPS_GetObjectIDByIdent($ident, 50)]['value'];
$obj = fn(string $ident) => $GLOBALS['objects'][IPS_GetObjectIDByIdent($ident, 50)];
check($s->status === 102 && count(IPS_GetChildrenIDs(50)) === 6, 'one variable per summary');
check($obj('Summary_on_Max')['type'] === 0 && $obj('Summary_on_Sum')['type'] === 1 && $obj('Summary_temp_Min')['type'] === 2 && $obj('Summary_temp_Count')['type'] === 1, 'variable types follow column and function');
check($obj('Summary_on_Max')['name'] === 'On: Highest value' && $obj('Summary_level_Max')['name'] === 'Highest level', 'default name or the name from the list');
check($var('Summary_on_Max') === false && $var('Summary_on_Min') === false && $var('Summary_level_Max') === 0, 'empty table gives false and 0');
$s->SetRows([['id' => 'a', 'on' => true, 'level' => 3, 'temp' => 21.5], ['id' => 'b', 'on' => false, 'level' => ['value' => 7, 'color' => '#E53935'], 'temp' => 0.0],
    ['id' => 'c', 'on' => true, 'level' => 'n/a', 'temp' => 19]]);
check($var('Summary_on_Max') === true && $var('Summary_on_Min') === false && $var('Summary_on_Sum') === 2, 'Bool: any, all, number of true');
check($var('Summary_level_Max') === 7, 'value with colour counts, a wrong type is skipped');
check($var('Summary_temp_Min') === 0.0 && $var('Summary_temp_Count') === 2, 'Float minimum and count of values not 0');
$s->SetRow(['id' => 'b', 'on' => true]);
check($var('Summary_on_Min') === true && $var('Summary_on_Sum') === 3, 'SetRow updates the summaries');
$changed = $GLOBALS['vars'][IPS_GetObjectIDByIdent('Summary_level_Max', 50)]['changed'] = 1;
$s->SetRow(['id' => 'c', 'name' => 'x']);
check($GLOBALS['vars'][IPS_GetObjectIDByIdent('Summary_level_Max', 50)]['changed'] === 1, 'unchanged summary not written again');
IPS_SetName(IPS_GetObjectIDByIdent('Summary_on_Max', 50), 'Any light on');
$s->properties['Summaries'] = json_encode(array_reverse(array_slice($summaryList, 0, 5)));
apply($s);
check(count(IPS_GetChildrenIDs(50)) === 5 && @IPS_GetObjectIDByIdent('Summary_temp_Count', 50) === false, 'removed summary removes its variable');
check($obj('Summary_on_Max')['name'] === 'Any light on', 'renamed variable keeps its name, the ident does not depend on the order');
$s->properties['Columns'] = json_encode(array_replace($sensors, [2 => column('level', 'Float')]));
apply($s);
check($obj('Summary_level_Max')['type'] === 2 && $var('Summary_level_Max') === 7.0, 'type change creates the variable anew');
$bad = instance(51, ['Columns' => $sensors, 'Summaries' => [['Column' => 'name', 'Function' => 'Max'], ['Column' => 'x', 'Function' => 'Max'],
    ['Column' => 'on', 'Function' => 'Avg'], ['Column' => 'on', 'Function' => 'Max'], ['Column' => 'on', 'Function' => 'Max']]]);
check($bad->status === 201 && count($bad->log) === 4 && IPS_GetChildrenIDs(51) === [], 'String column, unknown column, function and duplicates reported');

// Badge: true and false count as 1 and 0, colour codes not at all.
$g = instance(52, ['Columns' => [column('id', 'String', ['Key' => true]), column('dot', 'Badge')],
    'Summaries' => [['Column' => 'dot', 'Function' => 'Max'], ['Column' => 'dot', 'Function' => 'Count'], ['Column' => 'dot', 'Function' => 'Sum']]]);
$gv = fn(string $f) => $GLOBALS['vars'][IPS_GetObjectIDByIdent('Summary_dot_' . $f, 52)]['value'];
$g->SetRows([['id' => 'a', 'dot' => false], ['id' => 'b', 'dot' => '#43A047'], ['id' => 'c', 'dot' => false]]);
check($gv('Max') === 0 && $gv('Count') === 0, 'Badge with false only: 0');
$g->SetRow(['id' => 'c', 'dot' => true]);
check($gv('Max') === 1 && $gv('Count') === 1 && $gv('Sum') === 1 && $GLOBALS['objects'][IPS_GetObjectIDByIdent('Summary_dot_Max', 52)]['type'] === 1, 'Badge: true counts as 1, Integer variable');
$g->SetRow(['id' => 'b', 'dot' => 2]);
check($gv('Max') === 2 && $gv('Count') === 2, 'Badge: numbers and true mixed');

// ---------------------------------------------------------------- script on change
$calls = [];
$GLOBALS['scripts'][500] = function (array $ips) use (&$calls) {
    $calls[] = json_decode($ips['CHANGES'], true);
    TableViewTest::$current->SetRow(['id' => 'a', 'count' => count($calls)]);   // writes back, must not recurse
};
class TableViewTest { public static TableView $current; }
$c = instance(60, ['Columns' => [column('id', 'String', ['Key' => true]), column('state', 'Integer'), column('count', 'Integer')],
    'ChangeScript' => 500, 'Summaries' => [['Column' => 'state', 'Function' => 'Max', 'Name' => '']]]);
TableViewTest::$current = $c;
$c->SetRow(['id' => 'a', 'state' => ['value' => 1, 'color' => '#E53935']]);
$row = ['id' => 'a', 'state' => 1];
check(count($calls) === 1 && $calls[0] === [['key' => 'a', 'column' => 'id', 'old' => null, 'new' => 'a', 'row' => $row], ['key' => 'a', 'column' => 'state', 'old' => null, 'new' => 1, 'row' => $row]], 'new row: every value from null, the whole row without colours');
check($c->GetRows()[0]['count'] === 1 && count($calls) === 1, 'the script writes back without running again');
$c->SetRow(['id' => 'a', 'state' => 1]);
check(count($calls) === 2 && $calls[1] === [['key' => 'a', 'column' => 'state', 'old' => 1, 'new' => 1, 'row' => ['id' => 'a', 'state' => 1, 'count' => 1]]], 'colour change counts, the row has the hidden value the script wrote');
$c->SetRow(['id' => 'a', 'state' => 1]);
check(count($calls) === 2, 'no change, no script');
$GLOBALS['scripts'][500] = function (array $ips) use (&$calls, $var) { $calls[] = [$ips['INSTANCE'], json_decode($ips['CHANGES'], true), $GLOBALS['vars'][IPS_GetObjectIDByIdent('Summary_state_Max', 60)]['value']]; };
$c->SetRow(['id' => 'b', 'state' => 5]);
check($calls[2][0] === 60 && $calls[2][2] === 5, 'the script gets the instance and sees the updated summaries');
$c->DeleteRow('a');
check(array_column($calls[3][1], 'new') === [null, null, null] && array_column($calls[3][1], 'column') === ['id', 'state', 'count'], 'deleted row: every value to null');
check($calls[3][1][0]['row'] === ['id' => 'a', 'state' => 1, 'count' => 2], 'deleted row: the row as it was');
$c->properties['ChangeScript'] = 501;
apply($c);
check(end($c->log) === 'The script on change does not exist', 'missing script reported');
$c->SetRow(['id' => 'b', 'state' => 6]);
check(count($calls) === 4, 'a missing script is skipped');

// ---------------------------------------------------------------- bound variables
$GLOBALS['vars'][700] = ['value' => true, 'changed' => 1000];
$GLOBALS['vars'][701] = ['value' => 40, 'changed' => 1100];
$b = instance(70, ['Columns' => [column('id', 'Integer', ['Key' => true]), column('room'), column('on', 'Bool'), column('since', 'Integer', ['Format' => 'DateTime']), column('level', 'Integer')],
    'Summaries' => [['Column' => 'on', 'Function' => 'Sum', 'Name' => '']]]);
$b->SetRows([['id' => 700, 'room' => 'Office']]);
check($b->BindVariable('700', 'on', 700, 'since'), 'bind');
check($b->GetRows() === [['id' => 700, 'room' => 'Office', 'on' => true, 'since' => 1000]], 'current value and time of change written at once');
check($b->BindVariable('701', 'level', 701, '') && $b->GetRows()[1] === ['id' => 701, 'level' => 40], 'missing row created, integer key as number');
check($b->messages === [700 => [VM_UPDATE, VM_DELETE], 701 => [VM_UPDATE, VM_DELETE]], 'bound variables registered');
$GLOBALS['vars'][702] = ['value' => false, 'changed' => 0];
check($b->BindVariable('702', 'on', 702, 'since') && $b->GetRows()[2] === ['id' => 702, 'on' => false], 'never changed: no time of change');
$b->SetRow(['id' => 702, 'since' => 5]);
$b->BindVariable('702', 'on', 702, 'since');
check(!isset($b->GetRows()[2]['since']), 'time 0 clears an old value');
$b->DeleteRow('702');
setVariable(700, false, 2000);
check($b->GetRows()[0]['on'] === false && $b->GetRows()[0]['since'] === 2000, 'change of the variable updates the cell');
check($GLOBALS['vars'][IPS_GetObjectIDByIdent('Summary_on_Sum', 70)]['value'] === 0, 'bound change updates the summary');
$GLOBALS['vars'][700]['changed'] = 2500;
$b->MessageSink(0, 700, VM_UPDATE, [false, false, false, 2500]);
check($b->GetRows()[0]['since'] === 2000, 'an update without change is ignored');
check($b->BindVariable('700', 'on', 701, '') && count($b->GetBindings()) === 2 && $b->GetBindings()[1]['VariableID'] === 701, 'binding the same cell again replaces it');
check(array_keys($b->messages) === [701], 'variable no longer bound is unregistered');
$b->BindVariable('700', 'on', 700, 'since');
check($b->DeleteRow('701') && count($b->GetBindings()) === 1 && array_keys($b->messages) === [700], 'deleted row ends its bindings');
$b->SetRows([['id' => 1]]);
check($b->GetBindings() === [] && $b->messages === [], 'SetRows without the row ends its bindings');
$b->SetRows([['id' => 700]]);
$b->BindVariable('700', 'on', 700, '');
check(!$b->UnbindVariable('700', 'since') && $b->UnbindVariable('700', 'on') && $b->GetBindings() === [], 'unbind');
$b->BindVariable('700', 'on', 700, '');
$b->Clear();
check($b->GetBindings() === [], 'clear ends all bindings');
$b->BindVariable('700', 'on', 700, '');
$b->MessageSink(0, 700, VM_DELETE, []);
check($b->GetBindings() === [] && $b->messages === [], 'deleted variable ends its bindings');
expectWarning(fn() => $b->BindVariable('700', 'id', 700, ''), false, 'key column cannot be bound');
expectWarning(fn() => $b->BindVariable('700', 'on', 700, 'on'), false, 'value and time in different columns');
expectWarning(fn() => $b->BindVariable('', 'on', 700, ''), false, 'empty key rejected');
expectWarning(fn() => $b->BindVariable('700', 'on', 799, ''), false, 'unknown variable rejected');

// Script on change with bindings: a bound variable that changes while the
// script runs is not lost, it runs the script once more.
$GLOBALS['vars'][710] = ['value' => false, 'changed' => 100];
$GLOBALS['vars'][711] = ['value' => false, 'changed' => 100];
$runs = [];
$GLOBALS['scripts'][502] = function (array $ips) use (&$runs) {
    $changes = json_decode($ips['CHANGES'], true);
    $runs[] = array_map(fn($c) => $c['key'] . '.' . $c['column'] . '=' . json_encode($c['new']), $changes);
    foreach ($changes as $c) {
        if ($c['column'] === 'status' && is_bool($c['new'])) {
            TableViewTest::$current->SetRow(['id' => $c['row']['id'], 'status' => (int) $c['new'] + $c['row']['inc']]);
            if ($c['key'] === '710' && $c['new'] === true) { setVariable(711, true, 300); }   // second sensor meanwhile
        }
    }
    $runs[] = 'end';
};
$e = instance(71, ['Columns' => [column('id', 'Integer', ['Key' => true]), column('status', 'Integer'), column('inc', 'Integer')]]);
TableViewTest::$current = $e;
$e->SetRows([['id' => 710, 'inc' => 2], ['id' => 711, 'inc' => 0]]);
$e->BindVariable('710', 'status', 710, '');
$e->BindVariable('711', 'status', 711, '');
$e->properties['ChangeScript'] = 502;
apply($e);
$runs = [];
setVariable(710, true, 200);
check($runs === [['710.status=true'], 'end', ['711.status=true'], 'end'], 'change of a bound variable during the script runs it once more, afterwards');
check(array_column($e->GetRows(), 'status') === [3, 1], 'both cells converted by the script');
check(($e->buffers['ScriptRunning'] ?? '') === '' && ($e->buffers['PendingChanges'] ?? '') === '', 'nothing left pending');
setVariable(710, false, 400);
check(array_slice($runs, 4) === [['710.status=false'], 'end'] && $e->GetRows()[0]['status'] === 2, 'next change runs the script normally');

// Restart: bindings survive, are registered again and catch up.
$b->BindVariable('700', 'on', 700, 'since');
$GLOBALS['vars'][700] = ['value' => true, 'changed' => 3000];
$restarted = new TableView(70); $restarted->properties = $b->properties; $restarted->attributes = $b->attributes; $restarted->Create(); apply($restarted);
check(array_keys($restarted->messages) === [700] && $restarted->GetRows()[0]['on'] === true && $restarted->GetRows()[0]['since'] === 3000, 'after a restart: registered again, values caught up');
unset($GLOBALS['vars'][700]);
apply($restarted);
check($restarted->GetBindings() === [] && $restarted->messages === [], 'binding of a deleted variable dropped on apply');

// ---------------------------------------------------------------- substitute dialog
$cols = [column('id', 'String', ['Key' => true]), column('n', 'Integer'), column('f', 'Float', ['Decimals' => 2]), column('ok', 'Bool'),
    column('dot', 'Badge'), column('row', 'Badge', ['BadgeStyle' => 1])];
$legacy = [
    ['Column' => 'n', 'Source' => '2', 'Substitute' => 'Two'],
    ['Column' => 'ok', 'Source' => 'false', 'Substitute' => 'No'],
    ['Column' => 'dot', 'Source' => 'true', 'Substitute' => '#4A4'],
    ['Column' => 'row', 'Source' => '0', 'Substitute' => '#E5393540'],
    ['Column' => 'f', 'Source' => '1.5', 'Substitute' => 'x']
];
$m = instance(90, ['Columns' => $cols, 'Substitutes' => $legacy]);
$stored = json_decode($m->properties['Substitutes'], true);
check($m->status === 102 && $m->applies === 1, 'substitutes of earlier builds converted once');
check($stored[0]['SourceNumber'] === 2 && $stored[0]['Text'] === 'Two' && $stored[0]['Color'] === -1, 'number and text converted');
check($stored[1]['SourceBool'] === 'false' && $stored[1]['Source'] === 'false', 'Bool value converted');
check($stored[2]['Color'] === 0x44AA44 && $stored[2]['Opacity'] === 100 && $stored[2]['Substitute'] === '#44AA44', 'short colour code converted');
check($stored[3]['Color'] === 0xE53935 && $stored[3]['Opacity'] === 25 && $stored[3]['Substitute'] === '#E53935 · 25 %', 'opacity converted and shown');
check(render($m)['Substitutes'] === ['n' => ['2' => 'Two'], 'ok' => ['false' => 'No'], 'dot' => ['true' => '#44AA44'], 'row' => ['0' => '#E5393540'], 'f' => ['1.5' => 'x']],
    'converted substitutes work as before');
apply($m);
check($m->applies === 1, 'converted substitutes are not stored again');

// Dialog entries: value from the field of the type, colour from the picker.
$picked = fn(array $e) => array_merge(['SourceText' => '', 'SourceBool' => 'true', 'SourceNumber' => 0, 'Text' => '', 'Color' => -1, 'Opacity' => 100], $e);
$m = instance(91, ['Columns' => $cols, 'Substitutes' => [
    $picked(['Column' => 'n', 'SourceNumber' => 3, 'SourceText' => 'ignored', 'Text' => 'Three']),
    $picked(['Column' => 'f', 'SourceNumber' => 2.5, 'Text' => 'Half']),
    $picked(['Column' => 'ok', 'SourceBool' => 'true', 'Text' => 'Yes']),
    $picked(['Column' => 'dot', 'SourceText' => '1', 'Color' => 0x1E88E5, 'Opacity' => 40]),
    $picked(['Column' => 'dot', 'SourceText' => '0', 'Color' => -1]),
    $picked(['Column' => 'row', 'SourceText' => '1', 'Color' => 0xFDD835, 'Opacity' => 50]),
    $picked(['Column' => 'row', 'SourceText' => '2', 'Color' => 0x43A047])
]]);
check($m->status === 102 && $m->applies === 1, 'dialog entries valid, only the text for the list added');
check(render($m)['Substitutes'] === ['n' => ['3' => 'Three'], 'f' => ['2.5' => 'Half'], 'ok' => ['true' => 'Yes'],
    'dot' => ['1' => '#1E88E5', '0' => ''], 'row' => ['1' => '#FDD83580', '2' => '#43A047']], 'opacity only for a row background, transparent is empty');
$stored = json_decode($m->properties['Substitutes'], true);
check(array_column($stored, 'Source') === ['3', '2.5', 'true', '1', '0', '1', '2'], 'value as text for the list');
check(array_column($stored, 'Substitute') === ['Three', 'Half', 'Yes', '#1E88E5', 'Transparent', '#FDD835 · 50 %', '#43A047'], 'substitute as text for the list');
$bad = instance(92, ['Columns' => $cols, 'Substitutes' => [$picked(['Column' => 'n', 'SourceNumber' => 3]), $picked(['Column' => 'n', 'SourceNumber' => 3.2])]]);
check($bad->status === 201 && str_contains($bad->log[0], 'value "3" is defined twice'), 'same value twice reported');
$bad = instance(93, ['Columns' => $cols, 'Substitutes' => [['Column' => 'dot', 'Source' => '1', 'Substitute' => '']]]);
check($bad->status === 201 && !isset(json_decode($bad->properties['Substitutes'], true)[0]['Color']), 'empty colour code of an earlier build stays an error');

// The dialog shows the fields of the column type.
$sform = json_decode($m->GetConfigurationForm(), true);
$list = $find($sform['elements'], 'Substitutes');
check(array_column(array_filter($list['columns'], fn($c) => ($c['visible'] ?? true) !== false), 'name') === ['Column', 'Source', 'Substitute'], 'list shows column, value and substitute');
$sdialog = function (string $code, $row) { $Substitutes = $row; return eval($code); };
$shown = fn(array $e) => array_values(array_column(array_filter($e, fn($x) => $x['visible'] ?? true), 'name'));
check($shown($sdialog($list['form'], ['Column' => 'n'])) === ['Column', 'SourceNumber', 'Text'], 'Integer: number and text');
check($shown($sdialog($list['form'], ['Column' => 'ok'])) === ['Column', 'SourceBool', 'Text'], 'Bool: true/false and text');
check($shown($sdialog($list['form'], new ArrayObject(['Column' => 'dot']))) === ['Column', 'SourceText', 'Color'], 'Badge: text value and colour');
check($shown($sdialog($list['form'], ['Column' => 'row'])) === ['Column', 'SourceText', 'Color', 'Opacity'], 'row background: opacity as well');
check($shown($sdialog($list['form'], ['Column' => 'unknown'])) === ['Column', 'SourceText', 'Text'], 'unknown column: text');
$e = $sdialog($list['form'], ['Column' => 'f']);
$byName = array_column($e, null, 'name');
check($byName['SourceNumber']['digits'] === 2 && $byName['Column']['onChange'] === "IPS_RequestAction(\$id, 'SubstituteDialog', \$Column);", 'Float digits, column change reported');
check(array_column($byName['Column']['options'], 'value') === ['id', 'n', 'f', 'ok', 'dot', 'row'] && $byName['Color']['allowTransparent'] === true, 'column options and transparent colour');

$m->RequestAction('SubstituteDialog', 'row');
check($m->formFields['Opacity']['visible'] === true && $m->formFields['Text']['visible'] === false && $m->formFields['SourceNumber']['digits'] === 0, 'column change in the open dialog');
$m->RequestAction('UpdateColumnOptions', json_encode([['ID' => 'id', 'Type' => 'String'], ['ID' => 'row', 'Type' => 'Float', 'Decimals' => 1]]));
check(isset($m->formFields['Substitutes']['form']), 'unsaved columns update the dialog');
$m->RequestAction('SubstituteDialog', 'row');
check($m->formFields['SourceNumber']['visible'] === true && $m->formFields['SourceNumber']['digits'] === 1, 'dialog follows the unsaved type');
$m->RequestAction('RefreshSubstitutes', json_encode([$picked(['Column' => 'row', 'SourceNumber' => 1.25, 'Text' => 'x']), ['Column' => 'id', 'Source' => 'a', 'Substitute' => 'b']]));
$values = json_decode($m->formFields['Substitutes']['values'], true);
check(array_column($values, 'Source') === ['1.25', 'a'] && $values[1]['Text'] === 'b', 'list text refreshed after an edit, old entry converted');
$m->GetConfigurationForm();
$m->RequestAction('SubstituteDialog', 'row');
check($m->formFields['Opacity']['visible'] === true, 'saved columns again after the form is reloaded');

// ---------------------------------------------------------------- row background and targets
$GLOBALS['started'] = [];
$GLOBALS['links'] = [];
$cols = [column('id', 'String', ['Key' => true]), column('name'), column('alarm', 'Badge', ['BadgeStyle' => 1]), column('dot', 'Badge')];
$m = instance(80, ['Columns' => $cols, 'Substitutes' => [['Column' => 'alarm', 'Source' => 'true', 'Substitute' => '#E5393540']]]);
check($m->status === 102, 'colour with opacity accepted as substitute');
check(array_column(render($m)['Columns'], 'Row') === [false, false, true, false], 'row background reaches the tile');
check(json_decode($m->properties['Columns'], true)[2]['Details'] === 'Row background' && json_decode($m->properties['Columns'], true)[1]['BadgeStyle'] === 0, 'badge display completed and summarized');
check($m->SetRow(['id' => 'a', 'dot' => '#FFF8', 'name' => ['value' => 'x', 'color' => '#11223344']]), 'colour codes with opacity accepted in values');
expectWarning(fn() => $m->SetRow(['id' => 'b', 'name' => ['value' => 'x', 'color' => '#12345']]), false, 'five digits are no colour code');
$m->SetRow(['id' => 'b']);

$GLOBALS['scripts'][800] = fn() => null;
$GLOBALS['vars'][801] = ['value' => 1, 'changed' => 1];
$GLOBALS['links'][802] = 800;
$GLOBALS['links'][803] = 801;
$renders = $m->renders;
check($m->SetTarget('a', 'name', 801) && $m->SetTarget('a', '', 800) && $m->SetTarget('b', 'dot', 802), 'targets set for cell and row');
check($m->renders === $renders + 3, 'each target change renders');
check(render($m)['Targets'] === [
    ['Key' => 'a', 'Column' => 'name', 'TargetID' => 801, 'Script' => false],
    ['Key' => 'a', 'Column' => '', 'TargetID' => 800, 'Script' => true],
    ['Key' => 'b', 'Column' => 'dot', 'TargetID' => 802, 'Script' => true]
], 'targets reach the tile, links to scripts are scripts');
check($m->SetTarget('a', 'name', 803) && count($m->GetTargets()) === 3 && $m->GetTargets()[2]['TargetID'] === 803, 'same cell replaces its target');
expectWarning(fn() => $m->SetTarget('x', '', 800), false, 'target needs an existing row');
expectWarning(fn() => $m->SetTarget('a', 'nope', 800), false, 'target needs a configured column');
expectWarning(fn() => $m->SetTarget('a', '', 999), false, 'target object must exist');

$m->RequestAction('Click', json_encode(['key' => 'a', 'column' => 'dot']));
check($GLOBALS['started'] === [[800, ['TABVI_INSTANCE' => '80', 'TABVI_KEY' => 'a', 'TABVI_COLUMN' => 'dot']]], 'row target runs for a cell without own target');
$m->RequestAction('Click', json_encode(['key' => 'a', 'column' => 'name']));
check(count($GLOBALS['started']) === 1, 'own target of the cell wins; a variable is not run');
$m->RequestAction('Click', json_encode(['key' => 'b', 'column' => 'dot']));
check($GLOBALS['started'][1][0] === 800, 'link to a script runs the script');
$m->RequestAction('Click', json_encode(['key' => 'b', 'column' => 'name']));
$m->RequestAction('Click', 'garbage');
check(count($GLOBALS['started']) === 2, 'no target, no run; malformed click ignored');

unset($GLOBALS['vars'][801], $GLOBALS['links'][803]);
check(count(render($m)['Targets']) === 3 && count($m->GetTargets()) === 3, 'stored targets kept');
$m->RequestAction('Refresh', 0);
check(array_column(render($m)['Targets'], 'TargetID') === [800, 802], 'deleted target objects not sent to the tile');
check($m->SetTarget('a', '', 0) && count($m->GetTargets()) === 2, '0 removes a target');
$m->DeleteRow('b');
check(array_column($m->GetTargets(), 'Key') === ['a'] && render($m)['Targets'] === [], 'targets end with their row');
$m->Clear();
check($m->GetTargets() === [], 'clear ends all targets');

// Every caption in form.json is translated.
$locale = json_decode(file_get_contents(__DIR__ . '/../TableView/locale.json'), true)['translations'];
$captions = [];
array_walk_recursive($form, function ($value, $key) use (&$captions) { if ($key === 'caption') { $captions[] = $value; } });
$untranslated = array_diff(array_unique($captions), array_keys($locale['de']), ['String', 'Integer', 'Float', 'Bool', 'Badge', 'id', 'room', 'dot', 'stateText', 'since']);
check($untranslated === [], 'form captions translated: ' . implode(', ', $untranslated));
foreach (['de', 'fr'] as $lang) {
    check(array_keys($locale['de']) === array_keys($locale[$lang]), $lang . ' has the same keys');
}
preg_match_all("/Translate\\('((?:[^'\\\\]|\\\\.)*)'\\)/", file_get_contents(__DIR__ . '/../TableView/module.php'), $m1);
preg_match_all("/\\bt\\('([^']*)'\\)/", file_get_contents(__DIR__ . '/../TableView/assets/index.html'), $m2);
$missing = array_diff(array_merge(array_map('stripslashes', $m1[1]), $m2[1]), array_keys($locale['de']));
check($missing === [], 'module and tile texts translated: ' . implode(', ', $missing));

echo "PASS: $checks checks\n";
