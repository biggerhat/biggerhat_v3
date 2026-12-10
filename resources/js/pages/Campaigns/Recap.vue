<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageBanner from '@/components/PageBanner.vue';
import SeoHead from '@/components/SeoHead.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useConfirm } from '@/composables/useConfirm';
import { Link, router } from '@inertiajs/vue3';
import { ScrollText, Trash2 } from 'lucide-vue-next';

interface Standing {
    id: number;
    share_code: string;
    name: string;
    player: string | null;
    rank: number;
    wins: number;
    losses: number;
    ties: number;
    games: number;
    tp: number;
    diff: number;
    vp: number;
    scrip: number;
}

interface RecapGame {
    id: number;
    crew_a: string | null;
    crew_a_code: string | null;
    crew_b: string;
    crew_b_code: string | null;
    played_at: string | null;
    can_delete: boolean;
    vp_a: number;
    vp_b: number;
    winner: string | null;
    withdrew: string | null;
    stories: { crew: string | null; text: string }[];
    injuries: { crew: string | null; model: string; injury: string }[];
}

const props = defineProps<{
    campaign: { id: number; name: string; status: string; current_week: number; length_weeks: number };
    standings: Standing[];
    weeks: { week: number; games: RecapGame[] }[];
}>();

const confirm = useConfirm();

const arsenalUrl = (code: string) => route('campaigns.crews.arsenal.show', [props.campaign.id, code]);
const playedOn = (iso: string | null) =>
    iso ? new Date(iso).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : null;

const deleteGame = async (g: RecapGame) => {
    const label = `${g.crew_a} ${g.vp_a} – ${g.vp_b} ${g.crew_b}`;
    const ok = await confirm({
        title: 'Delete this game?',
        message: `${label} is removed from the Recap, and the scrip it paid and the win it counted are taken back. Injuries, equipment and advancements it already gave stay; fix those on the Arsenal sheet.`,
        confirmLabel: 'Delete game',
        destructive: true,
    });
    if (!ok) return;
    router.delete(route('campaigns.recap.games.destroy', [props.campaign.id, g.id]), { preserveScroll: true });
};
</script>

<template>
    <SeoHead :title="`${campaign.name} — Recap`" description="Campaign standings and results by week." />
    <PageBanner :title="`${campaign.name} — Recap`">
        <template #subtitle>
            <div class="flex flex-wrap items-center gap-3 px-2">
                <span class="text-sm text-muted-foreground">Week {{ campaign.current_week }} of {{ campaign.length_weeks }}</span>
                <Link :href="route('campaigns.show', campaign.id)">
                    <Button variant="ghost" size="sm" class="h-7 text-xs">Back to campaign</Button>
                </Link>
            </div>
        </template>
    </PageBanner>

    <div class="container mx-auto mt-6 space-y-6 pb-10 sm:px-4 lg:px-6">
        <Card>
            <CardHeader><CardTitle class="text-lg">Standings</CardTitle></CardHeader>
            <CardContent class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wide text-muted-foreground">
                            <th scope="col" class="py-1 pr-3 font-medium">#</th>
                            <th scope="col" class="py-1 pr-3 font-medium">Crew</th>
                            <th scope="col" class="py-1 pr-3 text-right font-medium" title="Wins, losses and ties">W-L-T</th>
                            <th scope="col" class="py-1 pr-3 text-right font-medium" title="Tournament points: 3 for a win, 1 for a tie">TP</th>
                            <th scope="col" class="py-1 pr-3 text-right font-medium" title="Victory points scored minus victory points conceded">
                                Diff
                            </th>
                            <th scope="col" class="py-1 pr-3 text-right font-medium" title="Victory points scored">VP</th>
                            <th scope="col" class="py-1 text-right font-medium">Scrip</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in standings" :key="row.id" class="border-t">
                            <td class="py-2 pr-3 text-muted-foreground">{{ row.rank }}</td>
                            <td class="py-2 pr-3">
                                <Link :href="arsenalUrl(row.share_code)" class="font-medium hover:underline">{{ row.name }}</Link>
                                <div v-if="row.player" class="text-xs text-muted-foreground">{{ row.player }}</div>
                            </td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ row.wins }}-{{ row.losses }}-{{ row.ties }}</td>
                            <td class="py-2 pr-3 text-right font-semibold tabular-nums">{{ row.tp }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ row.diff > 0 ? `+${row.diff}` : row.diff }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ row.vp }}</td>
                            <td class="py-2 text-right tabular-nums">{{ row.scrip }}</td>
                        </tr>
                    </tbody>
                </table>
                <p class="mt-2 text-xs text-muted-foreground">
                    Scored like a tournament: 3 points for a win, 1 for a tie, 0 for a loss; ties in points go to the better Diff (VP scored minus VP
                    conceded), then to more VP. Crews level on all three share a place.
                </p>
            </CardContent>
        </Card>

        <EmptyState
            v-if="weeks.length === 0"
            :icon="ScrollText"
            title="No games yet"
            description="Results appear here as soon as games are played."
        />

        <section v-for="w in [...weeks].reverse()" :key="w.week" class="space-y-2">
            <h2 class="px-1 text-lg font-semibold">Week {{ w.week }}</h2>
            <div class="grid gap-2 md:grid-cols-2">
                <div v-for="g in w.games" :key="g.id" class="rounded-lg border bg-card px-3 py-2.5">
                    <div class="flex items-center justify-between gap-2 text-sm">
                        <Link
                            v-if="g.crew_a_code"
                            :href="arsenalUrl(g.crew_a_code)"
                            :class="g.winner === g.crew_a ? 'font-semibold' : ''"
                            class="hover:underline"
                            >{{ g.crew_a }}</Link
                        >
                        <span v-else :class="g.winner === g.crew_a ? 'font-semibold' : ''">{{ g.crew_a }}</span>
                        <span class="tabular-nums text-muted-foreground">{{ g.vp_a }} – {{ g.vp_b }}</span>
                        <Link
                            v-if="g.crew_b_code"
                            :href="arsenalUrl(g.crew_b_code)"
                            :class="g.winner === g.crew_b ? 'font-semibold' : ''"
                            class="text-right hover:underline"
                            >{{ g.crew_b }}</Link
                        >
                        <span v-else :class="g.winner === g.crew_b ? 'font-semibold' : ''" class="text-right">{{ g.crew_b }}</span>
                    </div>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5 text-2xs">
                        <span v-if="playedOn(g.played_at)" class="text-muted-foreground">{{ playedOn(g.played_at) }}</span>
                        <Badge v-if="g.winner" variant="secondary">{{ g.winner }} won</Badge>
                        <Badge v-else variant="outline">No winner recorded</Badge>
                        <Badge v-if="g.withdrew" variant="outline">{{ g.withdrew }} withdrew</Badge>
                        <Button
                            v-if="g.can_delete"
                            variant="ghost"
                            size="icon"
                            class="ml-auto size-6 text-muted-foreground hover:text-destructive"
                            aria-label="Delete this game"
                            @click="deleteGame(g)"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </div>
                    <ul v-if="g.injuries.length" class="mt-2 space-y-0.5 text-xs text-muted-foreground">
                        <li v-for="(inj, i) in g.injuries" :key="i">
                            <span class="text-foreground">{{ inj.model }}</span> ({{ inj.crew }}) — {{ inj.injury }}
                        </li>
                    </ul>
                    <div v-for="(story, i) in g.stories" :key="'s' + i" class="mt-2 border-l-2 pl-3 text-sm">
                        <p class="whitespace-pre-line">{{ story.text }}</p>
                        <p class="text-2xs text-muted-foreground">— {{ story.crew }}</p>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
