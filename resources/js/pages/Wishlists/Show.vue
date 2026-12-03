<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import HeadingEyebrow from '@/components/HeadingEyebrow.vue';
import PageBanner from '@/components/PageBanner.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import WishlistItemRow from '@/components/Wishlist/WishlistItemRow.vue';
import { KIND_LABEL, KIND_PLURAL, PRIORITIES, type WishlistItem, type WishlistKind } from '@/components/Wishlist/wishlistTypes';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import { Head, router } from '@inertiajs/vue3';
import { Check, Copy, CopyPlus, Globe, KeyRound, Lock, PackageCheck, Pencil, Plus, Search, Trash2, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

interface KeywordOption {
    id: number;
    name: string;
    slug: string;
}

interface SearchResult {
    id: number;
    name: string;
    subtitle: string | null;
}

const props = defineProps<{
    wishlist: { id: number; name: string; share_code: string; is_public: boolean; show_owner_name: boolean };
    items: WishlistItem[];
    /** Only sent to the owner. */
    keywords: KeywordOption[];
    is_owner: boolean;
    owner_name?: string | null;
}>();

const toast = useToast();
const confirm = useConfirm();
const processing = ref(false);

// ─── Name ───
const editingName = ref(false);
const editName = ref(props.wishlist.name);
function saveName() {
    if (!editName.value.trim()) return;
    router.put(
        route('wishlists.update', props.wishlist.id),
        { name: editName.value.trim() },
        { preserveScroll: true, onSuccess: () => (editingName.value = false) },
    );
}

// ─── Sharing ───
const copied = ref(false);
async function copyShareLink() {
    try {
        await navigator.clipboard.writeText(route('wishlists.share', { shareCode: props.wishlist.share_code }));
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        toast.error('Could not copy the link', { description: 'Your browser blocked the clipboard.' });
    }
}
async function togglePublic() {
    if (!props.wishlist.is_public) {
        const ok = await confirm({
            title: 'Make this wishlist public?',
            message: `Anyone with the share link can see "${props.wishlist.name}", the items on it, your notes and your priorities. Your account name stays hidden unless you choose to show it.`,
            confirmLabel: 'Make public',
        });
        if (!ok) return;
    }
    router.post(route('wishlists.toggle_public', props.wishlist.id), {}, { preserveScroll: true, preserveState: true });
}

function toggleOwnerName() {
    router.put(
        route('wishlists.update', props.wishlist.id),
        { show_owner_name: !props.wishlist.show_owner_name },
        { preserveScroll: true, preserveState: true },
    );
}

function duplicate() {
    router.post(route('wishlists.duplicate', props.wishlist.id));
}

// ─── Adding ───
const selectedKeyword = ref<string | null>(null);
function addKeyword() {
    if (!selectedKeyword.value) return;
    processing.value = true;
    router.post(
        route('wishlists.add_keyword', props.wishlist.id),
        { keyword_id: Number(selectedKeyword.value) },
        {
            preserveScroll: true,
            onSuccess: () => toast.success('Added the keyword’s characters and their packages'),
            onFinish: () => {
                processing.value = false;
                selectedKeyword.value = null;
            },
        },
    );
}

const addType = ref<WishlistKind>('character');
const addSearch = ref('');
const results = ref<SearchResult[]>([]);
const searching = ref(false);
let searchTimer: ReturnType<typeof setTimeout> | null = null;
let searchCall: AbortController | null = null;

async function runSearch() {
    searchCall?.abort();
    const q = addSearch.value.trim();
    if (q.length < 2) {
        results.value = [];
        searching.value = false;
        return;
    }
    searchCall = new AbortController();
    searching.value = true;
    try {
        const res = await fetch(`${route('wishlists.search', props.wishlist.id)}?${new URLSearchParams({ type: addType.value, q })}`, {
            headers: { Accept: 'application/json' },
            signal: searchCall.signal,
        });
        if (!res.ok) throw new Error(String(res.status));
        results.value = ((await res.json()) as { results: SearchResult[] }).results;
        searching.value = false;
    } catch (e) {
        if ((e as Error).name === 'AbortError') return;
        results.value = [];
        searching.value = false;
        toast.error('The search failed', { description: 'Try again in a moment.' });
    }
}
watch([addSearch, addType], () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(runSearch, 250);
});
onBeforeUnmount(() => {
    if (searchTimer) clearTimeout(searchTimer);
    searchCall?.abort();
});

function addItem(result: SearchResult) {
    processing.value = true;
    router.post(
        route('wishlists.items.add', props.wishlist.id),
        { type: addType.value, id: result.id },
        {
            preserveScroll: true,
            onSuccess: () => {
                results.value = results.value.filter((r) => r.id !== result.id);
                toast.success(`Added ${result.name}`);
            },
            onFinish: () => (processing.value = false),
        },
    );
}

// ─── The list ───
const kind = ref<WishlistKind | 'all'>('all');
const filterText = ref('');
const sort = ref<'priority' | 'name' | 'newest'>('priority');

const counts = computed(() => {
    const c: Partial<Record<WishlistKind, number>> = {};
    for (const i of props.items) c[i.type] = (c[i.type] ?? 0) + 1;
    return c;
});
const kinds = computed(() => (Object.keys(KIND_PLURAL) as WishlistKind[]).filter((k) => counts.value[k]));
// a kind that has emptied out (its last item was removed) goes back to All
watch(kinds, (now) => {
    if (kind.value !== 'all' && !now.includes(kind.value)) kind.value = 'all';
});

const shown = computed(() => {
    const s = filterText.value.trim().toLowerCase();
    const list = props.items.filter(
        (i) => (kind.value === 'all' || i.type === kind.value) && (!s || `${i.name} ${i.subtitle ?? ''} ${i.notes ?? ''}`.toLowerCase().includes(s)),
    );
    if (sort.value === 'name') return [...list].sort((a, b) => a.name.localeCompare(b.name));
    if (sort.value === 'newest') return [...list].sort((a, b) => b.item_id - a.item_id);
    return list; // the server's order: priority, then name
});
const ownedCount = computed(() => props.items.filter((i) => i.owned).length);

// ─── Picking several ───
const picked = ref<Set<number>>(new Set());
const pickedCount = computed(() => picked.value.size);
function pick(id: number, on: boolean) {
    const next = new Set(picked.value);
    if (on) next.add(id);
    else next.delete(id);
    picked.value = next;
}
const allShownPicked = computed(() => shown.value.length > 0 && shown.value.every((i) => picked.value.has(i.item_id)));
function pickAllShown(on: boolean) {
    picked.value = on
        ? new Set([...picked.value, ...shown.value.map((i) => i.item_id)])
        : new Set([...picked.value].filter((id) => !shown.value.some((i) => i.item_id === id)));
}
// whatever disappears from the list (removed, moved, or fixed by someone else) is no longer picked
watch(
    () => props.items,
    (now) => {
        const ids = new Set(now.map((i) => i.item_id));
        picked.value = new Set([...picked.value].filter((id) => ids.has(id)));
    },
);

// ─── Remove (with Undo), Got it, Edit ───
function removeItem(item: WishlistItem) {
    processing.value = true;
    router.delete(route('wishlists.items.remove', { wishlist: props.wishlist.id, wishlistItem: item.item_id }), {
        preserveScroll: true,
        onSuccess: () =>
            toast.message(`Removed ${item.name}`, {
                duration: 8000,
                action: {
                    label: 'Undo',
                    onClick: () =>
                        router.post(
                            route('wishlists.items.add', props.wishlist.id),
                            { type: item.type, id: item.id, notes: item.notes, priority: item.priority },
                            { preserveScroll: true },
                        ),
                },
            }),
        onFinish: () => (processing.value = false),
    });
}

async function removePicked() {
    const ids = [...picked.value];
    const ok = await confirm({
        title: `Remove ${ids.length} ${ids.length === 1 ? 'item' : 'items'}?`,
        message: 'They come off this wishlist. Anything in your collection stays there.',
        confirmLabel: 'Remove',
        destructive: true,
    });
    if (!ok) return;
    processing.value = true;
    router.post(
        route('wishlists.items.remove_many', props.wishlist.id),
        { item_ids: ids },
        {
            preserveScroll: true,
            onSuccess: () => toast.success(`Removed ${ids.length} ${ids.length === 1 ? 'item' : 'items'}`),
            onFinish: () => (processing.value = false),
        },
    );
}

function acquire(ids: number[], label: string) {
    processing.value = true;
    router.post(
        route('wishlists.items.acquire', props.wishlist.id),
        { item_ids: ids },
        {
            preserveScroll: true,
            onSuccess: () => toast.success(`${label} moved to My Collection`),
            onFinish: () => (processing.value = false),
        },
    );
}

const editing = ref<WishlistItem | null>(null);
const editNotes = ref('');
const editPriority = ref('0');
function openEdit(item: WishlistItem) {
    editing.value = item;
    editNotes.value = item.notes ?? '';
    editPriority.value = String(item.priority);
}
function saveEdit() {
    const item = editing.value;
    if (!item) return;
    processing.value = true;
    router.patch(
        route('wishlists.items.update', { wishlist: props.wishlist.id, wishlistItem: item.item_id }),
        { notes: editNotes.value, priority: Number(editPriority.value) },
        {
            preserveScroll: true,
            onSuccess: () => (editing.value = null),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Head :title="`${wishlist.name} — Wishlist`" />

    <div class="relative pb-12">
        <div
            class="pointer-events-none absolute inset-x-0 top-0 h-64 opacity-[0.07] dark:opacity-[0.12]"
            :style="{ background: 'radial-gradient(ellipse at top, hsl(var(--primary)) 0%, transparent 70%)' }"
        />

        <PageBanner :title="wishlist.name">
            <template #subtitle>
                <div class="flex flex-wrap items-center gap-3 px-2">
                    <span class="text-sm text-muted-foreground">
                        {{
                            is_owner
                                ? `${items.length} ${items.length === 1 ? 'item' : 'items'} in this wishlist`
                                : owner_name
                                  ? `Viewing ${owner_name}'s wishlist`
                                  : 'A shared wishlist'
                        }}
                        <template v-if="is_owner && ownedCount">· {{ ownedCount }} already in your collection</template>
                    </span>
                    <div v-if="is_owner" class="flex flex-wrap items-center gap-1.5">
                        <Button variant="ghost" size="sm" class="h-7 gap-1 text-xs" @click="editingName = !editingName">
                            <Pencil class="size-3.5" />
                            Rename
                        </Button>
                        <Button variant="ghost" size="sm" class="h-7 gap-1 text-xs" @click="duplicate">
                            <CopyPlus class="size-3.5" />
                            Duplicate
                        </Button>
                        <Button variant="ghost" size="sm" class="h-7 gap-1 text-xs" @click="togglePublic">
                            <Globe v-if="wishlist.is_public" class="size-3.5" />
                            <Lock v-else class="size-3.5" />
                            {{ wishlist.is_public ? 'Public' : 'Private' }}
                        </Button>
                        <Button v-if="wishlist.is_public" variant="ghost" size="sm" class="h-7 gap-1 text-xs" @click="copyShareLink">
                            <Check v-if="copied" class="size-3.5 text-green-700 dark:text-green-400" />
                            <Copy v-else class="size-3.5" />
                            {{ copied ? 'Copied!' : 'Copy share link' }}
                        </Button>
                        <label v-if="wishlist.is_public" class="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <input type="checkbox" class="size-3.5" :checked="wishlist.show_owner_name" @change="toggleOwnerName" />
                            Show my name on the shared page
                        </label>
                        <span v-else class="text-xs text-muted-foreground">Make it public to share it</span>
                    </div>
                </div>
            </template>
        </PageBanner>

        <div class="container mx-auto mt-6 sm:px-4 lg:px-6">
            <div v-if="editingName && is_owner" class="mb-4 flex items-center gap-2">
                <Input
                    v-model="editName"
                    class="max-w-sm"
                    maxlength="100"
                    aria-label="Wishlist name"
                    @keydown.enter="saveName"
                    @keydown.escape="editingName = false"
                />
                <Button size="sm" :disabled="!editName.trim()" @click="saveName">Save</Button>
                <Button variant="ghost" size="sm" @click="editingName = false">Cancel</Button>
            </div>

            <!-- Add items -->
            <Card v-if="is_owner" class="mb-6">
                <CardHeader class="pb-3">
                    <HeadingEyebrow>Add Items</HeadingEyebrow>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div>
                        <p class="mb-2 text-sm font-medium">Add Individual Item</p>
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <Select v-model="addType">
                                <SelectTrigger class="w-full sm:w-36 sm:shrink-0" aria-label="What to search for">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="(label, k) in KIND_LABEL" :key="k" :value="k">{{ label }}</SelectItem>
                                </SelectContent>
                            </Select>
                            <Input
                                v-model="addSearch"
                                :placeholder="`Search ${KIND_LABEL[addType].toLowerCase()}s...`"
                                class="w-full sm:max-w-sm"
                                aria-label="Search to add"
                            />
                        </div>
                        <div v-if="addSearch.trim().length >= 2" class="mt-2 max-h-56 overflow-y-auto rounded-md border" aria-live="polite">
                            <div v-if="searching && !results.length" class="p-3 text-center text-sm text-muted-foreground">Searching…</div>
                            <div v-else-if="!results.length" class="p-3 text-center text-sm text-muted-foreground">
                                Nothing to add: no match, or it is already here.
                            </div>
                            <button
                                v-for="r in results"
                                :key="r.id"
                                type="button"
                                class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm transition-colors hover:bg-accent"
                                :disabled="processing"
                                @click="addItem(r)"
                            >
                                <Plus class="size-3.5 shrink-0 text-muted-foreground" />
                                <span>{{ r.name }}</span>
                                <span v-if="r.subtitle" class="text-xs text-muted-foreground">{{ r.subtitle }}</span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <p class="mb-1 text-sm font-medium">Add by Keyword</p>
                        <p class="mb-2 text-xs text-muted-foreground">Adds all characters in the keyword and their associated packages.</p>
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <Select v-model="selectedKeyword">
                                <SelectTrigger class="w-full sm:max-w-sm" aria-label="Keyword">
                                    <SelectValue placeholder="Select a keyword..." />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="kw in keywords" :key="kw.id" :value="String(kw.id)">{{ kw.name }}</SelectItem>
                                </SelectContent>
                            </Select>
                            <Button class="shrink-0" :disabled="!selectedKeyword || processing" @click="addKeyword">
                                <KeyRound class="mr-2 size-4" />
                                Add
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <EmptyState
                v-if="!items.length"
                title="This wishlist is empty"
                :description="is_owner ? 'Search above to add characters, packages, miniatures, or TOS units.' : 'Nothing has been added to it yet.'"
            />

            <template v-else>
                <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                    <div class="relative w-full sm:max-w-sm">
                        <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input v-model="filterText" placeholder="Filter items and notes..." class="pl-9 pr-9" aria-label="Filter items" />
                        <button
                            v-if="filterText"
                            type="button"
                            aria-label="Clear filter"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                            @click="filterText = ''"
                        >
                            <X class="size-4" />
                        </button>
                    </div>
                    <Select v-model="sort">
                        <SelectTrigger class="w-full sm:w-44" aria-label="Sort by">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="priority">Priority</SelectItem>
                            <SelectItem value="name">Name</SelectItem>
                            <SelectItem value="newest">Newest first</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="mb-3 flex flex-wrap gap-1.5" role="group" aria-label="Kind of item">
                    <Button size="sm" :variant="kind === 'all' ? 'default' : 'outline'" class="h-8" @click="kind = 'all'"
                        >All ({{ items.length }})</Button
                    >
                    <Button v-for="k in kinds" :key="k" size="sm" :variant="kind === k ? 'default' : 'outline'" class="h-8" @click="kind = k">
                        {{ KIND_PLURAL[k] }} ({{ counts[k] }})
                    </Button>
                </div>

                <!-- Picked several -->
                <div v-if="is_owner" class="mb-2 flex flex-wrap items-center gap-2 text-sm">
                    <label class="flex items-center gap-2 text-muted-foreground">
                        <input
                            type="checkbox"
                            class="size-4"
                            :checked="allShownPicked"
                            :disabled="!shown.length"
                            @change="pickAllShown(($event.target as HTMLInputElement).checked)"
                        />
                        Select all shown
                    </label>
                    <template v-if="pickedCount">
                        <span class="text-muted-foreground">{{ pickedCount }} selected</span>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-8 gap-1"
                            :disabled="processing"
                            @click="acquire([...picked], `${pickedCount} ${pickedCount === 1 ? 'item' : 'items'}`)"
                        >
                            <PackageCheck class="size-3.5" />Got them
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-8 gap-1 text-destructive hover:text-destructive"
                            :disabled="processing"
                            @click="removePicked"
                        >
                            <Trash2 class="size-3.5" />Remove
                        </Button>
                        <Button size="sm" variant="ghost" class="h-8" @click="picked = new Set()">Clear</Button>
                    </template>
                </div>

                <div v-if="!shown.length" class="py-8 text-center text-sm text-muted-foreground">No items match.</div>
                <ul v-else class="space-y-1.5">
                    <li v-for="item in shown" :key="item.item_id">
                        <WishlistItemRow
                            :item="item"
                            :owner="is_owner"
                            :selected="picked.has(item.item_id)"
                            :busy="processing"
                            @select="(v) => pick(item.item_id, v)"
                            @acquire="acquire([item.item_id], item.name)"
                            @edit="openEdit(item)"
                            @remove="removeItem(item)"
                        />
                    </li>
                </ul>
            </template>
        </div>
    </div>

    <Dialog :open="!!editing" @update:open="(v: boolean) => !v && (editing = null)">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ editing?.name }}</DialogTitle>
                <DialogDescription>How much you want it, and anything to remember (a price, a seller, which sculpt).</DialogDescription>
            </DialogHeader>
            <div class="space-y-3">
                <div>
                    <label for="wishlist-priority" class="mb-1 block text-sm font-medium">Priority</label>
                    <Select v-model="editPriority">
                        <SelectTrigger id="wishlist-priority" class="w-full"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="p in PRIORITIES" :key="p.value" :value="String(p.value)">{{ p.label }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div>
                    <label for="wishlist-notes" class="mb-1 block text-sm font-medium">Notes</label>
                    <Textarea id="wishlist-notes" v-model="editNotes" rows="3" maxlength="500" />
                    <p class="mt-1 text-right text-xs text-muted-foreground">{{ editNotes.length }} / 500</p>
                </div>
            </div>
            <DialogFooter class="gap-3 sm:gap-x-3">
                <Button variant="outline" :disabled="processing" @click="editing = null">Cancel</Button>
                <Button :disabled="processing" @click="saveEdit">Save</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
