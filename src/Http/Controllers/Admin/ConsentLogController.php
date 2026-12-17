<?php

namespace BlazingSun\Gdpr\Http\Controllers\Admin;

use BlazingSun\Gdpr\Consent\Catalog;
use BlazingSun\Gdpr\Models\Consent;
use BlazingSun\Gdpr\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Consent log: search, proof detail, CSV (spec §6). */
class ConsentLogController
{
    public function index(Request $request): View
    {
        return view('gdpr::admin.consents.index', [
            'items' => $this->query($request)->latest('id')->paginate(50)->withQueryString(),
            'filters' => $request->only(['q', 'from', 'to']),
        ]);
    }

    public function show(Consent $consent, Catalog $catalog): View
    {
        $model = config('gdpr.user_model');

        return view('gdpr::admin.consents.show', [
            'item' => $consent,
            'user' => $consent->user_id ? $model::find($consent->user_id) : null,
            'hashMatches' => $consent->banner_hash !== null && hash_equals($catalog->bannerHash(), $consent->banner_hash),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = function () use ($request) {
            foreach ($this->query($request)->orderBy('id')->lazyById(500) as $consent) {
                yield [
                    $consent->consent_id, $consent->created_at?->toIso8601String(), $consent->user_id, $consent->action,
                    implode(' ', $consent->services ?? []), implode(' ', $consent->categories ?? []), $consent->consent_version,
                    $consent->policy_version, $consent->banner_hash, $consent->locale, $consent->page, $consent->ip, $consent->user_agent,
                ];
            }
        };

        return Csv::download('gdpr-consents-'.now()->format('Y-m-d').'.csv', [
            'consent_id', 'created_at', 'user_id', 'action', 'services', 'categories', 'consent_version',
            'policy_version', 'banner_hash', 'locale', 'page', 'ip', 'user_agent',
        ], $rows());
    }

    /** q: consent id, user id or the user's e-mail; from/to: dates. */
    private function query(Request $request): Builder
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $q = trim((string) ($filters['q'] ?? ''));

        return Consent::query()
            ->when($q !== '', function (Builder $query) use ($q) {
                if (Str::isUuid($q)) {
                    return $query->where('consent_id', $q);
                }
                if (ctype_digit($q)) {
                    return $query->where('user_id', (int) $q);
                }
                $model = config('gdpr.user_model');

                return $query->whereIn('user_id', $model::where('email', $q)->select((new $model)->getKeyName()));
            })
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<', now()->parse($to)->addDay()));
    }
}
