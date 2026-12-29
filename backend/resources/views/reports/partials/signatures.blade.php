@php
    $profile = $user->studentProfile;
    $hasSelfCorrected = ($packet['totals']['self_corrected_sessions'] ?? 0) > 0;
    $verification = $packet['verification'] ?? ['state' => 'unverified', 'verified_sessions' => 0, 'total_sessions' => 0, 'certificates' => []];
    $verifyState = $verification['state'] ?? 'unverified';
    $certificates = $verification['certificates'] ?? [];
    $primaryCert = $certificates[0] ?? null;
@endphp

<div class="sign-block">
    @if ($verifyState === 'verified' && $primaryCert)
        <div class="verify-stamp">
            <p class="verify-stamp-head">
                Digitally Verified by Supervisor · Ref {{ $primaryCert['reference_code'] }}
            </p>
            @foreach ($certificates as $cert)
                <p class="verify-stamp-meta">
                    <strong>{{ $cert['reviewer_name'] }}</strong>
                    @if (! empty($cert['reviewer_title'])) · {{ $cert['reviewer_title'] }} @endif
                    @if (! empty($cert['reviewed_at_local'])) · Signed off {{ $cert['reviewed_at_local'] }} @endif
                    @if (count($certificates) > 1) · Ref {{ $cert['reference_code'] }} @endif
                </p>
                @if (! empty($cert['reviewer_remarks']))
                    <p class="verify-stamp-remarks">Supervisor remarks: “{{ $cert['reviewer_remarks'] }}”</p>
                @endif
            @endforeach
        </div>
    @elseif ($verifyState === 'partial')
        <div class="verify-stamp partial">
            <p class="verify-stamp-head">
                Partially Verified ({{ $verification['verified_sessions'] }} of {{ $verification['total_sessions'] }} sessions verified)
            </p>
            <p class="verify-stamp-meta">
                Some sessions in this period are unverified or were self-corrected after a previous sign-off.
                @if ($primaryCert)
                    Latest sign-off: <strong>{{ $primaryCert['reviewer_name'] }}</strong>
                    @if (! empty($primaryCert['reviewer_title'])) ({{ $primaryCert['reviewer_title'] }}) @endif
                    · Ref {{ $primaryCert['reference_code'] }}.
                @endif
            </p>
        </div>
    @endif

    <p class="cert-text">
        I hereby certify on my honor that the above is a true and correct record of my on-the-job training attendance
        and accomplished duties for the stated period ({{ $packet['from'] }} to {{ $packet['to'] }}).
        @if ($hasSelfCorrected)
            Note: {{ $packet['totals']['self_corrected_sessions'] }} session(s) in this period reflect self-corrected adjustments{{ $verifyState === 'verified' ? ' included in the supervisor review above' : ' pending supervisor review' }}.
        @endif
    </p>

    <table class="sign-grid">
        <tr>
            <td>
                <div class="sign-line">{{ $user->name }}</div>
                <div class="sign-role">
                    Student / OJT Trainee{{ $profile?->student_no ? ' · '.$profile->student_no : '' }} · Date Signed: _____________
                </div>
            </td>
            <td class="spacer"></td>
            <td>
                <div class="sign-line">{{ $primaryCert['reviewer_name'] ?? $profile?->supervisor_name ?: 'Supervisor Signature Over Printed Name' }}</div>
                <div class="sign-role">
                    @if ($verifyState === 'verified' && $primaryCert)
                        {{ $primaryCert['reviewer_title'] ?: 'Verified Host Supervisor' }} · Ref {{ $primaryCert['reference_code'] }}
                    @else
                        Verified by Host Supervisor{{ $profile?->company ? ' · '.$profile->company : '' }} · Date: _____________
                    @endif
                </div>
            </td>
        </tr>
    </table>
</div>

<p class="footnote">
    Generated {{ $packet['generated_at'] }} (UTC). Server-computed integer minutes using immutable per-session policy snapshots;
    @if ($verifyState === 'verified' && $primaryCert)
        all {{ $verification['verified_sessions'] }} completed session(s) in this period carry digital supervisor verification ({{ $primaryCert['reference_code'] }}).
    @elseif ($verifyState === 'partial')
        {{ $verification['verified_sessions'] }} of {{ $verification['total_sessions'] }} completed session(s) are supervisor-verified; remaining sessions are marked unverified.
    @else
        records without supervisor approval are marked unverified.
    @endif
</p>
