<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageBanner from '@/components/PageBanner.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { CARD_HOVER } from '@/lib/cardHover';
import { Head, Link, router } from '@inertiajs/vue3';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { KIND_PLURAL, type WishlistKind } from '@/components/Wishlist/wishlistTypes';
import { Globe, Heart, Lock, Pencil, Plus, Trash2, CopyPlus } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Wishlist {
    id: number;
    name: string;
    share_code: string;
    is_public: boolean;
    items_count: number;
    created_at: string | null;
    updated_at: string | null;
    kinds: Partial<Record<WishlistKind, number>>;
}

const props = defineProps<{
    wishlists: Wishlist[];
}>();

const sort = ref<'newest' | 'name' | 'size'>('newest');
const sorted = computed(() => {
    const list = [...props.wishlists];
    if (sort.value === 'name') return list.sort((a, b) => a.name.localeCompare(b.name));
    if (sort.value === 'size') return list.sort((a, b) => b.items_count - a.items_count);
    return list; // the server sends newest first
});
const kindsLine = (w: Wishlist) =>
    (Object.keys(KIND_PLURAL) as WishlistKind[])
        .filter((k) => w.kinds[k])
        .map((k) => `${w.kinds[k]} ${KIND_PLURAL[k].toLowerCase()}`)
        .join(', ');

const renameTarget = ref<Wishlist | null>(null);
const renameValue = ref('');
function openRename(w: Wishlist) {
    renameTarget.value = w;
    renameValue.value = w.name;
}
function saveRename() {
    const w = renameTarget.value;
    if (!w || !renameValue.value.trim()) return;
    router.put(
        route('wishlists.update', w.id),
        { name: renameValue.value.trim() },
        { preserveScroll: true, onSuccess: () => (renameTarget.value = null) },
    );
}
const duplicate = (w: Wishlist) => router.post(route('wishlists.duplicate', w.id));

const newName = ref('');
const showCreate = ref(false);

const deleteTarget = ref<Wishlist | null>(null);
const deleting = ref(false);

function createWishlist() {
    if (!newName.value.trim()) return;
    router.post(route('wishlists.store'), { name: newName.value.trim() });
    newName.value = '';
    showCreate.value = false;
}

function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    router.delete(route('wishlists.destroy', deleteTarget.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteTarget.value = null;
        },
    });
}
</script>

<template>
    <Head title="My Wishlists" />

    <div class="relative pb-12">
        <div
            class="pointer-events-none absolute inset-x-0 top-0 h-64 opacity-[0.07] dark:opacity-[0.12]"
            :style="{ background: 'radial-gradient(ellipse at top, hsl(var(--primary)) 0%, transparent 70%)' }"
        />

        <PageBanner title="My Wishlists">
            <template #subtitle>
                <div class="px-2 text-sm text-muted-foreground">
                    Packages, characters, and miniatures you'd like to buy. Press <strong>Got it</strong> on an item to move it to
                    <strong>My Collection</strong>.
                </div>
            </template>
        </PageBanner>

        <div class="container mx-auto mt-6 sm:px-4 lg:px-6">
            <!-- Create new -->
            <div class="mb-6">
                <div v-if="showCreate" class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <Input
                        v-model="newName"
                        placeholder="Wishlist name..."
                        class="w-full sm:max-w-sm"
                        maxlength="100"
                        aria-label="Wishlist name"
                        autofocus
                        @keydown.enter="createWishlist"
                        @keydown.escape="showCreate = false"
                    />
                    <div class="flex items-center gap-2">
                        <Button @click="createWishlist" :disabled="!newName.trim()">Create</Button>
                        <Button variant="ghost" @click="showCreate = false">Cancel</Button>
                    </div>
                </div>
                <Button v-else @click="showCreate = true">
                    <Plus class="mr-2 size-4" />
                    New Wishlist
                </Button>
            </div>

            <div v-if="wishlists.length > 1" class="mb-4 w-44">
                <Select v-model="sort">
                    <SelectTrigger aria-label="Sort wishlists"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="newest">Newest first</SelectItem>
                        <SelectItem value="name">Name</SelectItem>
                        <SelectItem value="size">Most items</SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <EmptyState v-if="wishlists.length === 0" title="No wishlists yet" description="Create a wishlist to start tracking items you want." />

            <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <Card v-for="wishlist in sorted" :key="wishlist.id" :class="CARD_HOVER">
                    <CardContent class="p-4">
                        <div class="flex items-start justify-between gap-3">
                            <Link :href="route('wishlists.show', wishlist.id)" class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <Heart class="size-4 shrink-0 text-primary" />
                                    <span class="truncate font-semibold transition-colors hover:text-primary">{{ wishlist.name }}</span>
                                </div>
                                <div class="mt-1.5 flex items-center gap-3 text-xs text-muted-foreground">
                                    <span>{{ wishlist.items_count }} {{ wishlist.items_count === 1 ? 'item' : 'items' }}</span>
                                    <span class="flex items-center gap-1">
                                        <Globe v-if="wishlist.is_public" class="size-3" />
                                        <Lock v-else class="size-3" />
                                        {{ wishlist.is_public ? 'Public' : 'Private' }}
                                    </span>
                                </div>
                                <p v-if="kindsLine(wishlist)" class="mt-1 truncate text-xs text-muted-foreground">{{ kindsLine(wishlist) }}</p>
                            </Link>
                            <div class="flex shrink-0 items-center">
                                <Button aria-label="Rename wishlist" variant="ghost" size="icon" class="size-7" @click="openRename(wishlist)">
                                    <Pencil class="size-3.5" />
                                </Button>
                                <Button aria-label="Duplicate wishlist" variant="ghost" size="icon" class="size-7" @click="duplicate(wishlist)">
                                    <CopyPlus class="size-3.5" />
                                </Button>
                                <Button
                                    aria-label="Delete wishlist"
                                    variant="ghost"
                                    size="icon"
                                    class="size-7 text-destructive hover:text-destructive"
                                    @click="deleteTarget = wishlist"
                                >
                                    <Trash2 class="size-3.5" />
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>

    <Dialog :open="!!renameTarget" @update:open="(v: boolean) => !v && (renameTarget = null)">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Rename wishlist</DialogTitle>
                <DialogDescription>The name shows on the share page too.</DialogDescription>
            </DialogHeader>
            <Input v-model="renameValue" maxlength="100" aria-label="Wishlist name" @keydown.enter="saveRename" />
            <DialogFooter class="gap-3 sm:gap-x-3">
                <Button variant="outline" @click="renameTarget = null">Cancel</Button>
                <Button :disabled="!renameValue.trim()" @click="saveRename">Save</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- Delete confirmation dialog -->
    <Dialog
        :open="!!deleteTarget"
        @update:open="
            (v: boolean) => {
                if (!v) deleteTarget = null;
            }
        "
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Delete Wishlist</DialogTitle>
                <DialogDescription>
                    Are you sure you want to delete <span class="font-semibold">"{{ deleteTarget?.name }}"</span>? This will remove all items and
                    cannot be undone.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-3 sm:gap-x-3">
                <Button variant="outline" @click="deleteTarget = null" :disabled="deleting">Cancel</Button>
                <Button variant="destructive" @click="confirmDelete" :disabled="deleting">
                    {{ deleting ? 'Deleting...' : 'Delete' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
