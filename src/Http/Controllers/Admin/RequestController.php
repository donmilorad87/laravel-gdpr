<?php

namespace BlazingSun\Gdpr\Http\Controllers\Admin;

use BlazingSun\Gdpr\GdprManager;
use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Requests\RequestManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Data-subject requests: list, timeline, and the handling actions of spec §6. */
class RequestController
{
    public function __construct(private readonly RequestManager $requests) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(DataRequest::STATUSES)],
            'type' => ['nullable', Rule::in(DataRequest::TYPES)],
            'overdue' => ['nullable', 'boolean'],
        ]);
        $query = DataRequest::query()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($request->boolean('overdue'), fn ($q) => $q->overdue());

        return view('gdpr::admin.requests.index', [
            'items' => $query->latest('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'statuses' => DataRequest::STATUSES,
            'types' => DataRequest::TYPES,
        ]);
    }

    public function show(DataRequest $dataRequest): View
    {
        return view('gdpr::admin.requests.show', [
            'item' => $dataRequest,
            'events' => $dataRequest->events()->orderBy('id')->get(),
            'account' => $this->requests->subjectAccount($dataRequest),
        ]);
    }

    public function export(DataRequest $dataRequest, GdprManager $gdpr): BinaryFileResponse
    {
        abort_if($dataRequest->verified_at === null, 403); // the address is unconfirmed: the requester may not be the subject
        $path = $gdpr->exportZip($this->requests->subjectAccount($dataRequest), $dataRequest->email);
        $this->requests->log($dataRequest, (string) request()->user()->getAuthIdentifier(), 'exported');

        return response()->download($path, 'gdpr-export-'.$dataRequest->uuid.'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function action(Request $request, DataRequest $dataRequest, string $action): RedirectResponse
    {
        $admin = $request->user();
        if ($action !== 'note' && ! $dataRequest->isOpen()) {
            return back()->withErrors(['action' => __('This request is closed.')]);
        }
        match ($action) {
            'start' => $this->requests->start($dataRequest, $admin),
            'note' => $this->requests->note($dataRequest, $admin, $request->validate(['note' => ['required', 'string', 'max:5000']])['note']),
            'extend' => $this->extend($request, $dataRequest, $admin),
            'complete', 'reject' => $this->requests->close(
                $dataRequest, $admin, $action === 'complete' ? 'completed' : 'rejected',
                $request->validate(['response' => ['required', 'string', 'max:10000']])['response'],
            ),
            'erase' => $this->erase($request, $dataRequest, $admin),
        };

        return redirect()->route('gdpr.admin.requests.show', $dataRequest)->with('gdpr_status', __('Saved.'));
    }

    private function extend(Request $request, DataRequest $dataRequest, $admin): void
    {
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:'.config('gdpr.deadlines.max_extension_days', 60)],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        try {
            $this->requests->maxExtension($dataRequest, (int) $data['days']);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['days' => __('The deadline cannot go past 90 days after the request was received.')]);
        }
        $this->requests->extend($dataRequest, $admin, (int) $data['days'], $data['reason']);
    }

    private function erase(Request $request, DataRequest $dataRequest, $admin): void
    {
        $request->validate(['confirm' => ['accepted']]);
        if (! $this->requests->erase($dataRequest, $admin)) {
            throw ValidationException::withMessages(['confirm' => __('No account to erase, or the account belongs to an administrator.')]);
        }
    }
}
