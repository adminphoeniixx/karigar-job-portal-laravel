<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import BrandWordmark from '@/components/BrandWordmark.vue';
import CompanyDetails from '@/components/CompanyDetails.vue';
import PublicNav from '@/components/PublicNav.vue';

/**
 * The terms of use, from the same text the apps show (App\Support\LegalDocuments),
 * so the web and the apps never say different things. Laid out like Privacy.
 */
type Block = { type: 'paragraph' | 'heading'; text: string } | { type: 'list'; items: string[] };

defineProps<{
    document: {
        title: string;
        summary: string;
        updated_label: string;
        intro: string;
        sections: { id: string; title: string; blocks: Block[] }[];
    };
}>();
</script>

<template>
    <Head :title="`${document.title} — Super Karigar`">
        <meta name="description" :content="document.summary" />
    </Head>

    <div class="theme-paper bg-noise min-h-screen bg-background text-foreground antialiased">
        <PublicNav>
            <Link href="/jobs" class="link-underline">{{ $t('nav.browseJobs') }}</Link>
            <Link href="/" class="link-underline">Home</Link>
        </PublicNav>

        <section class="border-b border-foreground/10">
            <div class="mx-auto max-w-[88rem] px-6 py-14 lg:px-10 lg:py-20">
                <div class="flex items-center gap-3 text-primary">
                    <span class="h-px w-10 bg-primary"></span>
                    <span class="label-rule">Legal</span>
                </div>
                <h1 class="mt-6 max-w-3xl text-4xl leading-[1.05] font-semibold tracking-tight lg:text-6xl">{{ document.title }}</h1>
                <p class="mt-6 max-w-2xl text-lg leading-relaxed text-muted-foreground">{{ document.intro }}</p>
                <p class="mt-6 text-sm text-muted-foreground">Last updated {{ document.updated_label }}</p>
            </div>
        </section>

        <div class="mx-auto grid max-w-[88rem] gap-12 px-6 py-14 lg:grid-cols-[16rem_1fr] lg:gap-16 lg:px-10 lg:py-20">
            <aside class="lg:sticky lg:top-24 lg:self-start">
                <div class="label-rule text-muted-foreground">Contents</div>
                <nav class="mt-4 flex flex-col gap-2.5 text-sm">
                    <a v-for="section in document.sections" :key="section.id" :href="`#${section.id}`" class="text-muted-foreground transition hover:text-primary">
                        {{ section.title }}
                    </a>
                </nav>
            </aside>

            <article
                class="max-w-2xl text-[15px] leading-relaxed text-foreground/85 [&_h2]:mt-14 [&_h2]:mb-4 [&_h2]:scroll-mt-24 [&_h2]:text-2xl [&_h2]:font-semibold [&_h2]:tracking-tight [&_h2]:text-foreground [&_h3]:mt-8 [&_h3]:mb-2 [&_h3]:font-semibold [&_h3]:text-foreground [&_li]:mb-1.5 [&_p]:mb-4 [&_ul]:mb-4 [&_ul]:list-disc [&_ul]:pl-5"
            >
                <template v-for="section in document.sections" :key="section.id">
                    <h2 :id="section.id">{{ section.title }}</h2>
                    <template v-for="(block, index) in section.blocks" :key="index">
                        <h3 v-if="block.type === 'heading'">{{ block.text }}</h3>
                        <ul v-else-if="block.type === 'list'">
                            <li v-for="item in block.items" :key="item">{{ item }}</li>
                        </ul>
                        <p v-else>{{ block.text }}</p>
                    </template>
                </template>
            </article>
        </div>

        <footer class="bg-foreground text-background/70">
            <div class="mx-auto flex max-w-[88rem] flex-wrap items-center justify-between gap-4 px-6 py-10 text-sm lg:px-10">
                <div class="text-[18px] text-background"><BrandWordmark tone="plain" /></div>
                <div class="flex flex-wrap gap-6">
                    <Link href="/" class="transition hover:text-background">Home</Link>
                    <Link href="/jobs" class="transition hover:text-background">{{ $t('nav.browseJobs') }}</Link>
                    <Link href="/help" class="transition hover:text-background">Help</Link>
                    <Link href="/privacy" class="transition hover:text-background">Privacy</Link>
                    <Link href="/terms" class="text-background">Terms</Link>
                </div>
            </div>
            <div class="mx-auto max-w-[88rem] border-t border-background/15 px-6 py-6 lg:px-10">
                <CompanyDetails variant="line" />
            </div>
        </footer>
    </div>
</template>
