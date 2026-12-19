<script setup>
import LegalDocumentLayout from '@/components/LegalDocumentLayout.vue';

const highlights = [
    {
        label: 'Internship Tracking Aid',
        value: 'Designed for interns & OJT students to log hours and prepare reports.',
    },
    {
        label: 'Transparent Corrections',
        value: 'Self-edited logs remain clearly labeled unverified until externally approved.',
    },
    {
        label: 'Your Records, Your Backups',
        value: 'Export PDF/CSV reports or full ZIP archives anytime for safekeeping.',
    },
];

const sections = [
    {
        id: 'acceptance',
        title: 'Acceptance of Terms',
        paragraphs: [
            'By accessing or using OJT Duty Hours Tracker ("the Service"), including at dutytracker.chainbudget.cc, you agree to be bound by these Terms of Service and our Privacy Policy.',
            'If you are using the Service on behalf of an educational institution or internship program, or for your personal On-the-Job Training (OJT) hours, you are responsible for complying with your school and host organization requirements.',
        ],
    },
    {
        id: 'service-purpose',
        title: 'Scope of Service & Record Status',
        paragraphs: [
            'OJT Duty Hours Tracker is a personal duty-time tracking, progress calculation, and DTR report preparation tool built for OJT interns and students.',
        ],
        bullets: [
            {
                lead: 'Server-Authoritative Timekeeping',
                text: 'Live Time In, Break, and Time Out actions are timestamped on the backend server in UTC and converted to your configured timezone (defaulting to Asia/Manila) with integer-minute calculations.',
            },
            {
                lead: 'Unverified Self-Corrections',
                text: 'Whenever you manually adjust a logged attendance timestamp, the record is stored with its audit trail and explicitly marked as "unverified" (not supervisor-verified) in logs and exports.',
            },
            {
                lead: 'No Guarantee of Institutional Acceptance',
                text: 'Schools and host companies set their own DTR validation rules. You remain responsible for verifying calculated totals, printing/exporting reports, and obtaining required supervisor signatures.',
            },
        ],
    },
    {
        id: 'accounts',
        title: 'Accounts, Authentication & Security',
        paragraphs: [
            'You are responsible for maintaining accurate account details and safeguarding access to your account.',
        ],
        bullets: [
            {
                lead: 'Account Integrity',
                text: 'Keep your email address current, protect your password or Google account credentials, and store any two-factor authentication (2FA) recovery codes securely.',
            },
            {
                lead: 'Single-Owner Workspace',
                text: 'Each account workspace is isolated to its owner. Do not share login credentials or allow unauthorized third parties to log duty sessions under your identity.',
            },
        ],
    },
    {
        id: 'acceptable-use',
        title: 'Acceptable Use',
        paragraphs: [
            'To keep OJT Duty Hours Tracker safe, fair, and reliable for all students, you agree not to:',
        ],
        bullets: [
            {
                lead: 'Bypass Security Controls',
                text: 'Attempt to circumvent authentication, session isolation, CSRF checks, rate limits, Cloudflare Turnstile verification, or access records belonging to another user.',
            },
            {
                lead: 'Abuse Infrastructure',
                text: 'Automate bulk registrations, trigger excessive notification/export traffic, scrape endpoints, or upload malicious or non-image files through the profile avatar uploader.',
            },
            {
                lead: 'Misrepresent Verification Status',
                text: 'Alter exported records to misrepresent self-corrected ("unverified") entries as officially supervisor-verified.',
            },
        ],
    },
    {
        id: 'availability-backups',
        title: 'Availability, Warranties & Personal Backups',
        paragraphs: [
            'OJT Duty Hours Tracker is provided on an "as-is" and "as-available" basis without warranties of uninterrupted uptime, error-free operation, or fitness for a particular academic or legal purpose.',
            'While reasonable security and backup safeguards are maintained, the operator is not liable for data loss, server downtime, missed shift logs, or academic penalties. You should regularly export your DTR reports (CSV/PDF) or full account ZIP archive from your Profile page.',
        ],
    },
    {
        id: 'termination',
        title: 'Termination & Changes to These Terms',
        paragraphs: [
            'You may stop using the Service and permanently delete your account and all owned data at any time through the Profile page.',
            'The operator reserves the right to suspend or terminate accounts that violate these Terms, abuse email/server resources, or threaten system security, and may update these Terms from time to time by revising the "Last updated" date above.',
        ],
    },
];
</script>

<template>
    <LegalDocumentLayout
        eyebrow="Legal · Terms of Service"
        title="Terms of Service"
        subtitle="Terms governing your use of OJT Duty Hours Tracker for logging internship hours, managing policies, and exporting DTR records."
        last-updated="December 20, 2026"
        active-doc="terms"
        :highlights="highlights"
        :sections="sections"
    />
</template>
