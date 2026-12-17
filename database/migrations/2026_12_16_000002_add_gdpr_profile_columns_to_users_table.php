<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Profile fields of spec §2 plus the two dates the inactive-account task needs (§7.4). All nullable.
return new class extends Migration
{
    private const COLUMNS = ['full_name', 'phone', 'address', 'info', 'marketing_opt_in', 'marketing_opt_in_at', 'gdpr_last_seen_at', 'gdpr_inactive_warned_at'];

    public function up(): void
    {
        $table = $this->usersTable();
        $missing = array_values(array_filter(self::COLUMNS, fn (string $column) => ! Schema::hasColumn($table, $column)));
        if ($missing === []) {
            return;
        }
        Schema::table($table, function (Blueprint $blueprint) use ($missing) {
            foreach ($missing as $column) {
                match ($column) {
                    'full_name', 'address' => $blueprint->string($column, 255)->nullable(),
                    'phone' => $blueprint->string($column, 32)->nullable(),
                    'info' => $blueprint->text($column)->nullable(),
                    'marketing_opt_in' => $blueprint->boolean($column)->nullable(),
                    default => $blueprint->timestamp($column)->nullable(),
                };
            }
        });
    }

    public function down(): void
    {
        $table = $this->usersTable();
        $present = array_values(array_filter(self::COLUMNS, fn (string $column) => Schema::hasColumn($table, $column)));
        if ($present !== []) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($present));
        }
    }

    private function usersTable(): string
    {
        $model = config('gdpr.user_model');

        return (new $model)->getTable();
    }
};
