@php
    $profile = $user->studentProfile;
@endphp

<table class="header-table">
    <tr>
        <td>
            <p class="doc-eyebrow">OJT Duty Hours Tracker · {{ $packet['term_name'] ?? 'Internship Record' }}</p>
            <h1 class="doc-title">{{ $title }}</h1>
            <p class="muted">{{ $subtitle }}</p>
        </td>
        <td style="text-align: right;">
            <p class="muted">Cutoff / Period</p>
            <strong>{{ $packet['cutoff_label'] }}</strong>
            <p class="muted">Timezone: {{ $packet['timezone'] }}</p>
        </td>
    </tr>
</table>

<table class="meta-grid">
    <tr>
        <td>
            <div class="meta-label">Trainee Name</div>
            <div class="meta-value">{{ $user->name }}</div>
        </td>
        <td>
            <div class="meta-label">Student Number</div>
            <div class="meta-value">{{ $profile?->student_no ?: '—' }}</div>
        </td>
        <td>
            <div class="meta-label">School / Institution</div>
            <div class="meta-value">{{ $profile?->school ?: '—' }}</div>
        </td>
        <td>
            <div class="meta-label">Course / Program</div>
            <div class="meta-value">{{ $profile?->course ?: '—' }}</div>
        </td>
    </tr>
    <tr>
        <td colspan="2">
            <div class="meta-label">Host Training Establishment (Company)</div>
            <div class="meta-value">{{ $profile?->company ?: '—' }}</div>
        </td>
        <td>
            <div class="meta-label">Immediate Supervisor</div>
            <div class="meta-value">{{ $profile?->supervisor_name ?: '—' }}</div>
        </td>
        <td>
            <div class="meta-label">Contact Number</div>
            <div class="meta-value">{{ $profile?->contact_number ?: '—' }}</div>
        </td>
    </tr>
</table>
