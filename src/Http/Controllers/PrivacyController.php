<?php

namespace BlazingSun\Gdpr\Http\Controllers;

use BlazingSun\Gdpr\Consent\ConsentState;
use BlazingSun\Gdpr\GdprManager;
use BlazingSun\Gdpr\Mail\GdprMail;
use BlazingSun\Gdpr\Models\Acceptance;
use BlazingSun\Gdpr\Models\Consent;
use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Requests\RequestManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** The signed-in user's privacy area (spec §4). */
class PrivacyController
{
    public function __construct(private readonly GdprManager $gdpr) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('gdpr::privacy.index', [
            'user' => $user,
            'export' => $this->gdpr->export($user),
            'consent' => ConsentState::forRequest($request),
            'history' => Consent::where('user_id', $user->getAuthIdentifier())->latest('id')->limit(50)->get(),
            'acceptances' => Acceptance::where('user_id', $user->getAuthIdentifier())->latest('id')->limit(50)->get(),
            'requests' => DataRequest::where('user_id', $user->getAuthIdentifier())->latest('id')->limit(50)->get(),
            'requestTypes' => DataRequest::USER_TYPES,
            'isAdmin' => $this->gdpr->isAdmin($user),
        ]);
    }

    /** Art. 16: the user corrects the profile directly. */
    public function updateProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\/.\s-]*$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'info' => ['nullable', 'string', 'max:2000'],
            'marketing_opt_in' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $optIn = $request->boolean('marketing_opt_in');
        $user->forceFill([
            'full_name' => $data['full_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'info' => $data['info'] ?? null,
            'marketing_opt_in' => $optIn,
            'marketing_opt_in_at' => $optIn ? ($user->marketing_opt_in ? $user->marketing_opt_in_at : now()) : null,
        ])->save();

        return redirect()->to(route('gdpr.privacy.index').'#profile')->with('gdpr_status', __('Your details were saved.'));
    }

    /** Art. 15/20: JSON + HTML in a ZIP. */
    public function export(Request $request): BinaryFileResponse
    {
        $path = $this->gdpr->exportZip($request->user());

        return response()->download($path, 'my-data-'.now()->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function storeRequest(Request $request, RequestManager $requests): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(DataRequest::USER_TYPES)],
            'details' => ['required', 'string', 'max:5000'],
        ]);
        $requests->createForUser($request->user(), $data['type'], $data['details']);

        return redirect()->to(route('gdpr.privacy.index').'#requests')->with('gdpr_status', __('Your request was sent. We answer within 30 days.'));
    }

    public function reconsent(Request $request): RedirectResponse
    {
        $request->validate(['accept' => ['accepted']]);
        $this->gdpr->recordAcceptance($request->user(), $request, ['terms', 'privacy']);

        return back()->with('gdpr_status', __('Thank you. Your acceptance was recorded.'));
    }

    /** Art. 17: password + confirmation; administrators must hand over their role first. */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($this->gdpr->isAdmin($user), 403, __('Administrators cannot delete their own account here.'));
        $request->validate([
            'password' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($user) {
                if (! Hash::check((string) $value, (string) $user->getAuthPassword())) {
                    $fail(__('The password is not correct.'));
                }
            }],
            'confirm' => ['accepted'],
        ]);

        $email = $user->email;
        // Log out first: logging out a "remember me" session saves a new remember token on the user, which on an
        // already deleted model would insert the row again.
        Auth::logout();
        $this->gdpr->erase($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        try {
            Mail::to($email)->send(new GdprMail('account-deleted', __('Your account was deleted'), []));
        } catch (Throwable $e) {
            // The account is already gone; the mailer's message would carry the address.
            Log::error('GDPR: the account-deleted e-mail could not be sent.', ['error' => $e::class]);
        }

        return redirect('/')->with('gdpr_status', __('Your account and personal data were deleted.'));
    }
}
