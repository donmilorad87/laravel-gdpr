<?php

namespace BlazingSun\Gdpr\Http\Controllers\Admin;

use BlazingSun\Gdpr\Models\Policy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Versioned policies; publishing never edits an old version (spec §6). */
class PolicyController
{
    public function index(): View
    {
        return view('gdpr::admin.policies.index', [
            'policies' => Policy::orderBy('document')->orderByDesc('version')->get()->groupBy('document'),
            'documents' => Policy::DOCUMENTS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'document' => ['required', Rule::in(Policy::DOCUMENTS)],
            'title' => ['required', 'string', 'max:255'],
            'summary_of_changes' => ['nullable', 'string', 'max:5000'],
            'url' => ['nullable', 'required_without:body', 'url:https,http', 'max:2048'],
            'body' => ['nullable', 'required_without:url', 'string', 'max:200000'],
            'requires_reconsent' => ['nullable', 'boolean'],
        ]);
        $data['requires_reconsent'] = $request->boolean('requires_reconsent');
        $policy = Policy::publish($data);

        return redirect()->route('gdpr.admin.policies.index')
            ->with('gdpr_status', __('Published: :document, version :version.', ['document' => __(ucfirst($policy->document)), 'version' => $policy->version]));
    }
}
