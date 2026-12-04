<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronDown, Clock, Mail, MessageCircle, Phone } from '@lucide/vue';
import { ref } from 'vue';
import BrandWordmark from '@/components/BrandWordmark.vue';
import PublicNav from '@/components/PublicNav.vue';

/**
 * Help & Support: the contact channels and FAQs the apps show
 * (App\Support\HelpCentre), for the signed-in user's side. The web had none.
 */
const props = defineProps<{
    channels: { email?: string; whatsapp?: string; phone?: string; hours?: string };
    faqs: { id: string; audience: string; question: string; answer: string }[];
}>();

const open = ref<string | null>(props.faqs[0]?.id ?? null);
const toggle = (id: string) => (open.value = open.value === id ? null : id);
const whatsappLink = (number: string) => `https://wa.me/${number.replace(/\D/g, '')}`;
</script>

<template>
    <Head :title="$t('help.title')" />

    <div class="theme-paper bg-noise min-h-screen bg-background text-foreground antialiased">
        <PublicNav>
            <Link href="/jobs" class="link-underline">{{ $t('nav.browseJobs') }}</Link>
            <Link href="/dashboard" class="link-underline">{{ $t('nav.dashboard') }}</Link>
        </PublicNav>

        <section class="border-b border-foreground/10">
            <div class="mx-auto max-w-4xl px-6 py-12 lg:py-16">
                <h1 class="text-4xl font-semibold tracking-tight lg:text-5xl">{{ $t('help.title') }}</h1>
                <p class="mt-4 text-lg text-muted-foreground">{{ $t('help.subtitle') }}</p>

                <div class="mt-8 grid gap-3 sm:grid-cols-2">
                    <a v-if="channels.whatsapp" :href="whatsappLink(channels.whatsapp)" target="_blank" rel="noopener" class="flex items-center gap-3 border border-foreground/15 p-4 transition hover:border-primary">
                        <MessageCircle class="size-5 text-primary" /> <span><b>WhatsApp</b><br /><span class="text-sm text-muted-foreground">{{ channels.whatsapp }}</span></span>
                    </a>
                    <a v-if="channels.phone" :href="`tel:${channels.phone}`" class="flex items-center gap-3 border border-foreground/15 p-4 transition hover:border-primary">
                        <Phone class="size-5 text-primary" /> <span><b>{{ $t('help.call') }}</b><br /><span class="text-sm text-muted-foreground">{{ channels.phone }}</span></span>
                    </a>
                    <a v-if="channels.email" :href="`mailto:${channels.email}`" class="flex items-center gap-3 border border-foreground/15 p-4 transition hover:border-primary">
                        <Mail class="size-5 text-primary" /> <span><b>{{ $t('help.email') }}</b><br /><span class="text-sm text-muted-foreground">{{ channels.email }}</span></span>
                    </a>
                    <div v-if="channels.hours" class="flex items-center gap-3 border border-foreground/15 p-4">
                        <Clock class="size-5 text-primary" /> <span><b>{{ $t('help.hours') }}</b><br /><span class="text-sm text-muted-foreground">{{ channels.hours }}</span></span>
                    </div>
                </div>
            </div>
        </section>

        <section class="mx-auto max-w-4xl px-6 py-12">
            <h2 class="text-2xl font-semibold tracking-tight">{{ $t('help.faqs') }}</h2>
            <div class="mt-6 divide-y divide-foreground/10 border-y border-foreground/10">
                <div v-for="faq in faqs" :key="faq.id">
                    <button class="flex w-full items-center justify-between gap-4 py-4 text-left font-medium" @click="toggle(faq.id)">
                        {{ faq.question }}
                        <ChevronDown class="size-4 shrink-0 transition-transform" :class="open === faq.id && 'rotate-180'" />
                    </button>
                    <p v-if="open === faq.id" class="pb-4 text-[15px] leading-relaxed text-muted-foreground">{{ faq.answer }}</p>
                </div>
            </div>
        </section>

        <footer class="bg-foreground text-background/70">
            <div class="mx-auto flex max-w-[88rem] flex-wrap items-center justify-between gap-4 px-6 py-10 text-sm lg:px-10">
                <div class="text-[18px] text-background"><BrandWordmark tone="plain" /></div>
                <div class="flex flex-wrap gap-6">
                    <Link href="/" class="transition hover:text-background">Home</Link>
                    <Link href="/privacy" class="transition hover:text-background">Privacy</Link>
                    <Link href="/terms" class="transition hover:text-background">Terms</Link>
                </div>
            </div>
        </footer>
    </div>
</template>
