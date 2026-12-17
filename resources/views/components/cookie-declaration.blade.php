{{-- Cookie declaration for the cookie policy page (spec §3.10): <x-gdpr::cookie-declaration /> --}}
@php
    $gdprCategories = app(\BlazingSun\Gdpr\Consent\Catalog::class)->categories();
@endphp
<div class="gdpr-declaration">
    <p><button type="button" class="gdpr-btn" data-gdpr-consent-open>{{ __('Change your cookie choices') }}</button></p>

    @foreach ($gdprCategories as $gdprCategory)
        <h3 class="gdpr-declaration__title">{{ __($gdprCategory['label']) }}</h3>
        <p class="gdpr-declaration__text">{{ __($gdprCategory['description']) }}</p>
        @if ($gdprCategory['services'] === [])
            <p class="gdpr-declaration__text">{{ __('Nothing in this category is in use right now.') }}</p>
            @continue
        @endif
        <div class="gdpr-declaration__scroll">
            <table class="gdpr-table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Name') }}</th>
                        <th scope="col">{{ __('Provider') }}</th>
                        <th scope="col">{{ __('Purpose') }}</th>
                        <th scope="col">{{ __('Cookies') }}</th>
                        <th scope="col">{{ __('Kept for') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($gdprCategory['services'] as $gdprService)
                        <tr>
                            <th scope="row">{{ __($gdprService['name']) }}</th>
                            <td>{{ __($gdprService['provider']) }}</td>
                            <td>{{ __($gdprService['purpose']) }}</td>
                            <td>{{ implode(', ', preg_split('/\s*,\s*/', $gdprService['cookies'], -1, PREG_SPLIT_NO_EMPTY)) }}</td>
                            <td>{{ __($gdprService['duration']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
</div>
