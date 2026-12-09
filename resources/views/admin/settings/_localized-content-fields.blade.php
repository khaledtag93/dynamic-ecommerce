<div class="col-12">
    <details class="border rounded-3 p-3" data-localized-copy>
        <summary class="fw-semibold">{{ __('Language-specific customer copy') }}</summary>
        <p class="text-muted small mt-2">{{ __('Shared text is above. Empty language-specific fields use the existing fallback language or shared text. Saving publishes the saved copy; review payment and cancellation wording against actual store rules.') }}</p>
        @foreach($localizedFields as $field => $fieldLabel)
            <div class="row g-3 mb-3">
                @foreach(['ar'=>'العربية','en'=>'English'] as $locale=>$language)
                    @php($name = $field.'_'.$locale)
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="{{ $name }}">{{ $fieldLabel }} · {{ $language }}</label>
                        <textarea id="{{ $name }}" name="{{ $name }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}" class="form-control" rows="3">{{ old($name, $settings[$name] ?? '') }}</textarea>
                        @error($name)<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
        @endforeach
    </details>
</div>
