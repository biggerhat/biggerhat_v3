<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { computed } from 'vue';

/** The Beta / Spoiler flag. Plain Released content gets no badge unless `showReleased` is set (admin screens). */
const props = withDefaults(defineProps<{ status?: string | null; showReleased?: boolean }>(), { status: 'released', showReleased: false });

const label = computed(() => (props.status === 'beta' ? 'Beta' : props.status === 'spoiler' ? 'Spoiler' : props.showReleased ? 'Released' : null));

const tone = computed(() =>
    props.status === 'beta'
        ? 'border-amber-500/60 bg-amber-500/10 text-amber-800 dark:text-amber-300'
        : props.status === 'spoiler'
          ? 'border-violet-500/60 bg-violet-500/10 text-violet-800 dark:text-violet-300'
          : 'border-emerald-500/50 bg-emerald-500/10 text-emerald-800 dark:text-emerald-300',
);
</script>

<template>
    <Badge v-if="label" variant="outline" :class="tone">{{ label }}</Badge>
</template>
