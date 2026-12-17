# TableView

Deutsch | [English](README.md)

Modul für die IP-Symcon Kachel-Visualisierung von Ueli Schweizer / Cassanis Automation.
Präfix: `TABVI`.

TableView zeigt eine Tabelle in einer Kachel, zum Beispiel Netzwerkgeräte mit
Status, IP und MAC, offene Fenster nach Raum oder Rollläden. Die Spalten werden
in der Instanzkonfiguration definiert, die Zeilen von Scripts gefüllt.

- Datentypen String, Integer, Float, Bool und Badge (farbiger Punkt)
- Ersetzungen pro Spalte, z. B. `0` → «Online» oder `0` → `#E53935`
- Gruppieren: gleiche Werte in aufeinanderfolgenden Zeilen werden verbunden
- Standard-Sortierung über mehrere Spalten, Umsortieren per Klick
- Spalten nur anzeigen, wenn Platz ist; Detailansicht mit allen Spalten
- Fehlerhafte Werte werden in der Tabelle markiert

## Inhaltsverzeichnis

1. [Voraussetzungen](#1-voraussetzungen)
2. [Installation und erster Test](#2-installation-und-erster-test)
3. [Spalten](#3-spalten)
4. [Ersetzungen und Badges](#4-ersetzungen-und-badges)
5. [Sortierung](#5-sortierung)
6. [Kachel](#6-kachel)
7. [Fehlerhafte Werte](#7-fehlerhafte-werte)
8. [PHP-API](#8-php-api)
9. [Grenzen](#9-grenzen)
10. [Unterstützung](#10-unterstützung)
11. [Änderungen](#11-änderungen)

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

Der Bearbeiten-Dialog zeigt nur die Einstellungen, die zum Typ passen. In der
Liste fasst die Spalte «Details» Präfix, Suffix, Format und Nachkommastellen
zusammen.

Zahlen, Datum und Zeit werden rechtsbündig und nach der Sprache des Browsers
formatiert.
Bool ohne Ersetzung erscheint als ✓ bzw. –.

**Gruppieren** ist hierarchisch: Eine zweite gruppierte Spalte wird nur innerhalb
einer Gruppe der ersten verbunden. Damit eine Gruppe zusammenhängt, gehört die
Spalte an den Anfang der Sortierung. Wird nach einer anderen Spalte sortiert,
erscheint derselbe Wert eben mehrmals.

## 4. Ersetzungen und Badges

Die Liste «Ersetzungen» ersetzt Werte einer Spalte: Spalte, Wert, Ersatzwert.
Bool-Werte werden als `true` und `false` geschrieben.

Hat eine Spalte Ersetzungen, braucht **jeder** Wert eine. Ein anderer Wert gilt
als Fehler (siehe [Fehlerhafte Werte](#7-fehlerhafte-werte)).

Eine **Badge**-Spalte zeigt nur einen farbigen Punkt. Der Wert ist ein Farbcode
(`#43A047` oder `#4A4`), entweder direkt oder über eine Ersetzung:

| Spalte | Wert | Ersatzwert |
|---|---|---|
| status | 0 | #E53935 |
| status | 1 | #FDD835 |
| status | 2 | #43A047 |

Ohne Ersetzungen muss das Script den Farbcode selbst liefern. Wählen Sie Farben,
die im hellen und im dunklen Theme gut sichtbar sind.

Wer denselben Wert als Punkt und als Text zeigen will, legt zwei Spalten an,
z. B. `dot` (Badge) und `state` (Integer mit Ersetzung `0` → «Offen»), und
schickt den Wert in beiden: `['dot' => 0, 'state' => 0]`.

Beim Übernehmen prüft das Modul die Ersetzungen: Bei einer Badge-Spalte muss der
Ersatzwert ein Farbcode sein, eine Bool-Spalte kennt nur `true` und `false`, und
`true`/`false` gibt es nur in Bool- und Badge-Spalten.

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
  nichts.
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

Schlüssel werden als Text verglichen: `5` und `"5"` sind dieselbe Zeile.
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

## 9. Grenzen

- Gedacht für bis zu etwa 50 Zeilen. Jede Änderung schickt die ganze Tabelle an
  die Kachel.
- Keine Suche, kein Filter, keine Navigation zu Objekten.

## 10. Unterstützung

Dieses Modul ist kostenlos. Schenkungen als Unterstützung für den Autor werden
gerne angenommen: PayPal an ueli.schweizer@cassanis.fr

## 11. Änderungen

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
