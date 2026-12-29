import api from './api';

export function resolveApiAssetUrl(path) {
    if (!path) return null;
    if (/^https?:\/\//i.test(path) || path.startsWith('data:')) {
        return path;
    }

    const baseUrl = (api.defaults.baseURL || '/api').replace(/\/+$/, '');
    if (path.startsWith('/api/')) {
        return `${baseUrl}${path.slice(4)}`;
    }

    return path.startsWith('/') ? `${baseUrl}${path}` : `${baseUrl}/${path}`;
}

export function googleAuthUrl({ redirect = null, mode = null } = {}) {
    const base = resolveApiAssetUrl('/auth/google/redirect');
    const query = new URLSearchParams();
    if (redirect && String(redirect).startsWith('/') && !String(redirect).startsWith('//')) {
        query.set('redirect', String(redirect));
    }
    if (mode === 'link') {
        query.set('mode', 'link');
    }
    const qs = query.toString();
    return qs ? `${base}?${qs}` : base;
}

export const configApi = {
    get: () => api.get('/config'),
};

export const telemetryApi = {
    reportClientError: (payload) => api.post('/client-errors', payload),
};

export const authApi = {
    me: () => api.get('/me'),
    login: (payload) => api.post('/login', payload),
    twoFactorChallenge: (payload) => api.post('/two-factor-challenge', payload),
    register: (payload) => api.post('/register', payload),
    logout: () => api.post('/logout'),
    forgotPassword: (payload) => api.post('/forgot-password', payload),
    resetPassword: (payload) => api.post('/reset-password', payload),
    resendVerification: () => api.post('/email/verification-notification'),
    verifyEmail: ({ id, hash, expires, signature }) =>
        api.get(`/email/verify/${id}/${hash}`, { params: { expires, signature } }),
    updateProfile: (payload) => api.put('/profile', payload),
    updatePassword: (payload) => api.put('/profile/password', payload),
    updateStudentProfile: (payload) => api.put('/profile/student', payload),
    updateReminders: (payload) => api.put('/profile/reminders', payload),
    completeOnboarding: () => api.post('/profile/onboarding/complete'),
    uploadAvatar: (file) => {
        const formData = new FormData();
        formData.append('avatar', file);
        return api.post('/profile/avatar', formData);
    },
    removeAvatar: () => api.delete('/profile/avatar'),
    exportArchive: () => api.get('/profile/export', { responseType: 'blob' }),
    deleteAccount: (payload) => api.delete('/profile', { data: payload }),
};

export const twoFactorApi = {
    setup: () => api.post('/profile/two-factor/setup'),
    confirm: (code) => api.post('/profile/two-factor/confirm', { code }),
    regenerateRecoveryCodes: (payload) => api.post('/profile/two-factor/recovery-codes', payload),
    disable: (payload) => api.delete('/profile/two-factor', { data: payload }),
};

export const termsApi = {
    list: () => api.get('/terms'),
    create: (payload) => api.post('/terms', payload),
    update: (id, payload) => api.put(`/terms/${id}`, payload),
    activate: (id) => api.post(`/terms/${id}/activate`),
    archive: (id) => api.post(`/terms/${id}/archive`),
    reopen: (id) => api.post(`/terms/${id}/reopen`),
};

export const dashboardApi = {
    get: () => api.get('/dashboard'),
};

export const settingsApi = {
    get: () => api.get('/settings'),
    save: (payload) => api.put('/settings', payload),
    history: () => api.get('/settings/history'),
};

export const attendanceApi = {
    active: () => api.get('/attendance/active'),
    timeIn: () => api.post('/attendance/time-in'),
    timeOut: (payload = {}) => api.post('/attendance/time-out', payload),
    list: (params) => api.get('/attendance', { params }),
    get: (id) => api.get(`/attendance/${id}`),
    updateRemarks: (id, remarks) => api.patch(`/attendance/${id}/remarks`, { remarks }),
    startBreak: (recordId) => api.post(`/attendance/${recordId}/breaks`),
    endBreak: (breakId) => api.patch(`/attendance/breaks/${breakId}/end`),
};

export const correctionsApi = {
    list: (params) => api.get('/corrections', { params }),
    create: (recordId, payload) => api.post(`/attendance/${recordId}/corrections`, payload),
    apply: (id, review_notes = null) => api.post(`/corrections/${id}/apply`, { review_notes }),
    reject: (id, review_notes = null) => api.post(`/corrections/${id}/reject`, { review_notes }),
};

export const activitiesApi = {
    list: (params) => api.get('/activities', { params }),
    create: (payload) => api.post('/activities', payload),
    update: (id, payload) => api.put(`/activities/${id}`, payload),
    remove: (id) => api.delete(`/activities/${id}`),
};

export const calendarApi = {
    get: (month) => api.get('/calendar', { params: { month } }),
    saveOverride: (payload) => api.put('/calendar/overrides', payload),
    deleteOverride: (id) => api.delete(`/calendar/overrides/${id}`),
};

export const reportsApi = {
    summary: (params) => api.get('/reports/summary', { params }),
    exportFile: (params) => api.get('/reports/export', { params, responseType: 'blob' }),
};

export const verificationsApi = {
    list: () => api.get('/verifications'),
    create: (payload) => api.post('/verifications', payload),
    revoke: (id) => api.post(`/verifications/${id}/revoke`),
    inspectPublic: (token) => api.get(`/verify-dtr/${encodeURIComponent(token)}`),
    submitDecision: (token, payload) => api.post(`/verify-dtr/${encodeURIComponent(token)}/decision`, payload),
};

export const auditApi = {
    list: (params) => api.get('/audit-logs', { params }),
};

export const reviewsApi = {
    listPublic: () => api.get('/reviews'),
    mine: () => api.get('/profile/review'),
    save: (payload) => api.put('/profile/review', payload),
    remove: () => api.delete('/profile/review'),
};

export const announcementsApi = {
    active: (scope = 'public') => api.get('/announcements/active', { params: { scope } }),
};

export const adminApi = {
    overview: () => api.get('/admin/overview'),
    reviews: (params) => api.get('/admin/reviews', { params }),
    moderateReview: (id, decision) => api.post(`/admin/reviews/${id}/moderate`, { decision }),
    updateReviewMeta: (id, payload) => api.patch(`/admin/reviews/${id}/meta`, payload),
    deleteReview: (id) => api.delete(`/admin/reviews/${id}`),
    users: (params) => api.get('/admin/users', { params }),
    verifyUserEmail: (id) => api.post(`/admin/users/${id}/verify-email`),
    resendUserVerification: (id) => api.post(`/admin/users/${id}/resend-verification`),
    resetUserTwoFactor: (id) => api.post(`/admin/users/${id}/reset-two-factor`),
    suspendUser: (id, reason = null) => api.post(`/admin/users/${id}/suspend`, { reason }),
    reactivateUser: (id) => api.post(`/admin/users/${id}/reactivate`),
    updateUserRole: (id, role) => api.post(`/admin/users/${id}/role`, { role }),
    deleteUser: (id) => api.delete(`/admin/users/${id}`),
    system: (params) => api.get('/admin/system', { params }),
    retryFailedJob: (uuid) => api.post(`/admin/failed-jobs/${encodeURIComponent(uuid)}/retry`),
    retryAllFailedJobs: () => api.post('/admin/failed-jobs/retry-all'),
    deleteFailedJob: (uuid) => api.delete(`/admin/failed-jobs/${encodeURIComponent(uuid)}`),
    flushFailedJobs: () => api.delete('/admin/failed-jobs'),
    announcements: () => api.get('/admin/announcements'),
    createAnnouncement: (payload) => api.post('/admin/announcements', payload),
    updateAnnouncement: (id, payload) => api.put(`/admin/announcements/${id}`, payload),
    deleteAnnouncement: (id) => api.delete(`/admin/announcements/${id}`),
    auditLogs: (params) => api.get('/admin/audit-logs', { params }),
};
