<script setup lang="ts">
/**
 * "About the company" on a job: logo, name, verified mark, what it does,
 * where it is, rating and open jobs, with a link to the company's page
 * (App\Support\CompanyProfile). QA 17 Dec 2026: no company profile was
 * shown anywhere.
 *
 * `variant`:
 *   ruled — the paper public pages (no card, ruled lines)
 *   card  — inside the signed-in karigar panel
 *   page  — the masthead of the company page itself (no link to itself)
 */
import { Link } from '@inertiajs/vue3';
import { ArrowRight, BadgeCheck, Briefcase, Building2, MapPin, Star } from '@lucide/vue';
import { computed } from 'vue';
import FormattedText from '@/components/FormattedText.vue';

export interface Company {
    id: number;
    name: string;
    logo_url: string | null;
    verified: boolean;
    hiring_as: 'business' | 'contractor' | 'individual' | null;
    industry: string | null;
    company_size: string | null;
    about: string | null;
    location_label: string | null;
    rating: { average: number; count: number };
    open_jobs: number;
    member_since: string | null;
}

const props = withDefaults(defineProps<{ company: Company; variant?: 'ruled' | 'card' | 'page' }>(), { variant: 'ruled' });

const logoSize = computed(() => (props.variant === 'page' ? 'size-20 text-3xl' : 'size-14 text-xl'));
const initial = computed(() => props.company.name.trim().charAt(0).toUpperCase() || '?');
</script>

<template>
    <section
        :class="{
            'border-t border-foreground/15 py-10': variant === 'ruled',
            'rounded-2xl border bg-card p-6 shadow-sm': variant === 'card',
        }"
    >
        <h2 v-if="variant !== 'page'" class="mb-5" :class="variant === 'card' ? 'flex items-center gap-1.5 text-sm font-semibold text-orange-600 dark:text-orange-300' : 'label-rule inline-flex items-center gap-2 text-primary'">
            <Building2 :class="variant === 'card' ? 'size-4' : 'size-3.5'" /> {{ $t('company.aboutTitle') }}
        </h2>

        <div class="flex items-start gap-4">
            <img v-if="company.logo_url" :src="company.logo_url" :alt="company.name" class="shrink-0 rounded-sm border border-foreground/10 bg-white object-contain" :class="logoSize" />
            <div v-else class="flex shrink-0 items-center justify-center rounded-sm bg-foreground font-bold text-background" :class="logoSize">
                {{ initial }}
            </div>

            <div class="min-w-0 flex-1">
                <component :is="variant === 'page' ? 'h1' : 'h3'" class="font-bold tracking-tight break-words" :class="variant === 'page' ? 'display-lg' : 'text-lg'">
                    {{ company.name }}
                </component>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                    <span v-if="company.verified" class="inline-flex items-center gap-1 font-semibold text-emerald-700 dark:text-emerald-400"><BadgeCheck class="size-4" /> {{ $t('company.verified') }}</span>
                    <span v-if="company.hiring_as">{{ $t(`company.${company.hiring_as}`) }}</span>
                    <span v-if="company.industry">{{ company.industry }}</span>
                    <span v-if="company.company_size">{{ $t('company.employees', { size: company.company_size }) }}</span>
                </div>
            </div>
        </div>

        <FormattedText v-if="company.about" class="mt-5 text-sm leading-relaxed text-foreground/85" :class="variant !== 'page' && 'line-clamp-5'" :text="company.about" />

        <dl class="mt-5 flex flex-wrap gap-x-6 gap-y-2 text-sm">
            <div v-if="company.location_label" class="inline-flex items-center gap-1.5"><MapPin class="size-4 text-muted-foreground" /> {{ company.location_label }}</div>
            <div class="inline-flex items-center gap-1.5">
                <Star class="size-4 text-amber-500" />
                <span v-if="company.rating.count">{{ $t('company.rating', { avg: company.rating.average, n: company.rating.count }) }}</span>
                <span v-else class="text-muted-foreground">{{ $t('company.noReviews') }}</span>
            </div>
            <div class="inline-flex items-center gap-1.5"><Briefcase class="size-4 text-muted-foreground" /> {{ $t('company.openJobs', company.open_jobs) }}</div>
            <div v-if="company.member_since" class="text-muted-foreground">{{ $t('company.since', { date: company.member_since }) }}</div>
        </dl>

        <Link
            v-if="variant !== 'page'"
            :href="`/companies/${company.id}`"
            class="mt-6 inline-flex items-center gap-1.5 text-sm font-semibold"
            :class="variant === 'card' ? 'text-primary hover:underline' : 'link-underline'"
        >
            {{ $t('company.viewProfile') }} <ArrowRight class="size-3.5" />
        </Link>
    </section>
</template>
