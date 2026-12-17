<?php

namespace BlazingSun\Gdpr\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * The bridge between the package and a host app's own personal data (spec §4.3). Each app lists its classes in
 * config('gdpr.sources'); every one is an export group (Art. 15/20) and a step of the erasure (Art. 17).
 * The key "profile" replaces the built-in profile group.
 */
interface DataSource
{
    /** Export group key: a-z, 0-9, _ or -. */
    public function key(): string;

    /** Group title in the export (translated with __()). */
    public function label(): string;

    /** @return iterable<array<string, mixed>|Model> the user's rows */
    public function export(Model $user): iterable;

    /**
     * Runs inside the erasure's database transaction: delete or anonymise rows here. Files and outside services
     * (cloud storage, payment providers) go in DB::afterCommit() so a rollback never leaves rows without their files.
     */
    public function erase(Model $user): void;
}
