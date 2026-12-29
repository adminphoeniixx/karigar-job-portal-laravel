<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Activity, Bookmark, BriefcaseBusiness, Building2, Calculator, ChartColumn, ClipboardCheck, Coins, CreditCard, Crown, FileText, Gauge, HardHat, KeyRound, Layers, LayoutGrid, LifeBuoy, Mail, MapPinned, MessageSquare, PhoneCall, Plus, Receipt, Search, Send, Settings, ShieldAlert, ShieldCheck, SlidersHorizontal, Sparkles, Star, Tags, TicketPercent, UserCog, UserRound, Users, UsersRound } from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

// Admin entries name the section they belong to; see adminAccess in HandleInertiaRequests.
type AdminNavItem = NavItem & { section?: string };

const adminAccess = computed(() => page.props.adminAccess as { super: boolean; sections: Record<string, string> } | null);
const mayOpen = (section?: string) => {
    if (!section) return true;
    const access = adminAccess.value;

    return access !== null && (access.super || access.sections[section] !== undefined);
};

const { t } = useI18n();
const page = usePage();
const role = computed(() => page.props.auth.user?.role ?? 'worker');
const employerPlan = computed(() => (page.props.employerPlan as string | null | undefined) ?? null);
const noPlanLabel = computed(() => t(page.props.employerPlanEnded ? 'dashboard.planCard.ended' : 'dashboard.planCard.noPlan'));
const teamRole = computed(() => (page.props.auth as { teamRole?: string | null }).teamRole ?? 'owner');
const chatUnread = computed(() => (page.props.chatUnread as number | undefined) ?? 0);

const navByRole = computed((): Record<string, AdminNavItem[]> => ({
    worker: [
        { title: t('nav.dashboard'), href: dashboard().url, icon: LayoutGrid },
        { title: t('nav.browseJobs'), href: '/worker/jobs', icon: Search },
        { title: t('nav.myApplications'), href: '/worker/applications', icon: FileText },
        { title: t('nav.savedJobs'), href: '/worker/saved', icon: Bookmark },
        { title: t('nav.myProfile'), href: '/worker/profile', icon: UserRound },
        { title: t('nav.reviews'), href: '/reviews', icon: Star },
        { title: t('nav.aiResume'), href: '/worker/resume/builder', icon: Sparkles },
        // Chats with employers: the app has them, the web sidebar did not.
        { title: t('nav.messages'), href: '/messages', icon: MessageSquare, badge: chatUnread.value },
        { title: t('nav.kyc'), href: '/kyc', icon: ShieldCheck },
        { title: t('help.menu'), href: '/help', icon: LifeBuoy },
    ],
    employer: [
        { title: t('nav.dashboard'), href: dashboard().url, icon: LayoutGrid },
        { title: t('nav.myJobs'), href: '/employer/jobs', icon: BriefcaseBusiness },
        { title: t('nav.postJob'), href: '/employer/jobs/create', icon: Plus },
        { title: t('nav.shortlisted'), href: '/employer/shortlisted', icon: Star },
        { title: t('nav.aiInterviews'), href: '/employer/ai-interviews', icon: PhoneCall },
        { title: t('nav.aiCredits'), href: '/employer/ai-credits', icon: Coins },
        { title: t('nav.aiCallSettings'), href: '/employer/ai-call-settings', icon: SlidersHorizontal },
        { title: t('nav.messages'), href: '/messages', icon: MessageSquare, badge: chatUnread.value },
        { title: t('nav.findWorkers'), href: '/employer/workers', icon: Users },
        { title: t('nav.team'), href: '/employer/team', icon: UsersRound },
        { title: t('nav.subscription'), href: '/subscription', icon: CreditCard },
        { title: t('nav.companyProfile'), href: '/employer/profile', icon: UserRound },
        { title: t('nav.reviews'), href: '/reviews', icon: Star },
        { title: t('nav.kyc'), href: '/kyc', icon: ShieldCheck },
        { title: t('help.menu'), href: '/help', icon: LifeBuoy },
    ],
    admin: [
        { title: 'Overview', href: '/admin/overview', icon: Gauge, section: 'overview' },
        { title: 'Reports', href: '/admin/reports', icon: ChartColumn, section: 'reports' },
        { title: 'City Growth', href: '/admin/city-growth', icon: MapPinned, section: 'reports' },
        { title: 'Employers', href: '/admin/employers', icon: Building2, section: 'directory' },
        { title: 'Karigars', href: '/admin/karigars', icon: HardHat, section: 'directory' },
        { title: 'Users', href: '/admin/users', icon: Users, section: 'users' },
        { title: 'Job Moderation', href: '/admin/jobs', icon: BriefcaseBusiness, section: 'jobs' },
        { title: 'Escrows', href: '/admin/escrows', icon: ShieldCheck, section: 'escrows' },
        { title: 'KYC Review', href: '/admin/kyc', icon: ClipboardCheck, section: 'kyc' },
        { title: 'AI Verification Calls', href: '/admin/verification-calls', icon: PhoneCall, section: 'verification_calls' },
        { title: 'Categories', href: '/admin/categories', icon: Tags, section: 'categories' },
        { title: 'Plans & Limits', href: '/admin/plans', icon: Layers, section: 'plans' },
        { title: 'Subscriptions', href: '/admin/subscriptions', icon: CreditCard, section: 'billing' },
        { title: 'Transactions', href: '/admin/transactions', icon: Receipt, section: 'billing' },
        { title: 'GST & tax', href: '/admin/tax', icon: Calculator, section: 'billing' },
        { title: 'AI Credits', href: '/admin/ai-credits', icon: Coins, section: 'ai_credits' },
        { title: 'Coupons', href: '/admin/coupons', icon: TicketPercent, section: 'coupons' },
        { title: 'Email Templates', href: '/admin/email-templates', icon: Mail, section: 'email_templates' },
        { title: 'Push Notifications', href: '/admin/push-notifications', icon: Send, section: 'push' },
        { title: 'API Hits', href: '/admin/api-hits', icon: Activity, section: 'api_hits' },
        { title: 'Security', href: '/admin/security', icon: ShieldAlert, section: 'security' },
        { title: 'Admin team', href: '/admin/team', icon: UserCog, section: 'admins' },
        { title: 'Roles & permissions', href: '/admin/roles', icon: KeyRound, section: 'admins' },
        { title: 'Settings', href: '/admin/settings', icon: Settings, section: 'settings' },
    ],
}));

const verificationEnabled = computed(
    () => (page.props.features as { verification_enabled?: boolean } | undefined)?.verification_enabled ?? true,
);

const mainNavItems = computed(() => {
    let items = navByRole.value[role.value] ?? navByRole.value.worker;

    if (role.value === 'admin') {
        items = items.filter((i) => mayOpen(i.section));
    }

    // Verification switched off in admin settings — drop the KYC entries.
    if (!verificationEnabled.value) {
        items = items.filter((i) => i.href !== '/kyc' && i.href !== '/admin/kyc' && i.href !== '/admin/verification-calls');
    }

    // Team members see a trimmed menu: owner-only pages are hidden, and
    // recruiters (applicants-only) also lose job posting.
    if (role.value === 'employer' && teamRole.value !== 'owner') {
        const ownerOnly = ['/employer/team', '/subscription', '/employer/profile', '/kyc'];
        items = items.filter((i) => !ownerOnly.includes(i.href as string));
        if (teamRole.value === 'recruiter') {
            items = items.filter((i) => i.href !== '/employer/jobs/create');
        }
    }

    return items;
});

</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <!-- Plan badge: only employers buy plans -->
            <Link
                v-if="role === 'employer'"
                href="/subscription"
                class="mx-2 mb-1 flex items-center gap-2 rounded-xl bg-primary px-3 py-2.5 text-white shadow-md transition hover:opacity-95 group-data-[collapsible=icon]:hidden"
            >
                <Crown class="size-5 shrink-0" />
                <div class="leading-tight">
                    <div class="text-sm font-semibold">{{ employerPlan ? `${employerPlan} ${t('nav.plan')}` : noPlanLabel }}</div>
                    <div class="text-[11px] text-white/80">{{ t('nav.manageAccount') }}</div>
                </div>
            </Link>

            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
