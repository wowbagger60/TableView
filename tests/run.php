<?php
// Standalone behavioural tests, not a substitute for the Symcon kernel.
declare(strict_types=1);

const KL_WARNING = 10206;

$GLOBALS['locks'] = [];

function IPS_SemaphoreEnter(string $name, int $timeout): bool {
    if (isset($GLOBALS['locks'][$name])) { return false; }
    $GLOBALS['locks'][$name] = true;
    return true;
}
function IPS_SemaphoreLeave(string $name): void { unset($GLOBALS['locks'][$name]); }
function IPS_SetProperty(int $id, string $name, mixed $value): bool { $GLOBALS['instances'][$id]->properties[$name] = $value; return true; }
function IPS_ApplyChanges(int $id): bool { $GLOBALS['instances'][$id]->applies++; $GLOBALS['instances'][$id]->ApplyChanges(); return true; }

class IPSModuleStrict {
    public int $InstanceID;
    public array $properties = [], $attributes = [], $buffers = [], $log = [], $formFields = [];
    public int $visualization = 0, $status = 0, $renders = 0, $applies = 0;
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
    protected function SetStatus(int $value): void { $this->status = $value; }
    protected function SetVisualizationType(int $value): void { $this->visualization = $value; }
    protected function GetBuffer(string $id): string { return $this->buffers[$id] ?? ''; }
    protected function SetBuffer(string $id, string $value): void { $this->buffers[$id] = $value; }
    protected function LogMessage(string $message, int $type): void { $this->log[] = $message; }
    protected function UpdateVisualizationValue(string $value): void { $this->renderData = $value; $this->renders++; }
    protected function Translate(string $value): string { return $value; }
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
    $m->ApplyChanges(); return $m;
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

$restored = new TableView(30); $restored->properties = $m->properties; $restored->attributes = $m->attributes; $restored->Create(); $restored->ApplyChanges();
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
$d->ApplyChanges();
check($d->applies === 1, 'complete columns are not stored again');
$dform = json_decode($d->GetConfigurationForm(), true);
$list = $find($dform['elements'], 'Columns');
check(array_column(array_filter($list['columns'], fn($c) => ($c['visible'] ?? true) === false), 'name') === ['Prefix', 'Postfix', 'Format', 'Decimals'], 'type dependent columns hidden in the list');
$dialog = function (string $code, $row) { $Columns = $row; return eval($code); };
$visible = fn(array $e) => array_column(array_map(fn($x) => ['n' => $x['name'], 'v' => $x['visible'] ?? true], $e), 'v', 'n');
$e = $dialog($list['form'], ['Type' => 'Integer']);
check(!in_array('Details', array_column($e, 'name'), true) && $visible($e)['Format'] && !$visible($e)['Decimals'] && $visible($e)['Prefix'], 'Integer dialog: format, no decimals');
$e = $dialog($list['form'], new ArrayObject(['Type' => 'Badge']));
check(!$visible($e)['Format'] && !$visible($e)['Decimals'] && !$visible($e)['Prefix'], 'Badge dialog: no number settings');
$type = array_values(array_filter($e, fn($x) => $x['name'] === 'Type'))[0];
check($type['onChange'] === "IPS_RequestAction(\$id, 'Dialog', \$Type);", 'type change reported to the module');
$d->RequestAction('Dialog', 'Float');
check($d->formFields['Decimals']['visible'] === true && $d->formFields['Format']['visible'] === false, 'type change in the open dialog');
check($dform['actions'] === [] && str_starts_with(end($dform['elements'])['caption'], 'Script functions'), 'script functions not in the action area');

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
