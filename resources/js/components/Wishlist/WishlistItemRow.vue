<script setup lang="ts">
import AllegianceLogo from '@/components/AllegianceLogo.vue';
import FactionLogo from '@/components/FactionLogo.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Link } from '@inertiajs/vue3';
import { Check, ImageOff, PackageCheck, Pencil, Trash2 } from 'lucide-vue-next';
import { KIND_BADGE, KIND_LABEL, priorityLabel, type WishlistItem } from './wishlistTypes';

/** One wishlist item, the same for every kind of item. The owner also gets the select box and the Got it / Edit / Remove buttons. */
defineProps<{
    item: WishlistItem;
    owner: boolean;
    selected: boolean;
    busy: boolean;
}>();

defineEmits<{
    select: [value: boolean];
    acquire: [];
    edit: [];
    remove: [];
}>();

const PRIORITY_CLASS: Record<string, string> = {
    High: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
    Medium: 'bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-200',
    Low: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200',
};
</script>

<template>
    <div
        class="flex items-center gap-3 rounded-lg border bg-card px-3 py-2.5 transition-all duration-200 hover:shadow-md"
        :class="selected ? 'border-primary' : ''"
        :data-testid="`wishlist-item-${item.item_id}`"
    >
        <Checkbox v-if="owner" :checked="selected" :aria-label="`Select ${item.name}`" @update:checked="(v) => $emit('select', v === true)" />
        <img v-if="item.image" :src="`/storage/${item.image}`" :alt="item.name" class="size-10 shrink-0 rounded object-cover" loading="lazy" />
        <div v-else class="flex size-10 shrink-0 items-center justify-center rounded bg-muted text-muted-foreground">
            <FactionLogo v-if="item.faction" :faction="item.faction" class-name="size-5" />
            <AllegianceLogo v-else-if="item.allegiance" :allegiance="item.allegiance" class-name="size-5" />
            <ImageOff v-else class="size-4" aria-hidden="true" />
        </div>

        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                <component :is="item.href ? Link : 'span'" :href="item.href ?? undefined" class="truncate text-sm font-medium hover:text-primary">
                    {{ item.name }}
                </component>
                <span class="shrink-0 rounded px-1.5 py-0.5 text-2xs font-medium" :class="KIND_BADGE[item.type]">{{ KIND_LABEL[item.type] }}</span>
                <span
                    v-if="priorityLabel(item.priority)"
                    class="shrink-0 rounded px-1.5 py-0.5 text-2xs font-medium"
                    :class="PRIORITY_CLASS[priorityLabel(item.priority)!]"
                    >{{ priorityLabel(item.priority) }} priority</span
                >
                <span
                    v-if="owner && item.owned"
                    class="flex shrink-0 items-center gap-0.5 rounded bg-green-100 px-1.5 py-0.5 text-2xs font-medium text-green-800 dark:bg-green-900 dark:text-green-200"
                    title="Already in My Collection"
                >
                    <Check class="size-3" aria-hidden="true" />Owned
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                <span v-if="item.subtitle">{{ item.subtitle }}</span>
                <template v-if="item.factions.length">
                    <Badge v-for="f in item.factions" :key="f.value" variant="secondary" class="gap-1 text-2xs">
                        <img :src="f.logo" alt="" class="size-3" />{{ f.label }}
                    </Badge>
                </template>
            </div>
            <p v-if="item.notes" class="mt-0.5 whitespace-pre-line text-xs italic text-muted-foreground">{{ item.notes }}</p>
        </div>

        <div v-if="owner" class="flex shrink-0 items-center">
            <Button
                variant="ghost"
                size="icon"
                class="size-8"
                title="Got it: move to My Collection"
                :aria-label="`Got ${item.name}: move to My Collection`"
                :disabled="busy"
                @click="$emit('acquire')"
            >
                <PackageCheck class="size-4" />
            </Button>
            <Button variant="ghost" size="icon" class="size-8" :aria-label="`Edit notes and priority for ${item.name}`" @click="$emit('edit')">
                <Pencil class="size-3.5" />
            </Button>
            <Button
                variant="ghost"
                size="icon"
                class="size-8 text-destructive hover:text-destructive"
                :aria-label="`Remove ${item.name} from the wishlist`"
                :disabled="busy"
                @click="$emit('remove')"
            >
                <Trash2 class="size-3.5" />
            </Button>
        </div>
    </div>
</template>
