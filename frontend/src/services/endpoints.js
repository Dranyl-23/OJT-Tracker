import api from './api';

export const authApi = {
    me: () => api.get('/me'),
    login: (payload) => api.post('/login', payload),
    register: (payload) => api.post('/register', payload),
    logout: () => api.post('/logout'),
    updateProfile: (payload) => api.put('/profile', payload),
    updatePassword: (payload) => api.put('/profile/password', payload),
    updateStudentProfile: (payload) => api.put('/profile/student', payload),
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
    timeOut: () => api.post('/attendance/time-out'),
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
};

export const reportsApi = {
    summary: (params) => api.get('/reports/summary', { params }),
    exportFile: (params) => api.get('/reports/export', { params, responseType: 'blob' }),
};

export const auditApi = {
    list: (params) => api.get('/audit-logs', { params }),
};
