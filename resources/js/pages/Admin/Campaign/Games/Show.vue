<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageBanner from '@/components/PageBanner.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Swords, Trash2 } from 'lucide-vue-next';

interface AdminGame {
    id: number;
    week: number;
    status: string;
    crew_a: string | null;
    crew_b: string;
    vp_a: number;
    vp_b: number;
    winner: string | null;
    played_at: string | null;
    game_uuid: string | null;
    scrip_paid: number;
    counted: boolean;
    results: { crew: string | null; result: 'win' | 'tie' | 'loss' }[];
}

const props = defineProps<{
    campaign: { id: number; name: string; status: string; current_week: number; length_weeks: number };
    players: { user_id: number; name: string; role: string; crews: string[]; games: AdminGame[] }[];
    unassigned: AdminGame[];
}>();

const confirm = useConfirm();
const playedOn = (iso: string | null) =>
    iso ? new Date(iso).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : null;
const resultLabel = { win: 'Win', tie: 'Tie', loss: 'Loss' } as const;
const label = (g: AdminGame) => `${g.crew_a} ${g.vp_a} – ${g.vp_b} ${g.crew_b}`;

async function remove(g: AdminGame) {
    const ok = await confirm({
        title: 'Remove this game from the campaign?',
        message: `${label(g)} (week ${g.week}) is removed for every player in it. The scrip it paid (${g.scrip_paid}) and the win it counted are taken back. Injuries, equipment and advancements it already gave stay; fix those on the Arsenal sheet.`,
        confirmLabel: 'Remove game',
        destructive: true,
    });
    if (!ok) return;
    router.delete(route('admin.campaign.games.destroy', [props.campaign.id, g.id]), { preserveScroll: true });
}
</script>

<template>
    <Head :title="`${campaign.name} — Campaign games`" />
    <PageBanner :title="campaign.name">
        <template #subtitle>
            <div class="flex flex-wrap items-center gap-3 p-2 text-sm text-muted-foreground">
                <Button as-child variant="outline" size="sm">
                    <Link :href="route('admin.campaign.games.index')"><ArrowLeft class="mr-1 size-4" />All campaigns</Link>
                </Button>
                <span class="capitalize">{{ campaign.status }}, week {{ campaign.current_week }} of {{ campaign.length_weeks }}</span>
            </div>
        </template>
    </PageBanner>

    <div class="container mx-auto space-y-6 px-4 pb-10 sm:px-6">
        <p class="text-sm text-muted-foreground">A game appears under each player in it. Removing a game removes it for both of them.</p>

        <section v-for="p in players" :key="p.user_id" class="space-y-2" :data-testid="`player-${p.user_id}`">
            <h2 class="flex flex-wrap items-center gap-2 text-lg font-semibold">
                {{ p.name }}
                <Badge variant="outline" class="capitalize">{{ p.role }}</Badge>
                <span v-if="p.crews.length" class="text-sm font-normal text-muted-foreground">{{ p.crews.join(', ') }}</span>
            </h2>
            <EmptyState
                v-if="p.games.length === 0"
                :icon="Swords"
                title="No games"
                description="This player has not played a game in the campaign."
            />
            <ul v-else class="divide-y rounded-md border">
                <li v-for="g in p.games" :key="g.id" class="flex flex-wrap items-center gap-3 px-3 py-2 text-sm" data-testid="campaign-game">
                    <span class="w-16 shrink-0 text-muted-foreground">Week {{ g.week }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="font-medium">{{ label(g) }}</span>
                        <span class="block text-xs text-muted-foreground">
                            <template v-if="g.winner">Won by {{ g.winner }}. </template><template v-else>No winner recorded. </template>
                            <span data-testid="game-results"
                                ><template v-for="(r, i) in g.results" :key="i"
                                    >{{ i ? ' · ' : '' }}{{ r.crew }}: {{ resultLabel[r.result] }}</template
                                >. </span
                            ><template v-if="!g.counted">Not counted in the standings (still in setup). </template>
                            <template v-if="playedOn(g.played_at)">{{ playedOn(g.played_at) }}. </template>
                            <span class="capitalize">{{ g.status }}</span>.
                        </span>
                    </span>
                    <Button variant="destructive" size="sm" class="max-sm:min-h-11" data-testid="remove-game" @click="remove(g)">
                        <Trash2 class="mr-1 size-4" />Remove
                    </Button>
                </li>
            </ul>
        </section>

        <section v-if="unassigned.length" class="space-y-2">
            <h2 class="text-lg font-semibold">Games with no crew left in the campaign</h2>
            <ul class="divide-y rounded-md border">
                <li v-for="g in unassigned" :key="g.id" class="flex flex-wrap items-center gap-3 px-3 py-2 text-sm" data-testid="campaign-game">
                    <span class="w-16 shrink-0 text-muted-foreground">Week {{ g.week }}</span>
                    <span class="min-w-0 flex-1 font-medium">{{ label(g) }}</span>
                    <Button variant="destructive" size="sm" class="max-sm:min-h-11" data-testid="remove-game" @click="remove(g)">
                        <Trash2 class="mr-1 size-4" />Remove
                    </Button>
                </li>
            </ul>
        </section>
    </div>
</template>
