<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowUpRight,
    Amphora,
    Axe,
    BadgeCheck,
    Flower2,
    Gem,
    Gift,
    Grid2x2,
    Landmark,
    Languages,
    LayoutGrid,
    MapPin,
    Palette,
    Scissors,
    Search,
    Shapes,
    ShieldCheck,
    ShoppingBag,
    ShoppingBasket,
    Sparkles,
    Spool,
    Star,
    Torus,
    Zap,
} from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import BrandWordmark from '@/components/BrandWordmark.vue';
import CompanyDetails from '@/components/CompanyDetails.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import { wageText } from '@/lib/utils';

interface Job {
    id: number;
    title: string;
    category: string | null;
    city: string | null;
    state: string | null;
    wage_min: string | null;
    wage_max: string | null;
    wage_type: string | null;
    employer: { id: number; name: string; company_name?: string; logo_url?: string | null; verified?: boolean };
}

const props = defineProps<{
    stats: { jobs: number; workers: number; verified_workers: number; employers: number; cities: number };
    firstPostFree: boolean;
    latestJobs: Job[];
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);

const query = ref('');
const search = () => router.get('/jobs', query.value ? { q: query.value } : {});

const counters = ref({ jobs: 0, workers: 0, employers: 0, cities: 0 });
function animate(key: keyof typeof counters.value, to: number) {
    const start = performance.now();
    const step = (now: number) => {
        const p = Math.min((now - start) / 1400, 1);
        counters.value[key] = Math.floor((1 - Math.pow(1 - p, 3)) * to);
        if (p < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}
// The landing page is a light-only design. A full page load already gets that
// from HomeController, but an Inertia visit from a dark app page keeps the
// class on <html> — drop it while this page is mounted, then hand it back.
let restoreDark = false;

onMounted(() => {
    restoreDark = document.documentElement.classList.contains('dark');
    document.documentElement.classList.remove('dark');

    animate('jobs', props.stats.jobs);
    animate('workers', props.stats.workers);
    animate('employers', props.stats.employers);
    animate('cities', props.stats.cities);
});

onUnmounted(() => {
    if (restoreDark) document.documentElement.classList.add('dark');
});

// Categories come from the admin (shared by HandleInertiaRequests), so the
// landing list always matches what employers can actually pick.
//
// The section reads as an index: a line-drawn icon and the craft's name, no
// photography. Photos of a craft in progress said less at tile size than the
// name did, and they dated the page to whichever fourteen photos we happened
// to have — a list stays right when the admin adds a fifteenth craft.
//
// The icon is looked up by slug, derived the way Laravel's Str::slug does it
// so the keys below match the category slugs in the database. A craft the
// admin adds later has no entry here and falls back to the generic mark, so
// the list never breaks — it just looks generic until an icon is picked.
const slugify = (name: string) =>
    name
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

const craftIcons: Record<string, typeof LayoutGrid> = {
    'bunai-knitting': Spool,
    weaving: Grid2x2,
    'kadhai-embroidery': Flower2,
    'painting-coloring': Palette,
    'pottery-handmade-pots': Amphora,
    'wood-carving': Axe,
    'basket-cane-work': ShoppingBasket,
    tailoring: Scissors,
    'decorative-handicrafts': Sparkles,
    'clay-work': Shapes,
    'traditional-artisan-crafts': Landmark,
    crochet: Torus,
    'handmade-jewellery': Gem,
    'handmade-bags-accessories': ShoppingBag,
};

const categories = computed(() =>
    ((page.props.categories as string[] | undefined) ?? []).map((name) => ({
        name,
        icon: craftIcons[slugify(name)] ?? LayoutGrid,
    })),
);

// The links under the search field are the crafts people actually search for —
// the full list is admin-ordered, which need not lead with the crafts people know.
const popularOrder = ['Bunai / Knitting', 'Kadhai / Embroidery', 'Pottery / Handmade Pots', 'Tailoring', 'Handmade Jewellery'];
const popularCategories = computed(() => {
    const names = categories.value.map((c) => c.name);
    const picked = popularOrder.filter((n) => names.includes(n));

    return (picked.length ? picked : names).slice(0, 5);
});

const features = [
    { icon: MapPin, title: 'Hyperlocal matching', desc: 'Find jobs and karigars within your radius using precise geo-search.' },
    { icon: ShieldCheck, title: 'KYC verified', desc: 'Aadhaar-verified karigars and verified businesses build trust on both sides.' },
    { icon: Zap, title: 'Instant search', desc: 'Results as you type, by skill, city and distance.' },
    { icon: Languages, title: 'Your language', desc: 'Hindi, English, Hinglish and five more Indian languages — switch anytime.' },
];

const steps = [
    { n: '01', title: 'Create your profile', desc: 'Sign up as a karigar or employer and complete KYC for trust.' },
    { n: '02', title: 'Post or find work', desc: 'Employers post jobs; karigars search nearby openings by skill & location.' },
    { n: '03', title: 'Connect & get hired', desc: 'Match with the right people and start working — simple and fast.' },
];

const testimonials = [
    { name: 'Ramesh K.', role: 'Kadhai / Embroidery · Jaipur', quote: 'Got 3 jobs right near my home. Creating a profile was so easy.' },
    { name: 'Sunita Builders', role: 'Employer · Pune', quote: 'Hiring verified karigars is effortless now. Brilliant platform.' },
    { name: 'Amit S.', role: 'Pottery / Handmade Pots · Delhi', quote: 'The location filter only shows nearby work — saves me so much time.' },
];

const wage = (j: Job) => {
    return wageText(j.wage_min, j.wage_max, j.wage_type) ?? 'Negotiable';
};
</script>

<template>
    <Head title="Super Karigar — Skilled work, simplified" />

    <!--
      Landing photos (public/images/landing/) — Wikimedia Commons:
      electrician.jpg  "Male labour working at Building construction site" (CC BY-SA 4.0)
      welder.jpg       "Skilled Carpenter Working on Wood in a Workshop" (CC BY-SA 4.0)
      plumber.jpg      "Masons plastering the brick walk" (CC BY-SA 4.0)
      artisan.jpg      "Standing Before His Own Creation" (Kumartuli idol maker,
                       CC BY-SA 4.0) — exported portrait on purpose: the why-section
                       band is a tall half-column, and a landscape crop loses the man
      employer.jpg     "Uravu Bamboo Workshop - Workers - 2" by Ingo Mehling (CC BY-SA 4.0)
      weaver.jpg       "Chendamangalam-Weaving factory-WUS-09972" by Rainer Halama (CC BY-SA 4.0)

      Craft tiles (public/images/categories/) — no longer on this page; the
      crafts section is an icon index now. The files stay in the repo because
      they are the only licensed craft photography we have, and the credits
      below stay with them, so putting one back is a path, not a hunt:
      weaving          "Rajasthan (6343365517)" by Christopher Michel (CC BY 2.0)
      kadhai-embroidery "Atelier de broderie à Jodhpur (Rajasthan) (2)" by Ji-Elle (CC BY-SA 4.0)
      painting-coloring "Dilli Haat Madhubani Mithila Painting Artist" by Pallav.journo (CC BY-SA 4.0)
      pottery-handmade-pots "Kala Ghoda pottery (Unsplash)" by Shane Albuquerque (CC0)
      wood-carving     "18th century wooden bas-relief panel from Tamil Nadu … Raja Dinkar
                       Kelkar Museum, Pune" by Alexkom000 (CC BY 4.0)
      basket-cane-work "BAMBOO CRAFT PURULIA WEST BENGAL IMG 0256" by IMG1952 (CC BY-SA 4.0)
      tailoring        "Tailor Ooty Market Nilgiris Aug25" by Timothy A. Gonsalves (CC BY-SA 4.0)
      decorative-handicrafts "Bell metal handicraft Sarthebari" (CC BY-SA 4.0)
      clay-work        "Busy Artisan" by ClaraGoswami (CC BY-SA 4.0)
      traditional-artisan-crafts "Workspace of Bharai Kaam Artisans in Tigariya, Betul,
                       Madhya Pradesh 024" by Shoot stufz (CC BY-SA 4.0)
      handmade-jewellery "An array of jewellery being sold at Rishikesh" by McKay Savage (CC BY 2.0)
      handmade-bags-accessories "India - Varanasi paper bag maker - 0078" by Jorge Royan (CC BY-SA 3.0)
      bunai-knitting   "參訪棉麻屋工坊 (42865723924)" (CC BY 2.0) — cropped to hands; Commons
                       has no Indian knitting photo, so this is a stand-in
      crochet          "Leftie crochet" (CC0) — same caveat as knitting
    -->

    <div class="theme-paper bg-noise min-h-screen bg-background text-foreground antialiased">
        <!-- Nav: a rule underneath, no floating pill, no shadow -->
        <header class="sticky top-0 z-40 border-b border-foreground/10 bg-background/85 backdrop-blur">
            <div class="mx-auto flex max-w-[88rem] items-center justify-between px-6 py-4 lg:px-10">
                <Link href="/" class="text-[18px]">
                    <BrandWordmark />
                </Link>
                <nav class="hidden items-center gap-8 text-[13px] font-medium text-muted-foreground lg:flex">
                    <a href="#trades" class="link-underline">Crafts</a>
                    <a href="#jobs" class="link-underline">Jobs</a>
                    <a href="#how" class="link-underline">How it works</a>
                    <a href="#why" class="link-underline">Why us</a>
                    <Link href="/pricing" class="link-underline">Pricing</Link>
                </nav>
                <div class="flex items-center gap-3">
                    <LanguageSwitcher />
                    <Link
                        v-if="user"
                        href="/dashboard"
                        class="rounded-sm bg-foreground px-4 py-2 text-[13px] font-semibold text-background transition hover:bg-primary"
                    >
                        {{ $t('nav.dashboard') }}
                    </Link>
                    <Link v-else href="/employer/login" class="rounded-sm bg-foreground px-4 py-2 text-[13px] font-semibold text-background transition hover:bg-primary">
                        {{ $t('common.login') }}
                    </Link>
                </div>
            </div>
        </header>

        <!-- Hero: type on the left, image bleeding off the right edge. The left
             column keeps the 88rem measure while the image runs to the viewport. -->
        <section class="relative border-b border-foreground/10">
            <div class="grid gap-12 lg:grid-cols-[1.06fr_1fr] lg:gap-0">
                <div class="flex flex-col justify-center px-6 pt-14 lg:py-24 lg:pl-[max(2.5rem,calc((100vw-88rem)/2+2.5rem))] lg:pr-16">
                    <div class="flex items-center gap-3 text-primary">
                        <span class="h-px w-10 bg-primary"></span>
                        <span class="label-rule">{{ $t('landing.badge') }}</span>
                    </div>

                    <h1 class="display-xl mt-8">
                        {{ $t('landing.heroTitle') }}<br />
                        <span class="italic text-primary">{{ $t('landing.heroAccent') }}</span>
                    </h1>

                    <p class="mt-8 max-w-md text-[17px] leading-relaxed text-muted-foreground">
                        {{ $t('landing.heroSubtitle') }}
                    </p>

                    <!-- Search: a ruled field, not a boxed pill -->
                    <form class="mt-10 max-w-lg" @submit.prevent="search">
                        <div class="flex items-center gap-3 border-b-2 border-foreground/85 pb-3 transition focus-within:border-primary">
                            <Search class="size-5 shrink-0 text-foreground/50" />
                            <input
                                v-model="query"
                                type="text"
                                :placeholder="$t('landing.searchPlaceholder')"
                                class="w-full bg-transparent text-base outline-none placeholder:text-muted-foreground/70"
                            />
                            <button type="submit" class="shrink-0 rounded-sm bg-primary px-5 py-2 text-[13px] font-bold uppercase tracking-wider text-primary-foreground transition hover:bg-foreground">
                                {{ $t('common.search') }}
                            </button>
                        </div>
                        <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-[13px] text-muted-foreground">
                            <Link v-for="name in popularCategories" :key="name" :href="`/jobs?category=${name}`" class="link-underline">
                                {{ name }}
                            </Link>
                        </div>
                    </form>

                    <div class="mt-12 flex flex-wrap items-center gap-x-8 gap-y-3 text-[13px] text-muted-foreground">
                        <span class="inline-flex items-center gap-2"><Star class="size-4 fill-primary text-primary" /> <b class="font-semibold text-foreground">4.8</b> {{ $t('landing.rating') }}</span>
                        <span class="inline-flex items-center gap-2"><BadgeCheck class="size-4 text-primary" /> {{ $t('landing.kycVerified') }}</span>
                        <span class="inline-flex items-center gap-2"><MapPin class="size-4 text-primary" /> {{ stats.cities }}+ {{ $t('landing.citiesPlus') }}</span>
                    </div>
                </div>

                <!-- Full-bleed portrait, cropped by the viewport edge -->
                <div class="relative">
                    <img
                        src="/images/landing/weaver.jpg"
                        alt="Indian handloom weaver at her loom in a Kerala weaving factory"
                        class="h-72 w-full object-cover sm:h-96 lg:h-full lg:min-h-[40rem]"
                    />
                    <div class="absolute bottom-6 left-6 bg-background/95 px-5 py-4 backdrop-blur">
                        <template v-if="stats.verified_workers">
                            <div class="text-[13px] font-semibold">{{ $t('landing.trustKycTitle') }}</div>
                            <div class="mt-1 text-[13px] text-muted-foreground">{{ stats.verified_workers }}+ {{ $t('landing.trustWorkers') }}</div>
                        </template>
                        <!-- Nobody verified yet: say how many there are, not that they are verified -->
                        <template v-else>
                            <div class="text-[13px] font-semibold">{{ stats.workers }}+ {{ $t('landing.trustWorkers') }}</div>
                            <div class="mt-1 text-[13px] text-muted-foreground">{{ stats.cities }}+ {{ $t('landing.citiesPlus') }}</div>
                        </template>
                    </div>
                </div>
            </div>
        </section>

        <!-- Stats: bare numerals on a ruled row -->
        <section class="border-b border-foreground/10">
            <div class="mx-auto grid max-w-[88rem] grid-cols-2 divide-x divide-y divide-foreground/10 px-6 sm:grid-cols-4 sm:divide-y-0 lg:px-10">
                <div
                    v-for="(s, key) in { [$t('landing.activeJobs')]: counters.jobs, [$t('landing.workers')]: counters.workers, [$t('landing.employers')]: counters.employers, [$t('landing.cities')]: counters.cities }"
                    :key="key"
                    class="px-6 py-9 max-sm:odd:pl-0 max-sm:even:border-r-0 max-sm:nth-3:border-b-0 sm:py-11 sm:first:pl-0"
                >
                    <div class="text-[2.75rem] font-bold leading-none tracking-tight sm:text-5xl">{{ s }}<span class="text-primary">+</span></div>
                    <div class="label-rule mt-3 text-muted-foreground">{{ key }}</div>
                </div>
            </div>
        </section>

        <!-- Two doors: full-bleed panels, text over image, no cards -->
        <section class="grid border-b border-foreground/10 md:grid-cols-2">
            <Link href="/worker/register" class="group relative flex min-h-[24rem] items-end overflow-hidden border-b border-foreground/10 md:border-b-0 md:border-r">
                <img src="/images/landing/welder.jpg" alt="Indian carpenter working in a workshop" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition duration-[900ms] group-hover:scale-[1.05]" />
                <div class="absolute inset-0 bg-gradient-to-t from-[#17110c]/90 via-[#17110c]/45 to-transparent"></div>
                <div class="relative w-full p-8 text-background lg:p-12">
                    <div class="label-rule text-background/70">01 / {{ $t('landing.forWorkers') }}</div>
                    <h2 class="display-lg mt-4 max-w-sm text-background">{{ $t('landing.joinFree') }}</h2>
                    <p class="mt-4 max-w-sm text-sm leading-relaxed text-background/80">{{ $t('landing.forWorkersDesc') }}</p>
                    <span class="mt-7 inline-flex items-center gap-2 border-b border-background/50 pb-1 text-sm font-semibold">
                        {{ $t('landing.joinFree') }} <ArrowRight class="size-4 transition group-hover:translate-x-1" />
                    </span>
                </div>
            </Link>
            <Link href="/employer/register" class="group relative flex min-h-[24rem] items-end overflow-hidden">
                <img src="/images/landing/employer.jpg" alt="Karigar at work in a bamboo workshop in Kerala" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition duration-[900ms] group-hover:scale-[1.05]" />
                <div class="absolute inset-0 bg-gradient-to-t from-[#17110c]/90 via-[#17110c]/45 to-transparent"></div>
                <div class="relative w-full p-8 text-background lg:p-12">
                    <div class="label-rule text-background/70">02 / {{ $t('landing.forEmployers') }}</div>
                    <h2 class="display-lg mt-4 max-w-sm text-background">{{ $t('landing.getStarted') }}</h2>
                    <p class="mt-4 max-w-sm text-sm leading-relaxed text-background/80">{{ $t('landing.forEmployersDesc') }}</p>
                    <!-- Admin → Settings → "First job post free" (QA 17 Dec 2026) -->
                    <p v-if="firstPostFree" class="mt-5 flex w-fit items-center gap-2 rounded-sm bg-primary px-3 py-1.5 text-[13px] font-bold text-primary-foreground">
                        <Gift class="size-4" /> {{ $t('landing.firstPostFree') }}
                    </p>
                    <span class="mt-7 inline-flex items-center gap-2 border-b border-background/50 pb-1 text-sm font-semibold">
                        {{ $t('landing.getStarted') }} <ArrowRight class="size-4 transition group-hover:translate-x-1" />
                    </span>
                </div>
            </Link>
        </section>

        <!-- Crafts: an index, not a tile grid -->
        <section id="trades" class="border-b border-foreground/10">
            <div class="mx-auto max-w-[88rem] px-6 py-20 lg:px-10">
                <div class="flex flex-wrap items-end justify-between gap-6 border-b border-foreground/10 pb-8">
                    <div>
                        <div class="label-rule text-primary">03 / {{ $t('landing.popularCategories') }}</div>
                        <h2 class="display-lg mt-4 max-w-xl">Traditional Skills. Timeless Value.</h2>
                    </div>
                    <Link href="/jobs" class="link-underline inline-flex items-center gap-2 pb-1 text-sm font-semibold">
                        {{ $t('common.viewAll') }} <ArrowRight class="size-4" />
                    </Link>
                </div>

                <!-- An index of names, ruled like a contents page: icon, craft,
                     and the arrow only on hover so the column stays quiet. -->
                <div class="mt-10 grid sm:grid-cols-2 sm:gap-x-12 lg:grid-cols-3 lg:gap-x-16">
                    <Link
                        v-for="c in categories"
                        :key="c.name"
                        :href="`/jobs?category=${c.name}`"
                        class="group flex items-center gap-4 border-b border-foreground/10 py-4 transition hover:border-primary/40"
                    >
                        <component :is="c.icon" class="size-5 shrink-0 stroke-[1.4] text-foreground/45 transition group-hover:text-primary" />
                        <span class="text-[12.5px] font-medium tracking-[0.08em] uppercase transition group-hover:text-primary">
                            {{ c.name }}
                        </span>
                        <ArrowUpRight class="ml-auto size-4 shrink-0 text-primary opacity-0 transition group-hover:opacity-100" />
                    </Link>

                    <Link
                        href="/jobs"
                        class="group flex items-center gap-4 border-b border-foreground/10 py-4 transition hover:border-primary/40"
                    >
                        <LayoutGrid class="size-5 shrink-0 stroke-[1.4] text-foreground/45 transition group-hover:text-primary" />
                        <span class="text-[12.5px] font-medium tracking-[0.08em] uppercase transition group-hover:text-primary">
                            View all categories
                        </span>
                        <ArrowUpRight class="ml-auto size-4 shrink-0 text-primary opacity-0 transition group-hover:opacity-100" />
                    </Link>
                </div>
            </div>
        </section>

        <!-- Latest jobs: a listings index with hairline rows -->
        <section id="jobs" class="border-b border-foreground/10">
            <div class="mx-auto max-w-[88rem] px-6 py-20 lg:px-10">
                <div class="flex flex-wrap items-end justify-between gap-6 border-b border-foreground/10 pb-8">
                    <div>
                        <div class="label-rule text-primary">04 / {{ $t('landing.latestJobs') }}</div>
                        <h2 class="display-lg mt-4">Open right now.</h2>
                    </div>
                    <Link href="/jobs" class="link-underline inline-flex items-center gap-2 pb-1 text-sm font-semibold">
                        {{ $t('common.viewAll') }} <ArrowRight class="size-4" />
                    </Link>
                </div>

                <div v-if="latestJobs.length">
                    <Link
                        v-for="job in latestJobs"
                        :key="job.id"
                        :href="`/jobs/${job.id}`"
                        class="group grid grid-cols-1 items-baseline gap-x-6 gap-y-2 border-b border-foreground/10 py-7 transition hover:bg-foreground/[0.03] md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_13rem]"
                    >
                        <div>
                            <h3 class="text-xl font-bold tracking-tight">
                                <span class="link-underline">{{ job.title }}</span>
                            </h3>
                            <p class="mt-1.5 text-[13px] text-muted-foreground">{{ job.employer.company_name ?? job.employer.name }}</p>
                        </div>
                        <div class="inline-flex items-center gap-1.5 text-sm text-muted-foreground">
                            <MapPin class="size-3.5" /> {{ [job.city, job.state].filter(Boolean).join(', ') || $t('jobs.locationNA') }}
                        </div>
                        <div class="text-sm font-semibold">{{ wage(job) }}</div>
                        <div class="flex items-center justify-end gap-4">
                            <span v-if="job.category" class="label-rule hidden min-w-0 truncate text-right text-muted-foreground lg:block">{{ job.category }}</span>
                            <ArrowUpRight class="size-5 shrink-0 text-muted-foreground transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-primary" />
                        </div>
                    </Link>
                </div>

                <div v-else class="border-b border-foreground/10 py-16 text-center text-muted-foreground">
                    {{ $t('landing.noActiveJobs') }} <Link href="/employer/register" class="font-semibold text-primary underline">{{ $t('landing.postOne') }}</Link>.
                </div>
            </div>
        </section>

        <!-- How it works: oversized numerals, no boxes -->
        <section id="how" class="border-b border-foreground/10">
            <div class="mx-auto max-w-[88rem] px-6 py-20 lg:px-10">
                <div class="label-rule text-primary">05 / {{ $t('landing.simple') }}</div>
                <h2 class="display-lg mt-4 max-w-lg">{{ $t('landing.howItWorks') }}</h2>
                <div class="mt-14 grid gap-y-12 md:grid-cols-3 md:gap-x-12">
                    <div v-for="step in steps" :key="step.n" class="border-t border-foreground/15 pt-6">
                        <div class="text-5xl font-bold leading-none tracking-tight text-primary/25">{{ step.n }}</div>
                        <h3 class="mt-5 text-xl font-bold tracking-tight">{{ step.title }}</h3>
                        <p class="mt-3 max-w-xs text-sm leading-relaxed text-muted-foreground">{{ step.desc }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Why us: image band on the left, ruled feature list on the right -->
        <section id="why" class="border-b border-foreground/10">
            <div class="mx-auto grid max-w-[88rem] items-stretch lg:grid-cols-2">
                <div class="relative min-h-[22rem] lg:min-h-full">
                    <img src="/images/landing/artisan.jpg" alt="Idol maker standing beside the giant clay Ganesh he is sculpting" loading="lazy" class="h-full w-full object-cover" />
                </div>
                <div class="px-6 py-16 lg:px-14 lg:py-20">
                    <div class="label-rule text-primary">06 / {{ $t('landing.whyKarigar') }}</div>
                    <h2 class="display-lg mt-4 max-w-md">{{ $t('landing.builtForTrust') }}</h2>
                    <dl class="mt-10">
                        <div v-for="f in features" :key="f.title" class="flex gap-5 border-t border-foreground/10 py-6 last:border-b">
                            <component :is="f.icon" class="mt-0.5 size-5 shrink-0 text-primary" />
                            <div>
                                <dt class="text-base font-bold tracking-tight">{{ f.title }}</dt>
                                <dd class="mt-1.5 text-sm leading-relaxed text-muted-foreground">{{ f.desc }}</dd>
                            </div>
                        </div>
                    </dl>
                </div>
            </div>
        </section>

        <!-- Voices: one ruled row of quotes -->
        <section class="border-b border-foreground/10">
            <div class="mx-auto max-w-[88rem] px-6 py-20 lg:px-10">
                <h2 class="display-lg max-w-2xl">{{ $t('landing.lovedBy') }}</h2>
                <div class="mt-14 grid gap-x-12 gap-y-10 md:grid-cols-3">
                    <figure v-for="t in testimonials" :key="t.name" class="border-t border-foreground/15 pt-6">
                        <div class="flex gap-0.5 text-primary">
                            <Star v-for="n in 5" :key="n" class="size-3.5 fill-primary" />
                        </div>
                        <blockquote class="mt-5 text-lg font-medium leading-snug tracking-tight">“{{ t.quote }}”</blockquote>
                        <figcaption class="mt-6 text-[13px]">
                            <span class="font-semibold">{{ t.name }}</span>
                            <span class="text-muted-foreground"> — {{ t.role }}</span>
                        </figcaption>
                    </figure>
                </div>
            </div>
        </section>

        <!-- Closing: flat ink block, no gradient -->
        <section class="bg-foreground text-background">
            <div class="mx-auto max-w-[88rem] px-6 py-24 lg:px-10">
                <div class="grid gap-10 lg:grid-cols-[1.4fr_1fr] lg:items-end">
                    <h2 class="display-xl max-w-3xl">{{ $t('landing.readyTitle') }}</h2>
                    <div>
                        <p class="max-w-sm text-background/70">{{ $t('landing.readySubtitle') }}</p>
                        <div class="mt-8 flex flex-wrap gap-3">
                            <Link href="/worker/register" class="inline-flex items-center gap-2 rounded-sm bg-primary px-6 py-3.5 text-sm font-bold text-primary-foreground transition hover:bg-background hover:text-foreground">
                                {{ $t('landing.joinAsWorker') }} <ArrowRight class="size-4" />
                            </Link>
                            <Link href="/employer/register" class="rounded-sm border border-background/35 px-6 py-3.5 text-sm font-bold transition hover:bg-background hover:text-foreground">
                                {{ $t('landing.hireWorkers') }}
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="bg-foreground text-background/70">
            <div class="mx-auto grid max-w-[88rem] gap-10 border-t border-background/15 px-6 py-14 sm:grid-cols-2 lg:grid-cols-5 lg:px-10">
                <div class="lg:col-span-2">
                    <div class="text-[18px] text-background">
                        <BrandWordmark tone="plain" />
                    </div>
                    <p class="mt-4 max-w-xs text-sm leading-relaxed">
                        India's skilled-work marketplace — KYC-verified karigars, hyperlocal jobs, in your language.
                    </p>
                    <div class="mt-6 max-w-sm border-t border-background/15 pt-5">
                        <CompanyDetails />
                    </div>
                </div>
                <div>
                    <div class="label-rule text-background/50">Product</div>
                    <div class="mt-4 space-y-2.5 text-sm">
                        <Link href="/jobs" class="block transition hover:text-background">Browse jobs</Link>
                        <Link href="/employer/register" class="block transition hover:text-background">Post a job</Link>
                        <Link href="/pricing" class="block transition hover:text-background">Pricing</Link>
                        <a href="#trades" class="block transition hover:text-background">Crafts</a>
                    </div>
                </div>
                <div>
                    <div class="label-rule text-background/50">Join</div>
                    <div class="mt-4 space-y-2.5 text-sm">
                        <Link href="/worker/register" class="block transition hover:text-background">As a karigar</Link>
                        <Link href="/employer/register" class="block transition hover:text-background">As an employer</Link>
                    </div>
                </div>
                <div>
                    <div class="label-rule text-background/50">Company</div>
                    <div class="mt-4 space-y-2.5 text-sm">
                        <a href="#how" class="block transition hover:text-background">How it works</a>
                        <Link href="/privacy" class="block transition hover:text-background">Privacy policy</Link>
                        <Link href="/delete-account" class="block transition hover:text-background">Delete your account</Link>
                        <Link href="/admin/login" class="block transition hover:text-background">Admin</Link>
                    </div>
                </div>
            </div>
            <div class="mx-auto flex max-w-[88rem] flex-wrap items-center justify-between gap-3 border-t border-background/15 px-6 py-6 text-xs lg:px-10">
                <span>© {{ new Date().getFullYear() }} Super Karigar. All rights reserved.</span>
                <Link href="/privacy" class="transition hover:text-background">Privacy</Link>
                <span class="inline-flex items-center gap-2"><Languages class="size-3.5" /> 8 languages</span>
            </div>
        </footer>
    </div>
</template>
