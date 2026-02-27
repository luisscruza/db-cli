<?php

namespace App\Services;

use PDO;
use RuntimeException;

class DbService
{
    protected string $configPath;

    public function __construct()
    {
        $this->configPath = base_path('db.json');
    }

    public function current(): ?string
    {
        return $this->read()['current'] ?? null;
    }

    public function setCurrent(string $path): void
    {
        file_put_contents($this->configPath, json_encode([
            'current' => $path,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
    }

    public function pdo(): PDO
    {
        $path = $this->current();

        if (! $path) {
            throw new RuntimeException('No database selected.');
        }

        return new PDO('sqlite:'.$path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    public function tables(): array
    {
        $statement = $this->pdo()->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");

        return array_map(static fn (array $row): string => (string) $row['name'], $statement->fetchAll());
    }

    public function tableColumns(string $table): array
    {
        $quotedTable = $this->quoteIdentifier($table);
        $statement = $this->pdo()->query("PRAGMA table_info({$quotedTable})");

        return $statement->fetchAll();
    }

    public function previewTable(string $table, int $limit = 100, int $offset = 0): array
    {
        $quotedTable = $this->quoteIdentifier($table);
        $safeLimit = max(1, $limit);
        $safeOffset = max(0, $offset);
        $statement = $this->pdo()->query("SELECT * FROM {$quotedTable} LIMIT {$safeLimit} OFFSET {$safeOffset}");

        return $statement->fetchAll();
    }

    public function tableCount(string $table): int
    {
        $quotedTable = $this->quoteIdentifier($table);
        $result = $this->pdo()->query("SELECT COUNT(*) AS aggregate FROM {$quotedTable}")->fetch();

        return (int) ($result['aggregate'] ?? 0);
    }

    public function runQuery(string $sql): array
    {
        $pdo = $this->pdo();
        $trimmed = ltrim($sql);

        if ($trimmed === '') {
            return [
                'type' => 'empty',
            ];
        }

        if (preg_match('/^(select|pragma|with|explain)\b/i', $trimmed) === 1) {
            $statement = $pdo->query($sql);

            return [
                'type' => 'rows',
                'rows' => $statement->fetchAll(),
            ];
        }

        $affected = $pdo->exec($sql);

        return [
            'type' => 'affected',
            'count' => $affected,
        ];
    }

    protected function read(): array
    {
        if (! file_exists($this->configPath)) {
            return [
                'current' => null,
            ];
        }

        $contents = file_get_contents($this->configPath);

        if (! $contents) {
            return [
                'current' => null,
            ];
        }

        $decoded = json_decode($contents, true);

        if (! is_array($decoded)) {
            return [
                'current' => null,
            ];
        }

        return $decoded;
    }

    protected function quoteIdentifier(string $value): string
    {
        return '"'.str_replace('"', '""', $value).'"';
    }
}
