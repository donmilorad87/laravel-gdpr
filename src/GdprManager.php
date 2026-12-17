<?php

namespace BlazingSun\Gdpr;

use BlazingSun\Gdpr\Consent\ConsentState;
use BlazingSun\Gdpr\Contracts\AccountDeleter;
use BlazingSun\Gdpr\Contracts\DataSource;
use BlazingSun\Gdpr\Models\Acceptance;
use BlazingSun\Gdpr\Models\Consent;
use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Models\Policy;
use BlazingSun\Gdpr\Support\Ip;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Registry of personal-data exporters and erasers, plus the registration/acceptance helpers.
 * Hosts reach it through the Gdpr facade:
 *   Gdpr::exporter('galleries', fn (User $u) => [...rows], 'Galleries');
 *   Gdpr::eraser('galleries', fn (User $u) => ...);
 * or, per app, DataSource classes listed in config('gdpr.sources') (Contracts\DataSource).
 */
class GdprManager
{
    public const EXPORT_SCHEMA = 'gdpr-export/1';

    private const KEY_PATTERN = '/^[a-z0-9_-]{1,40}$/';

    /** @var array<string, array{label:string, callback:callable}> */
    private array $exporters = [];

    /** @var array<string, callable> */
    private array $erasers = [];

    private bool $sourcesLoaded = false;

    /** Registers a host data source (an instance or a class name) as an exporter plus an eraser. */
    public function source(DataSource|string $source): void
    {
        if (is_string($source)) {
            if (! is_a($source, DataSource::class, true)) {
                throw new InvalidArgumentException("GDPR source [{$source}] must implement ".DataSource::class.'.');
            }
            $source = app($source);
        }
        $this->exporter($source->key(), $source->export(...), $source->label());
        $this->eraser($source->key(), $source->erase(...));
    }

    /** config('gdpr.sources') is read on first use, not at boot: the classes may need the database. */
    private function loadSources(): void
    {
        if ($this->sourcesLoaded) {
            return;
        }
        $this->sourcesLoaded = true;
        foreach ((array) config('gdpr.sources', []) as $source) {
            $this->source($source);
        }
    }

    public function exporter(string $key, callable $callback, ?string $label = null): void
    {
        $this->assertKey($key);
        $this->exporters[$key] = ['label' => $label ?? Str::headline($key), 'callback' => $callback];
    }

    public function eraser(string $key, callable $callback): void
    {
        $this->assertKey($key);
        $this->erasers[$key] = $callback;
    }

    /** Spec §4.3 export document. Without an account (guest request), only the data held by e-mail is exported. */
    public function export(?Model $user, ?string $email = null): array
    {
        $this->loadSources();
        $email = $user?->getAttribute('email') ?? $email;
        $groups = [];
        // A host exporter with a built-in key (e.g. "profile") takes its place.
        foreach (array_replace($this->builtInExporters($user, $email), $this->exporters) as $key => $exporter) {
            if ($user === null && ! in_array($key, ['requests'], true)) {
                continue;
            }
            $rows = ($exporter['callback'])($user);
            $groups[] = ['key' => $key, 'label' => __($exporter['label']), 'items' => array_map($this->flatten(...), array_values(is_iterable($rows) ? [...$rows] : []))];
        }

        return [
            'schema' => self::EXPORT_SCHEMA,
            'exported_at' => now()->toIso8601String(),
            'subject' => ['id' => $user?->getKey(), 'email' => $email],
            'groups' => $groups,
        ];
    }

    /** Writes data.json + data.html into a temporary ZIP and returns its path; the caller deletes it. */
    public function exportZip(?Model $user, ?string $email = null): string
    {
        $export = $this->export($user, $email);
        $path = tempnam(sys_get_temp_dir(), 'gdpr-export-');
        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the export archive.');
            }
            $zip->addFromString('data.json', json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
            $zip->addFromString('data.html', view('gdpr::export.html', ['export' => $export])->render());
            if (! $zip->close()) {
                throw new RuntimeException('Could not write the export archive.');
            }
        } catch (Throwable $e) {
            // The archive holds personal data: never leave a partial one in the temp directory.
            if (is_file($path)) {
                unlink($path);
            }

            throw $e;
        }

        return $path;
    }

    /** Art. 17: every host eraser, then the package's own data; consent proof is anonymised, not deleted (§7.1). */
    public function erase(Model $user): void
    {
        $this->loadSources();
        DB::transaction(function () use ($user) {
            foreach ($this->erasers as $eraser) {
                $eraser($user);
            }
            Consent::where('user_id', $user->getKey())->update(['user_id' => null, 'ip' => null]);
            Acceptance::where('user_id', $user->getKey())->delete();
            // Requests stay as proof the subject's rights were handled, without the link to the account.
            DataRequest::where('user_id', $user->getKey())->update(['user_id' => null]);
            $this->deleteAccount($user);
        });
    }

    private function deleteAccount(Model $user): void
    {
        $deleter = config('gdpr.account_deleter');
        if ($deleter === null || $deleter === '') {
            $user->delete();

            return;
        }
        if (! is_a($deleter, AccountDeleter::class, true)) {
            throw new InvalidArgumentException("gdpr.account_deleter [{$deleter}] must implement ".AccountDeleter::class.'.');
        }
        app($deleter)->delete($user);
    }

    public function isAdmin(?Model $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows(config('gdpr.gates.admin', 'admin'));
    }

    public function consent(): ConsentState
    {
        return ConsentState::forRequest(request());
    }

    /** Validation rules for the registration form fields of <x-gdpr::registration-consents /> (§8). */
    public function registrationRules(): array
    {
        return [
            'gdpr_terms' => ['accepted'],
            'gdpr_age' => ['accepted'],
            'gdpr_marketing' => ['nullable', 'boolean'],
        ];
    }

    /** Call after creating the user, with the validated registration request. */
    public function recordRegistration(Model $user, Request $request): void
    {
        $this->recordAcceptance($user, $request, ['terms', 'privacy', 'age']);
        if ($request->boolean('gdpr_marketing')) {
            $user->forceFill(['marketing_opt_in' => true, 'marketing_opt_in_at' => now()])->save();
        }
    }

    /** Stores acceptance of the current version of each document ("age" stores the minimum age declared). */
    public function recordAcceptance(Model $user, Request $request, array $documents = ['terms', 'privacy']): void
    {
        foreach ($documents as $document) {
            Acceptance::create([
                'user_id' => $user->getKey(),
                'document' => $document,
                'version' => $document === 'age' ? app(Settings::class)->retention()['minimum_age'] : (int) (Policy::current($document)?->version ?? 0),
                'accepted_at' => now(),
                'ip' => Ip::anonymise($request->ip()),
                'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            ]);
        }
    }

    /** True when a published privacy/terms version that requires acceptance has not been accepted (§3.5). */
    public function needsReconsent(?Model $user): bool
    {
        // Policies are accepted by the site's users; staff — another guard's account, or an administrator (gate
        // gdpr.gates.admin) — run the site and are never asked.
        if ($user === null || ! is_a($user, (string) config('gdpr.user_model')) || $this->isAdmin($user)) {
            return false;
        }
        foreach (['privacy', 'terms'] as $document) {
            $required = Policy::requiredVersion($document);
            if ($required !== null && ! Acceptance::where('user_id', $user->getKey())->where('document', $document)->where('version', '>=', $required)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, array{label:string, callback:callable}> */
    private function builtInExporters(?Model $user, ?string $email): array
    {
        $userId = $user?->getKey();

        return [
            'profile' => ['label' => 'Account and profile', 'callback' => fn () => [array_diff_key($user->attributesToArray(), array_flip((array) config('gdpr.profile.hidden', [])))]],
            'consents' => ['label' => 'Cookie consents', 'callback' => fn () => Consent::where('user_id', $userId)->orderBy('id')
                ->get(['consent_id', 'action', 'services', 'categories', 'consent_version', 'locale', 'page', 'ip', 'user_agent', 'created_at'])->toArray()],
            'acceptances' => ['label' => 'Policy acceptances', 'callback' => fn () => Acceptance::where('user_id', $userId)->orderBy('id')
                ->get(['document', 'version', 'accepted_at', 'ip', 'user_agent'])->toArray()],
            'requests' => ['label' => 'Privacy requests', 'callback' => fn () => DataRequest::query()
                ->where(fn ($query) => $query->when($userId, fn ($q) => $q->where('user_id', $userId))->orWhere('email', $email))
                ->orderBy('id')->get(['uuid', 'type', 'status', 'email', 'name', 'details', 'received_at', 'due_at', 'extended_until', 'completed_at', 'response'])->toArray()],
        ];
    }

    private function flatten(mixed $row): array
    {
        $row = $row instanceof Model ? $row->attributesToArray() : (array) $row;

        return array_map(fn ($value) => match (true) {
            $value instanceof DateTimeInterface => $value->format(DATE_ATOM),
            is_array($value), is_object($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            default => $value,
        }, $row);
    }

    private function assertKey(string $key): void
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new InvalidArgumentException("Invalid GDPR exporter/eraser key [{$key}]: use a-z, 0-9, _ or -.");
        }
    }
}
