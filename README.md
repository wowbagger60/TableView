# TableView

[Deutsch](README.de.md) | English

IP-Symcon library by Ueli Schweizer / Cassanis Automation.

| Module | Description |
|---|---|
| [TableView](TableView/README.md) | Tile with a table of freely defined columns, filled by scripts: status dots, substitutes, grouping and sorting |

## Requirements

IP-Symcon 8.2 or later. From 9.1, the tile can also be shown in fullscreen mode.

## Installation

Via the Module Store, or in Module Control with the URL
`https://github.com/wowbagger60/TableView`.

## Development

The module logic is covered by a PHP test with a simulated Symcon environment:

```
php tests/run.php
```

The test simulates the Symcon kernel and does not replace a test in a real
IP-Symcon installation.

## Support

This module is free of charge. Donations to support the author are gratefully
accepted: PayPal to ueli.schweizer@cassanis.fr

## License

MIT, see [LICENSE](LICENSE).
