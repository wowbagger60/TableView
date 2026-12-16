# TableView

Deutsch | [English](README.md)

IP-Symcon-Bibliothek von Ueli Schweizer / Cassanis Automation.

| Modul | Beschreibung |
|---|---|
| [TableView](TableView/README.de.md) | Kachel mit einer Tabelle aus frei definierten Spalten, gefüllt von Scripts: Status-Punkte, Ersetzungen, Gruppierung und Sortierung |

## Voraussetzungen

IP-Symcon ab Version 8.2. Ab 9.1 kann die Kachel zusätzlich im Vollbild-Modus angezeigt werden.

## Installation

Über den Module Store oder im Module Control mit der URL
`https://github.com/wowbagger60/TableView`.

## Entwicklung

Die Modullogik ist mit einem PHP-Test in einer simulierten Symcon-Umgebung
abgedeckt:

```
php tests/run.php
```

Der Test simuliert den Symcon-Kernel und ersetzt keinen Test in einer echten
IP-Symcon-Installation.

## Unterstützung

Dieses Modul ist kostenlos. Schenkungen als Unterstützung für den Autor werden
gerne angenommen: PayPal an ueli.schweizer@cassanis.fr

## Lizenz

MIT, siehe [LICENSE](LICENSE).
