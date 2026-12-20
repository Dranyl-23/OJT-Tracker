@php
    $profile = $user->studentProfile;
    $hasSelfCorrected = ($packet['totals']['self_corrected_sessions'] ?? 0) > 0;
@endphp

<div class="sign-block">
    <p class="cert-text">
        I hereby certify on my honor that the above is a true and correct record of my on-the-job training attendance
        and accomplished duties for the stated period ({{ $packet['from'] }} to {{ $packet['to'] }}).
        @if ($hasSelfCorrected)
            Note: {{ $packet['totals']['self_corrected_sessions'] }} session(s) in this period reflect self-corrected adjustments pending supervisor review.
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
                <div class="sign-line">{{ $profile?->supervisor_name ?: 'Supervisor Signature Over Printed Name' }}</div>
                <div class="sign-role">
                    Verified by Host Supervisor{{ $profile?->company ? ' · '.$profile->company : '' }} · Date: _____________
                </div>
            </td>
        </tr>
    </table>
</div>

<p class="footnote">
    Generated {{ $packet['generated_at'] }} (UTC). Server-computed integer minutes using immutable per-session policy snapshots;
    records without supervisor approval are marked unverified.
</p>
