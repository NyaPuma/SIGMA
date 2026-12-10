<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\DatabaseModules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reports cross-module references that point at rows that no longer exist.
 *
 * Splitting the database removed the foreign keys between modules, so a
 * deleted user, ticket or equipment can leave a dangling id behind. This
 * command walks the map in config/database_split.php and fails when any
 * reference has orphans.
 */
class CheckDatabaseIntegrity extends Command
{
    private const int CHUNK = 1000;

    protected $signature = 'db:check-integrity';

    protected $description = 'Reports cross-module references that point at missing rows';

    public function handle(): int
    {
        $orphans = 0;

        foreach ($this->references() as $reference => [$referencedTable, $referencedConnection]) {
            $parts = explode('.', $reference, 2);

            if (count($parts) !== 2) {
                continue;
            }

            [$table, $column] = $parts;

            $count = $this->countOrphans(
                DatabaseModules::connectionFor($table) ?? DB::getDefaultConnection(),
                $table,
                $column,
                $referencedConnection,
                $referencedTable,
            );

            if ($count === 0) {
                continue;
            }

            $this->line(sprintf('%s → %s: %d orphans', $reference, $referencedTable, $count));
            $orphans += $count;
        }

        if ($orphans > 0) {
            return self::FAILURE;
        }

        $this->info('No cross-module orphans found.');

        return self::SUCCESS;
    }

    /**
     * The validated reference map from config/database_split.php.
     *
     * @return array<string, array{string, string}>
     */
    private function references(): array
    {
        $configured = config('database_split', []);
        $references = [];

        if (! is_array($configured)) {
            return [];
        }

        foreach ($configured as $reference => $target) {
            if (! is_string($reference) || ! is_array($target)) {
                continue;
            }

            [$referencedTable, $referencedConnection] = array_pad($target, 2, null);

            if (! is_string($referencedTable) || ! is_string($referencedConnection)) {
                continue;
            }

            $references[$reference] = [$referencedTable, $referencedConnection];
        }

        return $references;
    }

    private function countOrphans(
        string $sourceConnection,
        string $table,
        string $column,
        string $referencedConnection,
        string $referencedTable,
    ): int {
        $orphans = 0;

        DB::connection($sourceConnection)
            ->table($table)
            ->select($column)
            ->whereNotNull($column)
            ->distinct()
            ->orderBy($column)
            ->chunk(self::CHUNK, function ($rows) use (&$orphans, $column, $referencedConnection, $referencedTable): void {
                $ids = $rows->pluck($column)->all();

                $existing = DB::connection($referencedConnection)
                    ->table($referencedTable)
                    ->whereIn('id', $ids)
                    ->count();

                $orphans += count($ids) - $existing;
            });

        return $orphans;
    }
}
