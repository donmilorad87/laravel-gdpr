<?php

namespace BlazingSun\Gdpr\Http\Controllers;

use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Models\Policy;
use BlazingSun\Gdpr\Requests\RequestManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Public "Privacy request" form with e-mail verification (spec §5). */
class GuestRequestController
{
    public function create(): View
    {
        return view('gdpr::request.create', ['types' => DataRequest::TYPES]);
    }

    public function store(Request $request, RequestManager $requests): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(DataRequest::TYPES)],
            'email' => ['required', 'email:filter', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'details' => ['nullable', 'string', 'max:5000'],
            'privacy_notice' => ['accepted'],
        ]);
        $requests->createGuest($data);

        return back()->with('gdpr_status', __('Check your e-mail: we sent you a link to confirm the request.'));
    }

    public function policy(string $document): View
    {
        $policy = Policy::current($document);
        abort_if($policy === null, 404);

        return view('gdpr::policy.show', ['policy' => $policy]);
    }

    public function verify(string $token, RequestManager $requests): View
    {
        $request = $requests->verify($token);
        abort_if($request === null, 404);

        return view('gdpr::request.verified', ['request' => $request]);
    }
}
