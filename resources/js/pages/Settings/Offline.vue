<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import { Button } from '@/components/ui/button';
import { saveImagesForOffline } from '@/lib/precacheImages';
import { IMAGE_CACHE } from '@/lib/imageCache';
import { Head } from '@inertiajs/vue3';
import { Check, CloudDownload, Loader2, Trash2 } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

interface Crew {
    id: number;
    name: string;
    faction: string | null;
    updated_at: string;
}
interface GameRow {
    uuid: string;
    status: string;
    updated_at: string;
    versus: string;
}

type Saved = { saved: number; at: string };
/** One crew or game: what was saved for it on this device, and what is going on now. */
type Entry = { saved: Saved | null; busy: boolean; progress: string; error: string };

const entries = ref<Record<string, Entry>>({});
const supported = ref(true);
const usage = ref<string>('');

const keyOf = (kind: 'crew' | 'game', id: string | number) => `${kind}:${id}`;
const storageKey = (key: string) => `offline-saved:${key}`;
const entry = (key: string): Entry => (entries.value[key] ??= { saved: null, busy: false, progress: '', error: '' });

function readSaved(key: string): Saved | null {
    try {
        return JSON.parse(localStorage.getItem(storageKey(key)) ?? 'null');
    } catch {
        return null;
    }
}

async function measure() {
    try {
        const cache = await caches.open(IMAGE_CACHE);
        const count = (await cache.keys()).length;
        const bytes = (await navigator.storage?.estimate?.())?.usage;
        usage.value = `${count} card images on this device${bytes ? `, about ${Math.round(bytes / 1_048_576)} MB of storage in use` : ''}.`;
    } catch {
        usage.value = '';
    }
}

onMounted(() => {
    supported.value = 'serviceWorker' in navigator && 'caches' in window;
    if (supported.value) void measure();
});

const props = defineProps<{ crews: Crew[]; games: GameRow[] }>();

const busyAny = computed(() => Object.values(entries.value).some((e) => e.busy));

async function save(kind: 'crew' | 'game', id: string | number) {
    const key = keyOf(kind, id);
    const e = entry(key);
    if (e.busy) return;
    e.busy = true;
    e.error = '';
    e.progress = 'Finding the cards…';
    try {
        const res = await fetch(route('offline.cards', kind === 'crew' ? { crew: id } : { game: id }), { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(String(res.status));
        const { paths } = (await res.json()) as { paths: string[] };
        const r = await saveImagesForOffline(paths, (done, total) => (e.progress = `Saving ${done}/${total}`));
        if (!r.total) e.error = 'There are no cards to save yet.';
        else if (r.failed) e.error = `${r.saved} of ${r.total} saved. Check your connection and try again.`;
        if (r.saved) {
            e.saved = { saved: r.saved, at: new Date().toISOString() };
            try {
                localStorage.setItem(storageKey(key), JSON.stringify(e.saved));
            } catch {
                // still saved, just not remembered
            }
        }
    } catch {
        e.error = 'That could not be saved. Check your connection and try again.';
    } finally {
        e.busy = false;
        e.progress = '';
        void measure();
    }
}

/** Reads what each row saved before, once the page is up (storage is not there while the page is built on the server). */
onMounted(() => {
    for (const c of props.crews) entry(keyOf('crew', c.id)).saved = readSaved(keyOf('crew', c.id));
    for (const g of props.games) entry(keyOf('game', g.uuid)).saved = readSaved(keyOf('game', g.uuid));
});

async function saveAll() {
    for (const g of props.games) await save('game', g.uuid);
    for (const c of props.crews) await save('crew', c.id);
}

async function clearAll() {
    await caches.delete(IMAGE_CACHE);
    for (const key of Object.keys(entries.value)) {
        try {
            localStorage.removeItem(storageKey(key));
        } catch {
            // ignore
        }
        entries.value[key].saved = null;
    }
    void measure();
}

const day = (iso: string) => new Date(iso).toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
</script>

<template>
    <Head title="Offline cards" />

    <div class="container mx-auto mt-6 max-w-2xl px-4 pb-12">
        <div class="space-y-8">
            <section class="space-y-3">
                <HeadingSmall
                    as="h1"
                    title="Offline cards"
                    description="Keep the card images of your crews and games on this device, so they still show with no signal. Do this while you are online, and again after a crew's cards change."
                />
                <p v-if="!supported" class="text-sm text-muted-foreground" data-testid="offline-unsupported">
                    This browser cannot keep files for offline use. Install BiggerHat from its menu, or try another browser.
                </p>
                <template v-else>
                    <p class="text-xs text-muted-foreground" data-testid="offline-usage">{{ usage }}</p>
                    <div class="flex flex-wrap gap-2">
                        <Button size="sm" :disabled="busyAny || (!crews.length && !games.length)" data-testid="offline-save-all" @click="saveAll">
                            <CloudDownload class="mr-1.5 size-4" />Save everything below
                        </Button>
                        <Button size="sm" variant="outline" :disabled="busyAny" data-testid="offline-clear" @click="clearAll">
                            <Trash2 class="mr-1.5 size-4" />Remove saved cards
                        </Button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Only the card images are kept. Pages still need a connection to open, and the cards of anything you open are also kept in the
                        background.
                    </p>
                </template>
            </section>

            <template v-if="supported">
                <section class="space-y-2">
                    <HeadingSmall title="Games in progress" description="Both crews, and what they summon or can take." />
                    <p v-if="!games.length" class="text-sm text-muted-foreground">No games in progress.</p>
                    <ul v-else class="divide-y rounded-md border" data-testid="offline-games">
                        <li v-for="g in games" :key="g.uuid" class="flex flex-wrap items-center gap-2 px-3 py-2">
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">{{ g.versus }}</div>
                                <div class="text-xs text-muted-foreground" role="status">
                                    <template v-if="entry(keyOf('game', g.uuid)).error">{{ entry(keyOf('game', g.uuid)).error }}</template>
                                    <template v-else-if="entry(keyOf('game', g.uuid)).busy">{{ entry(keyOf('game', g.uuid)).progress }}</template>
                                    <template v-else-if="entry(keyOf('game', g.uuid)).saved"
                                        >{{ entry(keyOf('game', g.uuid)).saved!.saved }} cards saved
                                        {{ day(entry(keyOf('game', g.uuid)).saved!.at) }}</template
                                    >
                                    <template v-else>Not saved</template>
                                </div>
                            </div>
                            <Button
                                size="sm"
                                variant="outline"
                                :disabled="entry(keyOf('game', g.uuid)).busy"
                                :data-testid="`offline-save-game-${g.uuid}`"
                                @click="save('game', g.uuid)"
                            >
                                <Loader2 v-if="entry(keyOf('game', g.uuid)).busy" class="mr-1.5 size-4 animate-spin" />
                                <Check
                                    v-else-if="entry(keyOf('game', g.uuid)).saved && !entry(keyOf('game', g.uuid)).error"
                                    class="mr-1.5 size-4 text-green-600"
                                />
                                <CloudDownload v-else class="mr-1.5 size-4" />
                                {{ entry(keyOf('game', g.uuid)).saved ? 'Refresh' : 'Save' }}
                            </Button>
                        </li>
                    </ul>
                </section>

                <section class="space-y-2">
                    <HeadingSmall title="My crews" description="The models, the crew upgrades, and what the crew summons or can take." />
                    <p v-if="!crews.length" class="text-sm text-muted-foreground">You have no saved crews yet. Build one in the Crew Builder.</p>
                    <ul v-else class="divide-y rounded-md border" data-testid="offline-crews">
                        <li v-for="c in crews" :key="c.id" class="flex flex-wrap items-center gap-2 px-3 py-2">
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">{{ c.name }}</div>
                                <div class="text-xs text-muted-foreground" role="status">
                                    <template v-if="entry(keyOf('crew', c.id)).error">{{ entry(keyOf('crew', c.id)).error }}</template>
                                    <template v-else-if="entry(keyOf('crew', c.id)).busy">{{ entry(keyOf('crew', c.id)).progress }}</template>
                                    <template v-else-if="entry(keyOf('crew', c.id)).saved"
                                        >{{ entry(keyOf('crew', c.id)).saved!.saved }} cards saved
                                        {{ day(entry(keyOf('crew', c.id)).saved!.at) }}</template
                                    >
                                    <template v-else>Not saved</template>
                                </div>
                            </div>
                            <Button
                                size="sm"
                                variant="outline"
                                :disabled="entry(keyOf('crew', c.id)).busy"
                                :data-testid="`offline-save-crew-${c.id}`"
                                @click="save('crew', c.id)"
                            >
                                <Loader2 v-if="entry(keyOf('crew', c.id)).busy" class="mr-1.5 size-4 animate-spin" />
                                <Check
                                    v-else-if="entry(keyOf('crew', c.id)).saved && !entry(keyOf('crew', c.id)).error"
                                    class="mr-1.5 size-4 text-green-600"
                                />
                                <CloudDownload v-else class="mr-1.5 size-4" />
                                {{ entry(keyOf('crew', c.id)).saved ? 'Refresh' : 'Save' }}
                            </Button>
                        </li>
                    </ul>
                </section>
            </template>
        </div>
    </div>
</template>
