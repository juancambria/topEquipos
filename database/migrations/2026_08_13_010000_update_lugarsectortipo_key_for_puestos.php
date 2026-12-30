<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('LUGARSECTORTIPO')) {
            return;
        }

        // Versión compatible con MySQL/MariaDB y tolerante a estados parciales.
        $primaryCols = $this->primaryColumns('LUGARSECTORTIPO');
        $hasId = Schema::hasColumn('LUGARSECTORTIPO', 'id');

        if (!$hasId) {
            if (!empty($primaryCols)) {
                DB::statement('ALTER TABLE `LUGARSECTORTIPO` DROP PRIMARY KEY');
            }
            DB::statement('ALTER TABLE `LUGARSECTORTIPO` ADD COLUMN `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST');
        } elseif ($primaryCols !== ['id']) {
            if (!empty($primaryCols)) {
                DB::statement('ALTER TABLE `LUGARSECTORTIPO` DROP PRIMARY KEY');
            }
            DB::statement('ALTER TABLE `LUGARSECTORTIPO` ADD PRIMARY KEY (`id`)');
        }

        if (!$this->indexExists('LUGARSECTORTIPO', 'LST_UNQ_LUGAR_SECTOR_TIPO_PUESTO')) {
            // Nota: con CODIGOPUESTO NULL la BD permite repetidos; el controller ya valida ese caso.
            DB::statement('CREATE UNIQUE INDEX `LST_UNQ_LUGAR_SECTOR_TIPO_PUESTO` ON `LUGARSECTORTIPO` (`CODIGOLUGAR`, `CODIGOSECTOR`, `CODIGOTIPO`, `CODIGOPUESTO`)');
        }

        if (!$this->indexExists('LUGARSECTORTIPO', 'LST_LOOKUP_IDX')) {
            DB::statement('CREATE INDEX `LST_LOOKUP_IDX` ON `LUGARSECTORTIPO` (`CODIGOLUGAR`, `CODIGOSECTOR`, `CODIGOPUESTO`)');
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('LUGARSECTORTIPO')) {
            return;
        }

        if ($this->indexExists('LUGARSECTORTIPO', 'LST_LOOKUP_IDX')) {
            DB::statement('DROP INDEX `LST_LOOKUP_IDX` ON `LUGARSECTORTIPO`');
        }

        if ($this->indexExists('LUGARSECTORTIPO', 'LST_UNQ_LUGAR_SECTOR_TIPO_PUESTO')) {
            DB::statement('DROP INDEX `LST_UNQ_LUGAR_SECTOR_TIPO_PUESTO` ON `LUGARSECTORTIPO`');
        }

        if (Schema::hasColumn('LUGARSECTORTIPO', 'id')) {
            $primaryCols = $this->primaryColumns('LUGARSECTORTIPO');
            if (!empty($primaryCols)) {
                DB::statement('ALTER TABLE `LUGARSECTORTIPO` DROP PRIMARY KEY');
            }
            DB::statement('ALTER TABLE `LUGARSECTORTIPO` DROP COLUMN `id`');
            DB::statement('ALTER TABLE `LUGARSECTORTIPO` ADD PRIMARY KEY (`CODIGOLUGAR`, `CODIGOSECTOR`, `CODIGOTIPO`)');
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $indexName)
            ->exists();
    }

    private function primaryColumns(string $table): array
    {
        $rows = DB::table('information_schema.key_column_usage')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('constraint_name', 'PRIMARY')
            ->orderBy('ordinal_position')
            ->get();

        return collect($rows)
            ->map(function ($row) {
                return (string) ($row->column_name ?? $row->COLUMN_NAME ?? '');
            })
            ->filter(fn ($column) => $column !== '')
            ->values()
            ->all();
    }
};
