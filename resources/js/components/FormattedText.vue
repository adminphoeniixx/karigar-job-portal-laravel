<script setup lang="ts">
import { computed } from 'vue';
import { parseFormattedText } from '@/lib/formattedText';

// A job's description or note with its **bold** and bullet points.
const props = defineProps<{ text: string | null | undefined }>();

const blocks = computed(() => parseFormattedText(props.text));
</script>

<template>
    <div class="space-y-2 break-words">
        <template v-for="(block, b) in blocks" :key="b">
            <ul v-if="block.type === 'list'" class="list-disc space-y-0.5 pl-5">
                <li v-for="(item, i) in block.items" :key="i">
                    <template v-for="(part, p) in item" :key="p"><strong v-if="part.bold" class="font-semibold text-foreground">{{ part.text }}</strong><template v-else>{{ part.text }}</template></template>
                </li>
            </ul>
            <p v-else>
                <template v-for="(line, l) in block.lines" :key="l"
                    ><br v-if="l > 0" /><template v-for="(part, p) in line" :key="p"><strong v-if="part.bold" class="font-semibold text-foreground">{{ part.text }}</strong><template v-else>{{ part.text }}</template></template></template
                >
            </p>
        </template>
    </div>
</template>
