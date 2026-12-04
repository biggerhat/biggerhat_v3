<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { saveImagesForOffline } from '@/lib/precacheImages';
import { CloudDownload, Check, Loader2 } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

/**
 * "Save for offline": keeps every card image of a crew or a game on this device, so they show with no signal. It asks for the images
 * (the service worker stores them) and then reports what is really kept. What was saved, and when, is remembered per crew or game on this
 * device. `paths` is read when the button is pressed, so it always reflects what is on the screen.
 */
const props = defineProps<{
    /** The image paths (as stored, e.g. `characters/1/…png` or `…png?v=date`) to keep. */
    paths: () => (string | null | undefined)[];
    /** Which crew or game this is, to remember when it was saved. */
    storageKey: string;
    size?: 'sm' | 'default';
}>();

const KEY = computed(() => `offline-saved:${props.storageKey}`);
type Saved = { saved: number; at: string };
const last = ref<Saved | null>(null);
const busy = ref(false);
const progress = ref({ done: 0, total: 0 });
const error = ref('');
const supported = ref(true);

onMounted(() => {
    supported.value = 'serviceWorker' in navigator && 'caches' in window;
    try {
        last.value = JSON.parse(localStorage.getItem(KEY.value) ?? 'null');
    } catch {
        last.value = null;
    }
});

async function save() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    progress.value = { done: 0, total: 0 };
    try {
        const r = await saveImagesForOffline(props.paths(), (done: number, total: number) => (progress.value = { done, total }));
        if (!r.total) {
            error.value = 'There are no cards to save yet.';
        } else if (r.failed) {
            error.value = `${r.saved} of ${r.total} saved. ${r.failed} could not be: check your connection and try again.`;
        }
        if (r.saved) {
            last.value = { saved: r.saved, at: new Date().toISOString() };
            try {
                localStorage.setItem(KEY.value, JSON.stringify(last.value));
            } catch {
                // storage blocked: it is still saved, just not remembered
            }
        }
    } catch {
        error.value = 'Saving for offline is not available in this browser.';
    } finally {
        busy.value = false;
    }
}

const savedOn = computed(() => (last.value ? new Date(last.value.at).toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) : ''));
</script>

<template>
    <span v-if="supported" class="inline-flex flex-wrap items-center gap-x-2 gap-y-1" data-testid="offline-save">
        <Button variant="ghost" :size="size ?? 'sm'" class="h-7 gap-1 text-xs" :disabled="busy" data-testid="offline-save-button" @click="save">
            <Loader2 v-if="busy" class="size-3.5 animate-spin" />
            <Check v-else-if="last && !error" class="size-3.5 text-green-600 dark:text-green-400" />
            <CloudDownload v-else class="size-3.5" />
            <template v-if="busy">Saving {{ progress.done }}/{{ progress.total || '…' }}</template>
            <template v-else-if="last && !error">Saved offline</template>
            <template v-else>Save for offline</template>
        </Button>
        <span v-if="error" class="text-xs text-destructive" role="status" data-testid="offline-save-note">{{ error }}</span>
        <span v-else-if="last && !busy" class="text-xs text-muted-foreground" role="status" data-testid="offline-save-note">
            {{ last.saved }} cards on this device ({{ savedOn }}). Press again to refresh.
        </span>
    </span>
</template>
