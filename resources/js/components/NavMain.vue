<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { nextTick, onMounted, useTemplateRef, watch } from 'vue';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

defineProps<{
    items: NavItem[];
}>();

const { isCurrentUrl } = useCurrentUrl();

// The admin menu is longer than a laptop screen: bring the page you are on into view.
const list = useTemplateRef<HTMLElement>('list');
const page = usePage();

const showCurrent = async () => {
    await nextTick();
    const item = list.value?.querySelector<HTMLElement>('[data-active="true"]');
    const box = list.value?.closest<HTMLElement>('[data-sidebar="content"]');
    if (!item || !box) return;

    const itemRect = item.getBoundingClientRect();
    const boxRect = box.getBoundingClientRect();
    if (itemRect.top < boxRect.top || itemRect.bottom > boxRect.bottom) {
        box.scrollTop += itemRect.top - boxRect.top - (boxRect.height - itemRect.height) / 2;
    }
};

onMounted(showCurrent);
watch(() => page.url, showCurrent);
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>Menu</SidebarGroupLabel>
        <div ref="list">
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrentUrl(item.href)"
                    :tooltip="item.title"
                    class="data-[active=true]:!bg-primary data-[active=true]:!text-primary-foreground data-[active=true]:font-medium data-[active=true]:shadow-sm"
                >
                    <Link :href="item.href">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                        <span
                            v-if="item.badge"
                            class="ml-auto inline-flex min-w-5 items-center justify-center rounded-full bg-rose-500 px-1.5 py-0.5 text-[10px] font-bold text-white group-data-[collapsible=icon]:hidden"
                        >
                            {{ item.badge > 99 ? '99+' : item.badge }}
                        </span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
        </div>
    </SidebarGroup>
</template>
