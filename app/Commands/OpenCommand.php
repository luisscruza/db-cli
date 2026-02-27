<?php

namespace App\Commands;

use Laravel\Prompts\Key;
use Laravel\Prompts\Terminal;
use LaravelZero\Framework\Commands\Command;

class OpenCommand extends Command
{
    protected $signature = 'open';

    protected $description = 'Open SQLite explorer';

    public function handle()
    {
        if (! $this->ensureDatabaseSelected()) {
            return self::FAILURE;
        }

        return $this->runDashboard();
    }

    protected function runDashboard(): int
    {
        $terminal = new Terminal;
        $mode = 'tables';
        $selectedTableIndex = 0;
        $offset = 0;
        $limit = 100;
        $selectedRowIndex = 0;
        $queryRows = [];
        $queryOffset = 0;
        $querySelectedRowIndex = 0;
        $queryInput = '';
        $lastMessage = 'Connected. Use arrows + Enter.';

        $this->enterAltScreen($terminal);

        try {
            while (true) {
                $tables = app('db')->tables();

                if ($tables === []) {
                    $lastMessage = 'No tables found. Press s to switch database, q to quit.';
                    $frame = $this->buildFrame(
                        mode: $mode,
                        tables: [],
                        selectedTableIndex: 0,
                        currentTable: null,
                        rows: [],
                        selectedRowIndex: 0,
                        offset: 0,
                        limit: $limit,
                        totalRows: 0,
                        lastMessage: $lastMessage,
                        queryInput: $queryInput,
                        terminal: $terminal,
                    );

                    $this->drawFrame($frame);

                    $key = $this->readKey($terminal);

                    if ($key === 'quit') {
                        return self::SUCCESS;
                    }

                    if ($key === 'switch') {
                        $selected = $this->runBlockingAction($terminal, function (): bool {
                            return $this->call('select') === self::SUCCESS;
                        });

                        $lastMessage = $selected ? 'Database switched.' : 'Database switch cancelled.';
                    }

                    continue;
                }

                $selectedTableIndex = min(max(0, $selectedTableIndex), count($tables) - 1);
                $currentTable = $tables[$selectedTableIndex];
                $totalRows = app('db')->tableCount($currentTable);

                if ($offset >= $totalRows) {
                    $offset = max(0, $totalRows - $limit);
                }

                $rows = app('db')->previewTable($currentTable, $limit, $offset);
                $selectedRowIndex = min(max(0, $selectedRowIndex), max(0, count($rows) - 1));

                $activeTable = $currentTable;
                $activeRows = $rows;
                $activeOffset = $offset;
                $activeSelectedRow = $selectedRowIndex;
                $activeTotalRows = $totalRows;

                if ($mode === 'query') {
                    $activeTable = 'query_result';
                    $activeTotalRows = count($queryRows);

                    if ($queryOffset >= $activeTotalRows) {
                        $queryOffset = max(0, $activeTotalRows - $limit);
                    }

                    $activeRows = array_slice($queryRows, $queryOffset, $limit);
                    $querySelectedRowIndex = min(max(0, $querySelectedRowIndex), max(0, count($activeRows) - 1));
                    $activeSelectedRow = $querySelectedRowIndex;
                    $activeOffset = $queryOffset;
                }

                $frame = $this->buildFrame(
                    mode: $mode,
                    tables: $tables,
                    selectedTableIndex: $selectedTableIndex,
                    currentTable: $activeTable,
                    rows: $activeRows,
                    selectedRowIndex: $activeSelectedRow,
                    offset: $activeOffset,
                    limit: $limit,
                    totalRows: $activeTotalRows,
                    lastMessage: $lastMessage,
                    queryInput: $queryInput,
                    terminal: $terminal,
                );

                $this->drawFrame($frame);

                if ($mode === 'query_input') {
                    $raw = $terminal->read();

                    if ($raw === Key::CTRL_C || str_starts_with(strtolower($raw), 'x')) {
                        return self::SUCCESS;
                    }

                    if (str_starts_with($raw, Key::ESCAPE) || str_starts_with(strtolower($raw), 'b')) {
                        $mode = 'tables';
                        $lastMessage = 'Query editor closed.';

                        continue;
                    }

                    if ($raw === "\n" || $raw === "\r" || str_starts_with($raw, Key::ENTER)) {
                        $result = $this->executeQuery($queryInput);
                        $lastMessage = (string) ($result['message'] ?? 'Query completed.');

                        if (($result['type'] ?? null) === 'rows') {
                            $queryRows = is_array($result['rows'] ?? null) ? $result['rows'] : [];
                            $queryOffset = 0;
                            $querySelectedRowIndex = 0;
                            $mode = 'query';
                        }

                        continue;
                    }

                    if ($raw === Key::BACKSPACE || $raw === Key::CTRL_H) {
                        $queryInput = mb_substr($queryInput, 0, max(0, mb_strlen($queryInput, 'UTF-8') - 1), 'UTF-8');

                        continue;
                    }

                    $printable = $this->extractPrintable($raw);

                    if ($printable !== '') {
                        $queryInput .= $printable;
                    }

                    continue;
                }

                $key = $this->readKey($terminal);

                if ($key === 'quit') {
                    return self::SUCCESS;
                }

                if ($key === 'switch') {
                    $selected = $this->runBlockingAction($terminal, function (): bool {
                        return $this->call('select') === self::SUCCESS;
                    });

                    if ($selected) {
                        $selectedTableIndex = 0;
                        $offset = 0;
                        $selectedRowIndex = 0;
                        $mode = 'tables';
                        $lastMessage = 'Database switched.';
                    } else {
                        $lastMessage = 'Database switch cancelled.';
                    }

                    continue;
                }

                if ($key === 'query') {
                    if ($queryInput === '') {
                        $queryInput = 'select * from '.$currentTable.' limit 100;';
                    }

                    $mode = 'query_input';
                    $lastMessage = 'Query editor open. Enter runs SQL.';

                    continue;
                }

                if ($mode === 'tables') {
                    if ($key === 'up') {
                        $selectedTableIndex = max(0, $selectedTableIndex - 1);

                        continue;
                    }

                    if ($key === 'down') {
                        $selectedTableIndex = min(count($tables) - 1, $selectedTableIndex + 1);

                        continue;
                    }

                    if ($key === 'enter') {
                        $mode = 'rows';
                        $offset = 0;
                        $selectedRowIndex = 0;
                        $lastMessage = "Opened {$currentTable}.";
                    }

                    continue;
                }

                if ($mode === 'query') {
                    $queryTotal = count($queryRows);
                    $queryPageRows = array_slice($queryRows, $queryOffset, $limit);

                    if ($key === 'back') {
                        $mode = 'tables';
                        $lastMessage = 'Back to tables.';

                        continue;
                    }

                    if ($key === 'up') {
                        $querySelectedRowIndex = max(0, $querySelectedRowIndex - 1);

                        continue;
                    }

                    if ($key === 'down') {
                        $querySelectedRowIndex = min(max(0, count($queryPageRows) - 1), $querySelectedRowIndex + 1);

                        continue;
                    }

                    if ($key === 'right') {
                        if ($queryOffset + $limit < $queryTotal) {
                            $queryOffset += $limit;
                            $querySelectedRowIndex = 0;
                        }

                        continue;
                    }

                    if ($key === 'left') {
                        $queryOffset = max(0, $queryOffset - $limit);
                        $querySelectedRowIndex = 0;

                        continue;
                    }

                    continue;
                }

                if ($key === 'back') {
                    $mode = 'tables';
                    $lastMessage = 'Back to tables.';

                    continue;
                }

                if ($key === 'up') {
                    $selectedRowIndex = max(0, $selectedRowIndex - 1);

                    continue;
                }

                if ($key === 'down') {
                    $selectedRowIndex = min(max(0, count($rows) - 1), $selectedRowIndex + 1);

                    continue;
                }

                if ($key === 'right') {
                    if ($offset + $limit < $totalRows) {
                        $offset += $limit;
                        $selectedRowIndex = 0;
                    }

                    continue;
                }

                if ($key === 'left') {
                    $offset = max(0, $offset - $limit);
                    $selectedRowIndex = 0;
                }
            }
        } finally {
            $this->exitAltScreen($terminal);
        }
    }

    protected function buildFrame(
        string $mode,
        array $tables,
        int $selectedTableIndex,
        ?string $currentTable,
        array $rows,
        int $selectedRowIndex,
        int $offset,
        int $limit,
        int $totalRows,
        string $lastMessage,
        string $queryInput,
        Terminal $terminal,
    ): string {
        $width = max(80, $terminal->cols());
        $height = max(20, $terminal->lines());
        $bannerLines = $this->buildBanner($width);

        $leftWidth = max(24, (int) floor($width * 0.26));
        $rightWidth = max(40, $width - $leftWidth - 3);
        $bodyHeight = max(8, $height - 6 - count($bannerLines));

        $status = $this->padRight($this->truncate(' '.$lastMessage.' ', $width), $width);

        $leftLines = $this->buildLeftPane($tables, $selectedTableIndex, $leftWidth, $bodyHeight);
        $rightLines = $mode === 'query_input'
            ? $this->buildQueryInputPane($queryInput, $rightWidth, $bodyHeight)
            : $this->buildRightPane($currentTable, $rows, $selectedRowIndex, $offset, $limit, $totalRows, $rightWidth, $bodyHeight);

        $output = [];
        $output[] = $this->paint($status, '48;5;236;38;5;252');
        foreach ($bannerLines as $bannerLine) {
            $output[] = $bannerLine;
        }

        for ($i = 0; $i < $bodyHeight; $i++) {
            $left = $leftLines[$i] ?? str_repeat(' ', $leftWidth);
            $right = $rightLines[$i] ?? str_repeat(' ', $rightWidth);
            $output[] = $left.' '.$this->paint('|', '38;5;240').' '.$right;
        }

        $footer = $mode === 'query_input'
            ? ' Type SQL | Enter run | Backspace delete | b or Esc cancel | x quit '
            : ' Arrows navigate | Enter open table | b back | <- -> pages | q query | s switch db | x quit ';
        $brand = '@luisscruza / github.com/luisscruza';
        $output[] = $this->buildFooterLine($footer, $brand, $width);

        while (count($output) < $height) {
            $output[] = str_repeat(' ', $width);
        }

        return implode("\n", array_slice($output, 0, $height));
    }

    protected function buildBanner(int $width): array
    {
        if ($width < 96) {
            return [];
        }

        $line1 = ' ____  ____        ________    ____';
        $line2 = '/ __ \/ __ )      / ____/ /   /  _/';
        $line3 = '/ / / / __  |_____/ /   / /    / /';
        $line4 = '/ /_/ / /_/ /_____/ /___/ /____/ /';
        $line5 = '/_____/_____/      \____/_____/___/';

        return [
            $this->paint($this->padRight($this->truncate($line1, $width), $width), '38;5;38'),
            $this->paint($this->padRight($this->truncate($line2, $width), $width), '38;5;44'),
            $this->paint($this->padRight($this->truncate($line3, $width), $width), '38;5;50'),
            $this->paint($this->padRight($this->truncate($line4, $width), $width), '38;5;44'),
            $this->paint($this->padRight($this->truncate($line5, $width), $width), '38;5;38'),
        ];
    }

    protected function buildFooterLine(string $left, string $right, int $width): string
    {
        $leftTrimmed = $this->truncate($left, $width);
        $rightTrimmed = $this->truncate($right, $width);

        $leftLength = mb_strwidth($leftTrimmed, 'UTF-8');
        $rightLength = mb_strwidth($rightTrimmed, 'UTF-8');

        if ($leftLength + 1 + $rightLength > $width) {
            $availableForLeft = max(1, $width - $rightLength - 1);
            $leftTrimmed = $this->truncate($leftTrimmed, $availableForLeft);
            $leftLength = mb_strwidth($leftTrimmed, 'UTF-8');
        }

        $spaces = max(1, $width - $leftLength - $rightLength);
        $line = $leftTrimmed.str_repeat(' ', $spaces).$rightTrimmed;

        return $this->paint($this->padRight($line, $width), '48;5;238;38;5;254');
    }

    protected function buildLeftPane(array $tables, int $selected, int $width, int $height): array
    {
        $lines = [];
        $lines[] = $this->paint($this->padRight(' TABLES ', $width), '48;5;238;38;5;117');

        $visible = max(1, $height - 1);
        $start = max(0, $selected - (int) floor($visible / 2));
        $end = min(count($tables), $start + $visible);

        if ($end - $start < $visible) {
            $start = max(0, $end - $visible);
        }

        for ($i = $start; $i < $end; $i++) {
            $isSelected = $i === $selected;
            $prefix = $isSelected ? ' > ' : '   ';
            $content = $this->padRight($this->truncate($prefix.$tables[$i], $width), $width);
            $lines[] = $isSelected ? $this->paint($content, '48;5;25;38;5;231') : $this->paint($content, '38;5;250');
        }

        while (count($lines) < $height) {
            $lines[] = str_repeat(' ', $width);
        }

        return $lines;
    }

    protected function buildRightPane(
        ?string $table,
        array $rows,
        int $selectedRowIndex,
        int $offset,
        int $limit,
        int $totalRows,
        int $width,
        int $height,
    ): array {
        $lines = [];

        if (! $table) {
            $lines[] = $this->paint($this->padRight(' ROWS ', $width), '48;5;238;38;5;153');
            while (count($lines) < $height) {
                $lines[] = str_repeat(' ', $width);
            }

            return $lines;
        }

        $from = $totalRows === 0 ? 0 : $offset + 1;
        $to = min($offset + $limit, $totalRows);
        $title = " ROWS {$table} ({$from}-{$to} of {$totalRows}) ";

        $lines[] = $this->paint($this->padRight($this->truncate($title, $width), $width), '48;5;238;38;5;153');

        if ($rows === []) {
            $lines[] = $this->paint($this->padRight(' No rows in this page.', $width), '38;5;245');
            while (count($lines) < $height) {
                $lines[] = str_repeat(' ', $width);
            }

            return $lines;
        }

        $columns = array_slice(array_keys($rows[0]), 0, 4);
        $indexWidth = 5;
        $available = max(10, $width - $indexWidth - (count($columns) - 1) * 3);
        $colWidth = max(8, (int) floor($available / max(1, count($columns))));

        $headerCells = [];
        foreach ($columns as $column) {
            $headerCells[] = $this->padRight($this->truncate((string) $column, $colWidth), $colWidth);
        }

        $headerLine = $this->padRight('#', $indexWidth).' '.implode(' | ', $headerCells);
        $lines[] = $this->paint($this->padRight($this->truncate($headerLine, $width), $width), '48;5;236;38;5;223');

        $spaceForRows = max(0, $height - count($lines));
        for ($i = 0; $i < $spaceForRows; $i++) {
            if (! isset($rows[$i])) {
                $lines[] = str_repeat(' ', $width);

                continue;
            }

            $row = $rows[$i];
            $cells = [];

            foreach ($columns as $column) {
                $cells[] = $this->padRight($this->truncate($this->toValue($row[$column] ?? null), $colWidth), $colWidth);
            }

            $line = $this->padRight((string) ($offset + $i + 1), $indexWidth).' '.implode(' | ', $cells);
            $line = $this->padRight($this->truncate($line, $width), $width);

            if ($i === $selectedRowIndex) {
                $lines[] = $this->paint($line, '48;5;60;38;5;231');
            } elseif ($i % 2 === 0) {
                $lines[] = $this->paint($line, '38;5;252');
            } else {
                $lines[] = $this->paint($line, '38;5;247');
            }
        }

        return array_slice($lines, 0, $height);
    }

    protected function buildQueryInputPane(string $queryInput, int $width, int $height): array
    {
        $lines = [];
        $lines[] = $this->paint($this->padRight(' QUERY EDITOR ', $width), '48;5;238;38;5;153');
        $lines[] = $this->paint($this->padRight(' Write SQL and press Enter to run.', $width), '38;5;245');
        $lines[] = $this->paint($this->padRight(str_repeat('-', $width), $width), '38;5;240');

        $display = $queryInput;
        if ($display === '') {
            $display = 'select * from table_name limit 100;';
            $lines[] = $this->paint($this->padRight($this->truncate(' '.$display, $width), $width), '38;5;240');
        } else {
            $wrapped = $this->wrapText($display, max(10, $width - 2));
            foreach ($wrapped as $wrappedLine) {
                $lines[] = $this->paint($this->padRight(' '.$wrappedLine, $width), '38;5;252');
            }
        }

        $cursorLine = $this->padRight($this->truncate(' '.($queryInput === '' ? '' : '').'_', $width), $width);
        $lines[] = $this->paint($cursorLine, '48;5;60;38;5;231');

        while (count($lines) < $height) {
            $lines[] = str_repeat(' ', $width);
        }

        return array_slice($lines, 0, $height);
    }

    protected function drawFrame(string $frame): void
    {
        $this->output->write("\e[H{$frame}");
    }

    protected function readKey(Terminal $terminal): ?string
    {
        $raw = $terminal->read();

        if ($raw === '') {
            return null;
        }

        if (str_starts_with($raw, Key::UP) || str_starts_with($raw, Key::UP_ARROW)) {
            return 'up';
        }

        if (str_starts_with($raw, Key::DOWN) || str_starts_with($raw, Key::DOWN_ARROW)) {
            return 'down';
        }

        if (str_starts_with($raw, Key::LEFT) || str_starts_with($raw, Key::LEFT_ARROW) || str_starts_with($raw, '[')) {
            return 'left';
        }

        if (str_starts_with($raw, Key::RIGHT) || str_starts_with($raw, Key::RIGHT_ARROW) || str_starts_with($raw, ']')) {
            return 'right';
        }

        if ($raw === "\n" || $raw === "\r" || str_starts_with($raw, Key::ENTER)) {
            return 'enter';
        }

        if ($raw === Key::CTRL_C || str_starts_with(strtolower($raw), 'x')) {
            return 'quit';
        }

        if (str_starts_with(strtolower($raw), 'b')) {
            return 'back';
        }

        if (str_starts_with(strtolower($raw), 's')) {
            return 'switch';
        }

        if (str_starts_with(strtolower($raw), 'q')) {
            return 'query';
        }

        return null;
    }

    protected function runBlockingAction(Terminal $terminal, callable $callback): mixed
    {
        $this->exitAltScreen($terminal);

        try {
            return $callback();
        } finally {
            $this->enterAltScreen($terminal);
        }
    }

    protected function executeQuery(string $sql): array
    {
        if (! is_string($sql) || trim($sql) === '') {
            return [
                'type' => 'empty',
                'message' => 'Empty query.',
            ];
        }

        try {
            $result = app('db')->runQuery($sql);
        } catch (\Throwable $e) {
            return [
                'type' => 'error',
                'message' => 'SQL error: '.$e->getMessage(),
            ];
        }

        if (($result['type'] ?? null) === 'rows') {
            $rows = $result['rows'] ?? [];

            if ($rows === []) {
                return [
                    'type' => 'rows',
                    'rows' => [],
                    'message' => 'Query returned 0 rows.',
                ];
            }

            return [
                'type' => 'rows',
                'rows' => $rows,
                'message' => 'Query result loaded in pane.',
            ];
        }

        if (($result['type'] ?? null) === 'affected') {
            return [
                'type' => 'affected',
                'message' => 'Query OK, '.(int) ($result['count'] ?? 0).' row(s) affected.',
            ];
        }

        return [
            'type' => 'done',
            'message' => 'Query completed.',
        ];
    }

    protected function extractPrintable(string $raw): string
    {
        $output = '';

        for ($i = 0; $i < strlen($raw); $i++) {
            $ord = ord($raw[$i]);

            if ($ord >= 32 && $ord !== 127) {
                $output .= $raw[$i];
            }
        }

        return $output;
    }

    protected function wrapText(string $text, int $width): array
    {
        $width = max(1, $width);
        $chunks = [];

        while ($text !== '') {
            $chunk = mb_strimwidth($text, 0, $width, '', 'UTF-8');
            $chunks[] = $chunk;
            $text = mb_substr($text, mb_strlen($chunk, 'UTF-8'), null, 'UTF-8');
        }

        return $chunks === [] ? [''] : $chunks;
    }

    protected function enterAltScreen(Terminal $terminal): void
    {
        $terminal->setTty('-icanon -isig -echo');
        $this->output->write("\e[?1049h\e[?25l\e[2J\e[H");
    }

    protected function exitAltScreen(Terminal $terminal): void
    {
        $terminal->restoreTty();
        $this->output->write("\e[?25h\e[?1049l");
    }

    protected function ensureDatabaseSelected(): bool
    {
        if (app('db')->current()) {
            return true;
        }

        $this->warn('No database selected yet.');

        if ($this->call('select') !== self::SUCCESS) {
            return false;
        }

        return app('db')->current() !== null;
    }

    protected function truncate(string $value, int $limit): string
    {
        if ($limit <= 0) {
            return '';
        }

        if (mb_strwidth($value, 'UTF-8') <= $limit) {
            return $value;
        }

        return rtrim(mb_strimwidth($value, 0, max(1, $limit - 1), '', 'UTF-8')).'...';
    }

    protected function padRight(string $value, int $width): string
    {
        return str_pad($this->truncate($value, $width), $width);
    }

    protected function paint(string $value, string $ansi): string
    {
        return "\e[{$ansi}m{$value}\e[0m";
    }

    protected function toValue(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return (string) json_encode($value);
    }
}
