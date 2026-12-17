<?php

namespace BlazingSun\Gdpr\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    public static function locales(): array
    {
        return [['sr'], ['fr'], ['es']];
    }

    #[DataProvider('locales')]
    public function test_every_string_is_translated_with_its_placeholders(string $locale): void
    {
        $en = json_decode(file_get_contents(__DIR__.'/../../lang/en.json'), true, flags: JSON_THROW_ON_ERROR);
        $other = json_decode(file_get_contents(__DIR__."/../../lang/{$locale}.json"), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($other))), "missing in {$locale}.json");
        foreach ($other as $key => $value) {
            preg_match_all('/:[a-z]+/', $key, $placeholders);
            foreach ($placeholders[0] as $placeholder) {
                $this->assertStringContainsString($placeholder, $value, "{$locale}: {$key}");
            }
        }
    }
}
