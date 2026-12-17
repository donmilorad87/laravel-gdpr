<?php

namespace BlazingSun\Gdpr\Tests\Fixtures\Sources;

use BlazingSun\Gdpr\Contracts\DataSource;
use Illuminate\Database\Eloquent\Model;

/** A host data source as a config('gdpr.sources') class: rows to export, an eraser that records what it saw. */
class NotesSource implements DataSource
{
    public static array $erased = [];

    public function key(): string
    {
        return 'notes';
    }

    public function label(): string
    {
        return 'Notes';
    }

    public function export(Model $user): iterable
    {
        return [['text' => 'Note of '.$user->getAttribute('email')]];
    }

    public function erase(Model $user): void
    {
        self::$erased[] = $user->getKey();
    }
}
