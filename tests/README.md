# Standalone tests

Run outside IP-Symcon from the repository root:

```sh
php tests/run.php
```

The test defines a small IPSModuleStrict stub; do not execute it as a Symcon script. PHP 8.2 or later is required. It covers configuration checks, the script API, rendering triggers, form options and translations. It does not test the tile in a browser.
