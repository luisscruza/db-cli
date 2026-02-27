# DB-CLI

Interactive SQLite terminal explorer built with Laravel Zero.

```text
 ____  ____        ________    ____
/ __ \/ __ )      / ____/ /   /  _/
/ / / / __  |_____/ /   / /    / /
/ /_/ / /_/ /_____/ /___/ /____/ /
/_____/_____/      \____/_____/___/
```

## Features

- Select and persist your active SQLite file in `db.json`
- Single-screen TUI (`open` / `start`) with:
  - table sidebar navigation
  - row browsing 
  - pagination with left/right arrows
  - in-screen SQL query editor and in-pane query results

## Requirements

- PHP `^8.2`
- `pdo_sqlite` extension enabled
- Unix-like terminal (macOS/Linux) for interactive TUI mode

## Install

```bash
composer install
```

## Usage

Select a database:

```bash
php db-cli select
```

Start the interactive explorer:

```bash
php db-cli open
```

`start` is an alias for `open`:

```bash
php db-cli start
```


## License

DB-CLI is an open-source software licensed under the MIT license.
