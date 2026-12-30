<script setup>
import LegalDocumentLayout from '@/components/LegalDocumentLayout.vue';

const highlights = [
    {
        label: 'Strict Ownership',
        value: 'All duty logs, activities, policies, and avatars belong to your account.',
    },
    {
        label: 'Minimal OAuth Access',
        value: 'Google Sign-In uses only basic profile & verified email scopes.',
    },
    {
        label: 'Full Portability',
        value: 'Export a full ZIP archive or permanently delete your account on Profile.',
    },
];

const sections = [
    {
        id: 'overview',
        title: 'Scope & Who We Are',
        paragraphs: [
            'This Privacy Policy describes how OJT Duty Hours Tracker ("the Service") collects, uses, stores, and protects personal data when you use the web application, including its public deployment at dutytracker.chainbudget.cc.',
            'By registering, signing in with email or Google OAuth, or recording internship hours through the Service, you acknowledge the data practices described below.',
        ],
    },
    {
        id: 'data-collected',
        title: 'Information We Collect',
        paragraphs: [
            'We collect only the information needed to authenticate your account, calculate internship duty hours accurately, and generate your DTR reports.',
        ],
        bullets: [
            {
                lead: 'Account & Security Credentials',
                text: 'Your display name, email address, securely hashed password (optional if registering solely via Google Sign-In), Google account subject ID when linked, and optional encrypted TOTP two-factor authentication secrets and hashed recovery codes.',
            },
            {
                lead: 'Student & OJT Profile Information',
                text: 'Optional academic and internship metadata you enter on your Profile page: student number, school/university, course/program, host company, supervisor name, contact number, and your chosen display timezone (defaulting to Asia/Manila).',
            },
            {
                lead: 'Uploaded Profile Photo',
                text: 'Optional JPEG, PNG, or WebP avatar image (up to 5 MB). Uploaded images are resized/re-encoded server-side with EXIF camera metadata stripped, stored privately on the server, and shown publicly only if you opt in to display it alongside an approved homepage review.',
            },
            {
                lead: 'Attendance, Activities & OJT Settings',
                text: 'Server-recorded Time In / Break / Time Out timestamps, calculated regular and overtime minutes, self-correction justifications, daily activity diary entries, calendar day overrides (holidays, suspended days, leaves), versioned schedule policies, and archived OJT terms.',
            },
            {
                lead: 'Audit & Security Metadata',
                text: 'Append-only audit trail entries recording key account and attendance actions (along with timestamp and request IP address) to maintain record traceability and account security.',
            },
        ],
    },
    {
        id: 'how-used',
        title: 'How We Use Your Information',
        paragraphs: [
            'Your data is used strictly to provide and secure the OJT Duty Hours Tracker features you request. We do not sell your personal information, run targeted advertising, or share your internship records with third-party data brokers.',
        ],
        bullets: [
            {
                lead: 'Timekeeping & Analytics',
                text: 'Compute server-authoritative duty minutes, daily caps, remaining target hours, progress charts, and printable CSV, PDF, or ZIP exports.',
            },
            {
                lead: 'Authentication & Account Protection',
                text: 'Verify your identity via encrypted session cookies, optional Google Sign-In, optional two-factor authentication challenges, CSRF token checks, and bot protection on signup or password resets.',
            },
            {
                lead: 'Transactional Notifications',
                text: 'Send email verification links, password reset links, and optional overdue Time-Out reminder emails when you enable reminders in Profile settings.',
            },
        ],
    },
    {
        id: 'google-oauth',
        title: 'Google Sign-In & Third-Party Services',
        paragraphs: [
            'When enabled by the deployment operator, OJT Duty Hours Tracker integrates limited third-party infrastructure solely for authentication, spam prevention, email delivery, and reliability monitoring:',
        ],
        bullets: [
            {
                lead: 'Google OAuth 2.0 (Sign in with Google)',
                text: 'Requests only standard identity scopes (openid, email, profile) to read your verified Google email address, full name, and Google user ID so you can sign in or link an existing account. The Service does not request access to Gmail, Google Drive, Google Calendar, Contacts, or any other private Google user data.',
            },
            {
                lead: 'Cloudflare Turnstile',
                text: 'When enabled, verifies automated bot challenges on registration and password-reset forms.',
            },
            {
                lead: 'SMTP Email Provider',
                text: 'Delivers verification, password-reset, and opt-in overdue session reminder emails.',
            },
            {
                lead: 'Error Telemetry',
                text: 'When configured, unexpected application crash diagnostics may be sent to error monitoring (such as Sentry/GlitchTip or operator alert webhooks) with request credentials excluded.',
            },
        ],
    },
    {
        id: 'cookies',
        title: 'Cookies & Local Storage',
        paragraphs: [
            'The Service uses strictly necessary session and XSRF-TOKEN cookies (SameSite=Lax, encrypted in production) to keep you logged in securely across API requests, plus browser local storage for your Light/Dark theme preference, sidebar state, and optional saved filter presets.',
            'No advertising, analytics tracking, or cross-site marketing cookies are placed by OJT Duty Hours Tracker.',
        ],
    },
    {
        id: 'storage-and-rights',
        title: 'Data Retention, Export & Account Deletion',
        paragraphs: [
            'Your internship logs, policies, activities, and profile data remain stored only while your account stays active. You retain full self-service control over your data from the Profile page:',
        ],
        bullets: [
            {
                lead: 'Review & Edit',
                text: 'Update your personal details, internship info, avatar photo, or schedule settings at any time.',
            },
            {
                lead: 'Download Complete Archive',
                text: 'Use "Download my data (.zip)" on the Profile page to export a machine-readable ZIP archive of your profile, OJT terms, versioned policies, attendance logs (JSON & CSV), activities, overrides, audit trail, and avatar file.',
            },
            {
                lead: 'Permanent Deletion',
                text: 'Use the "Delete account" tool on the Profile page to permanently erase your account, avatar image, sessions, and all associated internship records immediately.',
            },
        ],
    },
    {
        id: 'contact',
        title: 'Policy Updates & Contact',
        paragraphs: [
            'We may update this Privacy Policy as OJT Duty Hours Tracker evolves. Material revisions will update the "Last updated" date at the top of this page.',
            'For privacy inquiries, data access concerns, or security reports regarding dutytracker.chainbudget.cc, please contact the site administrator through the contact email published on the Google OAuth consent screen or repository maintainer channels.',
        ],
    },
];
</script>

<template>
    <LegalDocumentLayout
        eyebrow="Legal · Privacy Policy"
        title="Privacy Policy"
        subtitle="How OJT Duty Hours Tracker collects, secures, and lets you export or permanently delete your internship and account data."
        last-updated="December 20, 2026"
        active-doc="privacy"
        :highlights="highlights"
        :sections="sections"
    />
</template>
