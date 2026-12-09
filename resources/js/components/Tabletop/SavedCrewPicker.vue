<script setup lang="ts">
import { Button } from '@/components/ui/button';
import type { CharacterOption } from '@/components/Tabletop/CharacterPicker.vue';
import { onMounted, ref } from 'vue';

/** Lists the signed-in player's saved crews (Crew Builder) and hands the cards of the chosen one to the table. */
interface SavedCrew {
    id: number;
    name: string;
    faction: string;
    master: string | null;
    size: number | null;
    models: number;
}

const props = defineProps<{ url: string }>();
const emit = defineEmits<{ add: [characters: CharacterOption[], name: string] }>();

const crews = ref<SavedCrew[]>([]);
const loading = ref(true);
const failed = ref(false);
/** The crew being fetched, so a second tap does not add it twice. */
const busy = ref<number | null>(null);
const message = ref('');

onMounted(async () => {
    try {
        const res = await fetch(props.url, { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(String(res.status));
        crews.value = (await res.json()).crews ?? [];
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
});

async function pick(crew: SavedCrew) {
    if (busy.value !== null) return;
    busy.value = crew.id;
    message.value = '';
    try {
        const res = await fetch(`${props.url}/${crew.id}`, { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(String(res.status));
        const body = await res.json();
        if (!body.characters?.length) {
            message.value = `${crew.name} has no cards to put on the table.`;
            return;
        }
        emit('add', body.characters, body.name);
        if (body.skipped) message.value = `${body.skipped} custom model${body.skipped === 1 ? '' : 's'} left off: they have no card.`;
    } catch {
        message.value = 'That crew could not be loaded. Try again.';
    } finally {
        busy.value = null;
    }
}
</script>

<template>
    <section class="min-w-0 space-y-2 border-t pt-3" data-testid="saved-crews">
        <h3 class="text-sm font-medium">From a saved crew</h3>
        <p v-if="loading" class="text-xs text-muted-foreground">Loading your crews…</p>
        <p v-else-if="failed" class="text-xs text-destructive">Your crews could not be loaded.</p>
        <p v-else-if="!crews.length" class="text-xs text-muted-foreground">
            You have no saved crews yet. Build one in the Crew Builder and it shows up here.
        </p>
        <ul v-else class="max-h-[26dvh] space-y-1 overflow-y-auto" data-testid="saved-crew-list">
            <li v-for="c in crews" :key="c.id" class="flex items-center gap-2 rounded-md border px-2 py-1.5 text-sm">
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-medium">{{ c.name }}</span>
                    <span class="block truncate text-xs text-muted-foreground"
                        >{{ c.faction }} · {{ c.master ?? 'No master' }} · {{ c.models }} models</span
                    >
                </span>
                <Button size="sm" variant="outline" :disabled="busy !== null" data-testid="saved-crew-add" @click="pick(c)">
                    {{ busy === c.id ? 'Adding…' : 'Add crew' }}
                </Button>
            </li>
        </ul>
        <p v-if="message" class="text-xs text-muted-foreground" role="status" data-testid="saved-crew-note">{{ message }}</p>
    </section>
</template>
