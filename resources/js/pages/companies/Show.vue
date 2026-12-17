<script setup lang="ts">
/**
 * A company's public page: its profile and every job it has open
 * (CompanyController, QA 17 Dec 2026).
 */
import { craftName } from '@/lib/crafts';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ArrowUpRight, Briefcase, MapPin } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import CompanyAbout, { type Company } from '@/components/CompanyAbout.vue';
import PublicNav from '@/components/PublicNav.vue';
import { wageText } from '@/lib/utils';

const { t } = useI18n();

interface Job {
    id: number;
    title: string;
    category: string | null;
    city: string | null;
    state: string | null;
    wage_min: string | null;
    wage_max: string | null;
    wage_type: string | null;
    work_mode?: 'on_site' | 'remote' | 'both';
    created_at: string;
}

defineProps<{
    company: Company;
    jobs: { data: Job[]; links: { url: string | null; label: string; active: boolean }[] };
}>();

const wage = (j: Job) => wageText(j.wage_min, j.wage_max, j.wage_type) ?? t('jobs.negotiable');
</script>

<template>
    <Head :title="company.name" />

    <div class="theme-paper bg-noise min-h-screen bg-background text-foreground antialiased">
        <PublicNav>
            <Link href="/jobs" class="link-underline">{{ t('nav.browseJobs') }}</Link>
            <Link href="/worker/register" class="link-underline">{{ t('landing.forWorkers') }}</Link>
            <Link href="/employer/register" class="link-underline">{{ t('landing.forEmployers') }}</Link>
            <Link href="/pricing" class="link-underline">Pricing</Link>
        </PublicNav>

        <main class="mx-auto max-w-[64rem] px-6 py-14 lg:px-10">
            <Link href="/jobs" class="link-underline inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground">
                <ArrowLeft class="size-4" /> {{ t('company.browseAll') }}
            </Link>

            <div class="mt-8 border-b border-foreground/15 pb-10">
                <CompanyAbout :company="company" variant="page" />
            </div>

            <h2 class="label-rule mt-12 inline-flex items-center gap-2 text-primary"><Briefcase class="size-3.5" /> {{ t('company.jobsTitle') }}</h2>

            <div v-if="jobs.data.length" class="mt-6 border-t border-foreground/15">
                <Link
                    v-for="job in jobs.data"
                    :key="job.id"
                    :href="`/jobs/${job.id}`"
                    class="group grid grid-cols-1 items-baseline gap-x-6 gap-y-2 border-b border-foreground/10 py-6 transition hover:bg-foreground/[0.03] md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]"
                >
                    <div>
                        <h3 class="text-lg font-bold tracking-tight"><span class="link-underline">{{ job.title }}</span></h3>
                        <p v-if="job.category" class="mt-1 text-[13px] text-muted-foreground">{{ craftName(job.category) }}</p>
                    </div>
                    <div class="inline-flex items-center gap-1.5 text-sm text-muted-foreground">
                        <MapPin class="size-3.5" /> {{ [job.city, job.state].filter(Boolean).join(', ') || t('jobs.locationNA') }}
                    </div>
                    <div class="text-sm font-semibold">{{ wage(job) }}</div>
                    <ArrowUpRight class="size-5 shrink-0 justify-self-end text-muted-foreground transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-primary" />
                </Link>
            </div>

            <div v-else class="mt-6 border-y border-foreground/15 py-16 text-center text-muted-foreground">
                {{ t('company.noJobs') }}
            </div>

            <div v-if="jobs.links.length > 3" class="mt-10 flex flex-wrap justify-center gap-1">
                <Link
                    v-for="(link, i) in jobs.links"
                    :key="i"
                    :href="link.url ?? ''"
                    :class="[
                        'min-w-9 rounded-sm px-3 py-1.5 text-center text-sm transition',
                        link.active ? 'bg-foreground text-background' : 'text-muted-foreground hover:bg-foreground/5 hover:text-foreground',
                        !link.url ? 'pointer-events-none opacity-40' : '',
                    ]"
                    v-html="link.label"
                />
            </div>
        </main>
    </div>
</template>
