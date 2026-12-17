<?php

namespace BlazingSun\Gdpr\Support;

/** Table names carry the configurable prefix (gdpr_ by default). */
trait HasGdprTable
{
    public function getTable(): string
    {
        return config('gdpr.table_prefix', 'gdpr_').static::BASE_TABLE;
    }
}
