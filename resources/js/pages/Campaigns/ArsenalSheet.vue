<script setup lang="ts">
import AbilityCard from '@/components/AbilityCard.vue';
import ActionCard from '@/components/ActionCard.vue';
import CardRenderer from '@/components/CardCreator/CardRenderer.vue';
import { blobToDataURL, createComboImage, fetchFontEmbedCSS, triggerDownload } from '@/components/CardCreator/utils';
import CharacterCardView from '@/components/CharacterCardView.vue';
import EmptyState from '@/components/EmptyState.vue';
import GameText from '@/components/GameText.vue';
import TriggerCard from '@/components/TriggerCard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import CardArtField, { type CardArtOption } from '@/components/CardCreator/CardArtField.vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Drawer, DrawerClose, DrawerContent, DrawerFooter, DrawerHeader, DrawerTitle } from '@/components/ui/drawer';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useCardImageEvents } from '@/composables/useCardImageEvents';
import { useConfirm } from '@/composables/useConfirm';
import { factionBackground } from '@/composables/useFactionColor';
import { useToast } from '@/composables/useToast';
import { csrfToken } from '@/lib/utils';
import { cacheBustedImagePath } from '@/lib/cacheBustedImage';
import { CARD_HOVER } from '@/lib/cardHover';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Calendar, Copy, Download, Loader2, Pencil, Plus, Printer, Swords, Tag, Trash2, X } from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';

interface KeywordRow {
    id: number;
    name: string;
    faction: string;
}

interface CrewCardLinkedItem {
    id: number;
    name: string;
}

interface CrewCardLinkedAbility extends CrewCardLinkedItem {
    suits: string | null;
    defensive_ability_type: string | null;
    costs_stone: boolean;
    description: string | null;
}

interface CrewCardLinkedAction extends CrewCardLinkedItem {
    type: string;
    stat: number | string | null;
    stat_suits: string | null;
    stat_modifier: string | null;
    range: number | string | null;
    range_type: string | null;
    resisted_by: string | null;
    target_number: number | string | null;
    target_suits: string | null;
    damage: string | null;
    description: string | null;
    stone_cost: number | null;
    is_signature: boolean;
    triggers: Array<{ id: number; name: string; suits: string | null; stone_cost: number; description: string | null }>;
}

interface CrewCardEffectRow {
    id: number;
    name: string;
    body: string;
    // Real per-card art, only ever populated for an Upgrade-sourced Tier-4
    // borrow (the shared CampaignCrewCard catalog has no card art of its
    // own) — not currently rendered here, which stays text-only regardless.
    front_image: string | null;
    actions: CrewCardLinkedAction[];
    abilities: CrewCardLinkedAbility[];
    // A standalone trigger pick (pg 32: only when listed individually on the
    // original card) — always empty for the starter effect and generic
    // pg 15-16 catalog rows, since only a real Crew Card Upgrade can have one.
    triggers: Array<{ id: number; name: string; suits: string | null; stone_cost: number; description: string | null }>;
}

interface ActionData {
    name: string;
    type: string;
    category?: 'attack' | 'tactical';
    is_signature?: boolean;
    stone_cost: number;
    range: number | null;
    range_type: string | null;
    stat: number | null;
    stat_suits: string | null;
    stat_modifier: string | null;
    resisted_by: string | null;
    target_number: number | null;
    target_suits: string | null;
    damage: string | null;
    description: string | null;
    source_id: number | null;
    triggers: Array<{
        name: string;
        suits: string | null;
        stone_cost: number;
        description: string | null;
        source_id: number | null;
    }>;
}

interface AbilityData {
    name: string;
    suits: string | null;
    defensive_ability_type: string | null;
    costs_stone: boolean;
    description: string | null;
    source_id: number | null;
}

interface CustomCharacterData {
    id: number;
    name: string;
    display_name: string;
    title: string | null;
    faction: string;
    second_faction: string | null;
    station: string;
    cost: number | null;
    health: number;
    defense: number;
    defense_suit: string | null;
    willpower: number;
    willpower_suit: string | null;
    speed: number;
    size: number | null;
    base: number | string;
    keywords: Array<{ id: number | null; name: string }>;
    characteristics: string[];
    card_art_id?: number | null;
    card_art_path?: string | null;
    card_art_x?: number;
    card_art_y?: number;
    card_art_zoom?: number;
    card_art_dx?: number;
    card_art_dy?: number;
    // Server-rendered card images (App\Services\Campaign\LeaderCardImageGenerator),
    // regenerated automatically whenever the card-relevant fields above change.
    // Null until the first render lands — callers fall back to the live CardRenderer.
    front_image: string | null;
    back_image: string | null;
    combination_image: string | null;
    // Used to detect when a queued card-image regeneration has actually
    // finished (front_image is a fixed, overwritten-in-place filename, so its
    // URL string never changes — this is the only reliable completion signal).
    // Set only by LeaderCardImageGenerator when the render itself completes —
    // unlike updated_at, which is also bumped synchronously by the DB save
    // that dispatches the (async) render job, before it's even started.
    card_image_generated_at: string | null;
    updated_at: string;
    actions: ActionData[];
    abilities: AbilityData[];
    linked_crew_upgrades: Array<{ source_type: 'official' | 'custom'; id: number; name: string }>;
    linked_totems: Array<{ source_type: 'official' | 'custom'; id: number; name: string }>;
    injury_names?: InjuryItem[];
}

interface InjuryItem {
    id: number;
    name: string;
    description: string | null;
    front_image?: string | null;
    actions?: EquipmentAction[];
    abilities?: CrewCardLinkedAbility[];
}

interface GainedAbilityItem {
    id: number;
    name: string;
    suits: string | null;
    defensive_ability_type: string | null;
    costs_stone: boolean;
    description: string | null;
}

interface ArsenalCharacter {
    id: number;
    slug: string;
    display_name: string;
    cost: number | null;
    faction: string | null;
    station: string;
    standard_miniature: {
        id: number;
        display_name: string;
        front_image: string | null;
        back_image: string | null;
        character_id: number;
        slug: string;
    } | null;
}

// A hired unit sourced from the owner's own Card Creator homebrew instead of
// the official catalog — exactly one of character/custom_character is set.
interface ArsenalCustomCharacter {
    id: number;
    slug: string;
    display_name: string;
    cost: number | null;
    faction: string | null;
    station: string | null;
    front_image: string | null;
    back_image: string | null;
    // Cache-bust signal for front_image/back_image above — see CustomCharacterData.card_image_generated_at.
    card_image_generated_at: string | null;
}
interface ArsenalRow {
    id: number;
    character_id: number | null;
    label: string | null;
    is_peon: boolean;
    ignored_for_limits: boolean;
    acquired_via: string;
    character: ArsenalCharacter | null;
    custom_character: ArsenalCustomCharacter | null;
    injuries: InjuryItem[];
    gained_characteristics: string[];
    lucky_miss: string[];
    // Real Abilities gained permanently from a Lucky Miss result (pg 36).
    gained_abilities: GainedAbilityItem[];
    // Abilities from the leader ability advancement table given to this model (Mutagen Injector red joker, pg 27).
    mutagen_abilities: GainedAbilityItem[];
    // Currently-held Crew Card actions/abilities this specific model
    // qualifies for (pg 15-16) — see CrewCardUpgradeMatcher.
    upgrades: Array<{ id: number; type: string; name: string }>;
}

interface CrewData {
    id: number;
    share_code: string;
    name: string;
    faction: string | null;
    scrip: number;
    total_wins: number;
    story_note: string | null;
    keyword_one: KeywordRow | null;
    keyword_two: KeywordRow | null;
    crew_card_effect: CrewCardEffectRow | null;
    // Tier-4 borrowed effects (pg 32, 54) — stack alongside the starter effect.
    crew_card_advancements: Array<{ id: number; effect: CrewCardEffectRow | null }>;
    crew_card_choice: { type: string; id: number; name: string } | null;
    // Combined generated card — starter effect front, every held Tier-4
    // borrow back (T2-22). Regenerated whenever the held effect set changes.
    // Null until the first render lands.
    crew_card_front_image: string | null;
    crew_card_back_image: string | null;
    // Cache-bust signal for the two fields above — see CustomCharacterData.card_image_generated_at.
    crew_card_generated_at: string | null;
    // Owner-only; the Card Creator CustomUpgrade the starter effect was saved
    // into (see StartingArsenalController::saveCrewCardToCardCreator). Null
    // for non-owners and for owners who haven't named/saved a crew card yet.
    crew_card_custom_upgrade_id: number | null;
    // Canonical display name: the player's own saved name if one exists, else
    // the shared catalog row's name — use this instead of crew_card_effect.name
    // directly so the header and "Edit Crew Card" view can't show two names.
    crew_card_display_name: string | null;
    arsenal_models: ArsenalRow[];
}

interface CampaignData {
    id: number;
    name: string;
    status: string;
    length_weeks: number;
    current_week: number;
}

interface CampaignRating {
    value: number;
    equipment_count: number;
    advancement_count: number;
    injury_count: number;
}

interface ViewMode {
    is_member: boolean;
    is_owner: boolean;
    is_organizer: boolean;
    share_url: string;
}

interface EquipmentAction extends CrewCardLinkedAction {
    // The Skl Boost target picker (pg 38-43) only reads category/stat.
    category: string;
}
interface EquipmentItem {
    id: number;
    source: string;
    name: string;
    cc: number | null;
    br: number | null;
    description: string | null;
    front_image: string | null;
    back_image: string | null;
    // Attack/Tactical Mod target (pg 31, 38-43) — the actions this equipment
    // grants, and whether one already has an advancement locked onto it.
    actions: EquipmentAction[];
    abilities: CrewCardLinkedAbility[];
    locked: boolean;
    applied_effects: string[];
    excludes_from_cr: boolean;
}

interface XpBox {
    index: number;
    filled: boolean;
    tier: number | null;
}
interface AdvancementTaken {
    id: number;
    position_in_xp_track: number;
    source_table: string;
    free_choice: Record<string, unknown> | null;
    // Any Joker (Action/Ability, pg 49/51) — the ally an action/ability was freely picked from.
    free_choice_source_name: string | null;
    // Server-resolved display chain (AftermathCatalog::advancementContextChain()):
    // Attack/Tac Mod -> Mod > Action > Unit/Equipment; Action/Ability/Summoning ->
    // Effect > Unit; Totem -> the crew's actual totem name; Crew Card -> the
    // picked Ability/Action/Trigger's own name. Join with " > " to display.
    context_chain: string[];
    acquired_at: string;
}
interface CatalogRow {
    id: number;
    name: string;
    body?: string;
    description?: string | null;
    flip_value?: number | null;
    is_always_available?: boolean;
    // Attack Mod/Tactical Mod tables only (pg 38-43) — both true means "Any
    // Joker"; exactly one true means that specific card only.
    is_black_joker?: boolean;
    is_red_joker?: boolean;
    modifier_type?: string;
    // Skl Boost qualifying range (pg 38-43) — see modifier_type === 'skl_boost'.
    skl_from?: number | null;
    skl_from_max?: number | null;
    skl_to?: number | null;
    // Action-specific fields
    type?: string | null;
    stat?: number | string | null;
    stat_suits?: string | null;
    stat_modifier?: string | null;
    range?: number | string | null;
    range_type?: string | null;
    resisted_by?: string | null;
    target_number?: number | string | null;
    target_suits?: string | null;
    damage?: string | null;
    stone_cost?: number;
    is_signature?: boolean;
    triggers?: Array<{ id: number; name: string; suits: string | null; stone_cost: number; description: string | null }>;
    // Ability-specific fields
    suits?: string | null;
    defensive_ability_type?: string | null;
    costs_stone?: boolean;
    // Action/Ability tables only — the one free-choice row per chart (pg 49/51).
    is_joker?: boolean;
    // Crew Card table only (pg 17-18) — whether this borrowed effect also
    // requires picking a token/marker/upgrade type from the constrained pool.
    requires_token_choice?: boolean;
    requires_marker_choice?: boolean;
    requires_upgrade_type_choice?: boolean;
    // Crew Card table only — which of the two Tier-4 pools this row came from
    // (pg 32, 54): the fixed generic catalog, or a real keyword-matched Crew
    // Card Upgrade. Submitted back as crew_card_source alongside catalog_id.
    source?: 'campaign_crew_card' | 'crew_upgrade';
    // crew_upgrade rows only: which single item this row is, and which Crew Card Upgrade it came from. id is the item's own id, so it can
    // collide with a row of another type or card; item_type + source_id tell them apart and are submitted back with the pick.
    item_type?: 'action' | 'ability' | 'trigger';
    source_id?: number;
    source_name?: string;
    // crew_upgrade rows only — tokens/markers granted directly alongside the
    // card's actions/abilities (no separate constrained-pool choice step).
    tokens?: Array<{ id: number; name: string }>;
    markers?: Array<{ id: number; name: string }>;
}
type AdvancementCatalogs = Record<string, CatalogRow[]>;
interface ChoiceOption {
    // int for a token/marker, enum-value string for an upgrade type.
    id: number | string;
    name: string;
}
interface CrewCardChoiceOptions {
    tokens: ChoiceOption[];
    markers: ChoiceOption[];
    upgrades: ChoiceOption[];
}

const props = defineProps<{
    campaign: CampaignData;
    crew: CrewData;
    leader: CustomCharacterData | null;
    totem: CustomCharacterData | null;
    card_arts?: CardArtOption[];
    leader_xp_track: XpBox[] | null;
    leader_advancements: AdvancementTaken[];
    advancement_catalogs: AdvancementCatalogs | null;
    equipment: EquipmentItem[];
    // Deduplicated union of every Arsenal Model's `upgrades` below (pg 15-16)
    // — everything the crew's units currently qualify for, in one place.
    available_crew_upgrades: Array<{ id: number; type: string; name: string }>;
    campaign_rating: CampaignRating;
    view_mode: ViewMode;
    // Constrained pool for crew cards that require a token/marker/upgrade
    // choice (pg 17-18) — same pool Starting Arsenal uses.
    crew_card_choice_options?: CrewCardChoiceOptions | null;
    // Optional per-game journal entries, chronological.
    story_log: Array<{
        id: number;
        week_number: number | null;
        story_entry: string | null;
        created_at: string;
        // The linked completed/abandoned Game's uuid, when one exists —
        // "View Game Log" routes here (games.summary) instead of the
        // Aftermath wizard, which shows nothing once locked.
        game_uuid: string | null;
        // True once this aftermath is locked — drives the recap fallback
        // when there's no game_uuid (see the View Game Log link above).
        locked: boolean;
        // Auto-computed tally of what changed that week (pg 34-35 injuries,
        // Back-Alley Doctor, Lucky Miss, Those Who Thirst) — same week the
        // freeform entry was written for.
        tally: { injuries: number; doctor_attempts: number; lucky_misses: number; ttw_pickups: number; equipment_purchased: number };
    }>;
    // Full campaign equipment catalog (pg 19) — owner-only, for the "Add
    // Equipment" ad-hoc picker. Small/bounded, so filtered client-side
    // (same pattern as the Aftermath Barter phase).
    equipment_catalog?: Array<{ id: number; name: string; br: number | null; body: string }> | null;
    crew_card_items?: Array<{ type: 'token' | 'marker'; id: number; name: string; description: string | null; base: string | null; manual: boolean }>;
    token_marker_catalog?: { tokens: Array<{ id: number; name: string }>; markers: Array<{ id: number; name: string }> } | null;
    injury_catalog?: Array<{ id: number; name: string; suit_pool: string | null; flip_value: number | null }> | null;
    // Owner-only: the leader ability advancement table, for the "add ability" picker on a model.
    mutagen_ability_options?: GainedAbilityItem[] | null;
}>();

const xpTrack = computed<XpBox[]>(() => props.leader_xp_track ?? []);
const xpFilled = computed(() => xpTrack.value.filter((b) => b.filled).length);

// ───────── Leadership advancements ─────────
const advancementCatalogs = computed<AdvancementCatalogs>(() => props.advancement_catalogs ?? {});
const takenByPosition = computed<Record<number, AdvancementTaken>>(() =>
    Object.fromEntries(props.leader_advancements.map((a) => [a.position_in_xp_track, a])),
);
// Earned advancement slots — filled boxes that grant an advancement (numbered).
const advancementSlots = computed(() =>
    xpTrack.value.filter((b) => b.filled && b.tier !== null).map((b) => ({ position: b.index, tier: b.tier as number })),
);
// pg 31: advancements resolve in strict box-position order — the earliest
// earned-but-unlogged slot is the only one a player can currently log.
const firstUnresolvedPosition = computed(() => advancementSlots.value.find((slot) => !takenByPosition.value[slot.position])?.position ?? null);

const catalogRowsFor = (table: string): CatalogRow[] => advancementCatalogs.value[table] ?? [];

// A key for a row in the picker: a keyword-matched Crew Card row is an item of a card, so its id alone can collide with another's.
const rowIdentity = (row: CatalogRow): string => (row.source === 'crew_upgrade' ? `cu:${row.item_type}:${row.source_id}:${row.id}` : `${row.id}`);

const selectedDraftRow = (position: number): CatalogRow | null => {
    const d = drafts.value[position];
    if (!d || d.catalog_id == null) return null;
    if (d.crew_card_item_type) {
        return (
            catalogRowsFor(d.source_table).find(
                (r) => r.item_type === d.crew_card_item_type && r.source_id === d.crew_card_source_id && r.id === d.catalog_id,
            ) ?? null
        );
    }
    return catalogRowsFor(d.source_table).find((r) => r.id === d.catalog_id) ?? null;
};

// Crew Card table only (pg 17-18): whether the selected borrowed effect also
// requires picking a token/marker/upgrade type, and the constrained pool it
// picks from (same pool Starting Arsenal uses).
const requiredCrewCardChoiceType = (position: number): 'token' | 'marker' | 'upgrade' | null => {
    const row = selectedDraftRow(position);
    if (!row) return null;
    if (row.requires_token_choice) return 'token';
    if (row.requires_marker_choice) return 'marker';
    if (row.requires_upgrade_type_choice) return 'upgrade';
    return null;
};
const crewCardChoiceOptionsFor = (position: number): ChoiceOption[] => {
    const type = requiredCrewCardChoiceType(position);
    const options = props.crew_card_choice_options ?? { tokens: [], markers: [], upgrades: [] };
    if (type === 'token') return options.tokens;
    if (type === 'marker') return options.markers;
    if (type === 'upgrade') return options.upgrades;
    return [];
};

const defaultTableForTier = (tier: number): string => (tier === 1 ? 'attack_mod' : tier === 2 ? 'action' : tier === 3 ? 'totem' : 'crew_card');

const tableOptionsForTier = (tier: number) =>
    [
        { value: 'attack_mod', label: 'Tier 1 — Attack Modification', min: 1 },
        { value: 'tactical_mod', label: 'Tier 1 — Tactical Modification', min: 1 },
        { value: 'action', label: 'Tier 2 — Action', min: 2 },
        { value: 'ability', label: 'Tier 2 — Ability', min: 2 },
        { value: 'totem', label: 'Tier 3 — Totem', min: 3 },
        { value: 'summoning', label: 'Tier 3 — Summoning', min: 3 },
        { value: 'crew_card', label: 'Tier 4 — Crew Card effect', min: 4 },
    ].filter((o) => tier >= o.min);

// Flip-value gating removed for now — every row from the table is offered,
// with its own flip_value shown inline in the label as a reference only.
// Joker rows (Action/Ability's Any Joker, Attack/Tactical Mod's Any-Joker or
// color-specific rows) are just part of the same list, each uniquely named
// in the catalog — no separate "did you flip a joker" declaration needed
// before picking. See deriveJokerColor() for how the color the backend
// still wants gets filled in automatically from the row itself.
const eligibleCatalogRows = (table: string): CatalogRow[] => catalogRowsFor(table);

const isSelectedRowJoker = (position: number): boolean => {
    const d = drafts.value[position];
    if (!d || d.catalog_id === null) return false;

    return !!catalogRowsFor(d.source_table).find((r) => r.id === d.catalog_id)?.is_joker;
};

// Attack/Tactical Mod (pg 38-43): the backend still wants an explicit
// joker_color to cross-check against the picked row's own is_red_joker/
// is_black_joker flags — derive it from the row instead of asking the
// player to declare it separately. An "Any Joker" row (both flags true)
// satisfies the backend check with either color, so 'red' is an arbitrary
// but always-valid choice there.
const deriveJokerColor = (position: number): 'red' | 'black' | null => {
    const d = drafts.value[position];
    if (!d || d.catalog_id === null) return null;
    const row = catalogRowsFor(d.source_table).find((r) => r.id === d.catalog_id);
    if (!row?.is_red_joker && !row?.is_black_joker) return null;

    return row.is_red_joker ? 'red' : 'black';
};

const SOURCE_TABLE_LABELS: Record<string, string> = {
    attack_mod: 'Attack Modification',
    tactical_mod: 'Tactical Modification',
    action: 'Action',
    ability: 'Ability',
    totem: 'Totem',
    summoning: 'Summoning',
    crew_card: 'Crew Card',
};

// Short single name — used for the compact XP-track slot label. The full
// chain (advancementChainLabel below) is for the Advancement Log itself.
const advancementName = (a: AdvancementTaken): string =>
    a.context_chain[0] ?? SOURCE_TABLE_LABELS[a.source_table] ?? a.source_table.replace(/_/g, ' ');

// Full context chain for the Advancement Log (pg 31/38-43/49/51/32/54) —
// server-resolved per source_table, see AftermathCatalog::advancementContextChain().
const advancementChainLabel = (a: AdvancementTaken): string =>
    a.context_chain.length ? a.context_chain.join(' > ') : (SOURCE_TABLE_LABELS[a.source_table] ?? a.source_table.replace(/_/g, ' '));

// Extra attribution context beyond the name/target — who a free-picked
// action/ability came from. Returns null when there's nothing more to say.
const advancementContext = (a: AdvancementTaken): string | null => {
    if (a.free_choice_source_name) return `Any Joker — from ${a.free_choice_source_name}`;
    return null;
};

// Story Log tally line — only mentions the counters that actually happened
// that week, so a quiet week's entry stays free of "0" noise.
const storyTallyParts = (tally: {
    injuries: number;
    doctor_attempts: number;
    lucky_misses: number;
    ttw_pickups: number;
    equipment_purchased: number;
}): string[] => {
    const parts: string[] = [];
    if (tally.injuries > 0) parts.push(`Injuries: ${tally.injuries}`);
    if (tally.doctor_attempts > 0) parts.push(`Doctor: ${tally.doctor_attempts}`);
    if (tally.lucky_misses > 0) parts.push(`Lucky Miss: ${tally.lucky_misses}`);
    if (tally.ttw_pickups > 0) parts.push(`TTW pickup: ${tally.ttw_pickups}`);
    if (tally.equipment_purchased > 0) parts.push(`Equipment: ${tally.equipment_purchased}`);
    return parts;
};

// Per-slot picker drafts. Seed reactively: Inertia reuses this component
// instance across visits (setup doesn't re-run), so a one-time loop would
// leave newly-earned slots without a draft — the picker then never renders
// and "Log" silently no-ops. Watching the slots keeps a draft for every
// current position without clobbering one the user is mid-edit on.
interface AdvDraft {
    source_table: string;
    catalog_id: number | null;
    totem_name: string;
    totem_size: number | null;
    totem_base: string;
    // Attack/Tactical Mod target (pg 31, 38-43) — defaults to the Leader; the
    // crew's current Totem shares the identical actions[] mechanism, while
    // Equipment targets a granted action by its real id (see target_equipment_id).
    target_type: 'leader' | 'totem' | 'equipment';
    target_equipment_id: number | null;
    applied_to_action_index: number;
    applied_to_action_id: number | null;
    // Any Joker free-choice pick (Action/Ability, pg 49/51).
    free_choice_source_id: number | null;
    free_choice_source_character_id: number | null;
    free_choice_label: string | null;
    // Crew Card table only (pg 17-18): the token/marker/upgrade-type pick a
    // borrowed effect requires, if any.
    crew_card_choice_id: number | string | null;
    // Crew Card table, keyword-matched pool only: which item (action/ability/trigger) and which Crew Card Upgrade it is printed on.
    crew_card_item_type: 'action' | 'ability' | 'trigger' | null;
    crew_card_source_id: number | null;
}
const drafts = ref<Record<number, AdvDraft>>({});
watch(
    advancementSlots,
    (slots) => {
        for (const slot of slots) {
            if (!drafts.value[slot.position]) {
                drafts.value[slot.position] = {
                    source_table: defaultTableForTier(slot.tier),
                    catalog_id: null,
                    totem_name: '',
                    totem_size: null,
                    totem_base: '30mm',
                    target_type: 'leader',
                    target_equipment_id: null,
                    applied_to_action_index: -1,
                    applied_to_action_id: null,
                    free_choice_source_id: null,
                    free_choice_source_character_id: null,
                    free_choice_label: null,
                    crew_card_choice_id: null,
                    crew_card_item_type: null,
                    crew_card_source_id: null,
                };
            }
        }
    },
    { immediate: true },
);

// ───────── Any Joker free-choice search (Action/Ability tables, pg 49/51) ─────────
const jokerSearch = ref<Record<number, string>>({});
const jokerResults = ref<Record<number, Array<{ id: number; name: string; source_id: number; source_character_id: number | null }>>>({});

const searchJokerChoice = async (position: number) => {
    const d = drafts.value[position];
    const q = jokerSearch.value[position] ?? '';
    if (!d || q.length < 2) {
        jokerResults.value[position] = [];
        return;
    }
    const routeName = d.source_table === 'action' ? 'campaigns.crews.leader.search.actions' : 'campaigns.crews.leader.search.abilities';
    const url = new URL(route(routeName, [props.campaign.id, props.crew.share_code]), window.location.origin);
    url.searchParams.set('q', q);
    url.searchParams.set('max_cost', '10');
    const res = await fetch(url.toString());
    if (!res.ok) return;
    jokerResults.value[position] = await res.json();
};

const pickJokerChoice = (position: number, row: { name: string; source_id: number; source_character_id: number | null }) => {
    const d = drafts.value[position];
    if (!d) return;
    d.free_choice_source_id = row.source_id;
    d.free_choice_source_character_id = row.source_character_id;
    d.free_choice_label = row.name;
    jokerSearch.value[position] = '';
    jokerResults.value[position] = [];
};

const leaderActionsWithIndex = computed(() =>
    (props.leader?.actions ?? []).map((a, i) => ({
        index: i,
        name: (a as { name?: string }).name ?? `Action ${i + 1}`,
        category: (a as { category?: string; type?: string }).category ?? (a as { type?: string }).type ?? '',
        stat: (a as { stat?: number | string | null }).stat ?? null,
    })),
);

// Totem shares the Leader's own actions[] mechanism (pg 31) — same shape.
const totemActionsWithIndex = computed(() =>
    (props.totem?.actions ?? []).map((a, i) => ({
        index: i,
        name: (a as { name?: string }).name ?? `Action ${i + 1}`,
        category: (a as { category?: string; type?: string }).category ?? (a as { type?: string }).type ?? '',
        stat: (a as { stat?: number | string | null }).stat ?? null,
    })),
);

const equipmentFor = (equipmentId: number | null): EquipmentItem | null => props.equipment.find((e) => e.id === equipmentId) ?? null;

// Skl Boost rows (pg 38-43) only offer actions whose current Skl falls in the
// row's qualifying range ("select one attack with a Skl of 0 or 1").
const sklBoostEligible = (row: CatalogRow | null, stat: number | string | null): boolean => {
    if (!row || row.modifier_type !== 'skl_boost' || row.skl_from == null) return true;
    const current = Number(stat);
    if (stat == null || Number.isNaN(current)) return false;
    const max = row.skl_from_max ?? row.skl_from;

    return current >= row.skl_from && current <= max;
};

// Equipment target picker for an Attack/Tactical Mod (pg 31) — two owned
// copies of the same equipment previously rendered as identical rows with
// no way to tell them apart once each carries its own advancement (QA).
// Appends an ordinal when the name is duplicated, plus whatever's already
// attached to that specific instance.
const equipmentTargetOptions = computed(() => {
    const seenByName = new Map<string, number>();
    const totalByName = new Map<string, number>();
    for (const eq of props.equipment) {
        totalByName.set(eq.name, (totalByName.get(eq.name) ?? 0) + 1);
    }

    return props.equipment.map((eq) => {
        const ordinal = (seenByName.get(eq.name) ?? 0) + 1;
        seenByName.set(eq.name, ordinal);
        const suffix = (totalByName.get(eq.name) ?? 0) > 1 ? ` #${ordinal}` : '';
        const effects = eq.applied_effects.length ? ` — ${eq.applied_effects.join(', ')}` : '';

        return { id: eq.id, label: `${eq.name}${suffix}${eq.locked ? ' 🔒' : ''}${effects}` };
    });
});

// The category-filtered, Skl-Boost-eligible action options for the picker's
// draft, sourced from whichever target (Leader/Totem/Equipment) is selected.
// `ref` is an actions[] array index for Leader/Totem, or the real actions.id
// for Equipment (it has no per-instance actions[] to index into).
const targetActionOptions = (position: number): Array<{ ref: number; name: string; category: string; stat: number | string | null }> => {
    const d = drafts.value[position];
    if (!d) return [];
    const category = d.source_table === 'attack_mod' ? 'attack' : 'tactical';
    const row = selectedDraftRow(position);
    const source =
        d.target_type === 'totem'
            ? totemActionsWithIndex.value.map((a) => ({ ref: a.index, name: a.name, category: a.category, stat: a.stat }))
            : d.target_type === 'equipment'
              ? (equipmentFor(d.target_equipment_id)?.actions ?? []).map((a) => ({ ref: a.id, name: a.name, category: a.category, stat: a.stat }))
              : leaderActionsWithIndex.value.map((a) => ({ ref: a.index, name: a.name, category: a.category, stat: a.stat }));

    return source.filter((a) => a.category === category && sklBoostEligible(row, a.stat));
};

// ───────── Leader/Totem card regeneration polling ─────────
// The card image is regenerated by a queued job (LeaderCardImageGenerator)
// whenever action/ability-affecting fields change. front_image is a fixed,
// overwritten-in-place filename, so its URL string never changes when the
// job finishes — card_image_generated_at (set only by the job itself, once
// the render completes) is the reliable "the new image is ready" signal, and
// CharacterCardView appends it as a cache-busting query param directly off
// each `leader`/`totem` prop, so no separately-tracked "did I witness the
// transition" ref is needed here — this poll only drives the loading spinner
// (and the `router.reload` needed to see the timestamp change at all, since
// the render happens in a queued job).
// updated_at is NOT reliable here: it's also bumped synchronously by the DB
// save that dispatches the (async) render job, before that job has even
// started, which previously made a quick undo-then-redo report "done" after
// its very first poll — before the redo's render had actually run.
const cardRegenerating = ref<{ leader: boolean; totem: boolean; crew_card: boolean }>({ leader: false, totem: false, crew_card: false });

type CardTarget = 'leader' | 'totem' | 'crew_card';

const currentGeneratedAt = (target: CardTarget) =>
    target === 'leader'
        ? props.leader?.card_image_generated_at
        : target === 'totem'
          ? props.totem?.card_image_generated_at
          : props.crew.crew_card_generated_at;

const reloadCards = (onDone?: () => void) => router.reload({ only: ['leader', 'totem', 'crew'], onSuccess: onDone });

// Realtime: CardImageGenerated names the finished render, so reload once and stop that spinner. Polling below is only
// the fallback for when the socket isn't available, and a one-shot safety net if an event is lost.
const finishTarget = (target: CardTarget) => {
    cardRegenerating.value[target] = false;
};
const { ready: cardSocketReady } = useCardImageEvents(usePage<SharedData>().props.auth.user?.id, (event) => {
    const targets: CardTarget[] = [];
    if (event.kind === 'crew_card' && event.id === props.crew.id) targets.push('crew_card');
    if (event.kind === 'custom_character') {
        if (props.leader?.id === event.id) targets.push('leader');
        if (props.totem?.id === event.id) targets.push('totem');
    }
    if (!targets.length) return;
    reloadCards(() => targets.forEach(finishTarget));
});

const pollCardRegeneration = async (target: CardTarget, previousGeneratedAt: string | null | undefined, attemptsLeft = 8) => {
    cardRegenerating.value[target] = true;

    if (attemptsLeft === 8 && (await cardSocketReady)) {
        // The event normally lands within seconds; if it never does, check once and stop the spinner.
        setTimeout(() => {
            if (cardRegenerating.value[target]) reloadCards(() => finishTarget(target));
        }, 60000);
        return;
    }

    setTimeout(() => {
        reloadCards(() => {
            const current = currentGeneratedAt(target);
            if (current && current !== previousGeneratedAt) {
                finishTarget(target);
            } else if (attemptsLeft > 1) {
                pollCardRegeneration(target, previousGeneratedAt, attemptsLeft - 1);
            } else {
                finishTarget(target);
            }
        });
    }, 2000);
};

// Returning from editing the Leader/Totem in the Card Creator, or from an
// Aftermath advancement batch (?poll_card=leader|totem|crew_card, comma-
// separated — set by Editor.vue's and Aftermath.vue's "Back to Arsenal"
// links after a save) lands on a freshly-mounted page — pollCardRegeneration
// only ever got triggered by actions taken directly on THIS page (e.g.
// logAdvancement below), so a card image edited elsewhere just sat stale
// until a later, unrelated reload happened to catch up. Cleans the query
// param off the URL so a manual refresh doesn't re-trigger the poll.
onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const isPollTarget = (t: string): t is 'leader' | 'totem' | 'crew_card' => t === 'leader' || t === 'totem' || t === 'crew_card';
    const targets = (params.get('poll_card') ?? '').split(',').filter(isPollTarget);
    if (!targets.length) return;

    for (const target of targets) {
        const previousGeneratedAt =
            target === 'leader'
                ? props.leader?.card_image_generated_at
                : target === 'totem'
                  ? props.totem?.card_image_generated_at
                  : props.crew.crew_card_generated_at;
        pollCardRegeneration(target, previousGeneratedAt);
    }

    params.delete('poll_card');
    const query = params.toString();
    window.history.replaceState(window.history.state, '', window.location.pathname + (query ? `?${query}` : ''));
});

const logAdvancement = (position: number) => {
    const d = drafts.value[position];
    if (!d || d.catalog_id == null) {
        toast.warning('Pick an advancement first.');
        return;
    }
    const isTotemAdvancement = d.source_table === 'totem';
    const isTrigger = d.source_table === 'attack_mod' || d.source_table === 'tactical_mod';
    const isAbility = d.source_table === 'ability';
    const isAction = d.source_table === 'action';
    const isSummoning = d.source_table === 'summoning';
    const isEquipmentTarget = isTrigger && d.target_type === 'equipment';
    if (isTrigger && targetActionOptions(position).length) {
        if (isEquipmentTarget ? d.applied_to_action_id == null : d.applied_to_action_index < 0) {
            toast.warning('Select which action this trigger applies to.');
            return;
        }
    }
    const targetsTotem = isTotemAdvancement || ((isTrigger || isAbility || isAction || isSummoning) && d.target_type === 'totem');
    const targetsLeader = !targetsTotem && d.source_table !== 'crew_card' && d.target_type !== 'equipment';
    const targetsCrewCard = d.source_table === 'crew_card';
    const prevLeaderGeneratedAt = props.leader?.card_image_generated_at;
    const prevTotemGeneratedAt = props.totem?.card_image_generated_at;
    const prevCrewCardGeneratedAt = props.crew.crew_card_generated_at;
    router.post(
        route('campaigns.crews.leader.advancements.store', [props.campaign.id, props.crew.share_code]),
        {
            position_in_xp_track: position,
            source_table: d.source_table,
            catalog_id: d.catalog_id,
            crew_card_source: d.source_table === 'crew_card' ? (selectedDraftRow(position)?.source ?? 'campaign_crew_card') : undefined,
            crew_card_item_type: d.source_table === 'crew_card' ? (selectedDraftRow(position)?.item_type ?? undefined) : undefined,
            crew_card_upgrade_id: d.source_table === 'crew_card' ? (selectedDraftRow(position)?.source_id ?? undefined) : undefined,
            joker_color: isTrigger ? deriveJokerColor(position) : undefined,
            free_choice:
                d.free_choice_source_id || d.free_choice_source_character_id
                    ? { source_id: d.free_choice_source_id, source_character_id: d.free_choice_source_character_id }
                    : null,
            totem_name: isTotemAdvancement ? d.totem_name || null : undefined,
            totem_size: isTotemAdvancement ? d.totem_size : undefined,
            totem_base: isTotemAdvancement ? d.totem_base : undefined,
            applied_to_action_index: isTrigger && !isEquipmentTarget ? d.applied_to_action_index : undefined,
            applied_to_action_id: isEquipmentTarget ? d.applied_to_action_id : undefined,
            applied_to_custom_character_id:
                (isTrigger || isAbility || isAction || isSummoning) && d.target_type === 'totem' ? (props.totem?.id ?? undefined) : undefined,
            from_equipment_id: isEquipmentTarget ? (d.target_equipment_id ?? undefined) : undefined,
            crew_card_choice: d.crew_card_choice_id !== null ? { id: d.crew_card_choice_id } : null,
        },
        {
            onSuccess: () => {
                if (targetsLeader) pollCardRegeneration('leader', prevLeaderGeneratedAt);
                if (targetsTotem) pollCardRegeneration('totem', prevTotemGeneratedAt);
                if (targetsCrewCard) pollCardRegeneration('crew_card', prevCrewCardGeneratedAt);
            },
        },
    );
};

// Individual advancements aren't removable one at a time (pg 31) — Respec
// undoes the whole track at once instead (see LeaderAdvancementController::
// respec()). Experience boxes stay earned; only the picks reset.
const respecLeader = async () => {
    if (
        !(await confirmDialog({
            title: 'Respec Leader',
            message:
                "Undo every advancement this Leader has taken? Experience boxes stay earned — you'll re-take advancements in order afterward. If a Totem advancement was taken, this deletes the Totem entirely.",
            destructive: true,
        }))
    ) {
        return;
    }
    // Respec can undo any mix of advancement types (including Crew Card
    // ones), so poll all three — harmless when one wasn't affected, it just
    // won't see its generated_at change and stops after its attempts.
    const prevLeaderGeneratedAt = props.leader?.card_image_generated_at;
    const prevTotemGeneratedAt = props.totem?.card_image_generated_at;
    const prevCrewCardGeneratedAt = props.crew.crew_card_generated_at;
    router.post(
        route('campaigns.crews.leader.respec', [props.campaign.id, props.crew.share_code]),
        {},
        {
            onSuccess: () => {
                pollCardRegeneration('leader', prevLeaderGeneratedAt);
                if (props.totem) pollCardRegeneration('totem', prevTotemGeneratedAt);
                pollCardRegeneration('crew_card', prevCrewCardGeneratedAt);
            },
        },
    );
};

// Freeform Leadership Experience correction (QA: "before adding advancement
// can set experience") — signed delta in boxes, mirrors the scrip adjuster.
const xpAdjustAmount = ref<number | null>(null);
const adjustLeaderXp = () => {
    if (!xpAdjustAmount.value) return;
    router.post(
        route('campaigns.crews.leader.xp.update', [props.campaign.id, props.crew.share_code]),
        { amount: xpAdjustAmount.value },
        { onSuccess: () => (xpAdjustAmount.value = null) },
    );
};

const totalArsenalSs = computed(() => props.crew.arsenal_models.reduce((s, m) => s + (m.character?.cost ?? 0), 0));

// ───────── Card viewer (equipment / injury — Dialog) ─────────
// Crew Card has its own dedicated flip-card display in the main panel above
// (image + fallback text, same pattern as Leader/Totem) — no dialog needed.
type CardView =
    | { kind: 'equipment'; title: string; equipment: EquipmentItem }
    | {
          kind: 'injury';
          title: string;
          description: string | null;
          front_image: string | null;
          actions: EquipmentAction[];
          abilities: CrewCardLinkedAbility[];
      };
const viewCard = ref<CardView | null>(null);
const viewEquipment = (equipment: EquipmentItem) => {
    viewCard.value = { kind: 'equipment', title: equipment.name, equipment };
};
const viewInjury = (injury: InjuryItem) => {
    viewCard.value = {
        kind: 'injury',
        title: injury.name,
        description: injury.description,
        front_image: injury.front_image ?? null,
        actions: injury.actions ?? [],
        abilities: injury.abilities ?? [],
    };
};
// A gained Ability (from a Lucky Miss result) has no card image/actions of
// its own — reuses the same 'injury' card view, wrapped as a single-ability
// list, so it renders through AbilityCard instead of plain description text.
const viewGainedAbility = (ability: GainedAbilityItem) => {
    viewCard.value = {
        kind: 'injury',
        title: ability.name,
        description: null,
        front_image: null,
        actions: [],
        abilities: [
            {
                id: ability.id,
                name: ability.name,
                suits: ability.suits,
                defensive_ability_type: ability.defensive_ability_type,
                costs_stone: ability.costs_stone,
                description: ability.description,
            },
        ],
    };
};
const closeViewCard = (open: boolean) => {
    if (!open) viewCard.value = null;
};

// ───────── Ad-hoc Add Unit (mid-game events outside the normal hire flow) ─────────
interface CharacterSearchResult {
    id: number;
    display_name: string;
    station: string | null;
    front_image: string | null;
    // 'custom' = the owner's own Card Creator homebrew, searched separately
    // from the official catalog and merged into the same picker.
    source_type?: 'official' | 'custom';
}
interface CustomCharacterSearchResult {
    source_type: 'official' | 'custom';
    id: number;
    name: string;
    station: string | null;
    front_image: string | null;
}
const addUnitDialogOpen = ref(false);
const addUnitSearch = ref('');
const addUnitResults = ref<CharacterSearchResult[]>([]);
const addUnitLoading = ref(false);
const addUnitSelected = ref<CharacterSearchResult | null>(null);
const addUnitLabel = ref('');
let addUnitDebounce: ReturnType<typeof setTimeout>;

const searchAddUnit = (q: string) => {
    addUnitSearch.value = q;
    clearTimeout(addUnitDebounce);
    if (q.length < 2) {
        addUnitResults.value = [];
        return;
    }
    addUnitLoading.value = true;
    addUnitDebounce = setTimeout(async () => {
        try {
            const [officialRes, customRes] = await Promise.all([
                fetch(route('api.characters.search') + '?campaign=1&q=' + encodeURIComponent(q)),
                fetch(route('api.card-creator.characters') + '?q=' + encodeURIComponent(q)),
            ]);
            if (!officialRes.ok) throw new Error(`status ${officialRes.status}`);
            const official: CharacterSearchResult[] = await officialRes.json();
            const custom: CustomCharacterSearchResult[] = customRes.ok ? await customRes.json() : [];
            addUnitResults.value = [
                ...official.map((c) => ({ ...c, source_type: 'official' as const })),
                ...custom
                    .filter((c) => c.source_type === 'custom')
                    .map((c) => ({ id: c.id, display_name: c.name, station: c.station, front_image: c.front_image, source_type: 'custom' as const })),
            ];
        } catch {
            addUnitResults.value = [];
            toast.error('Character search failed', { description: 'Try again in a moment.' });
        }
        addUnitLoading.value = false;
    }, 300);
};

const resetAddUnitDialog = (open: boolean) => {
    addUnitDialogOpen.value = open;
    if (!open) {
        addUnitSearch.value = '';
        addUnitResults.value = [];
        addUnitSelected.value = null;
        addUnitLabel.value = '';
    }
};

const submitAddUnit = () => {
    if (!addUnitSelected.value) return;
    const isCustom = addUnitSelected.value.source_type === 'custom';
    router.post(
        route('campaigns.crews.arsenal.models.store', [props.campaign.id, props.crew.share_code]),
        {
            character_id: isCustom ? null : addUnitSelected.value.id,
            custom_character_id: isCustom ? addUnitSelected.value.id : null,
            label: addUnitLabel.value || null,
        },
        { onSuccess: () => resetAddUnitDialog(false) },
    );
};

// ───────── Rename an Arsenal Model (nickname) ─────────
const renamingModelId = ref<number | null>(null);
const renameLabelDraft = ref('');

const startRename = (model: ArsenalRow) => {
    renamingModelId.value = model.id;
    renameLabelDraft.value = model.label ?? '';
};

const cancelRename = () => {
    renamingModelId.value = null;
};

const submitRename = (model: ArsenalRow) => {
    const newLabel = renameLabelDraft.value.trim() || null;
    router.put(
        route('campaigns.crews.arsenal.models.update', [props.campaign.id, props.crew.share_code, model.id]),
        { label: newLabel },
        {
            onSuccess: () => {
                renamingModelId.value = null;
                // The full page visit refreshes crew.arsenal_models (the grid
                // re-renders correctly from that), but unitPreviewRow is a
                // point-in-time snapshot taken when the drawer opened — it
                // won't pick up the new label on its own, so patch it directly.
                if (unitPreviewRow.value?.id === model.id) {
                    unitPreviewRow.value = { ...unitPreviewRow.value, label: newLabel };
                }
            },
        },
    );
};

// ───────── Crew story note (owner-editable background) ─────────
const editingCrewStory = ref(false);
const crewStoryDraft = ref('');

const startEditCrewStory = () => {
    crewStoryDraft.value = props.crew.story_note ?? '';
    editingCrewStory.value = true;
};

const submitCrewStory = () => {
    router.put(
        route('campaigns.crews.story-note.update', [props.campaign.id, props.crew.share_code]),
        { story_note: crewStoryDraft.value },
        { preserveScroll: true, onSuccess: () => (editingCrewStory.value = false) },
    );
};

// ───────── Crew Card tokens/markers: derived list + owner-pinned extras ─────────
const cardItemSearch = ref('');
const cardItemOptions = computed(() => {
    const cat = props.token_marker_catalog;
    if (!cat) return [];
    const taken = new Set((props.crew_card_items ?? []).map((i) => `${i.type}:${i.id}`));
    const q = cardItemSearch.value.trim().toLowerCase();
    return [...cat.tokens.map((t) => ({ ...t, type: 'token' as const })), ...cat.markers.map((m) => ({ ...m, type: 'marker' as const }))]
        .filter((i) => !taken.has(`${i.type}:${i.id}`) && (!q || i.name.toLowerCase().includes(q)))
        .slice(0, 12);
});

const addCardItem = (type: 'token' | 'marker', id: number) => {
    router.post(
        route('campaigns.crews.crew-card-items.store', [props.campaign.id, props.crew.share_code]),
        { type, id },
        { preserveScroll: true, onSuccess: () => (cardItemSearch.value = '') },
    );
};

const removeCardItem = (type: 'token' | 'marker', id: number) => {
    router.delete(route('campaigns.crews.crew-card-items.destroy', [props.campaign.id, props.crew.share_code, type, id]), { preserveScroll: true });
};

// ───────── Story Log: edit a written entry after the fact ─────────
const editingStoryId = ref<number | null>(null);
const storyDraft = ref('');

const startEditStory = (entry: { id: number; story_entry: string | null }) => {
    editingStoryId.value = entry.id;
    storyDraft.value = entry.story_entry ?? '';
};

const cancelEditStory = () => {
    editingStoryId.value = null;
};

const submitEditStory = (entryId: number) => {
    router.post(
        route('campaigns.aftermaths.story.update', entryId),
        { story_entry: storyDraft.value.trim() || null },
        { preserveScroll: true, onSuccess: () => (editingStoryId.value = null) },
    );
};

// ───────── Ad-hoc Add Equipment (mid-game events outside Barter/Aftermath) ─────────
const addEquipmentDialogOpen = ref(false);
const addEquipmentSearch = ref('');
const addEquipmentCatalog = computed(() => props.equipment_catalog ?? []);
const addEquipmentResults = computed(() => {
    const q = addEquipmentSearch.value.trim().toLowerCase();
    if (!q) return addEquipmentCatalog.value.slice(0, 25);
    return addEquipmentCatalog.value.filter((e) => e.name.toLowerCase().includes(q)).slice(0, 25);
});

const resetAddEquipmentDialog = (open: boolean) => {
    addEquipmentDialogOpen.value = open;
    if (!open) addEquipmentSearch.value = '';
};

const submitAddEquipment = (equipmentId: number) => {
    router.post(
        route('campaigns.crews.arsenal.equipment.store', [props.campaign.id, props.crew.share_code]),
        { equipment_upgrade_id: equipmentId },
        { onSuccess: () => resetAddEquipmentDialog(false) },
    );
};

// ───────── Freeform scrip adjustment (organizer-only manual correction) ─────────
const adjustScripDialogOpen = ref(false);
const adjustScripAmount = ref('');
const adjustScripReason = ref('');

const resetAdjustScripDialog = (open: boolean) => {
    adjustScripDialogOpen.value = open;
    if (!open) {
        adjustScripAmount.value = '';
        adjustScripReason.value = '';
    }
};

const submitAdjustScrip = () => {
    const amount = parseInt(adjustScripAmount.value, 10);
    if (!Number.isFinite(amount) || amount === 0) {
        toast.warning('Enter a non-zero amount.');
        return;
    }
    router.post(
        route('campaigns.crews.arsenal.scrip.update', [props.campaign.id, props.crew.share_code]),
        { amount, reason: adjustScripReason.value || null },
        { onSuccess: () => resetAdjustScripDialog(false) },
    );
};

const removeEquipment = async (eq: EquipmentItem) => {
    // Close the card-view Dialog before opening the confirm Dialog — two
    // stacked Dialog roots (same fixed z-50 on both, per DialogContent.vue)
    // made the confirm prompt render behind/unreachable under the still-open
    // card view, which read as "Remove Equipment doesn't do anything" (QA).
    closeViewCard(false);
    if (
        !(await confirmDialog({
            title: 'Remove equipment',
            message: `Remove ${eq.name} from the equipment locker?`,
            destructive: true,
        }))
    ) {
        return;
    }
    router.delete(route('campaigns.crews.arsenal.equipment.destroy', [props.campaign.id, props.crew.share_code, eq.id]));
};

// ───────── Unit card preview (Drawer) ─────────
const unitPreviewRow = ref<ArsenalRow | null>(null);

// Freeform injuries on the model drawer (owner-only manual correction).
const addInjuryOpen = ref(false);
const addInjurySearch = ref('');
const addInjuryResults = computed(() => {
    const q = addInjurySearch.value.trim().toLowerCase();
    const all = props.injury_catalog ?? [];
    const held = new Set(unitPreviewRow.value?.injuries.map((i) => i.id) ?? []);
    return all.filter((i) => !held.has(i.id) && (!q || i.name.toLowerCase().includes(q))).slice(0, 25);
});

const submitAddInjury = (model: ArsenalRow, injuryId: number) => {
    router.post(
        route('campaigns.crews.arsenal.injuries.store', [props.campaign.id, props.crew.share_code, model.id]),
        { injury_upgrade_id: injuryId },
        {
            preserveScroll: true,
            onSuccess: () => {
                addInjuryOpen.value = false;
                addInjurySearch.value = '';
                unitPreviewRow.value = null;
            },
        },
    );
};

// Leader / Totem injuries (CustomCharacter rows, not arsenal models) — same owner-only correction.
const charInjuryTarget = ref<{ id: number; name: string; injuries: InjuryItem[] } | null>(null);
const charInjurySearch = ref('');
const charInjuryResults = computed(() => {
    const q = charInjurySearch.value.trim().toLowerCase();
    const held = new Set(charInjuryTarget.value?.injuries.map((i) => i.id) ?? []);
    return (props.injury_catalog ?? []).filter((i) => !held.has(i.id) && (!q || i.name.toLowerCase().includes(q))).slice(0, 25);
});
const openCharInjuries = (target: 'leader' | 'totem') => {
    const c = target === 'leader' ? props.leader : props.totem;
    if (!c) return;
    charInjurySearch.value = '';
    charInjuryTarget.value = { id: c.id, name: c.display_name, injuries: c.injury_names ?? [] };
};
const addCharInjury = (injuryId: number) => {
    if (!charInjuryTarget.value) return;
    router.post(
        route('campaigns.crews.arsenal.custom-injuries.store', [props.campaign.id, props.crew.share_code, charInjuryTarget.value.id]),
        { injury_upgrade_id: injuryId },
        { preserveScroll: true, onSuccess: () => (charInjuryTarget.value = null) },
    );
};
const removeCharInjury = async (injury: InjuryItem) => {
    const target = charInjuryTarget.value;
    if (!target) return;
    charInjuryTarget.value = null;
    if (!(await confirmDialog({ title: 'Remove injury', message: `Remove ${injury.name} from ${target.name}?`, destructive: true }))) return;
    router.delete(route('campaigns.crews.arsenal.custom-injuries.destroy', [props.campaign.id, props.crew.share_code, target.id, injury.id]), {
        preserveScroll: true,
    });
};

const removeInjury = async (model: ArsenalRow, injury: InjuryItem) => {
    unitPreviewRow.value = null;
    if (!(await confirmDialog({ title: 'Remove injury', message: `Remove ${injury.name} from this model?`, destructive: true }))) return;
    router.delete(route('campaigns.crews.arsenal.injuries.destroy', [props.campaign.id, props.crew.share_code, model.id, injury.id]), {
        preserveScroll: true,
    });
};

// An ability from the leader ability advancement table on a model that is not the Leader (the Mutagen Injector's red joker, pg 27).
const addAbilityOpen = ref(false);
const addAbilitySearch = ref('');
const addAbilityResults = computed(() => {
    const q = addAbilitySearch.value.trim().toLowerCase();
    const held = new Set(unitPreviewRow.value?.mutagen_abilities.map((a) => a.id) ?? []);
    return (props.mutagen_ability_options ?? []).filter((a) => !held.has(a.id) && (!q || a.name.toLowerCase().includes(q))).slice(0, 40);
});

const submitAddAbility = (model: ArsenalRow, abilityId: number) => {
    router.post(
        route('campaigns.crews.arsenal.abilities.store', [props.campaign.id, props.crew.share_code, model.id]),
        { advancement_ability_id: abilityId },
        {
            preserveScroll: true,
            onSuccess: () => {
                addAbilityOpen.value = false;
                addAbilitySearch.value = '';
                unitPreviewRow.value = null;
            },
        },
    );
};

const removeMutagenAbility = async (model: ArsenalRow, ability: GainedAbilityItem) => {
    unitPreviewRow.value = null;
    if (!(await confirmDialog({ title: 'Remove ability', message: `Remove ${ability.name} from this model?`, destructive: true }))) return;
    router.delete(route('campaigns.crews.arsenal.abilities.destroy', [props.campaign.id, props.crew.share_code, model.id, ability.id]), {
        preserveScroll: true,
    });
};

const removeArsenalModel = async (model: ArsenalRow) => {
    const name = model.label || model.character?.display_name || model.custom_character?.display_name || 'this model';
    // Same stacked-dialog problem as removeEquipment: close the drawer before the confirm opens.
    unitPreviewRow.value = null;
    if (
        !(await confirmDialog({
            title: 'Remove model',
            message: `Remove ${name} from your arsenal? Use this for models hired in error — models lost in play should go through the Aftermath.`,
            destructive: true,
        }))
    ) {
        return;
    }
    router.delete(route('campaigns.crews.arsenal.models.destroy', [props.campaign.id, props.crew.share_code, model.id]));
};
const viewUnit = (model: ArsenalRow) => {
    unitPreviewRow.value = model;
};

// Faction-tinted hero strip — falls back to a slate gradient when faction is null.
const factionBg = computed(() => {
    const bg = factionBackground(props.crew.faction);
    return bg ? bg : 'bg-gradient-to-r from-slate-700 to-slate-500';
});

// Use the global faction_info share to render the proper display label.
const page = usePage<SharedData>();
const factionLabel = computed(() => {
    if (!props.crew.faction) return 'Faction TBD';
    return page.props.faction_info?.[props.crew.faction]?.name ?? props.crew.faction;
});

const confirmDialog = useConfirm();
const toast = useToast();

// Library art for the Leader / Totem card, changed without opening the full card editor.
const artTarget = ref<'leader' | 'totem' | null>(null);
const artDraft = ref({ card_art_id: null as number | null, card_art_x: 50, card_art_y: 50, card_art_zoom: 100, card_art_dx: 0, card_art_dy: 0 });
const savingArt = ref(false);
const openArtDialog = (which: 'leader' | 'totem') => {
    const card = which === 'leader' ? props.leader : props.totem;
    if (!card) return;
    artDraft.value = {
        card_art_id: card.card_art_id ?? null,
        card_art_x: card.card_art_x ?? 50,
        card_art_y: card.card_art_y ?? 50,
        card_art_zoom: card.card_art_zoom ?? 100,
        card_art_dx: card.card_art_dx ?? 0,
        card_art_dy: card.card_art_dy ?? 0,
    };
    artTarget.value = which;
};
const saveArt = async () => {
    const card = artTarget.value === 'leader' ? props.leader : props.totem;
    if (!card || savingArt.value) return;
    savingArt.value = true;
    try {
        const res = await fetch(route('tools.card_creator.art', card.id), {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken(), Accept: 'application/json' },
            body: JSON.stringify(artDraft.value),
        });
        if (!res.ok) {
            const body = await res.json().catch(() => null);
            toast.error(body?.message ?? 'Could not save the art — please try again.');
            return;
        }
        artTarget.value = null;
        toast.success('Art saved — the card image is re-rendering.');
        router.reload({ only: ['leader', 'totem'] });
    } catch {
        toast.error('Could not save the art — check your connection and try again.');
    } finally {
        savingArt.value = false;
    }
};

const copyShareLink = async () => {
    const url = props.view_mode.share_url;
    try {
        await navigator.clipboard.writeText(url);
        toast.success('Share link copied to clipboard.');
    } catch {
        toast.error('Could not copy', { description: url });
    }
};

const annihilateLeader = async () => {
    if (
        !(await confirmDialog({
            title: 'Annihilate Leader',
            message: 'Annihilate your Leader? First-time triggers miraculous recovery (Fate intervenes) — second-time forces Starting Anew.',
            destructive: true,
        }))
    ) {
        return;
    }
    router.post(route('campaigns.crews.leader.annihilate', [props.campaign.id, props.crew.share_code]));
};

const startingAnew = async () => {
    if (
        !(await confirmDialog({
            title: 'Start Anew',
            message: 'Start Anew? This scraps your current arsenal and grants bonus scrip based on weeks elapsed (pg 37).',
            destructive: true,
        }))
    ) {
        return;
    }
    router.post(route('campaigns.crews.starting-anew', [props.campaign.id, props.crew.share_code]));
};

// Adapter — CardRenderer expects camelCase, CustomCharacter ships snake_case.
const leaderRendererProps = computed(() => {
    if (!props.leader) return null;
    return {
        name: props.leader.name,
        title: props.leader.title,
        faction: props.leader.faction,
        secondFaction: props.leader.second_faction,
        station: props.leader.station,
        cost: props.leader.cost,
        health: props.leader.health,
        defense: props.leader.defense,
        defenseSuit: props.leader.defense_suit,
        willpower: props.leader.willpower,
        willpowerSuit: props.leader.willpower_suit,
        speed: props.leader.speed,
        size: props.leader.size,
        base: String(props.leader.base),
        keywords: props.leader.keywords,
        characteristics: props.leader.characteristics ?? [],
        characterImage: props.leader.card_art_path ?? null,
        characterImageFocus: {
            x: props.leader.card_art_x ?? 50,
            y: props.leader.card_art_y ?? 50,
            zoom: props.leader.card_art_zoom ?? 100,
            dx: props.leader.card_art_dx ?? 0,
            dy: props.leader.card_art_dy ?? 0,
        },
        actions: props.leader.actions ?? [],
        abilities: props.leader.abilities ?? [],
        linkedCrewUpgrades: props.leader.linked_crew_upgrades ?? [],
        linkedTotems: props.leader.linked_totems ?? [],
    };
});

const totemRendererProps = computed(() => {
    if (!props.totem) return null;
    return {
        name: props.totem.name,
        title: props.totem.title,
        faction: props.totem.faction,
        secondFaction: props.totem.second_faction,
        station: props.totem.station,
        cost: props.totem.cost,
        health: props.totem.health,
        defense: props.totem.defense,
        defenseSuit: props.totem.defense_suit,
        willpower: props.totem.willpower,
        willpowerSuit: props.totem.willpower_suit,
        speed: props.totem.speed,
        size: props.totem.size,
        base: String(props.totem.base),
        keywords: props.totem.keywords,
        characteristics: props.totem.characteristics ?? [],
        characterImage: props.totem.card_art_path ?? null,
        characterImageFocus: {
            x: props.totem.card_art_x ?? 50,
            y: props.totem.card_art_y ?? 50,
            zoom: props.totem.card_art_zoom ?? 100,
            dx: props.totem.card_art_dx ?? 0,
            dy: props.totem.card_art_dy ?? 0,
        },
        actions: props.totem.actions ?? [],
        abilities: props.totem.abilities ?? [],
        linkedCrewUpgrades: props.totem.linked_crew_upgrades ?? [],
        linkedTotems: props.totem.linked_totems ?? [],
    };
});

// Card image export (pg 31, 52) — same front+back PNG capture the Custom
// Card Creator's editor uses (html-to-image + the shared CardCreator/utils
// helpers), reused here so a Leader/Totem's card can be saved/shared like any
// other Malifaux card. Leader/Totem never have uploaded art (characterImage
// is always null), so there are no blob: image sources to convert — the
// blobToDataURL step is a no-op but kept for parity with the editor.
const leaderCardRendererRef = ref<InstanceType<typeof CardRenderer> | null>(null);
const totemCardRendererRef = ref<InstanceType<typeof CardRenderer> | null>(null);
const exportingCard = ref<'leader' | 'totem' | null>(null);

const exportCardImage = async (which: 'leader' | 'totem') => {
    const rendererRef = which === 'leader' ? leaderCardRendererRef.value : totemCardRendererRef.value;
    const cardName = which === 'leader' ? props.leader?.name : props.totem?.name;
    if (!rendererRef || !cardName) return;

    exportingCard.value = which;
    try {
        const frontEl = rendererRef.frontRef;
        const backEl = rendererRef.backRef;
        if (!frontEl || !backEl) return;

        const { toPng } = await import('html-to-image');
        const fontEmbedCSS = await fetchFontEmbedCSS();
        const opts = { pixelRatio: 2, skipFonts: true, fontEmbedCSS };

        const blobImages = frontEl.querySelectorAll<HTMLImageElement>('img[src^="blob:"]');
        const origSrcs: { el: HTMLImageElement; src: string }[] = [];
        for (const img of blobImages) {
            origSrcs.push({ el: img, src: img.src });
            img.src = await blobToDataURL(img.src);
        }

        const origFrontBackface = frontEl.style.backfaceVisibility;
        frontEl.style.backfaceVisibility = 'visible';
        const frontData = await toPng(frontEl, opts);
        frontEl.style.backfaceVisibility = origFrontBackface;

        for (const { el, src } of origSrcs) {
            el.src = src;
        }

        const origTransform = backEl.style.transform;
        const origBackface = backEl.style.backfaceVisibility;
        backEl.style.transform = 'none';
        backEl.style.backfaceVisibility = 'visible';
        const backData = await toPng(backEl, opts);
        backEl.style.transform = origTransform;
        backEl.style.backfaceVisibility = origBackface;

        const comboData = await createComboImage(frontData, backData);
        triggerDownload(comboData, `${cardName}.png`);
    } catch (e) {
        console.error('Card image export failed:', e);
        toast.error('Could not export the card image — try again.');
    } finally {
        exportingCard.value = null;
    }
};
</script>

<template>
    <Head :title="`${crew.name} — Arsenal Sheet`" />

    <!-- Faction-tinted hero strip. Uses factionBackground() so e.g. an
         Arcanists crew shows a blue band; falls back to a muted gradient. -->
    <div class="relative overflow-hidden border-b" :class="factionBg">
        <div class="absolute inset-0 bg-gradient-to-r from-black/40 via-black/10 to-transparent" />
        <div class="container relative mx-auto max-w-6xl px-4 py-5">
            <Link
                v-if="view_mode.is_member"
                :href="route('campaigns.show', campaign.id)"
                class="inline-flex items-center gap-1 text-xs uppercase tracking-wider text-white/70 hover:text-white"
            >
                ← {{ campaign.name }}
            </Link>
            <p v-else class="text-xs uppercase tracking-wider text-white/70">{{ campaign.name }}</p>
            <h1 class="mt-1 text-3xl font-black tracking-tight text-white drop-shadow-md">{{ crew.name }}</h1>
            <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-white/90">
                <span class="inline-flex items-center gap-1">
                    <Calendar class="h-3.5 w-3.5" />
                    Week {{ campaign.current_week }} / {{ campaign.length_weeks }}
                </span>
                <span v-if="crew.faction" class="inline-flex items-center gap-1">
                    <Swords class="h-3.5 w-3.5" />
                    {{ factionLabel }}
                </span>
                <span v-if="crew.keyword_one || crew.keyword_two" class="inline-flex items-center gap-1">
                    <Tag class="h-3.5 w-3.5" />
                    <span v-if="crew.keyword_one">{{ crew.keyword_one.name }}</span>
                    <span v-if="crew.keyword_one && crew.keyword_two"> + </span>
                    <span v-if="crew.keyword_two">{{ crew.keyword_two.name }}</span>
                </span>
            </p>
        </div>
    </div>

    <div class="container mx-auto max-w-6xl px-4 pb-16">
        <!-- Stat tiles + action buttons -->
        <div class="mt-4 flex flex-wrap items-stretch justify-between gap-3">
            <div class="flex flex-wrap gap-2">
                <div class="flex items-center gap-2 rounded-md border bg-card px-4 py-2 shadow-sm">
                    <div>
                        <p class="text-2xs uppercase tracking-wider text-muted-foreground">Scrip</p>
                        <p class="text-2xl font-bold tabular-nums">{{ crew.scrip }}</p>
                    </div>
                    <Button
                        aria-label="Adjust scrip"
                        v-if="view_mode.is_organizer"
                        size="icon"
                        variant="ghost"
                        class="h-6 w-6"
                        @click="adjustScripDialogOpen = true"
                    >
                        <Pencil class="h-3 w-3" />
                    </Button>
                </div>
                <div class="rounded-md border bg-card px-4 py-2 shadow-sm">
                    <p class="text-2xs uppercase tracking-wider text-muted-foreground">Campaign Rating</p>
                    <p
                        class="text-2xl font-bold tabular-nums"
                        :class="campaign_rating.value < 0 ? 'text-destructive' : campaign_rating.value > 0 ? 'text-primary' : ''"
                    >
                        {{ campaign_rating.value > 0 ? '+' : '' }}{{ campaign_rating.value }}
                    </p>
                </div>
                <div class="rounded-md border bg-card px-4 py-2 shadow-sm">
                    <p class="text-2xs uppercase tracking-wider text-muted-foreground">Arsenal</p>
                    <p class="text-2xl font-bold tabular-nums">
                        {{ totalArsenalSs }} <span class="text-xs font-normal text-muted-foreground">ss</span>
                    </p>
                </div>
                <div v-if="crew.total_wins > 0" class="rounded-md border bg-card px-4 py-2 shadow-sm">
                    <p class="text-2xs uppercase tracking-wider text-muted-foreground">Wins</p>
                    <p class="text-2xl font-bold tabular-nums">{{ crew.total_wins }}</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button size="sm" variant="outline" @click="copyShareLink"> <Copy class="mr-1 h-3 w-3" /> Share </Button>
                <Link :href="route('campaigns.crews.arsenal.print', [campaign.id, crew.share_code])">
                    <Button size="sm" variant="outline"> <Printer class="mr-1 h-3 w-3" /> Printable Download </Button>
                </Link>
                <!-- Pre-campaign: refine identity/keywords in the Leader Builder.
                     Post-campaign: full action/ability editing lives in the Card Creator
                     (faction, keywords, archetype, tag are locked once campaign starts). -->
                <Link
                    v-if="view_mode.is_owner && leader"
                    :href="
                        campaign.status !== 'planning'
                            ? route('tools.card_creator.edit', leader.id)
                            : route('campaigns.crews.leader.edit', [campaign.id, crew.share_code])
                    "
                >
                    <Button size="sm">Edit Leader</Button>
                </Link>
                <!-- Totem only ever exists once the campaign has left planning (it's
                     granted by a Tier-3 Totem Advancement during Aftermath, never
                     built up front like the Leader) — so unlike Edit Leader, there's
                     no pre-campaign builder branch to route to here. -->
                <Link v-if="view_mode.is_owner && totem" :href="route('tools.card_creator.edit', totem.id)">
                    <Button size="sm" variant="outline">Edit Totem</Button>
                </Link>
                <Button v-if="view_mode.is_owner && leader && card_arts?.length" size="sm" variant="outline" @click="openArtDialog('leader')"
                    >Leader Art</Button
                >
                <Button v-if="view_mode.is_owner && totem && card_arts?.length" size="sm" variant="outline" @click="openArtDialog('totem')"
                    >Totem Art</Button
                >
                <Button v-if="view_mode.is_owner && leader" size="sm" variant="destructive" @click="annihilateLeader"> Annihilate </Button>
                <Button v-if="view_mode.is_owner && !leader" size="sm" @click="startingAnew"> Starting Anew </Button>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <!-- Leader card -->
            <div class="lg:col-span-2">
                <Card>
                    <CardHeader class="flex-row items-center justify-between space-y-0">
                        <div class="flex items-center gap-2">
                            <CardTitle>Leader</CardTitle>
                            <Button
                                v-if="view_mode.is_owner && leader"
                                size="sm"
                                variant="ghost"
                                class="h-7 px-2 text-xs"
                                @click="openCharInjuries('leader')"
                            >
                                Injuries
                            </Button>
                        </div>
                        <a
                            v-if="leader?.combination_image"
                            :href="'/storage/' + cacheBustedImagePath(leader.combination_image, leader.card_image_generated_at)"
                            download
                            class="inline-flex h-8 items-center gap-1.5 rounded-md border px-3 text-xs font-medium text-foreground transition-colors hover:bg-accent"
                        >
                            <Download class="size-3.5" />
                            Download Card
                        </a>
                        <Button
                            v-else-if="leaderRendererProps"
                            size="sm"
                            variant="outline"
                            :disabled="exportingCard === 'leader'"
                            @click="exportCardImage('leader')"
                        >
                            <Download class="size-3.5" />
                            {{ exportingCard === 'leader' ? 'Exporting…' : 'Download Card' }}
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <div v-if="leader?.front_image" class="mx-auto w-full max-w-[280px] space-y-2">
                            <div class="relative">
                                <CharacterCardView
                                    :miniature="{
                                        id: leader.id,
                                        display_name: leader.display_name,
                                        slug: '',
                                        front_image: leader.front_image,
                                        back_image: leader.back_image,
                                        card_image_generated_at: leader.card_image_generated_at,
                                    }"
                                    :show-link="false"
                                    :show-collection="false"
                                />
                                <div
                                    v-if="cardRegenerating.leader"
                                    class="absolute inset-0 flex items-center justify-center rounded-md bg-background/70 text-xs font-medium text-muted-foreground"
                                >
                                    Regenerating card…
                                </div>
                            </div>
                            <div v-if="leader?.injury_names?.length" class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="inj in leader.injury_names"
                                    :key="`leader-i-${inj.id}`"
                                    variant="destructive"
                                    class="cursor-pointer text-2xs"
                                    role="button"
                                    tabindex="0"
                                    @click="viewInjury(inj)"
                                    @keydown.enter="viewInjury(inj)"
                                >
                                    {{ inj.name }}
                                </Badge>
                            </div>
                        </div>
                        <div v-else-if="leaderRendererProps" class="mx-auto w-full max-w-[500px] space-y-2">
                            <CardRenderer ref="leaderCardRendererRef" v-bind="leaderRendererProps" />
                            <div v-if="leader?.injury_names?.length" class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="inj in leader.injury_names"
                                    :key="`leader-i-${inj.id}`"
                                    variant="destructive"
                                    class="cursor-pointer text-2xs"
                                    role="button"
                                    tabindex="0"
                                    @click="viewInjury(inj)"
                                    @keydown.enter="viewInjury(inj)"
                                >
                                    {{ inj.name }}
                                </Badge>
                            </div>
                        </div>
                        <EmptyState v-else title="No leader yet" description="">
                            <template v-if="view_mode.is_owner" #action>
                                <Link :href="route('campaigns.crews.leader.edit', [campaign.id, crew.share_code])">
                                    <Button size="sm">Build Leader</Button>
                                </Link>
                            </template>
                        </EmptyState>
                    </CardContent>
                </Card>

                <Card v-if="totemRendererProps" class="mt-4">
                    <CardHeader class="flex-row items-center justify-between space-y-0">
                        <div class="flex items-center gap-2">
                            <CardTitle>Totem</CardTitle>
                            <Button
                                v-if="view_mode.is_owner && totem"
                                size="sm"
                                variant="ghost"
                                class="h-7 px-2 text-xs"
                                @click="openCharInjuries('totem')"
                            >
                                Injuries
                            </Button>
                        </div>
                        <a
                            v-if="totem?.combination_image"
                            :href="'/storage/' + cacheBustedImagePath(totem.combination_image, totem.card_image_generated_at)"
                            download
                            class="inline-flex h-8 items-center gap-1.5 rounded-md border px-3 text-xs font-medium text-foreground transition-colors hover:bg-accent"
                        >
                            <Download class="size-3.5" />
                            Download Card
                        </a>
                        <Button v-else size="sm" variant="outline" :disabled="exportingCard === 'totem'" @click="exportCardImage('totem')">
                            <Download class="size-3.5" />
                            {{ exportingCard === 'totem' ? 'Exporting…' : 'Download Card' }}
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <div v-if="totem?.front_image" class="mx-auto w-full max-w-[280px] space-y-2">
                            <div class="relative">
                                <CharacterCardView
                                    :miniature="{
                                        id: totem.id,
                                        display_name: totem.display_name,
                                        slug: '',
                                        front_image: totem.front_image,
                                        back_image: totem.back_image,
                                        card_image_generated_at: totem.card_image_generated_at,
                                    }"
                                    :show-link="false"
                                    :show-collection="false"
                                />
                                <div
                                    v-if="cardRegenerating.totem"
                                    class="absolute inset-0 flex items-center justify-center rounded-md bg-background/70 text-xs font-medium text-muted-foreground"
                                >
                                    Regenerating card…
                                </div>
                            </div>
                            <div v-if="totem?.injury_names?.length" class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="inj in totem.injury_names"
                                    :key="`totem-i-${inj.id}`"
                                    variant="destructive"
                                    class="cursor-pointer text-2xs"
                                    role="button"
                                    tabindex="0"
                                    @click="viewInjury(inj)"
                                    @keydown.enter="viewInjury(inj)"
                                >
                                    {{ inj.name }}
                                </Badge>
                            </div>
                        </div>
                        <div v-else class="mx-auto w-full max-w-[500px] space-y-2">
                            <CardRenderer ref="totemCardRendererRef" v-bind="totemRendererProps" />
                            <div v-if="totem?.injury_names?.length" class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="inj in totem.injury_names"
                                    :key="`totem-i-${inj.id}`"
                                    variant="destructive"
                                    class="cursor-pointer text-2xs"
                                    role="button"
                                    tabindex="0"
                                    @click="viewInjury(inj)"
                                    @keydown.enter="viewInjury(inj)"
                                >
                                    {{ inj.name }}
                                </Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Right column: Crew Card + XP track placeholder -->
            <div class="space-y-4">
                <Card>
                    <CardHeader>
                        <div class="flex items-center justify-between gap-2">
                            <CardTitle>Crew Card</CardTitle>
                            <div class="flex items-center gap-2">
                                <!-- Opens the Card Creator copy StartingArsenalController saves the
                                     starter effect into — not the shared CampaignCrewCard catalog
                                     row, which is admin-only content. Only exists once the owner has
                                     named (and thus saved) a crew card at least once. -->
                                <Link
                                    v-if="view_mode.is_owner && crew.crew_card_custom_upgrade_id"
                                    :href="route('tools.card_creator.upgrades.edit', crew.crew_card_custom_upgrade_id)"
                                >
                                    <Button size="sm" variant="outline">Edit Crew Card</Button>
                                </Link>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <!-- Combined card (starter front, every held Tier-4 borrow back, T2-22) —
                             shown as an actual flip card, same as Leader/Totem below, once generated. -->
                        <div v-if="crew.crew_card_front_image" class="mx-auto w-full max-w-[280px]">
                            <CharacterCardView
                                :miniature="{
                                    id: crew.id,
                                    display_name: crew.crew_card_display_name ?? crew.crew_card_effect?.name ?? 'Crew Card',
                                    slug: '',
                                    front_image: crew.crew_card_front_image,
                                    back_image: crew.crew_card_back_image,
                                    card_image_generated_at: crew.crew_card_generated_at,
                                }"
                                :show-link="false"
                                :show-collection="false"
                            />
                        </div>
                        <!-- Fallback text rendering while the combined image hasn't generated yet. -->
                        <template v-else>
                            <div v-if="crew.crew_card_effect" class="space-y-2">
                                <p class="font-medium">{{ crew.crew_card_display_name ?? crew.crew_card_effect.name }}</p>
                                <p v-if="crew.crew_card_choice" class="text-xs">
                                    <span class="font-semibold capitalize">{{ crew.crew_card_choice.type }}:</span> {{ crew.crew_card_choice.name }}
                                </p>
                                <p v-if="crew.crew_card_effect.body" class="text-xs text-muted-foreground">
                                    <GameText :text="crew.crew_card_effect.body" />
                                </p>
                                <div v-if="crew.crew_card_effect.abilities.length" class="space-y-1">
                                    <p class="text-2xs font-semibold uppercase tracking-wide text-muted-foreground">Abilities</p>
                                    <div v-for="ab in crew.crew_card_effect.abilities" :key="ab.id" class="text-xs">
                                        <span class="font-medium">{{ ab.name }}</span>
                                        <span v-if="ab.description" class="text-muted-foreground"> — <GameText :text="ab.description" /> </span>
                                    </div>
                                </div>
                                <div v-if="crew.crew_card_effect.actions.length" class="space-y-1">
                                    <p class="text-2xs font-semibold uppercase tracking-wide text-muted-foreground">Actions</p>
                                    <div v-for="ac in crew.crew_card_effect.actions" :key="ac.id" class="text-xs">
                                        <span class="font-medium">{{ ac.name }}</span>
                                        <span class="text-muted-foreground">
                                            ({{ ac.type }}<template v-if="ac.stat !== null">, {{ ac.stat }}</template
                                            >)</span
                                        >
                                        <span v-if="ac.description" class="text-muted-foreground"> — <GameText :text="ac.description" /> </span>
                                    </div>
                                </div>
                            </div>
                            <p v-else class="text-sm text-muted-foreground">
                                No crew card effect picked.
                                <Link
                                    v-if="view_mode.is_owner"
                                    :href="route('campaigns.crews.starting-arsenal.edit', [campaign.id, crew.share_code])"
                                    class="text-primary underline"
                                >
                                    Pick one
                                </Link>
                            </p>

                            <!-- Tier-4 borrowed effects (pg 32, 54) stack alongside the starter effect. -->
                            <div v-if="crew.crew_card_advancements.length" class="mt-3 space-y-3 border-t pt-3">
                                <p class="text-2xs font-semibold uppercase tracking-wide text-muted-foreground">Borrowed Effects (Tier 4)</p>
                                <div v-for="adv in crew.crew_card_advancements" :key="adv.id" class="space-y-1">
                                    <p class="text-sm font-medium">{{ adv.effect?.name }}</p>
                                    <p v-if="adv.effect?.body" class="text-xs text-muted-foreground">
                                        <GameText :text="adv.effect.body" />
                                    </p>
                                </div>
                            </div>
                        </template>
                    </CardContent>
                </Card>

                <Card v-if="(crew_card_items?.length ?? 0) > 0 || view_mode.is_owner">
                    <CardHeader>
                        <CardTitle>Tokens &amp; Markers</CardTitle>
                        <p class="text-2xs text-muted-foreground">
                            Gathered from your arsenal and crew card effects<template v-if="view_mode.is_owner">; add any the list missed</template>.
                        </p>
                    </CardHeader>
                    <CardContent class="space-y-3">
                        <ul v-if="crew_card_items?.length" class="space-y-1.5">
                            <li v-for="item in crew_card_items" :key="`${item.type}-${item.id}`" class="flex items-start gap-2 text-sm">
                                <Badge variant="outline" class="mt-0.5 shrink-0 text-2xs capitalize">{{ item.type }}</Badge>
                                <div class="min-w-0 flex-1">
                                    <span class="font-medium">{{ item.name }}</span>
                                    <span v-if="item.description" class="text-xs text-muted-foreground">
                                        — <GameText :text="item.description"
                                    /></span>
                                </div>
                                <button
                                    v-if="view_mode.is_owner && item.manual"
                                    type="button"
                                    class="shrink-0 rounded p-0.5 text-muted-foreground hover:text-destructive"
                                    :aria-label="`Remove ${item.name}`"
                                    @click="removeCardItem(item.type, item.id)"
                                >
                                    <X class="size-3.5" />
                                </button>
                            </li>
                        </ul>
                        <p v-else class="text-xs text-muted-foreground">Nothing yet.</p>
                        <div v-if="view_mode.is_owner" class="space-y-1 border-t pt-3">
                            <Input v-model="cardItemSearch" placeholder="Add a token or marker…" aria-label="Search tokens and markers" />
                            <div v-if="cardItemSearch.trim()" class="max-h-48 overflow-y-auto">
                                <button
                                    v-for="opt in cardItemOptions"
                                    :key="`${opt.type}-${opt.id}`"
                                    type="button"
                                    class="flex w-full items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors hover:bg-accent"
                                    @click="addCardItem(opt.type, opt.id)"
                                >
                                    <span class="truncate">{{ opt.name }}</span>
                                    <Badge variant="outline" class="shrink-0 text-2xs capitalize">{{ opt.type }}</Badge>
                                </button>
                                <p v-if="!cardItemOptions.length" class="py-2 text-center text-xs text-muted-foreground">No matches</p>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="space-y-3">
                        <div>
                            <CardTitle>Leadership Experience</CardTitle>
                            <p class="text-2xs text-muted-foreground">
                                XP track (pg 31) — fills from logged games via the Aftermath's Advance Leader step.
                                <span v-if="xpTrack.length" class="font-medium">{{ xpFilled }} / {{ xpTrack.length }} earned.</span>
                            </p>
                        </div>
                        <div v-if="view_mode.is_owner && leader" class="flex shrink-0 items-center gap-1.5">
                            <Input
                                v-model.number="xpAdjustAmount"
                                type="number"
                                placeholder="±N"
                                aria-label="Set experience — signed delta in boxes"
                                title="Set experience — signed delta in boxes"
                                class="h-8 w-16 text-xs"
                            />
                            <Button size="sm" variant="outline" :disabled="!xpAdjustAmount" @click="adjustLeaderXp">Set XP</Button>
                            <Button size="sm" variant="destructive" @click="respecLeader">Respec</Button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <!-- Real 39-box track from the leader's xp_track; numbered boxes are advancement tiers. -->
                        <div v-if="xpTrack.length" class="grid-cols-13 grid gap-0.5">
                            <div
                                v-for="box in xpTrack"
                                :key="box.index"
                                class="relative flex aspect-square items-center justify-center rounded-sm border text-2xs"
                                :class="box.filled ? 'border-primary bg-primary/70 text-primary-foreground' : 'bg-muted/30'"
                                :title="box.tier ? `Tier ${box.tier} advancement` : undefined"
                            >
                                <span v-if="box.tier" class="font-bold">{{ box.tier }}</span>
                            </div>
                        </div>
                        <p v-else class="text-sm text-muted-foreground">No leader yet.</p>

                        <!-- Advancement slots — one per earned (filled) numbered box. Owners
                             log what they took; everyone sees the result. -->
                        <div v-if="advancementSlots.length" class="mt-3 space-y-1.5">
                            <p class="text-2xs font-semibold uppercase tracking-wide text-muted-foreground">Advancements</p>
                            <div v-for="slot in advancementSlots" :key="slot.position" class="rounded-md border p-2 text-xs">
                                <!-- Logged — not individually removable (pg 31); use Respec above to
                                     undo the whole track at once. -->
                                <div v-if="takenByPosition[slot.position]" class="flex items-center gap-2">
                                    <Badge variant="outline" class="text-2xs">Tier {{ slot.tier }}</Badge>
                                    {{ advancementName(takenByPosition[slot.position]) }}
                                </div>
                                <!-- Owner picker for an empty slot -->
                                <div
                                    v-else-if="view_mode.is_owner && drafts[slot.position] && slot.position === firstUnresolvedPosition"
                                    class="space-y-2"
                                >
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <Badge variant="outline" class="text-2xs">Tier {{ slot.tier }}</Badge>
                                        <Select
                                            :model-value="drafts[slot.position].source_table"
                                            @update:model-value="
                                                (v) => {
                                                    drafts[slot.position].source_table = v as string;
                                                    drafts[slot.position].catalog_id = null;
                                                    drafts[slot.position].crew_card_item_type = null;
                                                    drafts[slot.position].crew_card_source_id = null;
                                                    drafts[slot.position].target_type = 'leader';
                                                    drafts[slot.position].target_equipment_id = null;
                                                    drafts[slot.position].applied_to_action_id = null;
                                                    drafts[slot.position].free_choice_source_id = null;
                                                    drafts[slot.position].free_choice_source_character_id = null;
                                                    drafts[slot.position].free_choice_label = null;
                                                    drafts[slot.position].crew_card_choice_id = null;
                                                }
                                            "
                                        >
                                            <SelectTrigger class="h-8 w-auto gap-1 text-foreground">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem v-for="opt in tableOptionsForTier(slot.tier)" :key="opt.value" :value="opt.value">
                                                    {{ opt.label }}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <Select
                                            :model-value="
                                                selectedDraftRow(slot.position) ? rowIdentity(selectedDraftRow(slot.position)!) : '__none__'
                                            "
                                            @update:model-value="
                                                (v) => {
                                                    const row =
                                                        v === '__none__'
                                                            ? null
                                                            : eligibleCatalogRows(drafts[slot.position].source_table).find(
                                                                  (r) => rowIdentity(r) === v,
                                                              );
                                                    drafts[slot.position].catalog_id = row?.id ?? null;
                                                    drafts[slot.position].crew_card_item_type = row?.item_type ?? null;
                                                    drafts[slot.position].crew_card_source_id = row?.source_id ?? null;
                                                    drafts[slot.position].applied_to_action_index = -1;
                                                    drafts[slot.position].applied_to_action_id = null;
                                                    drafts[slot.position].crew_card_choice_id = null;
                                                }
                                            "
                                        >
                                            <SelectTrigger class="h-8 min-w-0 flex-1 text-foreground">
                                                <SelectValue placeholder="— pick —" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="__none__">— pick —</SelectItem>
                                                <SelectItem
                                                    v-for="row in eligibleCatalogRows(drafts[slot.position].source_table)"
                                                    :key="rowIdentity(row)"
                                                    :value="rowIdentity(row)"
                                                >
                                                    {{ row.name }}<template v-if="row.source === 'crew_upgrade'"> (keyword-matched)</template>
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <Button size="sm" @click="logAdvancement(slot.position)">Log</Button>
                                    </div>
                                    <!-- Crew Card: tokens/markers a keyword-matched Crew Card Upgrade grants directly (pg 32, 54) -->
                                    <p
                                        v-if="
                                            drafts[slot.position].source_table === 'crew_card' &&
                                            ((selectedDraftRow(slot.position)?.tokens?.length ?? 0) > 0 ||
                                                (selectedDraftRow(slot.position)?.markers?.length ?? 0) > 0)
                                        "
                                        class="text-2xs text-muted-foreground"
                                    >
                                        Also grants:
                                        <template v-for="t in selectedDraftRow(slot.position)?.tokens ?? []" :key="'t' + t.id"
                                            >{{ t.name }} token
                                        </template>
                                        <template v-for="m in selectedDraftRow(slot.position)?.markers ?? []" :key="'m' + m.id"
                                            >{{ m.name }} marker
                                        </template>
                                    </p>
                                    <!-- Any Joker: search for the free action/ability pick (non-master/totem ally, cost <= 10, pg 49/51) -->
                                    <div v-if="isSelectedRowJoker(slot.position)" class="space-y-1 rounded border p-2">
                                        <p v-if="drafts[slot.position].free_choice_label" class="text-xs font-medium">
                                            Picked: {{ drafts[slot.position].free_choice_label }}
                                            <button
                                                type="button"
                                                class="ml-2 text-2xs text-muted-foreground underline"
                                                @click="
                                                    drafts[slot.position].free_choice_source_id = null;
                                                    drafts[slot.position].free_choice_source_character_id = null;
                                                    drafts[slot.position].free_choice_label = null;
                                                "
                                            >
                                                change
                                            </button>
                                        </p>
                                        <template v-else>
                                            <Input
                                                v-model="jokerSearch[slot.position]"
                                                placeholder="Search actions/abilities on an eligible ally (cost ≤ 10)…"
                                                class="h-8 text-xs"
                                                @input="searchJokerChoice(slot.position)"
                                            />
                                            <ul v-if="jokerResults[slot.position]?.length" class="max-h-40 space-y-1 overflow-y-auto text-xs">
                                                <li
                                                    v-for="r in jokerResults[slot.position]"
                                                    :key="r.id"
                                                    class="cursor-pointer rounded px-2 py-1 hover:bg-muted"
                                                    @click="pickJokerChoice(slot.position, r)"
                                                >
                                                    {{ r.name }}
                                                </li>
                                            </ul>
                                        </template>
                                    </div>
                                    <!-- Crew Card: constrained pick for a chosen effect that itself requires a token/marker/upgrade (pg 17-18). -->
                                    <div
                                        v-if="
                                            drafts[slot.position].source_table === 'crew_card' &&
                                            drafts[slot.position].catalog_id !== null &&
                                            requiredCrewCardChoiceType(slot.position)
                                        "
                                        class="rounded-md border border-primary/30 bg-primary/5 p-2"
                                    >
                                        <Label class="text-2xs font-medium">
                                            Choose a {{ requiredCrewCardChoiceType(slot.position) }} — listed on a crew card of a master sharing your
                                            keywords
                                        </Label>
                                        <Select
                                            :model-value="drafts[slot.position].crew_card_choice_id?.toString() ?? '__none__'"
                                            @update:model-value="
                                                (v) =>
                                                    (drafts[slot.position].crew_card_choice_id =
                                                        v === '__none__'
                                                            ? null
                                                            : (crewCardChoiceOptionsFor(slot.position).find((o) => o.id.toString() === v)?.id ??
                                                              null))
                                            "
                                        >
                                            <SelectTrigger class="mt-1 h-8 w-full text-xs text-foreground">
                                                <SelectValue :placeholder="`— pick a ${requiredCrewCardChoiceType(slot.position)} —`" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="__none__">— pick a {{ requiredCrewCardChoiceType(slot.position) }} —</SelectItem>
                                                <SelectItem
                                                    v-for="opt in crewCardChoiceOptionsFor(slot.position)"
                                                    :key="opt.id"
                                                    :value="opt.id.toString()"
                                                    >{{ opt.name }}</SelectItem
                                                >
                                            </SelectContent>
                                        </Select>
                                        <p v-if="crewCardChoiceOptionsFor(slot.position).length === 0" class="mt-1 text-2xs text-muted-foreground">
                                            No eligible {{ requiredCrewCardChoiceType(slot.position) }}s found for your keywords.
                                        </p>
                                    </div>
                                    <!-- Totem advancement: name, size, base inputs -->
                                    <div v-if="drafts[slot.position].source_table === 'totem'" class="flex flex-wrap gap-2">
                                        <Input
                                            v-model="drafts[slot.position].totem_name"
                                            placeholder="Totem name (optional)"
                                            class="h-8 min-w-[160px] flex-1"
                                        />
                                        <Select
                                            :model-value="drafts[slot.position].totem_size?.toString() ?? '__none__'"
                                            @update:model-value="(v) => (drafts[slot.position].totem_size = v === '__none__' ? null : Number(v))"
                                        >
                                            <SelectTrigger class="h-8 w-auto gap-1 text-foreground">
                                                <SelectValue placeholder="— size —" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="__none__">— size —</SelectItem>
                                                <SelectItem value="1">Size 1</SelectItem>
                                                <SelectItem value="2">Size 2</SelectItem>
                                                <SelectItem value="3">Size 3</SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <Select v-model="drafts[slot.position].totem_base">
                                            <SelectTrigger class="h-8 w-auto gap-1 text-foreground">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="30mm">30mm base</SelectItem>
                                                <SelectItem value="40mm">40mm base</SelectItem>
                                                <SelectItem value="50mm">50mm base</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <!-- Attack/tactical mod: pick what to affect (Leader/Totem/Equipment), then which action -->
                                    <div
                                        v-if="
                                            (drafts[slot.position].source_table === 'attack_mod' ||
                                                drafts[slot.position].source_table === 'tactical_mod') &&
                                            drafts[slot.position].catalog_id !== null
                                        "
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <Label class="shrink-0 text-2xs text-muted-foreground">Affects:</Label>
                                        <Select
                                            :model-value="drafts[slot.position].target_type"
                                            @update:model-value="
                                                (v) => {
                                                    drafts[slot.position].target_type = v as 'leader' | 'totem' | 'equipment';
                                                    drafts[slot.position].target_equipment_id = null;
                                                    drafts[slot.position].applied_to_action_index = -1;
                                                    drafts[slot.position].applied_to_action_id = null;
                                                }
                                            "
                                        >
                                            <SelectTrigger class="h-8 w-auto gap-1 text-foreground">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="leader">Leader</SelectItem>
                                                <SelectItem v-if="totem" value="totem">Totem</SelectItem>
                                                <SelectItem v-if="equipment.length" value="equipment">Equipment</SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <Select
                                            v-if="drafts[slot.position].target_type === 'equipment'"
                                            :model-value="drafts[slot.position].target_equipment_id?.toString() ?? '__none__'"
                                            @update:model-value="
                                                (v) => {
                                                    drafts[slot.position].target_equipment_id = v === '__none__' ? null : Number(v);
                                                    drafts[slot.position].applied_to_action_index = -1;
                                                    drafts[slot.position].applied_to_action_id = null;
                                                }
                                            "
                                        >
                                            <SelectTrigger class="h-8 min-w-0 flex-1 text-foreground">
                                                <SelectValue placeholder="— pick equipment —" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="__none__">— pick equipment —</SelectItem>
                                                <SelectItem v-for="opt in equipmentTargetOptions" :key="opt.id" :value="opt.id.toString()">
                                                    {{ opt.label }}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <template v-if="targetActionOptions(slot.position).length">
                                            <Label class="shrink-0 text-2xs text-muted-foreground">Action:</Label>
                                            <Select
                                                :model-value="
                                                    (drafts[slot.position].target_type === 'equipment'
                                                        ? drafts[slot.position].applied_to_action_id
                                                        : drafts[slot.position].applied_to_action_index
                                                    )?.toString() ?? '-1'
                                                "
                                                @update:model-value="
                                                    (v) => {
                                                        const val = Number(v);
                                                        if (drafts[slot.position].target_type === 'equipment') {
                                                            drafts[slot.position].applied_to_action_id = val;
                                                        } else {
                                                            drafts[slot.position].applied_to_action_index = val;
                                                        }
                                                    }
                                                "
                                            >
                                                <SelectTrigger class="h-8 flex-1 text-foreground">
                                                    <SelectValue placeholder="— select action —" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="-1">— select action —</SelectItem>
                                                    <SelectItem
                                                        v-for="a in targetActionOptions(slot.position)"
                                                        :key="a.ref"
                                                        :value="a.ref.toString()"
                                                    >
                                                        {{ a.name }}
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </template>
                                    </div>
                                    <!-- Action/Ability/Summoning: pick what to affect (Leader/Totem) -->
                                    <div
                                        v-if="
                                            (drafts[slot.position].source_table === 'action' ||
                                                drafts[slot.position].source_table === 'ability' ||
                                                drafts[slot.position].source_table === 'summoning') &&
                                            drafts[slot.position].catalog_id !== null
                                        "
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <Label class="shrink-0 text-2xs text-muted-foreground">Affects:</Label>
                                        <Select
                                            :model-value="
                                                drafts[slot.position].target_type === 'equipment' ? 'leader' : drafts[slot.position].target_type
                                            "
                                            @update:model-value="(v) => (drafts[slot.position].target_type = v as 'leader' | 'totem')"
                                        >
                                            <SelectTrigger class="h-8 w-auto gap-1 text-xs text-foreground">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="leader">Leader</SelectItem>
                                                <SelectItem v-if="totem" value="totem">Totem</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <!-- Full card preview for the selected advancement -->
                                    <template v-if="selectedDraftRow(slot.position)">
                                        <ActionCard
                                            v-if="
                                                drafts[slot.position].source_table === 'action' || drafts[slot.position].source_table === 'summoning'
                                            "
                                            :action="selectedDraftRow(slot.position)!"
                                            :hide-footer="true"
                                        />
                                        <AbilityCard
                                            v-else-if="drafts[slot.position].source_table === 'ability'"
                                            :ability="selectedDraftRow(slot.position)!"
                                            :hide-footer="true"
                                        />
                                        <TriggerCard
                                            v-else-if="
                                                drafts[slot.position].source_table === 'attack_mod' ||
                                                drafts[slot.position].source_table === 'tactical_mod'
                                            "
                                            :trigger="selectedDraftRow(slot.position)!"
                                        >
                                            <template #footer></template>
                                        </TriggerCard>
                                        <p
                                            v-else-if="selectedDraftRow(slot.position)?.body"
                                            class="rounded-md border p-2 text-xs leading-relaxed text-muted-foreground"
                                        >
                                            <GameText :text="selectedDraftRow(slot.position)!.body!" />
                                        </p>
                                    </template>
                                </div>
                                <!-- Owner picker locked — pg 31: resolve earlier earned boxes first -->
                                <div v-else-if="view_mode.is_owner && drafts[slot.position]" class="text-muted-foreground">
                                    <Badge variant="outline" class="text-2xs">Tier {{ slot.tier }}</Badge> — resolve box
                                    {{ firstUnresolvedPosition }} first
                                </div>
                                <!-- Viewer, not yet chosen -->
                                <div v-else class="text-muted-foreground">
                                    <Badge variant="outline" class="text-2xs">Tier {{ slot.tier }}</Badge> — not chosen yet
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>

        <!-- Arsenal models -->
        <Card class="mt-6">
            <CardHeader>
                <div class="flex items-center justify-between gap-2">
                    <CardTitle>Arsenal Models ({{ crew.arsenal_models.length }})</CardTitle>
                    <Button v-if="view_mode.is_owner" size="sm" variant="outline" @click="addUnitDialogOpen = true">
                        <Plus class="size-3.5" />
                        Add Unit
                    </Button>
                </div>
            </CardHeader>
            <CardContent>
                <div v-if="crew.arsenal_models.length" class="grid gap-2 md:grid-cols-2 lg:grid-cols-3">
                    <div
                        v-for="model in crew.arsenal_models"
                        :key="model.id"
                        :class="['cursor-pointer rounded-md border p-3 text-sm', CARD_HOVER]"
                        @click="viewUnit(model)"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <!-- A nickname is the model's identity at the table — show it as
                                     the primary line, with the actual unit name demoted to a
                                     small line underneath (reversed from before). -->
                                <button type="button" class="block w-full text-left" @click.stop="viewUnit(model)">
                                    <span class="block truncate font-medium">
                                        {{ model.label || model.character?.display_name || model.custom_character?.display_name || '—' }}
                                    </span>
                                    <span v-if="model.label" class="block truncate text-2xs text-muted-foreground">
                                        {{ model.character?.display_name || model.custom_character?.display_name }}
                                    </span>
                                </button>
                                <p class="flex items-center gap-1 text-2xs text-muted-foreground">
                                    {{ model.character?.station || model.custom_character?.station }}
                                    <Badge v-if="model.custom_character" variant="outline" class="text-2xs">Custom</Badge>
                                </p>
                            </div>
                            <Badge variant="outline" class="shrink-0 text-2xs tabular-nums">
                                {{ model.character?.cost ?? model.custom_character?.cost ?? 0 }} ss
                            </Badge>
                        </div>
                        <div
                            v-if="
                                model.injuries.length ||
                                model.gained_characteristics.length ||
                                model.lucky_miss.length ||
                                model.gained_abilities.length ||
                                model.mutagen_abilities.length ||
                                model.upgrades.length ||
                                model.acquired_via === 'doppelganger' ||
                                model.acquired_via === 'traitor'
                            "
                            class="mt-2 flex flex-wrap gap-1"
                        >
                            <Badge v-if="model.acquired_via === 'doppelganger'" variant="secondary" class="text-2xs">Doppelganger</Badge>
                            <Badge v-if="model.acquired_via === 'traitor'" variant="secondary" class="text-2xs">Defected</Badge>
                            <Badge
                                v-for="inj in model.injuries"
                                :key="`i-${inj.id}`"
                                variant="destructive"
                                class="cursor-pointer text-2xs"
                                role="button"
                                tabindex="0"
                                @click.stop="viewInjury(inj)"
                                @keydown.enter.stop="viewInjury(inj)"
                            >
                                {{ inj.name }}
                            </Badge>
                            <Badge v-for="ch in model.gained_characteristics" :key="`c-${ch}`" variant="outline" class="text-2xs">{{ ch }}</Badge>
                            <!-- pg 36: only show the ability a Lucky Miss result grants, not
                                 also its own flavor name — the ability badge already implies
                                 the Lucky Miss happened. Fall back to the raw name only for a
                                 flavor-only Lucky Miss result that grants no ability at all,
                                 so that doesn't go silently unrecorded. -->
                            <template v-if="!model.gained_abilities.length">
                                <Badge
                                    v-for="lm in model.lucky_miss"
                                    :key="`l-${lm}`"
                                    class="bg-green-600 text-2xs text-white hover:bg-green-600"
                                    title="Lucky Miss result"
                                >
                                    {{ lm }}
                                </Badge>
                            </template>
                            <Badge
                                v-for="ab in model.gained_abilities"
                                :key="`a-${ab.id}`"
                                class="cursor-pointer bg-blue-600 text-2xs text-white hover:bg-blue-600"
                                role="button"
                                tabindex="0"
                                title="Ability gained from a Lucky Miss result"
                                @click.stop="viewGainedAbility(ab)"
                                @keydown.enter.stop="viewGainedAbility(ab)"
                            >
                                {{ ab.name }}
                            </Badge>
                            <Badge
                                v-for="ab in model.mutagen_abilities"
                                :key="`m-${ab.id}`"
                                class="cursor-pointer bg-teal-600 text-2xs text-white hover:bg-teal-600"
                                role="button"
                                tabindex="0"
                                title="Ability from the leader ability advancement table (Mutagen Injector)"
                                @click.stop="viewGainedAbility(ab)"
                                @keydown.enter.stop="viewGainedAbility(ab)"
                            >
                                {{ ab.name }}
                            </Badge>
                            <!-- Crew Card actions/abilities this Unit currently qualifies
                                 for (pg 15-16) — computed, not something attached to the
                                 model itself. -->
                            <Badge
                                v-for="up in model.upgrades"
                                :key="`up-${up.type}-${up.id}`"
                                variant="outline"
                                class="border-purple-500/50 text-2xs text-purple-600 dark:text-purple-400"
                                title="Crew Card upgrade"
                            >
                                {{ up.name }}
                            </Badge>
                        </div>
                    </div>
                </div>
                <p v-else class="text-sm text-muted-foreground">
                    Empty.
                    <Link
                        v-if="view_mode.is_owner"
                        :href="route('campaigns.crews.starting-arsenal.edit', [campaign.id, crew.share_code])"
                        class="text-primary underline"
                    >
                        Pick starting arsenal
                    </Link>
                </p>
            </CardContent>
        </Card>

        <!-- Crew Card upgrades available across the whole roster — dedupes what's
             otherwise only shown scattered per-model above (pg 15-16). -->
        <Card v-if="available_crew_upgrades.length" class="mt-6">
            <CardHeader>
                <CardTitle>Available Upgrades ({{ available_crew_upgrades.length }})</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-wrap gap-1.5">
                <Badge
                    v-for="up in available_crew_upgrades"
                    :key="`avail-up-${up.type}-${up.id}`"
                    variant="outline"
                    class="border-purple-500/50 text-2xs text-purple-600 dark:text-purple-400"
                >
                    {{ up.name }}
                </Badge>
            </CardContent>
        </Card>

        <!-- Equipment — listed below the models (like the crew builder) -->
        <Card class="mt-6">
            <CardHeader>
                <div class="flex items-center justify-between gap-2">
                    <CardTitle>Equipment ({{ equipment.length }})</CardTitle>
                    <Button v-if="view_mode.is_owner" size="sm" variant="outline" @click="addEquipmentDialogOpen = true">
                        <Plus class="size-3.5" />
                        Add Equipment
                    </Button>
                </div>
            </CardHeader>
            <CardContent>
                <div v-if="equipment.length" class="grid gap-2 md:grid-cols-2 lg:grid-cols-3">
                    <div
                        v-for="eq in equipment"
                        :key="eq.id"
                        role="button"
                        tabindex="0"
                        :class="['flex cursor-pointer items-start justify-between gap-2 rounded-md border p-3 text-sm', CARD_HOVER]"
                        @click="viewEquipment(eq)"
                        @keydown.enter="viewEquipment(eq)"
                    >
                        <img v-if="eq.front_image" :src="'/storage/' + eq.front_image" :alt="eq.name" class="size-10 shrink-0 rounded object-cover" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ eq.name }}</p>
                            <p class="text-2xs capitalize text-muted-foreground">{{ eq.source.replace(/_/g, ' ') }}</p>
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-1">
                            <Badge v-if="eq.locked" variant="outline" class="text-2xs" title="Advancement attached — must keep this equipment">
                                🔒 Locked
                            </Badge>
                            <Badge
                                v-if="eq.excludes_from_cr"
                                variant="outline"
                                class="text-2xs"
                                title="This equipment never counts towards your campaign rating"
                            >
                                Free (no CR)
                            </Badge>
                            <Badge v-if="eq.br != null" variant="outline" class="text-2xs tabular-nums">BR {{ eq.br }}</Badge>
                            <Badge v-if="eq.cc != null" variant="outline" class="text-2xs tabular-nums">{{ eq.cc }} cc</Badge>
                        </div>
                    </div>
                </div>
                <EmptyState v-else compact title="No equipment yet" description="Earned through Aftermath Barter." />
            </CardContent>
        </Card>

        <!-- Advancement log — every Leadership advancement taken, from the
             Aftermath's Advance-Leader step or logged here on the sheet. -->
        <Card class="mt-6">
            <CardHeader>
                <CardTitle>Advancement Log</CardTitle>
                <p class="text-2xs text-muted-foreground">Earned via Aftermath Phase 4 (Advance Leader) or logged per box above.</p>
            </CardHeader>
            <CardContent>
                <ul v-if="leader_advancements.length" class="space-y-1.5">
                    <li
                        v-for="a in [...leader_advancements].sort((x, y) => x.position_in_xp_track - y.position_in_xp_track)"
                        :key="a.id"
                        class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 rounded-md border p-2 text-sm"
                    >
                        <span class="flex flex-wrap items-center gap-2">
                            <Badge variant="outline" class="text-2xs">Box {{ a.position_in_xp_track + 1 }}</Badge>
                            <span class="text-muted-foreground">{{ SOURCE_TABLE_LABELS[a.source_table] ?? a.source_table.replace(/_/g, ' ') }}</span>
                            <span class="font-medium">{{ advancementChainLabel(a) }}</span>
                            <span v-if="advancementContext(a)" class="text-2xs text-muted-foreground">{{ advancementContext(a) }}</span>
                        </span>
                        <span v-if="a.acquired_at" class="text-2xs text-muted-foreground">{{ new Date(a.acquired_at).toLocaleDateString() }}</span>
                    </li>
                </ul>
                <EmptyState v-else compact title="No advancements yet" description="" />
            </CardContent>
        </Card>

        <!-- Story log — optional per-game journal entries, chronological. -->
        <Card class="mt-6">
            <CardHeader>
                <CardTitle>Story Log</CardTitle>
                <p class="text-2xs text-muted-foreground">Your crew's background, then optional notes written at the end of each logged game.</p>
            </CardHeader>
            <CardContent>
                <div class="mb-4 rounded-md border bg-muted/30 p-3 text-sm">
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Crew background</h3>
                        <Button
                            v-if="view_mode.is_owner && !editingCrewStory"
                            size="sm"
                            variant="ghost"
                            class="h-6 px-2 text-2xs"
                            @click="startEditCrewStory"
                        >
                            <Pencil class="mr-1 size-3" /> {{ crew.story_note ? 'Edit' : 'Write' }}
                        </Button>
                    </div>
                    <div v-if="editingCrewStory" class="space-y-2">
                        <Textarea v-model="crewStoryDraft" rows="5" maxlength="5000" placeholder="Who is your crew? Where did they come from?" />
                        <div class="flex gap-2">
                            <Button size="sm" @click="submitCrewStory">Save</Button>
                            <Button size="sm" variant="outline" @click="editingCrewStory = false">Cancel</Button>
                        </div>
                    </div>
                    <p v-else-if="crew.story_note" class="whitespace-pre-line">{{ crew.story_note }}</p>
                    <p v-else class="text-xs text-muted-foreground">No background written yet.</p>
                </div>
                <ul v-if="story_log.length" class="space-y-2">
                    <li v-for="entry in story_log" :key="entry.id" class="rounded-md border p-3 text-sm">
                        <div class="mb-1 flex items-center gap-2 text-2xs text-muted-foreground">
                            <Badge v-if="entry.week_number != null" variant="outline" class="text-2xs">Week {{ entry.week_number }}</Badge>
                            <span>{{ new Date(entry.created_at).toLocaleDateString() }}</span>
                            <!-- Prefer the actual completed game's results (games.summary).
                                 A manually-logged game (solo, or a duel campaign game logged
                                 without a live tracker session) never gets a base_game_id, so
                                 falls back to: the Aftermath wizard while still open (so the
                                 player can resume it), or the lightweight recap once locked
                                 (Aftermath itself shows nothing but a one-line "Aftermath
                                 Complete" banner at that point).
                                 Owner-only: CampaignAftermathController::show()/recap() gate
                                 on crew ownership, same condition as view_mode.is_owner. -->
                            <Link
                                v-if="view_mode.is_owner"
                                :href="
                                    entry.game_uuid
                                        ? route('games.summary', entry.game_uuid)
                                        : entry.locked
                                          ? route('campaigns.aftermaths.recap', entry.id)
                                          : route('campaigns.aftermaths.show', entry.id)
                                "
                                class="text-primary underline"
                            >
                                View Game Log
                            </Link>
                            <button
                                v-if="view_mode.is_owner && editingStoryId !== entry.id"
                                class="ml-auto inline-flex items-center gap-1 text-muted-foreground hover:text-foreground"
                                @click="startEditStory(entry)"
                            >
                                <Pencil class="h-3 w-3" /> Edit
                            </button>
                        </div>
                        <div v-if="editingStoryId === entry.id" class="space-y-2">
                            <Textarea v-model="storyDraft" rows="3" placeholder="What happened this game?" />
                            <div class="flex gap-2">
                                <Button size="sm" @click="submitEditStory(entry.id)">Save</Button>
                                <Button size="sm" variant="outline" @click="cancelEditStory">Cancel</Button>
                            </div>
                        </div>
                        <template v-else>
                            <p v-if="entry.story_entry" class="whitespace-pre-wrap">{{ entry.story_entry }}</p>
                            <p v-else class="italic text-muted-foreground">No story written for this game.</p>
                        </template>
                        <p v-if="storyTallyParts(entry.tally).length" class="mt-1.5 text-2xs text-muted-foreground">
                            {{ storyTallyParts(entry.tally).join(' · ') }}
                        </p>
                    </li>
                </ul>
                <EmptyState v-else compact title="No story entries yet" description="Written at the end of Log Game, if you want one." />
            </CardContent>
        </Card>

        <!-- Card viewer — equipment / injury. -->
        <Dialog :open="viewCard !== null" @update:open="closeViewCard">
            <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ viewCard?.title }}</DialogTitle>
                </DialogHeader>

                <!-- Equipment -->
                <div v-if="viewCard?.kind === 'equipment'" class="space-y-2 text-sm">
                    <img
                        v-if="viewCard.equipment.front_image"
                        :src="'/storage/' + viewCard.equipment.front_image"
                        :alt="viewCard.equipment.name"
                        class="mx-auto max-h-[40vh] max-w-full rounded-md border-2 object-contain"
                    />
                    <div class="flex flex-wrap gap-1.5">
                        <Badge variant="outline" class="text-2xs capitalize">{{ viewCard.equipment.source.replace(/_/g, ' ') }}</Badge>
                        <Badge v-if="viewCard.equipment.excludes_from_cr" variant="outline" class="text-2xs">Free (no CR)</Badge>
                        <Badge v-if="viewCard.equipment.br != null" variant="outline" class="text-2xs tabular-nums"
                            >BR {{ viewCard.equipment.br }}</Badge
                        >
                        <Badge v-if="viewCard.equipment.cc != null" variant="outline" class="text-2xs tabular-nums"
                            >{{ viewCard.equipment.cc }} cc</Badge
                        >
                    </div>
                    <!-- The card (image + Ability/Action cards) already carries the rules
                         text — the raw description is only shown as a fallback when none
                         of that exists, instead of always repeating it underneath. -->
                    <template v-if="!viewCard.equipment.front_image && !viewCard.equipment.abilities.length && !viewCard.equipment.actions.length">
                        <p v-if="viewCard.equipment.description" class="text-xs leading-relaxed text-muted-foreground">
                            <GameText :text="viewCard.equipment.description" />
                        </p>
                        <p v-else class="text-xs text-muted-foreground">No rules text recorded for this equipment.</p>
                    </template>
                    <div v-if="viewCard.equipment.abilities.length" class="space-y-2">
                        <p class="text-2xs font-semibold uppercase tracking-wide text-muted-foreground">Abilities</p>
                        <AbilityCard v-for="ab in viewCard.equipment.abilities" :key="`eqab-${ab.id}`" :ability="ab" :hide-footer="true" />
                    </div>
                    <div v-if="viewCard.equipment.actions.length" class="space-y-2">
                        <p class="text-2xs font-semibold uppercase tracking-wide text-muted-foreground">Actions</p>
                        <ActionCard v-for="ac in viewCard.equipment.actions" :key="`eqac-${ac.id}`" :action="ac" :hide-footer="true" />
                    </div>
                    <div v-if="viewCard.equipment.applied_effects.length" class="space-y-1 rounded border p-2">
                        <p class="text-2xs font-semibold uppercase tracking-wide text-muted-foreground">
                            🔒 Leader Advancements attached to this equipment
                        </p>
                        <p v-for="(effect, i) in viewCard.equipment.applied_effects" :key="i" class="text-xs">+ {{ effect }}</p>
                    </div>
                    <DialogFooter v-if="view_mode.is_owner && viewCard.equipment.source !== 'starting_lucky_upstart'">
                        <Button
                            variant="destructive"
                            size="sm"
                            :disabled="viewCard.equipment.applied_effects.length > 0"
                            :title="viewCard.equipment.applied_effects.length > 0 ? 'Advancement attached — must keep this equipment' : ''"
                            @click="removeEquipment(viewCard.equipment)"
                        >
                            Remove Equipment
                        </Button>
                    </DialogFooter>
                </div>

                <!-- Injury / gained ability -->
                <div v-else-if="viewCard?.kind === 'injury'" class="space-y-2 text-sm">
                    <img
                        v-if="viewCard.front_image"
                        :src="'/storage/' + viewCard.front_image"
                        :alt="viewCard.title"
                        class="mx-auto max-h-[40vh] max-w-full rounded-md border-2 object-contain"
                    />
                    <template v-if="!viewCard.front_image && !viewCard.abilities.length && !viewCard.actions.length">
                        <p v-if="viewCard.description" class="text-xs leading-relaxed text-muted-foreground">
                            <GameText :text="viewCard.description" />
                        </p>
                        <p v-else class="text-xs text-muted-foreground">No rules text recorded.</p>
                    </template>
                    <div v-if="viewCard.abilities.length" class="space-y-2">
                        <AbilityCard v-for="ab in viewCard.abilities" :key="`injab-${ab.id}`" :ability="ab" :hide-footer="true" />
                    </div>
                    <div v-if="viewCard.actions.length" class="space-y-2">
                        <ActionCard v-for="ac in viewCard.actions" :key="`injac-${ac.id}`" :action="ac" :hide-footer="true" />
                    </div>
                </div>
            </DialogContent>
        </Dialog>

        <!-- Ad-hoc Add Unit — mid-game events outside the normal hire flow (pg N/A, self-reported). -->
        <Dialog :open="addUnitDialogOpen" @update:open="resetAddUnitDialog">
            <DialogContent class="max-w-sm">
                <DialogHeader>
                    <DialogTitle>Add Unit</DialogTitle>
                </DialogHeader>
                <template v-if="!addUnitSelected">
                    <Input :model-value="addUnitSearch" placeholder="Search characters…" @update:model-value="(v) => searchAddUnit(String(v))" />
                    <div class="max-h-64 space-y-0.5 overflow-y-auto">
                        <div v-if="addUnitLoading" class="flex justify-center py-3">
                            <Loader2 class="size-4 animate-spin text-muted-foreground" />
                        </div>
                        <template v-else-if="addUnitResults.length">
                            <button
                                v-for="char in addUnitResults"
                                :key="char.id"
                                class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors hover:bg-accent"
                                @click="addUnitSelected = char"
                            >
                                <img v-if="char.front_image" :src="char.front_image" :alt="char.display_name" class="size-8 rounded object-cover" />
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1 truncate font-medium">
                                        {{ char.display_name }}
                                        <Badge v-if="char.source_type === 'custom'" variant="outline" class="text-2xs">Custom</Badge>
                                    </div>
                                    <div v-if="char.station" class="text-2xs capitalize text-muted-foreground">{{ char.station }}</div>
                                </div>
                            </button>
                        </template>
                        <div v-else-if="addUnitSearch.length >= 2" class="py-3 text-center text-xs text-muted-foreground">No characters found</div>
                    </div>
                </template>
                <template v-else>
                    <div class="flex items-center gap-2 rounded-md border p-2">
                        <img
                            v-if="addUnitSelected.front_image"
                            :src="addUnitSelected.front_image"
                            :alt="addUnitSelected.display_name"
                            class="size-10 rounded object-cover"
                        />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1 truncate font-medium">
                                {{ addUnitSelected.display_name }}
                                <Badge v-if="addUnitSelected.source_type === 'custom'" variant="outline" class="text-2xs">Custom</Badge>
                            </div>
                            <div v-if="addUnitSelected.station" class="text-2xs capitalize text-muted-foreground">
                                {{ addUnitSelected.station }}
                            </div>
                        </div>
                        <Button variant="ghost" size="sm" @click="addUnitSelected = null">Change</Button>
                    </div>
                    <div>
                        <Label for="add-unit-label" class="text-xs text-muted-foreground">Label (optional)</Label>
                        <Input id="add-unit-label" v-model="addUnitLabel" placeholder="e.g. Summoned, Doppelganger…" />
                    </div>
                    <DialogFooter>
                        <Button variant="outline" @click="resetAddUnitDialog(false)">Cancel</Button>
                        <Button @click="submitAddUnit">Add to Arsenal</Button>
                    </DialogFooter>
                </template>
            </DialogContent>
        </Dialog>

        <!-- Ad-hoc Add Equipment — mid-game events outside Barter/Aftermath. -->
        <Dialog :open="addInjuryOpen" @update:open="(o: boolean) => (addInjuryOpen = o)">
            <DialogContent class="max-w-sm">
                <DialogHeader>
                    <DialogTitle>Add Injury</DialogTitle>
                    <DialogDescription>Manual correction. Injuries from a game normally come through the Aftermath.</DialogDescription>
                </DialogHeader>
                <Input v-model="addInjurySearch" placeholder="Search injuries…" />
                <div class="max-h-64 space-y-0.5 overflow-y-auto">
                    <button
                        v-for="inj in addInjuryResults"
                        :key="inj.id"
                        type="button"
                        class="flex w-full items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors hover:bg-accent"
                        @click="unitPreviewRow && submitAddInjury(unitPreviewRow, inj.id)"
                    >
                        <span class="min-w-0 flex-1 truncate font-medium">{{ inj.name }}</span>
                    </button>
                    <div v-if="!addInjuryResults.length" class="py-3 text-center text-xs text-muted-foreground">No injuries found</div>
                </div>
            </DialogContent>
        </Dialog>

        <Dialog :open="addAbilityOpen" @update:open="(o: boolean) => (addAbilityOpen = o)">
            <DialogContent class="max-w-sm">
                <DialogHeader>
                    <DialogTitle>Add Ability</DialogTitle>
                    <DialogDescription>
                        The Mutagen Injector's red joker (pg 27): flip on the leader ability advancement table and give the model one ability. It
                        stays with the model.
                    </DialogDescription>
                </DialogHeader>
                <Input v-model="addAbilitySearch" placeholder="Search abilities…" />
                <div class="max-h-64 space-y-0.5 overflow-y-auto">
                    <button
                        v-for="ab in addAbilityResults"
                        :key="ab.id"
                        type="button"
                        class="flex w-full items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors hover:bg-accent"
                        @click="unitPreviewRow && submitAddAbility(unitPreviewRow, ab.id)"
                    >
                        <span class="min-w-0 flex-1 truncate font-medium">{{ ab.name }}</span>
                    </button>
                    <div v-if="!addAbilityResults.length" class="py-3 text-center text-xs text-muted-foreground">No abilities found</div>
                </div>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!charInjuryTarget" @update:open="(o: boolean) => !o && (charInjuryTarget = null)">
            <DialogContent class="max-w-sm">
                <DialogHeader>
                    <DialogTitle>{{ charInjuryTarget?.name }} — Injuries</DialogTitle>
                    <DialogDescription>
                        Manual correction. A third injury or Killed Off must go through the Aftermath, which handles Miraculous Recovery.
                    </DialogDescription>
                </DialogHeader>
                <div v-if="charInjuryTarget?.injuries.length" class="flex flex-wrap gap-1.5">
                    <Badge v-for="inj in charInjuryTarget.injuries" :key="inj.id" variant="destructive" class="gap-1 text-2xs">
                        {{ inj.name }}
                        <button type="button" class="rounded-full" :aria-label="`Remove injury ${inj.name}`" @click="removeCharInjury(inj)">
                            <X class="size-3" />
                        </button>
                    </Badge>
                </div>
                <template v-if="(charInjuryTarget?.injuries.length ?? 0) < 2">
                    <Input v-model="charInjurySearch" placeholder="Search injuries…" />
                    <div class="max-h-64 space-y-0.5 overflow-y-auto">
                        <button
                            v-for="inj in charInjuryResults"
                            :key="inj.id"
                            type="button"
                            class="flex w-full items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors hover:bg-accent"
                            @click="addCharInjury(inj.id)"
                        >
                            <span class="min-w-0 flex-1 truncate font-medium">{{ inj.name }}</span>
                        </button>
                        <div v-if="!charInjuryResults.length" class="py-3 text-center text-xs text-muted-foreground">No injuries found</div>
                    </div>
                </template>
                <p v-else class="text-xs text-muted-foreground">Already at two injuries — remove one to add another.</p>
            </DialogContent>
        </Dialog>

        <Dialog :open="addEquipmentDialogOpen" @update:open="resetAddEquipmentDialog">
            <DialogContent class="max-w-sm">
                <DialogHeader>
                    <DialogTitle>Add Equipment</DialogTitle>
                </DialogHeader>
                <Input v-model="addEquipmentSearch" placeholder="Search equipment…" />
                <div class="max-h-64 space-y-0.5 overflow-y-auto">
                    <template v-if="addEquipmentResults.length">
                        <button
                            v-for="eq in addEquipmentResults"
                            :key="eq.id"
                            class="flex w-full items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors hover:bg-accent"
                            @click="submitAddEquipment(eq.id)"
                        >
                            <span class="min-w-0 flex-1 truncate font-medium">{{ eq.name }}</span>
                            <Badge v-if="eq.br != null" variant="outline" class="shrink-0 text-2xs tabular-nums">BR {{ eq.br }}</Badge>
                        </button>
                    </template>
                    <div v-else class="py-3 text-center text-xs text-muted-foreground">No equipment found</div>
                </div>
            </DialogContent>
        </Dialog>

        <!-- Freeform scrip adjustment (organizer-only) -->
        <Dialog :open="adjustScripDialogOpen" @update:open="resetAdjustScripDialog">
            <DialogContent class="max-w-sm">
                <DialogHeader>
                    <DialogTitle>Adjust Scrip</DialogTitle>
                </DialogHeader>
                <div class="space-y-3">
                    <div class="space-y-1">
                        <Label for="scrip-amount">Amount</Label>
                        <Input
                            id="scrip-amount"
                            v-model="adjustScripAmount"
                            type="number"
                            placeholder="e.g. 5 or -5"
                            @keydown.enter="submitAdjustScrip"
                        />
                        <p class="text-xs text-muted-foreground">Current: {{ crew.scrip }}. Enter a positive amount to award, negative to deduct.</p>
                    </div>
                    <div class="space-y-1">
                        <Label for="scrip-reason">Reason (optional)</Label>
                        <Input id="scrip-reason" v-model="adjustScripReason" placeholder="e.g. Table ruling" @keydown.enter="submitAdjustScrip" />
                    </div>
                </div>
                <DialogFooter>
                    <Button @click="submitAdjustScrip">Apply</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>

    <!-- Unit card preview drawer -->
    <Drawer
        :open="unitPreviewRow !== null"
        @update:open="
            (v) => {
                if (!v) {
                    unitPreviewRow = null;
                    renamingModelId = null;
                }
            }
        "
    >
        <DrawerContent>
            <div v-if="unitPreviewRow" class="mx-auto w-full max-w-sm">
                <DrawerHeader class="pb-2">
                    <!-- Nickname is the model's identity at the table, so it's the
                         primary title with the actual unit name demoted underneath
                         (mirrors the grid card's display swap). Owner can rename
                         inline here. -->
                    <div v-if="renamingModelId === unitPreviewRow.id" class="flex items-center justify-center gap-1.5">
                        <Input
                            v-model="renameLabelDraft"
                            placeholder="Nickname"
                            class="h-8 max-w-[200px] text-center"
                            @keydown.enter="submitRename(unitPreviewRow)"
                        />
                        <Button size="sm" @click="submitRename(unitPreviewRow)">Save</Button>
                        <Button size="sm" variant="outline" @click="cancelRename">Cancel</Button>
                    </div>
                    <div v-else class="flex items-center justify-center gap-1.5">
                        <DrawerTitle class="text-center">{{
                            unitPreviewRow.label || unitPreviewRow.character?.display_name || unitPreviewRow.custom_character?.display_name || 'Model'
                        }}</DrawerTitle>
                        <button
                            v-if="view_mode.is_owner"
                            type="button"
                            class="text-muted-foreground hover:text-foreground"
                            title="Rename"
                            @click="startRename(unitPreviewRow)"
                        >
                            <Pencil class="size-3.5" />
                        </button>
                        <button
                            v-if="view_mode.is_owner"
                            type="button"
                            class="text-muted-foreground hover:text-destructive"
                            title="Remove from arsenal"
                            aria-label="Remove from arsenal"
                            @click="removeArsenalModel(unitPreviewRow)"
                        >
                            <Trash2 class="size-3.5" />
                        </button>
                    </div>
                    <p v-if="unitPreviewRow.label" class="text-center text-xs text-muted-foreground">
                        {{ unitPreviewRow.character?.display_name || unitPreviewRow.custom_character?.display_name }}
                    </p>
                    <div
                        v-if="
                            unitPreviewRow.injuries.length ||
                            unitPreviewRow.gained_characteristics.length ||
                            unitPreviewRow.upgrades.length ||
                            view_mode.is_owner
                        "
                        class="mt-1.5 flex flex-wrap items-center justify-center gap-1"
                    >
                        <Badge
                            v-for="inj in unitPreviewRow.injuries"
                            :key="`di-${inj.id}`"
                            variant="destructive"
                            class="cursor-pointer text-2xs"
                            role="button"
                            tabindex="0"
                            @click="viewInjury(inj)"
                            @keydown.enter="viewInjury(inj)"
                        >
                            {{ inj.name }}
                        </Badge>
                        <template v-if="view_mode.is_owner">
                            <button
                                v-for="inj in unitPreviewRow.injuries"
                                :key="`rm-${inj.id}`"
                                type="button"
                                class="rounded-full p-0.5 text-muted-foreground hover:text-destructive"
                                :aria-label="`Remove injury ${inj.name}`"
                                @click="removeInjury(unitPreviewRow, inj)"
                            >
                                <X class="size-3" />
                            </button>
                            <Button
                                v-if="!unitPreviewRow.is_peon && unitPreviewRow.injuries.length < 2"
                                size="sm"
                                variant="outline"
                                class="h-6 px-2 text-2xs"
                                @click="addInjuryOpen = true"
                            >
                                <Plus class="mr-1 size-3" /> Injury
                            </Button>
                        </template>
                        <Badge v-for="ch in unitPreviewRow.gained_characteristics" :key="`dc-${ch}`" variant="outline" class="text-2xs">{{
                            ch
                        }}</Badge>
                        <Badge
                            v-for="up in unitPreviewRow.upgrades"
                            :key="`dup-${up.type}-${up.id}`"
                            variant="outline"
                            class="border-purple-500/50 text-2xs text-purple-600 dark:text-purple-400"
                            title="Crew Card upgrade"
                        >
                            {{ up.name }}
                        </Badge>
                        <Badge
                            v-for="ab in unitPreviewRow.mutagen_abilities"
                            :key="`dm-${ab.id}`"
                            class="bg-teal-600 text-2xs text-white hover:bg-teal-600"
                            title="Ability from the leader ability advancement table (Mutagen Injector)"
                        >
                            {{ ab.name }}
                        </Badge>
                        <template v-if="view_mode.is_owner">
                            <button
                                v-for="ab in unitPreviewRow.mutagen_abilities"
                                :key="`dmr-${ab.id}`"
                                type="button"
                                class="rounded-full p-0.5 text-muted-foreground hover:text-destructive"
                                :aria-label="`Remove ability ${ab.name}`"
                                @click="removeMutagenAbility(unitPreviewRow, ab)"
                            >
                                <X class="size-3" />
                            </button>
                            <Button
                                v-if="!unitPreviewRow.custom_character && mutagen_ability_options?.length"
                                size="sm"
                                variant="outline"
                                class="h-6 px-2 text-2xs"
                                title="Mutagen Injector red joker: one ability from the leader ability advancement table"
                                @click="addAbilityOpen = true"
                            >
                                <Plus class="mr-1 size-3" /> Ability
                            </Button>
                        </template>
                    </div>
                </DrawerHeader>

                <div class="flex min-h-0 flex-1 items-start justify-center px-4 pb-2 [&_img]:max-h-[55dvh] [&_img]:w-auto [&_img]:object-contain">
                    <CharacterCardView
                        v-if="unitPreviewRow.character?.standard_miniature?.front_image"
                        :miniature="unitPreviewRow.character!.standard_miniature!"
                        :character-slug="unitPreviewRow.character!.slug"
                        :show-collection="false"
                    />
                    <CharacterCardView
                        v-else-if="unitPreviewRow.custom_character?.front_image"
                        :miniature="{
                            id: unitPreviewRow.custom_character.id,
                            display_name: unitPreviewRow.custom_character.display_name,
                            slug: unitPreviewRow.custom_character.slug,
                            front_image: unitPreviewRow.custom_character.front_image,
                            back_image: unitPreviewRow.custom_character.back_image,
                            card_image_generated_at: unitPreviewRow.custom_character.card_image_generated_at,
                        }"
                        :character-slug="unitPreviewRow.custom_character.slug"
                        :show-collection="false"
                        :show-link="false"
                    />
                    <div v-else class="py-8 text-center text-sm text-muted-foreground">No card image available</div>
                </div>

                <DrawerFooter class="shrink-0 pt-2">
                    <DrawerClose as-child>
                        <Button variant="outline" class="w-full">Close</Button>
                    </DrawerClose>
                </DrawerFooter>
            </div>
        </DrawerContent>
    </Drawer>

    <Dialog :open="artTarget !== null" @update:open="(o: boolean) => !o && (artTarget = null)">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>{{ artTarget === 'totem' ? 'Totem' : 'Leader' }} art</DialogTitle>
                <DialogDescription>Choose library art and frame it. The card image re-renders after you save.</DialogDescription>
            </DialogHeader>
            <CardArtField
                v-model:art-id="artDraft.card_art_id"
                v-model:x="artDraft.card_art_x"
                v-model:y="artDraft.card_art_y"
                v-model:zoom="artDraft.card_art_zoom"
                v-model:dx="artDraft.card_art_dx"
                v-model:dy="artDraft.card_art_dy"
                :card-arts="card_arts ?? []"
                :faction="crew.faction"
                :suggest-name="(artTarget === 'totem' ? totem?.name : leader?.name) ?? null"
            />
            <DialogFooter>
                <Button variant="ghost" @click="artTarget = null">Cancel</Button>
                <Button :disabled="savingArt" @click="saveArt">Save art</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.grid-cols-13 {
    grid-template-columns: repeat(13, minmax(0, 1fr));
}
</style>
