import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';

const routes = [
    {
        path: '/',
        name: 'landing',
        component: () => import('@/pages/LandingPage.vue'),
    },
    {
        path: '/login',
        component: AuthLayout,
        meta: { guestOnly: true },
        children: [
            {
                path: '',
                name: 'login',
                component: () => import('@/pages/LoginPage.vue'),
                meta: { title: 'Sign in' },
            },
        ],
    },
    {
        path: '/register',
        component: AuthLayout,
        meta: { guestOnly: true },
        children: [
            {
                path: '',
                name: 'register',
                component: () => import('@/pages/RegisterPage.vue'),
                meta: { title: 'Create account' },
            },
        ],
    },
    {
        path: '/forgot-password',
        component: AuthLayout,
        meta: { guestOnly: true },
        children: [
            {
                path: '',
                name: 'forgot-password',
                component: () => import('@/pages/ForgotPasswordPage.vue'),
                meta: { title: 'Reset password' },
            },
        ],
    },
    {
        path: '/reset-password',
        component: AuthLayout,
        meta: { guestOnly: true },
        children: [
            {
                path: '',
                name: 'reset-password',
                component: () => import('@/pages/ResetPasswordPage.vue'),
                meta: { title: 'Choose new password' },
            },
        ],
    },
    {
        path: '/verify-email',
        component: AuthLayout,
        children: [
            {
                path: '',
                name: 'verify-email',
                component: () => import('@/pages/VerifyEmailPage.vue'),
                meta: { title: 'Verify email' },
            },
        ],
    },
    {
        path: '/two-factor',
        component: AuthLayout,
        meta: { guestOnly: true },
        children: [
            {
                path: '',
                name: 'two-factor',
                component: () => import('@/pages/TwoFactorChallengePage.vue'),
                meta: { title: 'Two-factor authentication' },
            },
        ],
    },
    {
        path: '/dashboard',
        component: AppLayout,
        meta: { requiresAuth: true },
        children: [
            {
                path: '',
                name: 'dashboard',
                component: () => import('@/pages/DashboardPage.vue'),
                meta: { title: 'Dashboard' },
            },
            {
                path: '/attendance',
                name: 'attendance',
                component: () => import('@/pages/AttendancePage.vue'),
                meta: { title: 'Attendance' },
            },
            {
                path: '/history',
                name: 'history',
                component: () => import('@/pages/HistoryPage.vue'),
                meta: { title: 'Attendance history' },
            },
            {
                path: '/calendar',
                name: 'calendar',
                component: () => import('@/pages/CalendarPage.vue'),
                meta: { title: 'Calendar' },
            },
            {
                path: '/activities',
                name: 'activities',
                component: () => import('@/pages/ActivitiesPage.vue'),
                meta: { title: 'Daily activities' },
            },
            {
                path: '/reports',
                name: 'reports',
                component: () => import('@/pages/ReportsPage.vue'),
                meta: { title: 'Reports' },
            },
            {
                path: '/audit',
                name: 'audit',
                component: () => import('@/pages/AuditPage.vue'),
                meta: { title: 'Audit trail' },
            },
            {
                path: '/settings',
                name: 'settings',
                component: () => import('@/pages/SettingsPage.vue'),
                meta: { title: 'OJT settings' },
            },
            {
                path: '/profile',
                name: 'profile',
                component: () => import('@/pages/ProfilePage.vue'),
                meta: { title: 'Profile' },
            },
        ],
    },
    {
        path: '/admin',
        component: AdminLayout,
        meta: { requiresAuth: true, requiresAdmin: true },
        children: [
            {
                path: '',
                name: 'admin',
                component: () => import('@/pages/admin/AdminOverviewPage.vue'),
                meta: { title: 'Admin overview' },
            },
            {
                path: 'reviews',
                name: 'admin-reviews',
                component: () => import('@/pages/admin/AdminReviewsPage.vue'),
                meta: { title: 'Review moderation · Admin' },
            },
            {
                path: 'users',
                name: 'admin-users',
                component: () => import('@/pages/admin/AdminUsersPage.vue'),
                meta: { title: 'Users directory · Admin' },
            },
            {
                path: 'system',
                name: 'admin-system',
                component: () => import('@/pages/admin/AdminSystemPage.vue'),
                meta: { title: 'System & announcements · Admin' },
            },
            {
                path: 'audit',
                name: 'admin-audit',
                component: () => import('@/pages/admin/AdminAuditPage.vue'),
                meta: { title: 'Global audit log · Admin' },
            },
        ],
    },
    {
        path: '/verify/:token',
        name: 'verify-dtr',
        component: () => import('@/pages/VerifyDtrPage.vue'),
        meta: { title: 'Supervisor DTR Verification' },
    },
    {
        path: '/privacy-policy',
        name: 'privacy-policy',
        component: () => import('@/pages/PrivacyPolicyPage.vue'),
        meta: { title: 'Privacy Policy' },
    },
    {
        path: '/terms',
        name: 'terms-of-service',
        component: () => import('@/pages/TermsOfServicePage.vue'),
        meta: { title: 'Terms of Service' },
    },
    {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: () => import('@/pages/NotFoundPage.vue'),
        meta: { title: 'Page not found' },
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior(to, from, savedPosition) {
        if (savedPosition) return savedPosition;
        if (to.hash) return { el: to.hash, behavior: 'smooth' };
        return { top: 0 };
    },
});

router.beforeEach(async (to) => {
    const auth = useAuthStore();

    if (!auth.initialized) {
        await auth.fetchUser();
    }

    if (to.meta.requiresAuth && !auth.isAuthenticated) {
        return {
            name: 'login',
            query: to.fullPath && to.fullPath !== '/dashboard' ? { redirect: to.fullPath } : {},
        };
    }

    if (to.meta.requiresAuth && auth.mustVerifyEmail) {
        return { name: 'verify-email' };
    }

    if (to.meta.requiresAdmin && !auth.isAdmin) {
        return { name: 'dashboard' };
    }

    if (to.meta.guestOnly && auth.isAuthenticated) {
        if (auth.mustVerifyEmail) {
            return { name: 'verify-email' };
        }
        return auth.isAdmin ? { name: 'admin' } : { name: 'dashboard' };
    }

    return true;
});

router.afterEach((to) => {
    document.title = to.meta.title ? `${to.meta.title} · OJT Duty Hours Tracker` : 'OJT Duty Hours Tracker';
});

export default router;
