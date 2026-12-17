<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Facades\Gdpr;
use BlazingSun\Gdpr\Models\Acceptance;
use BlazingSun\Gdpr\Models\Consent;
use BlazingSun\Gdpr\Tests\Fixtures\User;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Support\Str;
use ZipArchive;

class ExportEraseTest extends TestCase
{
    private function consentFor(?int $userId): Consent
    {
        return Consent::create([
            'consent_id' => (string) Str::uuid(), 'user_id' => $userId, 'action' => 'accept_all',
            'services' => ['consent'], 'categories' => ['necessary'], 'consent_version' => 1,
            'ip' => '203.0.113.0', 'user_agent' => 'UA', 'page' => '/',
        ]);
    }

    public function test_export_contains_built_in_and_host_groups(): void
    {
        $user = $this->makeUser(['full_name' => 'Ana <b>Bold</b>', 'phone' => '+381 1']);
        $this->consentFor($user->id);
        Gdpr::exporter('galleries', fn (User $u) => [['title' => 'River', 'owner' => $u->email]], 'Galleries');

        $export = Gdpr::export($user);

        $this->assertSame('gdpr-export/1', $export['schema']);
        $this->assertSame(['id' => $user->id, 'email' => $user->email], $export['subject']);
        $groups = collect($export['groups'])->keyBy('key');
        $this->assertSame(['profile', 'consents', 'acceptances', 'requests', 'galleries'], $groups->keys()->all());
        $this->assertSame('Ana <b>Bold</b>', $groups['profile']['items'][0]['full_name']);
        $this->assertArrayNotHasKey('password', $groups['profile']['items'][0]);
        $this->assertSame([['title' => 'River', 'owner' => $user->email]], $groups['galleries']['items']);
        $this->assertCount(1, $groups['consents']['items']);
    }

    public function test_zip_has_json_and_escaped_html(): void
    {
        $user = $this->makeUser(['full_name' => '<script>alert(1)</script>']);
        $path = Gdpr::exportZip($user);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $json = json_decode($zip->getFromName('data.json'), true);
        $html = $zip->getFromName('data.html');
        $zip->close();
        @unlink($path);

        $this->assertSame('gdpr-export/1', $json['schema']);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_erase_runs_host_erasers_anonymises_consents_and_deletes_the_account(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $mine = $this->consentFor($user->id);
        $theirs = $this->consentFor($other->id);
        Acceptance::create(['user_id' => $user->id, 'document' => 'terms', 'version' => 1, 'accepted_at' => now()]);
        $erased = [];
        Gdpr::eraser('galleries', function (User $u) use (&$erased) {
            $erased[] = $u->id;
        });

        Gdpr::erase($user);

        $this->assertSame([$user->id], $erased);
        $this->assertNull(User::find($user->id));
        $mine->refresh();
        $this->assertNull($mine->user_id);
        $this->assertNull($mine->ip);
        $this->assertSame($mine->consent_id, Consent::find($mine->id)->consent_id, 'proof survives');
        $this->assertSame($other->id, $theirs->fresh()->user_id);
        $this->assertSame('203.0.113.0', $theirs->fresh()->ip);
        $this->assertSame(0, Acceptance::where('user_id', $user->id)->count());
    }

    public function test_exporter_keys_are_validated(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Gdpr::exporter('Bad Key!', fn () => []);
    }

    public function test_export_zip_substitutes_invalid_utf8(): void
    {
        $user = $this->makeUser();
        Gdpr::exporter('notes', fn () => [['text' => "bad \xB1 byte"]]);
        $path = Gdpr::exportZip($user);
        $zip = new ZipArchive;
        $zip->open($path);
        $json = json_decode($zip->getFromName('data.json'), true, flags: JSON_THROW_ON_ERROR);
        $zip->close();
        unlink($path);
        $this->assertSame("bad \u{FFFD} byte", collect($json['groups'])->firstWhere('key', 'notes')['items'][0]['text']);
    }

    public function test_export_zip_is_deleted_when_building_it_fails(): void
    {
        $user = $this->makeUser();
        Gdpr::exporter('numbers', fn () => [['value' => INF]]);
        $before = glob(sys_get_temp_dir().'/gdpr-export-*');
        try {
            Gdpr::exportZip($user);
            $this->fail('An unencodable export must throw.');
        } catch (\JsonException) {
        }
        $this->assertSame($before, glob(sys_get_temp_dir().'/gdpr-export-*'));
    }
}
