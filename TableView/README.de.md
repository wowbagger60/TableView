# TableView

Deutsch | [English](README.md)

Modul für die IP-Symcon Kachel-Visualisierung von Ueli Schweizer / Cassanis Automation.
Präfix: `TABVI`.

TableView zeigt eine Tabelle in einer Kachel, zum Beispiel Netzwerkgeräte mit
Status, IP und MAC, offene Fenster nach Raum oder Rollläden. Die Spalten werden
in der Instanzkonfiguration definiert, die Zeilen von Scripts gefüllt oder
direkt an Variablen gebunden.

- Datentypen String, Integer, Float, Bool und Badge (farbiger Punkt oder eingefärbte Zeile)
- Ersetzungen pro Spalte, z. B. `0` → «Online» oder `0` → `#E53935`
- Gruppieren: gleiche Werte in aufeinanderfolgenden Zeilen werden verbunden
- Standard-Sortierung über mehrere Spalten, Umsortieren per Klick
- Spalten nur anzeigen, wenn Platz ist; Detailansicht mit allen Spalten
- Fehlerhafte Werte werden in der Tabelle markiert
- Zellen an Variablen binden: Sie folgen der Variable ohne Ereignisse
- Kennzahlen als Statusvariablen (z. B. «mindestens ein Licht an») für die Alarmierung
- Ein Skript bei jeder Änderung, mit alten und neuen Werten
- Klickziele pro Zelle oder Zeile: Skript ausführen oder Objekt öffnen

## Inhaltsverzeichnis

1. [Voraussetzungen](#1-voraussetzungen)
2. [Installation und erster Test](#2-installation-und-erster-test)
3. [Spalten](#3-spalten)
4. [Ersetzungen und Badges](#4-ersetzungen-und-badges)
5. [Sortierung](#5-sortierung)
6. [Kachel](#6-kachel)
7. [Fehlerhafte Werte](#7-fehlerhafte-werte)
8. [PHP-API](#8-php-api)
9. [Variablen binden](#9-variablen-binden)
10. [Kennzahlen](#10-kennzahlen)
11. [Skript bei Änderung](#11-skript-bei-änderung)
12. [Klickziele](#12-klickziele)
13. [Grenzen](#13-grenzen)
14. [Unterstützung](#14-unterstützung)
15. [Änderungen](#15-änderungen)

## 1. Voraussetzungen

- IP-Symcon ab Version 8.2.
- TableView wird als normale Kachel angezeigt. Ab Version 9.1 kann es
  zusätzlich im Vollbild-Modus angezeigt werden.

## 2. Installation und erster Test

1. Bibliothek über den Module Store oder das Module Control installieren und eine
   TableView-Instanz anlegen. Sie hat bereits zwei Spalten: `id` (Schlüssel,
   nicht angezeigt) und `name`.
2. Instanz in der Visualisierung als Kachel anzeigen. Ohne Zeilen erscheint
   «Keine Einträge».
3. In einem Script Zeilen einfügen:

```php
$TableID = 12345; // ID der TableView-Instanz

TABVI_SetRow($TableID, ['id' => 'nas', 'name' => 'NAS']);
TABVI_SetRow($TableID, ['id' => 'router', 'name' => 'Router']);
```

4. Eine Zeile wieder entfernen:

```php
TABVI_DeleteRow($TableID, 'nas');
```

## 3. Spalten

Jede Zeile der Liste «Spalten» ist eine Spalte der Tabelle, in der angezeigten
Reihenfolge.

| Einstellung | Bedeutung |
|---|---|
| ID | Eindeutiger Name der Spalte. Die Zeilen verwenden ihn als Name des Werts, Ersetzungen und Sortierung verweisen darauf. Gross- und Kleinschreibung zählt. |
| Überschrift | Text im Spaltenkopf und in der Detailansicht |
| Typ | String, Integer, Float, Bool oder Badge |
| Schlüssel | Genau eine Spalte ist der Schlüssel (Typ String oder Integer). Er bestimmt, welche Zeile `SetRow` ändert. |
| Anzeige | Immer, Wenn Platz oder Nie. Spalten mit «Nie» dienen z. B. als Sortierspalte. |
| Präfix, Suffix | Text vor bzw. nach dem Wert, z. B. `h` oder `Mbit/s`. Nur bei String, Integer und Float, nicht bei ersetzten Werten. |
| Format | Nur für Integer: Zahl, Datum, Zeit oder Datum und Zeit. Bei den drei letzten ist der Wert ein Unix-Zeitstempel in Sekunden (z. B. `time()`). Sortiert wird nach dem Zeitstempel. |
| Nachkommastellen | Nur für Float |
| Sortierbar | Ein Klick auf die Überschrift sortiert nach dieser Spalte |
| Gruppieren | Gleiche Werte in aufeinanderfolgenden Zeilen werden zu einer Zelle verbunden |
| Vertikal | Ausrichtung verbundener Zellen: Mitte oder Oben |
| Trennlinie links | Setzt die Spalte mit einer kräftigeren Linie von der linken Nachbarspalte ab, um Spalten optisch zu gruppieren |
| Badge-Darstellung | Nur für Badge: Punkt oder Zeilenhintergrund, siehe [Badges](#4-ersetzungen-und-badges) |

Der Bearbeiten-Dialog zeigt nur die Einstellungen, die zum Typ passen. In der
Liste fasst die Spalte «Details» Präfix, Suffix, Format, Nachkommastellen,
Zeilenhintergrund und Trennlinie zusammen.

Zahlen, Datum und Zeit werden rechtsbündig und nach der Sprache des Browsers
formatiert.
Bool ohne Ersetzung erscheint als ✓ bzw. –.

**Trennlinie links** wirkt bei jeder Einstellung von «Linien»; beim Gitter ist sie
zusätzlich dicker. Fehlt für die Spalte der Platz, rückt die Linie zur nächsten
angezeigten Spalte. Links der ersten Spalte erscheint keine Linie.

**Gruppieren** ist hierarchisch: Eine zweite gruppierte Spalte wird nur innerhalb
einer Gruppe der ersten verbunden. Damit eine Gruppe zusammenhängt, gehört die
Spalte an den Anfang der Sortierung. Wird nach einer anderen Spalte sortiert,
erscheint derselbe Wert eben mehrmals.

## 4. Ersetzungen und Badges

Die Liste «Ersetzungen» ersetzt Werte einer Spalte: Spalte, Wert, Ersatzwert.
Der Bearbeiten-Dialog fragt den Wert im Typ der gewählten Spalte ab: Text bei
String und Badge, `true`/`false` bei Bool, eine Zahl bei Integer und Float (mit
den Nachkommastellen der Spalte). Bei einer Badge-Spalte ist der Ersatzwert eine
Farbe aus dem Farbwähler statt eines Textes, siehe unten.

Hat eine Spalte Ersetzungen, braucht **jeder** Wert eine. Ein anderer Wert gilt
als Fehler (siehe [Fehlerhafte Werte](#7-fehlerhafte-werte)).

Eine **Badge**-Spalte zeigt nur einen farbigen Punkt. Die Farbe kommt aus einer
Ersetzung oder direkt als Farbcode vom Skript (`#43A047` oder `#4A4`):

| Spalte | Wert | Farbe |
|---|---|---|
| status | 0 | Rot |
| status | 1 | Gelb |
| status | 2 | Grün |

In der Ersetzung bedeutet die Farbe **Transparent**: keine Farbe. Der Punkt
fehlt, die Zeile bleibt neutral, und es ist kein Fehler. Wählen Sie Farben,
die im hellen und im dunklen Theme gut sichtbar sind.

**Deckungsgrad im Skript:** Ein Farbcode kann zwei weitere Stellen für den Deckungsgrad
haben, von `00` (durchsichtig) bis `FF` (deckend): `#RRGGBBAA`, kurz `#RGBA`.
Ohne diese Stellen ist die Farbe deckend, `#E53935` ist also dasselbe wie
`#E53935FF`. Einige Werte:

| Deckungsgrad | Stellen | Beispiel |
|---|---|---|
| 100 % | `FF` (oder weglassen) | `#E53935` |
| 75 % | `C0` | `#E53935C0` |
| 50 % | `80` | `#E5393580` |
| 25 % | `40` | `#E5393540` |
| 12 % | `20` | `#E5393520` |

Eine teilweise durchsichtige Farbe mischt sich mit dem Hintergrund der Kachel und
passt so im hellen wie im dunklen Theme. Das gilt für Badges und für die
Schriftfarbe von Werten (`['value' => …, 'color' => …]`).

**Zeilenhintergrund:** Mit «Badge-Darstellung: Zeilenhintergrund» zeigt die
Badge-Spalte keinen Punkt, sondern färbt den Hintergrund der ganzen Zeile ein.
Die Spalte selbst wird dann nicht angezeigt, nur in der Detailansicht. So werden
wichtige Zeilen markiert, ohne dass die Tabelle bunt wird. Nur hier fragt der
Dialog auch die **Deckung** ab (100 % = volle Farbe):

| Spalte | Wert | Farbe | Deckung |
|---|---|---|---|
| alarm | 0 | Rot | 100 % |
| alarm | 1 | Gelb | 100 % |
| alarm | 2 | Blau | 25 % |
| alarm | 3 | Transparent | |

Zeilen ohne Wert in der Spalte oder mit transparenter Farbe bleiben neutral. Die Schrift bleibt in der Farbe
des Themes, wenn sie auf der Zeilenfarbe gut lesbar ist, sonst wird sie schwarz
oder weiss. Haben mehrere Badge-Spalten diese Darstellung, gilt die erste, die
für die Zeile eine Farbe liefert; so lassen sich Prioritäten setzen, z. B. Alarm
vor Warnung. Sortierung und Kennzahlen arbeiten wie gewohnt mit dem Wert.

Wer denselben Wert als Punkt und als Text zeigen will, legt zwei Spalten an,
z. B. `dot` (Badge) und `state` (Integer mit Ersetzung `0` → «Offen»), und
schickt den Wert in beiden: `['dot' => 0, 'state' => 0]`.

Beim Übernehmen prüft das Modul die Ersetzungen: Jeder Wert darf pro Spalte nur
einmal vorkommen, und `true`/`false` gibt es nur in Bool- und Badge-Spalten.
Ersetzungen aus Build 9 und früher (Ersatzwert als Text bzw. Farbcode) übernimmt
das Modul beim ersten Übernehmen in den Dialog, die Liste zeigt sie unverändert.

## 5. Sortierung

Die Liste «Standard-Sortierung» bestimmt die Reihenfolge der Zeilen: zuerst nach
dem ersten Eintrag, bei gleichen Werten nach dem zweiten usw. Die Einträge lassen
sich verschieben.

Sortiert wird immer nach dem **Originalwert**, nicht nach dem Ersatzwert. Eine
Badge-Spalte mit den Werten 0 = Fehler, 1 = Warnung, 2 = OK zeigt aufsteigend
sortiert die Probleme zuerst. Mit Texten wie `OFFLINE` und `ONLINE` entscheidet
das Alphabet. Leere Werte stehen immer am Ende.

Texte werden alphabetisch sortiert. IP-Adressen sortieren richtig, wenn die
Teile dreistellig sind, z. B. `192.168.001.010`.

## 6. Kachel

- **Umsortieren:** Ein Klick auf eine sortierbare Überschrift setzt diese
  Spalte an die erste Stelle der Sortierung, ein zweiter Klick kehrt die
  Richtung um. Die übrigen Sortierbegriffe bleiben in ihrer Reihenfolge. Der
  Button ↺ neben dem Pfeil stellt die Standard-Sortierung wieder her. Die
  gewählte Sortierung wird pro Gerät im Browser gespeichert und verworfen,
  sobald die Standard-Sortierung in der Konfiguration geändert wird.
- **Schmale Kachel:** Spalten mit «Wenn Platz» werden von rechts nach links
  ausgeblendet, bis die Tabelle passt. Passt sie dann immer noch nicht, brechen
  Textspalten um. Zuletzt scrollt die Tabelle waagrecht.
- **Detailansicht:** Ein Klick auf eine Zeile zeigt alle Spalten ausser denen
  mit «Nie», auch die ausgeblendeten. Ein Klick auf eine verbundene Zelle bewirkt
  nichts. Hat die Zelle oder die Zeile ein [Klickziel](#12-klickziele), gilt das
  Ziel statt der Detailansicht.
- **Darstellung:** Linien (keine, zwischen Zeilen, Gitter),
  Spaltenüberschriften ein/aus, Text bei leerer Tabelle. Zwischen Gruppen wird
  immer eine Linie gezogen.

## 7. Fehlerhafte Werte

Ein Wert, der nicht passt, wird in der Tabelle markiert, ähnlich wie in einer
Tabellenkalkulation:

| Fall | Anzeige |
|---|---|
| Wert ohne Ersetzung in einer Spalte mit Ersetzungen | `#2?` (der Rohwert zwischen `#` und `?`) |
| Wert passt nicht zum Typ, z. B. `"n/a"` in einer Float-Spalte | `#n/a?` |
| Badge ohne gültigen Farbcode | gestrichelter Kreis mit `?` |

Die Detailansicht nennt den Grund. Fehlende oder leere Werte sind kein Fehler,
die Zelle bleibt leer.

Eine ungültige Konfiguration (keine oder mehrere Schlüsselspalten, leere oder
doppelte Spalten-IDs, unbekannte Spalten in Ersetzungen oder Sortierung,
unpassende Ersetzungen) setzt die Instanz in einen Fehlerstatus. Die Kachel und
die Meldungen nennen alle Gründe.

Hat nach `TABVI_SetRows` keine Zeile einen Wert für eine Spalte, steht eine
Warnung in den Meldungen, meist ist die ID falsch geschrieben. Dieselbe Warnung
erscheint nur einmal, bis sich der Befund ändert.

## 8. PHP-API

Eine Zeile ist ein PHP-Array mit den Spalten-IDs als Schlüssel. Ein Wert ist ein
Text, eine Zahl, ein Bool oder ein Array mit Schriftfarbe:
`['value' => 100, 'color' => '#FB8C00']`. `null` bedeutet «kein Wert», die
Zelle bleibt leer.

| Funktion | Wirkung |
|---|---|
| `TABVI_SetRows(int $InstanceID, array $Rows): bool` | Ersetzt alle Zeilen. `$Rows` ist eine Liste von Zeilen. |
| `TABVI_SetRow(int $InstanceID, array $Row): bool` | Fügt eine Zeile ein oder ändert die bestehende mit demselben Schlüssel. Nur die mitgegebenen Werte ändern sich; `null` löscht einen Wert. |
| `TABVI_DeleteRow(int $InstanceID, string $Key): bool` | Entfernt die Zeile mit diesem Schlüssel. `false`, wenn es keine gibt. |
| `TABVI_Clear(int $InstanceID): void` | Entfernt alle Zeilen |
| `TABVI_GetRows(int $InstanceID): array` | Liefert alle Zeilen |
| `TABVI_BindVariable(int $InstanceID, string $Key, string $Column, int $VariableID, string $ChangedColumn): bool` | Bindet eine Zelle an eine Variable, siehe [Variablen binden](#9-variablen-binden) |
| `TABVI_UnbindVariable(int $InstanceID, string $Key, string $Column): bool` | Beendet die Bindung dieser Zelle. `false`, wenn es keine gibt. |
| `TABVI_GetBindings(int $InstanceID): array` | Liefert alle Bindungen |
| `TABVI_SetTarget(int $InstanceID, string $Key, string $Column, int $TargetID): bool` | Setzt das Klickziel einer Zelle, mit `$Column = ''` der ganzen Zeile; `0` entfernt es. Siehe [Klickziele](#12-klickziele) |
| `TABVI_GetTargets(int $InstanceID): array` | Liefert alle Klickziele (Key, Column, TargetID) |

Schlüssel werden als Text verglichen: `5` und `"5"` sind dieselbe Zeile. Der
Schlüsselwert einer bestehenden Zeile bleibt, wie er ist.
Werte ohne Spalte werden gespeichert, aber nicht angezeigt. Die Zeilen bleiben
bei einem Neustart erhalten.

Beispiel offene Fenster:

```php
$TableID = 12345;

// Fenster geöffnet
TABVI_SetRow($TableID, [
    'id'      => 'wz.ost',
    'ord'     => 1,
    'raum'    => 'Wohnzimmer',
    'fenster' => 'Fenster Ost',
    'zustand' => 0,
    'seit'    => '08:12'
]);

// Fenster gekippt: nur der Zustand ändert sich, die Zeit wird geleert
TABVI_SetRow($TableID, ['id' => 'wz.ost', 'zustand' => 1, 'seit' => null]);

// Fenster geschlossen
TABVI_DeleteRow($TableID, 'wz.ost');
```

## 9. Variablen binden

Statt für jede Variable ein Ereignis mit Skript anzulegen, wird die Zelle an die
Variable gebunden. Das Modul schreibt den aktuellen Wert sofort hinein und
danach bei jeder Änderung.

```php
TABVI_BindVariable($TableID, $Key, $Column, $VariableID, $ChangedColumn);
```

- `$Key`: Schlüssel der Zeile, als Text. Gibt es die Zeile nicht, wird sie
  angelegt.
- `$Column`: Spalte, die den Wert der Variable erhält.
- `$ChangedColumn`: Spalte, die den Zeitpunkt der letzten Änderung erhält
  (Unix-Zeitstempel, passt zu einer Integer-Spalte mit Format «Datum und
  Zeit»), oder `''`. Wurde die Variable seit dem Anlegen nie geändert, bleibt
  die Zelle leer.

Der Wert wird unverändert übernommen; für Texte wie «Offen» sind die
Ersetzungen da. Eine Bindung endet mit ihrer Zeile (`TABVI_DeleteRow`,
`TABVI_SetRows` ohne diese Zeile, `TABVI_Clear`), mit der Variable oder mit
`TABVI_UnbindVariable`. Dieselbe Zelle neu binden ersetzt die alte Bindung.
Bindungen bleiben bei einem Neustart erhalten; Änderungen in der Zwischenzeit
werden beim Start nachgeholt.

Die Tabelle wird so einmal von einem Initialisierungs-Skript aufgebaut, das man
nur bei Änderungen an der Liste wieder ausführt:

```php
$TableID = 12345;

$lights = [
    ['id' => 11111, 'room' => 'Küche', 'name' => 'Decke'],
    ['id' => 22222, 'room' => 'Büro',  'name' => 'Stehlampe']
];

TABVI_SetRows($TableID, $lights);
foreach ($lights as $light) {
    TABVI_BindVariable($TableID, (string) $light['id'], 'status', $light['id'], 'since');
}
```

## 10. Kennzahlen

Im Bereich «Auswertung» legt die Liste «Kennzahlen» Statusvariablen unter der
Instanz an. Das Modul rechnet sie nach jeder Änderung nach und schreibt sie nur,
wenn sich der Wert ändert. Für die Alarmierung hängt man ein Ereignis an diese
Variable wie an jede andere.

| Funktion | Integer, Float, Badge | Bool |
|---|---|---|
| Höchster Wert | Maximum | mindestens einer wahr |
| Tiefster Wert | Minimum | alle wahr |
| Summe | Summe | Anzahl wahr |
| Anzahl (wahr bzw. ≠ 0) | Anzahl Werte ≠ 0 | Anzahl wahr |

- Die Variable hat den Typ der Spalte (Bool, Integer, Float); Anzahl und die
  Summe einer Bool-Spalte sind Integer. Ändert sich der Typ der Spalte, wird die
  Variable neu angelegt.
- Werte, die nicht zum Typ passen, und leere Werte zählen nicht. Ohne Werte ist
  die Kennzahl 0 bzw. false. Bei Badges zählen Zahlen sowie `true` als 1 und
  `false` als 0, Farbcodes zählen nicht.
- Ohne Namen heisst die Variable wie Spalte und Funktion, z. B. «Status:
  Höchster Wert», und kann im Objektbaum umbenannt werden. Ein Name in der Liste
  wird bei jedem Übernehmen gesetzt.
- Die Reihenfolge der Liste kann geändert werden, ohne dass die Variablen neu
  angelegt werden. Wer die Spalten-ID ändert, bekommt eine neue Variable.
- Eine String-Spalte hat keine Kennzahl.

## 11. Skript bei Änderung

Im Bereich «Auswertung» kann ein Skript gewählt werden. Es läuft nach jeder
Änderung der Zeilen einmal, egal ob sie von `TABVI_SetRow`, `TABVI_SetRows`,
`TABVI_DeleteRow`, `TABVI_Clear` oder einer gebundenen Variable kommt. Die
Kennzahlen sind dann schon nachgeführt.

| `$_IPS` | Inhalt |
|---|---|
| `INSTANCE` | ID der TableView-Instanz |
| `CHANGES` | JSON-Liste der geänderten Werte: `key`, `column`, `old`, `new` und `row` |

`row` ist die ganze Zeile nach der Änderung, auch mit den Spalten, die nicht
angezeigt werden. So hat das Skript alle Werte zur Hand, ohne `TABVI_GetRows`.
Bei einer neuen Zeile ist `old` `null`, bei einer entfernten Zeile `new`; `row`
ist dann die Zeile vor dem Entfernen. Die Werte kommen ohne Schriftfarbe; ändert
sich nur die Farbe, erscheint der Wert trotzdem in der Liste.

Das Skript darf selbst in die Tabelle schreiben. Diese Änderungen lösen es nicht
erneut aus, ebenso wenig Änderungen, die andere Skripte genau in dieser Zeit
machen. Ändert sich dagegen eine gebundene Variable, während das Skript läuft,
geht das nicht verloren: Das Skript läuft danach noch einmal, mit genau diesen
Änderungen. Das Modul wartet, bis das Skript fertig ist; es sollte also kurz
sein.

Schreibt das Skript in eine gebundene Spalte zurück, etwa um aus `true`/`false`
eine Zahl zu machen, prüft es am besten mit `is_bool($change['new'])`. So
reagiert es nur auf Werte der Variable und nicht auf `null` beim Entfernen einer
Zeile.

Beispiel: Schaltvorgänge zählen.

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

## 12. Klickziele

`TABVI_SetTarget` legt fest, was ein Klick auf eine Zelle bewirkt:

- **Skript** (oder Link auf ein Skript): Das Modul führt es aus. Es erhält
  `$_IPS['TABVI_INSTANCE']` (die Tabelle), `$_IPS['TABVI_KEY']` (der Schlüssel der
  Zeile) und `$_IPS['TABVI_COLUMN']` (die angeklickte Spalte).
- **Jedes andere Objekt**, z. B. eine Variable oder Kategorie: Die Kachel öffnet
  es, nur auf dem Gerät, auf dem geklickt wurde. Eine geloggte Variable zeigt so
  ihren Verlauf.

Mit `$Column = ''` gilt das Ziel für die ganze Zeile, also für alle Zellen ohne
eigenes Ziel. Zellen und Zeilen mit Ziel zeigen beim Darüberfahren einen
Hover; der Klick ersetzt dort die Detailansicht. Die Zeile muss bestehen. Ihre
Ziele enden mit ihr (`DeleteRow`, `SetRows` ohne sie, `Clear`). Ziele auf
gelöschte Objekte bewirken nichts.

Beispiel: Ein Klick auf den Status schaltet das Licht, ein Klick auf die übrige
Zeile öffnet den Verlauf.

```php
// Initialisierung
TABVI_SetRow($TableID, ['id' => 'kueche', 'name' => 'Küche']);
TABVI_BindVariable($TableID, 'kueche', 'status', $LightID, 'since');
TABVI_SetTarget($TableID, 'kueche', 'status', $ToggleScriptID);
TABVI_SetTarget($TableID, 'kueche', '', $LightID);
```

```php
// Skript $ToggleScriptID
$table = (int) $_IPS['TABVI_INSTANCE'];
foreach (TABVI_GetBindings($table) as $binding) {
    if ($binding['Key'] === $_IPS['TABVI_KEY'] && $binding['Column'] === $_IPS['TABVI_COLUMN']) {
        RequestAction($binding['VariableID'], !GetValue($binding['VariableID']));
    }
}
```

Die Bindung zeigt den neuen Wert, ohne dass das Skript in die Tabelle schreibt.

## 13. Grenzen

- Gedacht für bis zu etwa 50 Zeilen. Jede Änderung schickt die ganze Tabelle an
  die Kachel.
- Keine Suche, kein Filter.

## 14. Unterstützung

Dieses Modul ist kostenlos. Schenkungen als Unterstützung für den Autor werden
gerne angenommen: PayPal an ueli.schweizer@cassanis.fr

## 15. Änderungen

### 1.0 Build 11

- Neue Einstellung «Trennlinie links» pro Spalte, um Spalten optisch zu
  gruppieren.
- Behoben: Beim Übernehmen der Konfiguration erschien «Instanz ist durch eine
  selbst gestartete Operation belegt».

### 1.0 Build 10

- Der Ersetzungs-Dialog fragt den Wert im Typ der Spalte ab (Text, true/false,
  Zahl). Bei Badge-Spalten gibt es statt des Farbcodes einen Farbwähler, mit
  Transparent für «keine Farbe», und beim Zeilenhintergrund die Deckung in
  Prozent. Bestehende Ersetzungen werden übernommen.

### 1.0 Build 9

- Badge-Darstellung «Zeilenhintergrund»: Die Badge-Spalte färbt die ganze Zeile
  ein und wird selbst nicht angezeigt. Die Schrift wird bei Bedarf schwarz oder
  weiss.
- Farbcodes mit Deckungsgrad: `#RRGGBBAA` und `#RGBA`.
- Klickziele: `TABVI_SetTarget` und `TABVI_GetTargets`. Ein Klick auf eine Zelle
  oder Zeile führt ein Skript aus oder öffnet ein Objekt.

- Skript bei Änderung: Ändert sich eine gebundene Variable, während das Skript
  läuft, läuft es danach noch einmal mit dieser Änderung. Bisher ging sie
  verloren, z. B. wenn Tür und Bewegungsmelder fast gleichzeitig schalteten.
- Kennzahlen einer Badge-Spalte zählen `true` als 1 und `false` als 0. Bisher
  zählten nur Zahlen, «Höchster Wert» war bei `true`/`false` immer 0.

### 1.0 Build 8

- Gebundene Variable, die seit dem Anlegen nie geändert wurde: Die Spalte für
  den Zeitpunkt der Änderung bleibt leer statt 01.01.1970.
- Skript bei Änderung: Jeder Eintrag in `CHANGES` enthält in `row` die ganze
  Zeile.

### 1.0 Build 7

- `TABVI_BindVariable` bindet eine Zelle an eine Variable; sie folgt ihr ohne
  Ereignis. Dazu `TABVI_UnbindVariable` und `TABVI_GetBindings`.
- Kennzahlen: höchster und tiefster Wert, Summe oder Anzahl einer Spalte als
  Statusvariable, z. B. für die Alarmierung.
- Skript bei Änderung: läuft nach jeder Änderung einmal, mit alten und neuen
  Werten. Was es selbst schreibt, löst es nicht erneut aus.
- `TABVI_SetRow` lässt den Schlüsselwert einer bestehenden Zeile unverändert.

### 1.0 Build 6

- Der Badge ist grösser (18 px) und hat denselben Schein wie im Modul
  NoticeBoard.

### 1.0 Build 5

- Fehler behoben: Ein Klick auf eine Zeile zeigte immer die Details der
  obersten Zeile.
- Integer-Spalten haben ein Format: Zahl, Datum, Zeit oder Datum und Zeit.
  Der Wert ist ein Unix-Zeitstempel, so sortiert die Spalte richtig.
- Konfiguration: Der Bearbeiten-Dialog einer Spalte zeigt nur die
  Einstellungen, die zum Typ passen. Die Liste zeigt sie zusammengefasst in
  der Spalte «Details».
- Der Hinweis auf die Skriptfunktionen steht neu unter den Einstellungen statt
  im Aktionsbereich.

### 1.0 Build 4

- Build 3 zurückgenommen: Die Kachel hält wieder genau die Ränder ein, die
  Symcon vorgibt.
- «Schliessen» in der Detailansicht steht unten rechts und kommt so der
  Maximieren-Schaltfläche nicht in die Quere. Ohne Titel empfiehlt es sich,
  das Maximieren auszuschalten.

### 1.0 Build 3

- Die Kachel hält oben immer den Platz des Titels frei, auch bei ausgeblendetem
  Titel: Dort liegt die Maximieren-Schaltfläche.

### 1.0 Build 2

- Die Spalten haben kein separates Feld mehr: Die ID ist der Name des Werts in
  den Zeilen. Bestehende Spalten bitte prüfen.
- `TABVI_SetRows` und `TABVI_SetRow` nehmen PHP-Arrays statt JSON-Texten.
- `TABVI_UpdateRow` heisst neu `TABVI_SetRow`.
- `null` löscht einen Wert, auch in `TABVI_SetRows`.
- Ersetzungen werden geprüft (Farbcode bei Badge, `true`/`false` nur bei Bool).
- Die Kachel nennt alle Konfigurationsfehler; Warnung bei Spalten ohne Wert.
- Die Kachel hält die Ränder ein, die Symcon vorgibt, und liegt nicht mehr
  unter dem Titel.

### 1.0 Build 1

- Erste Version.
