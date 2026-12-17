<?php

namespace BlazingSun\Gdpr\Http\Controllers\Admin;

use BlazingSun\Gdpr\Models\ProcessingActivity;
use BlazingSun\Gdpr\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Art. 30 record of processing activities. */
class ProcessingController
{
    public function index(): View
    {
        return view('gdpr::admin.processing.index', ['items' => ProcessingActivity::orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('gdpr::admin.processing.form', ['item' => new ProcessingActivity(['role' => 'controller', 'legal_basis' => 'consent'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        ProcessingActivity::create($this->validated($request));

        return redirect()->route('gdpr.admin.processing.index')->with('gdpr_status', __('Saved.'));
    }

    public function edit(ProcessingActivity $activity): View
    {
        return view('gdpr::admin.processing.form', ['item' => $activity]);
    }

    public function update(Request $request, ProcessingActivity $activity): RedirectResponse
    {
        $activity->update($this->validated($request));

        return redirect()->route('gdpr.admin.processing.index')->with('gdpr_status', __('Saved.'));
    }

    public function destroy(ProcessingActivity $activity): RedirectResponse
    {
        $activity->delete();

        return redirect()->route('gdpr.admin.processing.index')->with('gdpr_status', __('Deleted.'));
    }

    public function export(): StreamedResponse
    {
        $rows = ProcessingActivity::orderBy('name')->get()->map(fn (ProcessingActivity $a) => array_map(fn ($field) => $a->{$field}, ProcessingActivity::FIELDS));

        return Csv::download('processing-register-'.now()->format('Y-m-d').'.csv', ProcessingActivity::FIELDS, $rows);
    }

    private function validated(Request $request): array
    {
        $text = ['nullable', 'string', 'max:5000'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'purpose' => ['required', 'string', 'max:5000'],
            'legal_basis' => ['required', Rule::in(ProcessingActivity::LEGAL_BASES)],
            'legitimate_interest' => ['nullable', 'required_if:legal_basis,legitimate_interests', 'string', 'max:5000'],
            'data_subjects' => $text, 'data_categories' => $text, 'special_categories' => ['nullable', 'boolean'],
            'special_categories_note' => $text, 'recipients' => $text, 'third_country_transfers' => $text,
            'transfer_safeguards' => $text, 'retention' => $text, 'security_measures' => $text,
            'role' => ['required', Rule::in(ProcessingActivity::ROLES)],
        ]);
        $data['special_categories'] = $request->boolean('special_categories');

        return $data;
    }
}
