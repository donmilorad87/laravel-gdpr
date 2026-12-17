<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Contracts\DataSource;
use BlazingSun\Gdpr\Facades\Gdpr;
use BlazingSun\Gdpr\Tests\Fixtures\Sources\NotesSource;
use BlazingSun\Gdpr\Tests\Fixtures\Sources\SoftDeleter;
use BlazingSun\Gdpr\Tests\Fixtures\User;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** The bridge: each host app says what personal data it holds (config gdpr.sources) and how an account is deleted. */
class DataSourceBridgeTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('gdpr.sources', [NotesSource::class]);
        $app['config']->set('gdpr.profile.hidden', ['phone']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        NotesSource::$erased = [];
    }

    public function test_configured_sources_are_exported_after_the_built_in_groups(): void
    {
        $user = $this->makeUser(['phone' => '+381 1']);

        $groups = collect(Gdpr::export($user)['groups'])->keyBy('key');

        $this->assertSame(['profile', 'consents', 'acceptances', 'requests', 'notes'], $groups->keys()->all());
        $this->assertSame('Notes', $groups['notes']['label']);
        $this->assertSame([['text' => 'Note of '.$user->email]], $groups['notes']['items']);
    }

    public function test_configured_profile_columns_are_never_exported(): void
    {
        $user = $this->makeUser(['full_name' => 'Ana', 'phone' => '+381 1']);

        $profile = collect(Gdpr::export($user)['groups'])->firstWhere('key', 'profile')['items'][0];

        $this->assertSame('Ana', $profile['full_name']);
        $this->assertArrayNotHasKey('phone', $profile);
        $this->assertArrayNotHasKey('password', $profile);
    }

    public function test_a_source_with_the_key_profile_replaces_the_built_in_profile_in_place(): void
    {
        $user = $this->makeUser();
        Gdpr::source(new class implements DataSource
        {
            public function key(): string
            {
                return 'profile';
            }

            public function label(): string
            {
                return 'Your profile';
            }

            public function export(Model $user): iterable
            {
                return [['email' => $user->getAttribute('email')]];
            }

            public function erase(Model $user): void {}
        });

        $groups = Gdpr::export($user)['groups'];

        $this->assertSame('profile', $groups[0]['key']);
        $this->assertSame('Your profile', $groups[0]['label']);
        $this->assertSame([['email' => $user->email]], $groups[0]['items']);
    }

    public function test_erase_runs_configured_sources_and_deletes_the_account_by_default(): void
    {
        $user = $this->makeUser();

        Gdpr::erase($user);

        $this->assertSame([$user->id], NotesSource::$erased);
        $this->assertNull(User::find($user->id));
    }

    public function test_a_configured_account_deleter_replaces_the_row_delete(): void
    {
        config(['gdpr.account_deleter' => SoftDeleter::class]);
        $user = $this->makeUser(['full_name' => 'Ana']);

        Gdpr::erase($user);

        $kept = User::find($user->id);
        $this->assertNotNull($kept);
        $this->assertSame('erased-'.$user->id.'@invalid', $kept->email);
        $this->assertNull($kept->full_name);
        $this->assertSame([$user->id], NotesSource::$erased);
    }

    public function test_a_source_class_that_is_not_a_data_source_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Gdpr::source(\stdClass::class);
    }
}
