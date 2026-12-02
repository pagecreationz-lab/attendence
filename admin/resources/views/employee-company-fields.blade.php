<fieldset class="form-stack company-fields" data-verification-fields>
    <legend>Company details</legend>
    <label>Company name
        <input name="company_name" value="{{ $companyName }}" maxlength="120" autocomplete="organization">
    </label>
    <div class="form-pair">
        <label>Verification ID
            <select name="verification_id_type">
                <option value="">Select ID type</option>
                @foreach($verificationTypes as $value => $label)
                    <option value="{{ $value }}" @selected($verificationType === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label><span data-verification-label>Verification number</span>
            <input name="verification_id_number" maxlength="32" autocomplete="off" autocapitalize="characters" spellcheck="false">
        </label>
    </div>
    <p class="muted">Enter the full PAN or Driving License number. For Aadhaar, use the last four digits from a masked Aadhaar.</p>
    @if($verificationLastFour !== null && $verificationLastFour !== '')
        <p class="muted">Saved ID ends in <strong>{{ $verificationLastFour }}</strong>. Leave the number blank to keep it.</p>
    @endif
</fieldset>
