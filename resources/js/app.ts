import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import { Toaster } from '@/components/ui/sonner';
import { initializeTheme } from '@/composables/useAppearance';
import { i18n } from '@/i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Super Karigar';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
                return null;
            // Public, guest-accessible job pages render standalone (no app sidebar).
            case name === 'jobs/Browse':
            case name === 'jobs/Show':
            // A company's public page, linked from its jobs.
            case name === 'companies/Show':
            // Sign-up's "Set up your profile": full screen, as in the app.
            case name === 'employer/Setup':
            case name === 'worker/Setup':
            // Legal pages carry their own nav and footer, and are read by people
            // who have not signed up yet.
            case name === 'Privacy':
            case name === 'Terms':
            case name === 'Help':
            // The public employer price list, read before signing up.
            case name === 'Pricing':
            case name === 'DeleteAccount':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    setup({ el, App, props, plugin }) {
        // Beside the page rather than in a layout, so messages also show on pages without
        // the sidebar: sign-in, the home page, a public job.
        const app = createApp({ render: () => [h(App, props), h(Toaster)] })
            .use(plugin)
            .use(i18n);

        if (el) {
            app.mount(el);
        }
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
