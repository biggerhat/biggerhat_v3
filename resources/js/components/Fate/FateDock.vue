<script setup lang="ts">
import { Button } from '@/components/ui/button';
import type { FateFeed } from '@/lib/fate/fate';
import { useMediaQuery } from '@vueuse/core';
import { ChevronDown, Layers, X } from 'lucide-vue-next';
import { computed, defineAsyncComponent, nextTick, ref } from 'vue';

// The mat is only fetched when the Fate deck is first opened.
const FatePanel = defineAsyncComponent(() => import('@/components/Fate/FatePanel.vue'));

/**
 * Where the Fate mat lives. A visible "Fate deck" button:
 * - on a wide screen it floats at the bottom left (the open corner, clear of the card details on the right) and the mat opens as a window
 *   above it that stays put while the page scrolls; press the button (or the X) to minimise it. `floatOnDesktop: false` puts it back as a
 *   full-width row in the side column with the mat opening under it;
 * - on a phone it floats at the bottom right, wherever you are on the page, and the mat opens as a bottom sheet over the lower part of
 *   the screen. The sheet is not modal: the table above stays in view and can still be touched.
 * Nothing is fetched (a game's deck) or built until it is first opened, so a table that never uses it pays nothing on a phone.
 * `floating: false` keeps the button in the page flow on a phone too (the play screen has its own floating bars).
 */
const props = withDefaults(
    defineProps<{
        feed: FateFeed & { start?: () => Promise<void> };
        names?: Record<number, string>;
        readOnly?: boolean;
        title?: string;
        floating?: boolean;
        /** On a wide screen too, float the button and the mat at the bottom left instead of docking them in the column. */
        floatOnDesktop?: boolean;
        /** Keep the docked panel shut (the Terrain tab has no use for it); the button stays. */
        collapsed?: boolean;
    }>(),
    { floating: true, floatOnDesktop: true },
);

const wide = useMediaQuery('(min-width: 1024px)');
/** A floating mat (a phone's sheet, or the window on a wide screen) rather than a panel in the column. */
const asSheet = computed(() => props.floating && (!wide.value || props.floatOnDesktop));
const open = ref(false);
const started = ref(false);
const sheet = ref<HTMLElement | null>(null);
const opener = ref<{ $el?: HTMLElement } | null>(null);
function toggle() {
    open.value = !open.value;
    // a sheet takes focus when it opens, and gives it back to the button when it closes, so the keyboard is not left behind it
    if (asSheet.value) void nextTick(() => (open.value ? sheet.value?.focus() : opener.value?.$el?.focus()));
    if (open.value && !started.value) {
        started.value = true;
        void props.feed.start?.();
    }
}
</script>

<template>
    <div data-testid="fate-section">
        <!-- the button: a row in the column, or (on a phone) a floating button that goes away while the sheet is up, and while the panel is kept shut (the Terrain tab) -->
        <Button
            v-show="!(open && !wide) && !(collapsed && floating && !wide)"
            type="button"
            :variant="'default'"
            :aria-expanded="open && !collapsed"
            :class="
                floating
                    ? floatOnDesktop
                        ? 'fixed bottom-20 right-3 z-30 rounded-full shadow-lg lg:bottom-4 lg:left-[calc(var(--sidebar-width,16rem)+1rem)] lg:right-auto ' +
                          (open && !collapsed ? 'ring-2 ring-primary/50 brightness-125' : '')
                        : 'max-lg:fixed max-lg:bottom-20 max-lg:right-3 max-lg:z-30 max-lg:rounded-full max-lg:shadow-lg lg:w-full lg:justify-between'
                    : 'w-full justify-between'
            "
            ref="opener"
            data-testid="fate-open"
            @click="toggle"
        >
            <span class="flex items-center gap-2"
                ><Layers class="size-4" /><span :class="floating ? 'max-lg:hidden' : ''">{{ title ?? 'Fate deck' }}</span
                ><span v-if="floating" class="lg:hidden">Fate</span></span
            >
            <ChevronDown
                v-if="!(floating && floatOnDesktop)"
                class="size-4 transition-transform"
                :class="[open && !collapsed ? 'rotate-180' : '', floating ? 'max-lg:hidden' : '']"
            />
        </Button>

        <!-- wide: docked under the button -->
        <div v-if="open && !collapsed && !asSheet" class="mt-2 rounded-md border p-3" data-testid="fate-docked">
            <FatePanel :feed="feed" :names="names" :read-only="readOnly" />
        </div>

        <!-- phone: a bottom sheet over the lower part of the screen, above the app's tab bar; the table above stays usable -->
        <Teleport to="body">
            <div
                v-if="open && asSheet && !(collapsed && wide)"
                class="fixed inset-x-0 bottom-14 z-40 flex max-h-[62vh] flex-col rounded-t-xl border border-b-0 bg-background shadow-[0_-8px_24px_rgba(0,0,0,0.25)] lg:inset-x-auto lg:bottom-16 lg:left-[calc(var(--sidebar-width,16rem)+1rem)] lg:max-h-[calc(100vh-5rem)] lg:w-[30rem] lg:rounded-xl lg:border-b"
                ref="sheet"
                role="region"
                tabindex="-1"
                aria-label="Fate deck"
                @keydown.escape.stop="toggle"
                data-testid="fate-sheet"
            >
                <div class="flex items-center justify-between gap-2 border-b px-3 py-2">
                    <span class="flex items-center gap-2 font-semibold"><Layers class="size-4" />{{ title ?? 'Fate deck' }}</span>
                    <Button size="sm" variant="ghost" aria-label="Close the Fate deck" data-testid="fate-close" @click="toggle"
                        ><X class="size-4"
                    /></Button>
                </div>
                <div class="min-h-0 overflow-y-auto overscroll-contain p-3">
                    <FatePanel :feed="feed" :names="names" :read-only="readOnly" />
                </div>
            </div>
        </Teleport>
    </div>
</template>
