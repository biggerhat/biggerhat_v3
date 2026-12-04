<script setup lang="ts">
import { ref } from 'vue';

/**
 * Hides card art behind a blur with "Spoiler - tap to show" until it is clicked, when `active` (the card is a Spoiler). Used on browse grids, where
 * someone may scroll past a card they did not mean to see; not on the tracker or the crew builder, where the table has already chosen to play it.
 * The server renders it veiled, so nothing is shown before the page is ready.
 */
defineProps<{ active?: boolean }>();

const revealed = ref(false);
</script>

<template>
    <div class="relative">
        <div :class="active && !revealed ? 'pointer-events-none select-none blur-2xl' : ''" :aria-hidden="active && !revealed ? 'true' : undefined">
            <slot />
        </div>
        <button
            v-if="active && !revealed"
            type="button"
            class="absolute inset-0 flex items-center justify-center rounded-lg bg-black/30 p-3 text-center text-sm font-semibold text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            @click.stop="revealed = true"
        >
            Spoiler<br />tap to show
        </button>
    </div>
</template>
