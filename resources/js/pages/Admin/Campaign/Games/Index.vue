<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import InertiaPagination from '@/components/InertiaPagination.vue';
import PageBanner from '@/components/PageBanner.vue';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Head, Link, router } from '@inertiajs/vue3';
import { Search, Swords, X } from 'lucide-vue-next';
import { ref, watch } from 'vue';

interface CampaignRow {
    id: number;
    name: string;
    status: string;
    current_week: number;
    length_weeks: number;
    organizer: string | null;
    players_count: number;
    games_count: number;
}

const props = defineProps<{
    campaigns: {
        data: CampaignRow[];
        total: number;
        current_page: number;
        last_page: number;
        per_page: number;
        first_page_url: string;
        last_page_url: string;
        next_page_url: string | null;
        prev_page_url: string | null;
        path: string;
        from: number | null;
        to: number | null;
    };
    filters: { search: string };
}>();

const searchText = ref(props.filters.search);
const apply = () =>
    router.get(route('admin.campaign.games.index'), searchText.value ? { search: searchText.value } : {}, { preserveState: true, replace: true });
let timer: ReturnType<typeof setTimeout> | null = null;
watch(searchText, () => {
    if (timer) clearTimeout(timer);
    timer = setTimeout(apply, 300);
});
const clear = () => {
    searchText.value = '';
    apply();
};
</script>

<template>
    <Head title="Campaign games — Admin" />
    <PageBanner title="Campaign games">
        <template #subtitle>
            <div class="p-2 text-sm text-muted-foreground">
                {{ campaigns.total }} {{ campaigns.total === 1 ? 'campaign' : 'campaigns' }}. Open one to see each player's games and remove them.
            </div>
        </template>
    </PageBanner>

    <div class="container mx-auto px-4 sm:px-6">
        <div class="relative mb-4 min-w-0 sm:max-w-xs">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input v-model="searchText" placeholder="Search campaign or player..." class="pl-9 pr-9" />
            <button
                v-if="searchText"
                aria-label="Clear search"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground"
                @click="clear"
            >
                <X class="size-4" />
            </button>
        </div>

        <EmptyState v-if="campaigns.data.length === 0" :icon="Swords" title="No campaigns found" description="Try a different search." />
        <div v-else class="overflow-x-auto rounded-md border">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs uppercase tracking-wide text-muted-foreground">
                        <th scope="col" class="px-3 py-2 font-medium">Campaign</th>
                        <th scope="col" class="px-3 py-2 font-medium">Status</th>
                        <th scope="col" class="px-3 py-2 font-medium">Week</th>
                        <th scope="col" class="px-3 py-2 font-medium">Organizer</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">Players</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">Games</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in campaigns.data" :key="c.id" class="border-t">
                        <td class="px-3 py-2">
                            <Link :href="route('admin.campaign.games.show', c.id)" class="font-medium hover:underline">{{ c.name }}</Link>
                        </td>
                        <td class="px-3 py-2">
                            <Badge variant="outline" class="capitalize">{{ c.status }}</Badge>
                        </td>
                        <td class="px-3 py-2 tabular-nums">{{ c.current_week }} / {{ c.length_weeks }}</td>
                        <td class="px-3 py-2">{{ c.organizer ?? '—' }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ c.players_count }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ c.games_count }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <InertiaPagination :paginator="campaigns" class="mt-4" />
    </div>
</template>
