<script setup lang="ts">
import ReleaseStatusBadge from '@/components/ReleaseStatusBadge.vue';
import FateDock from '@/components/Fate/FateDock.vue';
import FateTurnPrompt from '@/components/Fate/FateTurnPrompt.vue';
import TurnStepper from '@/components/Tabletop/TurnStepper.vue';
import type { Ending } from '@/components/Tabletop/TabletopGamePanel.vue';
import BoardFixDialog, { type ChangedScheme, type EditedTurn } from '@/components/Tabletop/BoardFixDialog.vue';
import BoardSchemeDialog, { type Opening, type SchemeChoice } from '@/components/Tabletop/BoardSchemeDialog.vue';
import BoardTurnDialog, { type SideScoring, type TurnSubmission } from '@/components/Tabletop/BoardTurnDialog.vue';
import GameCrewUpgrades from '@/components/Game/GameCrewUpgrades.vue';
import GameReplaceDialog from '@/components/Game/GameReplaceDialog.vue';
import GameSummonDialog from '@/components/Game/GameSummonDialog.vue';
import GameReplaceOnDeathDialog from '@/components/Game/GameReplaceOnDeathDialog.vue';
import GameRoundClock, { type RoundClock } from '@/components/Game/GameRoundClock.vue';
import GameTurnBar, { type TurnState } from '@/components/Game/GameTurnBar.vue';
import PageBanner from '@/components/PageBanner.vue';
import DeploymentPanel from '@/components/Tabletop/DeploymentPanel.vue';
import TabletopBoard from '@/components/Tabletop/TabletopBoard.vue';
import { Button } from '@/components/ui/button';
import { useFateGame } from '@/composables/useFateGame';
import { useConfirm } from '@/composables/useConfirm';
import { useGameApi } from '@/composables/useGameApi';
import { useToast } from '@/composables/useToast';
import {
    TABLE_SIZE,
    baseInsideZone,
    nearestLegalSpot,
    overlapProblems,
    baseRadius,
    deploymentZones,
    type Aura,
    type CardEffects,
    type ModelInfo,
    type DeploymentKind,
    type MarkerOption,
    type TerrainPiece,
    type Token,
} from '@/lib/tabletop/geometry';
import type { SharedData } from '@/types';
import type { SavedLayout } from '@/lib/tabletop/layouts';
import type { DeployState } from '@/lib/tabletop/deployment';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import { loadEcho } from '@/lib/echo';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

interface PlacedMarker {
    id: string;
    /** Null for a generic model, which has a base size, a name and health instead. */
    marker_id: number | null;
    base_mm?: number;
    name?: string;
    health?: number;
    max_health?: number;
    /** The slot of the player who placed it: only they move or pick it up. 0 is neutral: a Strategy marker nobody has taken yet. */
    owner: number;
    x: number;
    y: number;
    /** A counter on it, changed by either player. */
    count?: number;
    /** A Strategy marker: what each player has counted on it (Voting), slot 1 then slot 2. */
    counts?: [number, number];
}

/** An aura a player has shown to the other player, as saved with the game. */
interface SharedAura {
    id: string;
    owner_id: string;
    range: number;
    locked: boolean;
    x?: number;
    y?: number;
    traits?: string[];
}

/** What a player has noted about their scheme: private to them. */
interface SchemeNotes {
    note?: string | null;
    selected_model?: string | null;
    selected_marker?: string | null;
    terrain_note?: string | null;
}

interface BoardModel {
    id: number;
    name: string;
    slot: number;
    base_mm: number;
    sz: number | null;
    sp: number | null;
    killed: boolean;
    health: number | null;
    max_health: number | null;
    activated: boolean;
    tokens: { id: number; name: string }[];
    notes: string | null;
    /** What the crew row on the play screen reads (card images, stats, upgrades). */
    member: Record<string, any>;
}

const props = defineProps<{
    game: {
        uuid: string;
        is_solo: boolean;
        deployment: DeploymentKind | null;
        auto_soulstone_on_kill?: boolean;
        is_campaign?: boolean;
        status?: string;
        release_status?: string;
    };
    /** Someone watching an observable game: nothing can be changed, and the page refreshes itself. */
    read_only?: boolean;
    /** Asks to move a model, waiting for its owner. */
    move_requests?: MoveRequest[];
    players: {
        slot: number;
        /** attacker or defender; null until both players are in */
        role?: string | null;
        name: string;
        mine: boolean;
        soulstone_pool?: number;
        scheme_notes?: SchemeNotes | null;
        reference_upgrade_ids?: number[];
        /** Models this player's crew build lists as summons or replacements (their own crew only). */
        reference_characters?: SummonOption[];
    }[];
    /** What can be attached to a model (the play screen's lists); deferred, and empty for a watcher. */
    character_upgrades?: { id: number; name: string; front_image: string | null; back_image: string | null }[];
    character_injuries?: { id: number; name: string; front_image: string | null; back_image: string | null }[];
    /** Initiative, whose activation, what is left to activate, and whether a pass is allowed. */
    turn?: TurnState | null;
    /** The tournament round's clock, for a game in a running round. */
    clock?: RoundClock | null;
    /** Where the models and markers stood at the end of each turn (positions of moved models, and the markers), by turn number. */
    history?: Record<
        string,
        {
            positions: Record<string, { x: number; y: number; under?: boolean; ignores?: string[] }>;
            markers: PlacedMarker[];
            /** How each model stood: health, whether it was killed, its tokens. */
            models?: Record<string, { health: number | null; max_health: number | null; killed: boolean; tokens: { id: number; name: string }[] }>;
        }
    >;
    /** For the Game tab: the strategy, points, the scheme the viewer holds, and the scheme pool. */
    game_info?: {
        strategy: string | null;
        points: Record<number, number>;
        schemes: { id: number; name: string }[];
        mine: Record<number, string | null>;
        scoring?: Record<number, SideScoring>;
        opening?: Opening | Record<string, never>;
        ending?: Ending;
        markers?: { id: number; name: string }[];
        revealed?: Record<number, { scheme: string; action: string; turn: number }>;
    };
    models: BoardModel[];
    /** Each player's crew card (their active crew upgrade), by slot. */
    crew_cards?: Record<number, { id: number; name: string; front_image: string | null; back_image: string | null }>;
    /** What each model's card gives the board (terrain it ignores by default, for one move, and the areas it creates); models with none are absent. */
    model_effects?: Record<string, { ignores: string[]; effects: CardEffects }>;
    positions: Record<string, { x: number; y: number; under?: boolean; ignores?: string[] }>;
    terrain: TerrainPiece[];
    markers: MarkerOption[];
    placed_markers: PlacedMarker[];
    shared_auras: SharedAura[];
    token_options: { id: number; name: string }[];
    /** Tokens to offer first: those on the two crew cards and the strategy's. */
    reference_token_ids?: number[];
    deployment_variant: number;
    /** The deployment step (a tabletop game between crew and scheme): whose turn, what is being placed; null at any other time. */
    deploy?: DeployState | null;
    table_image: string | null;
    table_images: { key: string; name: string; url: string; fit: 'tile' | 'cover' }[];
    terrain_images: Record<string, string>;
    /** The viewer's saved terrain layouts. */
    layouts?: SavedLayout[];
}>();
const page = usePage<SharedData>();

// Saved positions, plus moves the other player has just made (applied straight from the broadcast).
const live = ref<Record<string, { x: number; y: number; under?: boolean; ignores?: string[] }>>({ ...props.positions });
watch(
    () => props.positions,
    (next) => (live.value = { ...next }),
);

// The table layout: saved with the game, and replaced whole when the other player changes it.
const liveTerrain = ref<TerrainPiece[]>(props.terrain);
watch(
    () => props.terrain,
    (next) => (liveTerrain.value = next),
);

// Markers on the table, shared by both players. Name and base size always come from the markers table.
const placed = ref<PlacedMarker[]>(props.placed_markers);
watch(
    () => props.placed_markers,
    (next) => (placed.value = next),
);

// Auras either player chose to show both sides. The rest stay private to each browser.
const toAura = (a: SharedAura): Aura => ({ id: a.id, ownerId: a.owner_id, range: a.range, locked: a.locked, x: a.x, y: a.y, traits: a.traits });
const sharedAuras = ref<Aura[]>(props.shared_auras.map(toAura));
watch(
    () => props.shared_auras,
    (next) => (sharedAuras.value = next.map(toAura)),
);

// Which way round the deployment zones sit, agreed by both players.
const variant = ref(props.deployment_variant);
watch(
    () => props.deployment_variant,
    (next) => (variant.value = next),
);
function variantChanged(next: number) {
    variant.value = next;
    if (props.read_only) return;
    router.put(
        route('games.board.setup', props.game.uuid),
        { deployment_variant: next },
        { preserveScroll: true, preserveState: true, only: ['deployment_variant'] },
    );
}

// Deployment: the server keeps the order; the other player's progress arrives as it happens.
const deployState = ref<DeployState | null>(props.deploy ?? null);
watch(
    () => props.deploy,
    (next) => (deployState.value = next ?? null),
);
const deployBusy = ref(false);
function deployPost(name: string, body: Record<string, unknown> = {}) {
    if (deployBusy.value || props.read_only) return;
    deployBusy.value = true;
    router.post(route(name, props.game.uuid), body as never, {
        preserveScroll: true,
        preserveState: true,
        only: ['deploy', 'positions', 'game', 'models', 'flash', 'deployment_variant'],
        onFinish: () => (deployBusy.value = false),
    });
}

// The table surface, agreed by both players like the deployment orientation.
const tableImage = ref<string | null>(props.table_image);
watch(
    () => props.table_image,
    (next) => (tableImage.value = next),
);
function tableImageChanged(next: string | null) {
    tableImage.value = next;
    if (props.read_only) return;
    router.put(
        route('games.board.setup', props.game.uuid),
        { table_image: next },
        { preserveScroll: true, preserveState: true, only: ['table_image'] },
    );
}

let modelsTimer: ReturnType<typeof setTimeout> | null = null;
let joined = false;
let listening: { stopListening: (e: string) => unknown } | null = null;
const resync = () =>
    document.visibilityState === 'visible' &&
    router.reload({
        only: [
            'positions',
            'terrain',
            'placed_markers',
            'shared_auras',
            'move_requests',
            'deployment_variant',
            'table_image',
            'models',
            'crew_cards',
            'turn',
            'clock',
            'deploy',
            'game_info',
        ],
    });

let poll: ReturnType<typeof setInterval> | null = null;
function reloadModels() {
    if (modelsTimer) clearTimeout(modelsTimer);
    modelsTimer = setTimeout(() => router.reload({ only: ['game', 'models', 'turn', 'game_info', 'crew_cards'] }), 400);
}
onMounted(async () => {
    document.addEventListener('visibilitychange', resync);
    // Load the Fate deck a moment after the table is up (not before it), so a flip made for a model shows beside it without opening the deck.
    // A watcher polls already, so only the players do this.
    if (!props.read_only) window.setTimeout(() => void fate.start(), 1200);
    const echo = await loadEcho();
    if (!echo) {
        // no socket: look again every few seconds while the tab is showing
        if (props.read_only) poll = setInterval(resync, 8000);
        return;
    }
    // Players join the game's channel; people watching hear the same board changes on its public channel (an observable game only).
    const channel = props.read_only ? echo.channel(`game-observe.${props.game.uuid}`) : echo.join(`game.${props.game.uuid}`);
    joined = true;
    listening = channel;
    if (!props.read_only) {
        // pings and measuring are passed player to player on the channel (a client event): nothing is saved
        const presence = channel as unknown as {
            whisper: (event: string, data: unknown) => unknown;
            listenForWhisper: (event: string, cb: (data: Signal) => void) => unknown;
        };
        whisper = (data) => presence.whisper('signal', data);
        presence.listenForWhisper('signal', receiveSignal);
    }
    channel
        .listen('.GameBoardMoved', (e: { positions: Record<string, { x: number; y: number; under?: boolean; ignores?: string[] }> }) => {
            live.value = { ...live.value, ...e.positions };
        })
        .listen('.GameBoardMoveRequestsChanged', (e: { move_requests: MoveRequest[] }) => {
            moveRequests.value = e.move_requests;
        })
        .listen('.GameBoardTerrainChanged', (e: { terrain: TerrainPiece[] }) => {
            liveTerrain.value = e.terrain;
        })
        .listen('.GameBoardMarkersChanged', (e: { markers: PlacedMarker[] }) => {
            placed.value = e.markers;
        })
        // the play screen changed a model (health, tokens, a kill, the turn order) or moved the game on (a new turn, the end): look again,
        // once if several arrive together
        .listen('.GameCrewMemberUpdated', reloadModels)
        .listen('.GameTurnAdvanced', reloadModels)
        .listen('.GameStatusChanged', reloadModels)
        .listen('.GameBoardSetupChanged', (e: { deployment_variant: number; table_image: string | null }) => {
            variant.value = e.deployment_variant;
            tableImage.value = e.table_image;
        })
        .listen('.GameBoardAurasChanged', (e: { auras: SharedAura[] }) => {
            sharedAuras.value = e.auras.map(toAura);
        })
        .listen('.GameDeployChanged', (e: { deploy: DeployState; positions: Record<string, { x: number; y: number }> }) => {
            // a new kind of deployment lays the zones out afresh, from their first position
            if (e.deploy.deployment && e.deploy.deployment !== deploymentType.value) variant.value = 0;
            deployState.value = e.deploy;
            live.value = { ...live.value, ...e.positions };
            // the last group placed moves the game on to schemes: look again so the page knows
            if (e.deploy.phase === 'done') router.reload({ only: ['deploy', 'game'] });
        });
    // a safety net for a watcher whose socket drops quietly
    if (props.read_only) poll = setInterval(resync, 30000);
});
onUnmounted(() => {
    document.removeEventListener('visibilitychange', resync);
    if (poll) clearInterval(poll);
    if (modelsTimer) clearTimeout(modelsTimer);
    if (props.read_only) {
        // the public channel is shared with the Fate deck's listener: take off only ours
        for (const e of [
            '.GameBoardMoved',
            '.GameBoardTerrainChanged',
            '.GameBoardMarkersChanged',
            '.GameCrewMemberUpdated',
            '.GameTurnAdvanced',
            '.GameStatusChanged',
            '.GameBoardSetupChanged',
            '.GameBoardAurasChanged',
            '.GameDeployChanged',
        ])
            listening?.stopListening(e);
    } else if (joined) window.Echo?.leave(`game.${props.game.uuid}`);
});

// The crew as the game tracker keeps it: health, activation, tokens. Changed here, they are saved through the tracker's own endpoint, so
// the play screen shows the same thing.
// Card effects are read once when the board opens; ask again only when a model turns up that it had not seen (a summon, a replacement) or
// when the upgrades on a model change (one is attached or removed in the tracker).
const effectsKey = (m: { id: number | string; member?: unknown }) => {
    const upgrades = ((m.member as { attached_upgrades?: { id?: number }[] } | undefined)?.attached_upgrades ?? []).map((u) => u?.id).join(',');
    return `${m.id}:${upgrades}`;
};
const effectsKnownFor = new Set(props.models.map(effectsKey));
watch(
    () => props.models.map(effectsKey),
    (keys) => {
        const fresh = keys.filter((k) => !effectsKnownFor.has(k));
        if (!fresh.length) return;
        fresh.forEach((k) => effectsKnownFor.add(k));
        router.reload({ only: ['model_effects'] });
    },
);
const liveModels = ref<BoardModel[]>(props.models.map((m) => ({ ...m })));
watch(
    () => props.models,
    (next) => (liveModels.value = next.map((m) => ({ ...m }))),
    { deep: true },
);
const gameApi = useGameApi();
const toast = useToast();
async function modelChange(id: string, patch: Partial<ModelInfo>) {
    if (props.read_only) return;
    const body: Record<string, unknown> = {};
    if (patch.health !== undefined) body.current_health = patch.health;
    if (patch.activated !== undefined) body.is_activated = patch.activated;
    if (patch.tokens !== undefined) body.attached_tokens = patch.tokens;
    if (patch.notes !== undefined) body.notes = patch.notes;
    if (!Object.keys(body).length) return;
    // show it at once; put it back if the game refuses
    liveModels.value = liveModels.value.map((m) =>
        String(m.id) === id
            ? {
                  ...m,
                  health: patch.health ?? m.health,
                  activated: patch.activated ?? m.activated,
                  tokens: patch.tokens ?? m.tokens,
                  notes: patch.notes !== undefined ? patch.notes : m.notes,
              }
            : m,
    );
    const res = await gameApi.patch<{ error?: string }>(route('games.play.crew.update', { game: props.game.uuid, gameCrewMember: id }), body);
    if (!res.ok) {
        toast.error(res.data.error ?? (res.status === 409 || res.status === 422 ? 'The game is not in progress.' : 'That change was not saved.'));
        router.reload({ only: ['models'] });
    }
}

// The crew list on the board: the play screen's rows, fed from the same models (so a change shows in both places).
const crew = computed(() =>
    modelsShown.value.map((m) => ({
        ...m.member,
        id: m.id,
        display_name: m.name,
        slot: m.slot,
        current_health: m.health,
        max_health: m.max_health,
        is_activated: m.activated,
        is_killed: m.killed,
        attached_tokens: m.tokens,
        notes: m.notes,
    })),
);

// Kill a model, or bring it back, as the tracker does (the same endpoints), including what a kill sets off there: a model that replaces
// itself on death offers its replacements, and a killed model gives its own crew a soulstone (the game's auto-soulstone setting).
/** What the Game tab shows: the tracker's turn, points and soulstones, the strategy, and the scheme this viewer holds. */
/** The opening scheme step, once it is the game's turn to be at it (empty otherwise). */
const openingInfo = computed(() => ('pool' in (props.game_info?.opening ?? {}) ? (props.game_info!.opening as Opening) : undefined));
const gameTabInfo = computed(() => ({
    turn: props.turn?.turn ?? null,
    maxTurns: props.turn?.max_turns ?? null,
    strategy: props.game_info?.strategy ?? null,
    sides: props.players.map((p) => ({
        slot: p.slot,
        label: p.name,
        points: props.game_info?.points?.[p.slot] ?? 0,
        soulstones: soulstones.value[p.slot] ?? p.soulstone_pool ?? 0,
        scheme: props.game_info?.mine?.[p.slot] ?? null,
    })),
    schemes: props.game_info?.schemes ?? [],
    scoring: props.game_info?.scoring ?? {},
    revealed: props.game_info?.revealed ?? {},
    opening: openingInfo.value,
    ending: props.game_info?.ending,
}));
const soulstones = ref<Record<number, number>>(Object.fromEntries(props.players.map((p) => [p.slot, p.soulstone_pool ?? 0])));
const deathOpen = ref(false);
const deathWarnings = ref<string[]>([]);
const deathReplacements = ref<
    { id: number; display_name: string; front_image: string | null; count: number; health: number | null; selected: boolean }[]
>([]);
const deathKilled = ref<{
    id: string;
    name: string;
    slot: number;
    tokens: { id: number; name: string }[];
    upgrades: unknown[];
    activated: boolean;
    earnsSoulstone: boolean;
    /** Where it stood, for placing its replacements in base contact (CRG p.48). */
    stood: { x: number; y: number; baseMm: number; name: string } | null;
} | null>(null);

// Replaced models still to be set down in base contact with where the original stood, by (new) model id. The board shows the prompt.
const placeAnchors = ref<Record<string, { x: number; y: number; baseMm: number; name: string }>>({});
const forgetAnchor = (id: string) => {
    const rest = { ...placeAnchors.value };
    delete rest[id];
    placeAnchors.value = rest;
};
// ...and kept in this browser per game, so a reload does not forget a model that still has to be set down. Restored once the page is up (not
// during server rendering), and only for models that are still in the game.
const ANCHORS_KEY = `board-anchors-${props.game.uuid}`;
onMounted(() => {
    try {
        const saved = JSON.parse(localStorage.getItem(ANCHORS_KEY) ?? '{}') as typeof placeAnchors.value;
        const ids = new Set(props.models.map((m) => String(m.id)));
        placeAnchors.value = { ...Object.fromEntries(Object.entries(saved).filter(([id]) => ids.has(id))), ...placeAnchors.value };
    } catch {
        // nothing saved, or storage is blocked: the prompts just last until the page is left
    }
});
watch(
    placeAnchors,
    (anchors) => {
        try {
            if (Object.keys(anchors).length) localStorage.setItem(ANCHORS_KEY, JSON.stringify(anchors));
            else localStorage.removeItem(ANCHORS_KEY);
        } catch {
            // storage is blocked
        }
    },
    { deep: true },
);
// Upgrades and injuries: the play screen's own pickers, opened from a model's row
const crewUpgrades = ref<InstanceType<typeof GameCrewUpgrades> | null>(null);
/** Someone who plays in this game (not a watcher, not looking back) may attach upgrades to the models they control. */
const canAttach = computed(() => !props.read_only && !viewing.value && props.players.some((p) => p.mine));
const referenceUpgradeIds = computed(() => props.players.flatMap((p) => p.reference_upgrade_ids ?? []));
const crewMembers = computed(() => props.models.map((m) => m.member as any));
const stoodAt = (id: string) => {
    const t = tokens.value.find((x) => x.id === id);
    return t ? { x: t.x, y: t.y, baseMm: t.baseMm, name: t.name } : null;
};
const hasSelectedDeath = computed(() => deathReplacements.value.some((r) => r.selected));

/** Non-peon, non-summoned models with no Summon token give their crew a soulstone when killed. */
async function awardSoulstone(slot: number, name: string) {
    const next = (soulstones.value[slot] ?? 0) + 1;
    soulstones.value = { ...soulstones.value, [slot]: next };
    const res = await gameApi.patch<{ error?: string }>(route('games.play.soulstones', props.game.uuid), { soulstone_pool: next, slot });
    if (res.ok) toast.success(`${name} died: ${playerFor(slot)?.name ?? 'that crew'} gains a soulstone.`);
    else {
        soulstones.value = { ...soulstones.value, [slot]: next - 1 };
        toast.error(res.data.error ?? 'The soulstone was not saved.');
    }
}
/** The counter beside a crew's models: one more or one less, saved as the play screen saves it. */
async function changeSoulstones(slot: number, delta: number) {
    if (props.read_only) return;
    const before = soulstones.value[slot] ?? 0;
    const next = Math.max(0, before + delta);
    if (next === before) return;
    soulstones.value = { ...soulstones.value, [slot]: next };
    const res = await gameApi.patch<{ error?: string }>(route('games.play.soulstones', props.game.uuid), { soulstone_pool: next, slot });
    if (!res.ok) {
        soulstones.value = { ...soulstones.value, [slot]: before };
        toast.error(res.data.error ?? 'The soulstone was not saved.');
    }
}
async function killChange(id: string, killed: boolean) {
    if (props.read_only) return;
    const model = liveModels.value.find((m) => String(m.id) === id);
    const before = model
        ? {
              id,
              name: model.name,
              slot: model.slot,
              tokens: [...model.tokens],
              upgrades: [...((model.member.attached_upgrades as unknown[]) ?? [])],
              activated: model.activated,
              earnsSoulstone:
                  model.member.station !== 'peon' && !model.member.is_summoned && !model.tokens.some((t) => t.name.toLowerCase() === 'summon'),
              stood: stoodAt(id),
          }
        : null;
    liveModels.value = liveModels.value.map((m) => (String(m.id) === id ? { ...m, killed, health: killed ? 0 : m.max_health } : m));
    const res = await gameApi.post<{ replacements?: typeof deathReplacements.value; error?: string }>(
        route(killed ? 'games.play.crew.kill' : 'games.play.crew.revive', { game: props.game.uuid, gameCrewMember: id }),
    );
    if (!res.ok) {
        toast.error(res.data.error ?? 'That change was not saved.');
        router.reload({ only: ['models'] });
        return;
    }
    if (!killed || !before) return;
    if (res.data.replacements?.length) {
        deathKilled.value = before;
        deathReplacements.value = res.data.replacements.map((r) => ({ ...r, selected: false }));
        deathWarnings.value = [];
        deathOpen.value = true;
    } else if (props.game.auto_soulstone_on_kill !== false && before.earnsSoulstone) {
        await awardSoulstone(before.slot, before.name);
    }
}
/** The player chose replacements: each is added to the crew as the tracker does, inheriting the dead model's tokens, upgrades and activation. */
async function confirmDeath() {
    const killed = deathKilled.value;
    if (!killed) return;
    deathWarnings.value = [];
    let added = false;
    let inherited = false;
    for (const replacement of deathReplacements.value) {
        if (!replacement.selected) continue;
        for (let i = 0; i < replacement.count; i++) {
            const res = await gameApi.post<{ at_limit?: boolean; member_id?: number }>(route('games.play.crew.summon', props.game.uuid), {
                character_id: replacement.id,
                is_replacement: true,
                replacement_health: replacement.health ?? null,
                inherited_tokens: inherited ? [] : killed.tokens,
                inherited_upgrades: inherited ? [] : killed.upgrades,
                is_activated: killed.activated,
                slot: killed.slot,
            });
            if (res.ok) {
                added = true;
                inherited = true;
                if (res.data.member_id && killed.stood) placeAnchors.value = { ...placeAnchors.value, [String(res.data.member_id)]: killed.stood };
            } else if (res.data.at_limit) {
                deathWarnings.value.push(`${replacement.display_name} is at its limit.`);
                replacement.selected = false;
                break;
            }
        }
    }
    if (added) router.reload({ only: ['models'] });
    if (!deathWarnings.value.length) closeDeath();
}
/** No replacement: the model really died, so the crew gets its soulstone as usual. */
function dismissDeath() {
    const killed = deathKilled.value;
    if (killed && props.game.auto_soulstone_on_kill !== false && killed.earnsSoulstone) void awardSoulstone(killed.slot, killed.name);
    closeDeath();
}
function closeDeath() {
    deathOpen.value = false;
    deathKilled.value = null;
    deathReplacements.value = [];
    deathWarnings.value = [];
}

// Replace a model with another (CRG p.48): it keeps its place, tokens, upgrades and health (capped by the new model's maximum).
const replaceTarget = ref<{ id: string; display_name: string; current_health: number; max_health: number } | null>(null);
const replaceOpen = ref(false);
const replaceSearch = ref('');
const replaceResults = ref<{ id: number; name?: string; display_name?: string; front_image: string | null; station?: string | null }[]>([]);
const replaceLoading = ref(false);
let replaceTimer: ReturnType<typeof setTimeout> | null = null;
function openReplace(id: string) {
    const m = crew.value.find((c) => String(c.id) === id);
    if (!m || props.read_only) return;
    replaceTarget.value = { id, display_name: m.display_name, current_health: m.current_health ?? 0, max_health: m.max_health ?? 0 };
    replaceOpen.value = true;
}
function searchReplace(q: string) {
    replaceSearch.value = q;
    if (replaceTimer) clearTimeout(replaceTimer);
    if (q.length < 2) {
        replaceResults.value = [];
        return;
    }
    replaceLoading.value = true;
    replaceTimer = setTimeout(async () => {
        try {
            const res = await fetch(route('api.characters.search') + '?q=' + encodeURIComponent(q));
            if (!res.ok) throw new Error(`status ${res.status}`);
            replaceResults.value = await res.json();
        } catch {
            replaceResults.value = [];
            toast.error('Character search failed', { description: 'Try again in a moment.' });
        }
        replaceLoading.value = false;
    }, 300);
}
function replaceWith(character: { id: number }) {
    const target = replaceTarget.value;
    if (!target) return;
    replaceOpen.value = false;
    replaceSearch.value = '';
    replaceResults.value = [];
    replaceTarget.value = null;
    const stood = stoodAt(target.id);
    router.post(
        route('games.play.crew.replace', { game: props.game.uuid, gameCrewMember: target.id }),
        { character_id: character.id },
        {
            only: ['models'],
            preserveScroll: true,
            preserveState: true,
            // the new model is set down in base contact with where the original stood
            onSuccess: () => {
                if (stood) placeAnchors.value = { ...placeAnchors.value, [target.id]: stood };
            },
        },
    );
}

// Asking the owner of an opponent's model to move it (an action or trigger that moves it): they see the ghost and answer.
const moveRequests = ref<MoveRequest[]>(props.move_requests ?? []);
watch(
    () => props.move_requests,
    (next) => (moveRequests.value = next ?? []),
);
function askMove(id: string, to: { x: number; y: number }) {
    router.post(
        route('games.board.move_requests.store', props.game.uuid),
        { member_id: Number(id), x: to.x, y: to.y },
        { preserveScroll: true, preserveState: true, only: ['move_requests'] },
    );
}
function answerMove(requestId: string, accept: boolean) {
    router.post(
        route('games.board.move_requests.respond', { game: props.game.uuid, moveRequest: requestId }),
        { accept },
        { preserveScroll: true, preserveState: true, only: ['move_requests', 'positions'] },
    );
}

// Pings and measuring: whispered to the other player, shown for a few seconds, never saved.
type Signal =
    | { kind: 'ping'; id: string; slot: number; x: number; y: number }
    | { kind: 'measure'; slot: number; points: { x: number; y: number }[] | null; text?: string };
let whisper: ((data: Signal) => unknown) | null = null;
const pings = ref<{ id: string; x: number; y: number; side: 'a' | 'b' }[]>([]);
const measures = ref<{ id: string; points: { x: number; y: number }[]; text: string; side: 'a' | 'b' }[]>([]);
const mySlot = computed(() => props.players.find((p) => p.mine)?.slot ?? 1);
const sideOfSlot = (slot: number): 'a' | 'b' => (slot === 2 ? 'b' : 'a');
const measureTimers = new Map<string, ReturnType<typeof setTimeout>>();
function showPing(sig: { id: string; slot: number; x: number; y: number }) {
    pings.value = [...pings.value.slice(-5), { id: sig.id, x: sig.x, y: sig.y, side: sideOfSlot(sig.slot) }];
    setTimeout(() => (pings.value = pings.value.filter((p) => p.id !== sig.id)), 3600);
}
function showMeasure(slot: number, points: { x: number; y: number }[] | null, text = '') {
    const id = `s${slot}`;
    clearTimeout(measureTimers.get(id));
    measures.value = measures.value.filter((m) => m.id !== id);
    if (!points || points.length < 2) return;
    measures.value = [...measures.value, { id, points, text, side: sideOfSlot(slot) }];
    // a measure nobody updates fades after a few seconds
    measureTimers.set(
        id,
        setTimeout(() => (measures.value = measures.value.filter((m) => m.id !== id)), 6000),
    );
}
function receiveSignal(sig: Signal) {
    if (sig.kind === 'ping') showPing(sig);
    else showMeasure(sig.slot, sig.points, sig.text);
}
function sendPing(at: { x: number; y: number }) {
    const sig = {
        kind: 'ping' as const,
        id: `p${Date.now().toString(36)}${Math.floor(Math.random() * 1296).toString(36)}`,
        slot: mySlot.value,
        x: at.x,
        y: at.y,
    };
    showPing(sig);
    whisper?.(sig);
}
function sendMeasure(m: { points: { x: number; y: number }[]; text: string } | null) {
    whisper?.({ kind: 'measure', slot: mySlot.value, points: m?.points ?? null, text: m?.text });
}

// Summon a model from the Add menu: it joins the crew with the Summon and Slow tokens and waits, unplaced, to be set down within range of its summoner.
type MoveRequest = { id: string; member_id: number; by_slot: number; x: number; y: number; note?: string };
type SummonOption = { id: number; name?: string; display_name?: string; front_image: string | null; station?: string | null; type?: string | null };
const summonOpen = ref(false);
const summonSlot = ref(1);
const summonSearch = ref('');
const summonResults = ref<SummonOption[]>([]);
const summonLoading = ref(false);
let summonTimer: ReturnType<typeof setTimeout> | null = null;
const summonReferences = computed(() => props.players.find((p) => p.slot === summonSlot.value)?.reference_characters ?? []);
function openSummon(side: 'a' | 'b') {
    if (props.read_only) return;
    summonSlot.value = side === 'a' ? 1 : 2;
    summonOpen.value = true;
}
function searchSummon(q: string) {
    summonSearch.value = q;
    if (summonTimer) clearTimeout(summonTimer);
    if (q.length < 2) {
        summonResults.value = [];
        return;
    }
    summonLoading.value = true;
    summonTimer = setTimeout(async () => {
        try {
            const res = await fetch(route('api.characters.search') + '?q=' + encodeURIComponent(q));
            if (!res.ok) throw new Error(`status ${res.status}`);
            summonResults.value = await res.json();
        } catch {
            summonResults.value = [];
            toast.error('Character search failed', { description: 'Try again in a moment.' });
        }
        summonLoading.value = false;
    }, 300);
}
const summonCrewCount = (characterId: number) =>
    crew.value.filter((m) => m.slot === summonSlot.value && (m as { character_id?: number }).character_id === characterId && !m.is_killed).length;
async function summonModel(character: SummonOption) {
    const name = character.display_name ?? character.name ?? 'Model';
    const res = await gameApi.post<{ at_limit?: boolean; member_id?: number }>(route('games.play.crew.summon', props.game.uuid), {
        character_id: character.id,
        slot: summonSlot.value,
    });
    summonOpen.value = false;
    summonSearch.value = '';
    summonResults.value = [];
    if (res.ok) {
        toast.success(`${name} summoned`, { description: 'It waits beside the table: drag it into place.' });
        router.reload({ only: ['models'] });
    } else if (res.data?.at_limit) {
        toast.error(`${name} is at its limit`);
    }
}

// End of turn, scored on the table: strategy VP, what happens to the scheme, the next scheme. The same request the play screen's Submit Turn sends.
const fatePrompt = ref<InstanceType<typeof FateTurnPrompt> | null>(null);
const turnDialog = ref(false);
/** The models a scheme can ask you to name: everything still on the table, with its side, station and cost. */
const turnModels = computed(() =>
    props.models
        .filter((m) => !m.killed)
        .map((m) => ({
            id: m.id,
            display_name: m.member.display_name ?? m.name,
            station: m.member.station ?? null,
            cost: m.member.cost ?? null,
            slot: m.slot,
        })),
);
const turnDialogSlot = ref<number | null>(null);
const turnScoring = ref(false);
const openTurnDialog = (slot: number) => {
    turnDialogSlot.value = slot;
    turnDialog.value = true;
};
interface RemovedToken {
    member_id: number;
    member_name: string;
    token_id: number;
    token_name: string;
}
/** The tokens that end with the turn are taken off by the server: say so, and let them be put back (as the play screen does). */
function removedTokensToast(removed?: RemovedToken[]) {
    if (!removed?.length) return;
    const counts = removed.reduce<Record<string, number>>((acc, r) => {
        acc[r.token_name] = (acc[r.token_name] ?? 0) + 1;
        return acc;
    }, {});
    const summary = Object.entries(counts)
        .map(([name, n]) => (n > 1 ? `${name} ×${n}` : name))
        .join(', ');
    toast.warning('End-of-turn tokens removed', {
        description: summary,
        action: {
            label: 'Undo',
            onClick: async () => {
                await gameApi.post(route('games.play.crew.tokens.restore', props.game.uuid), {
                    tokens: removed.map((r) => ({ member_id: r.member_id, token_id: r.token_id, token_name: r.token_name })),
                });
                router.reload({ only: ['models'] });
            },
        },
    });
}
async function submitTurn(t: TurnSubmission) {
    if (props.read_only) return;
    turnScoring.value = true;
    const res = await gameApi.post<{ error?: string; both_done?: boolean; game_complete?: boolean; removed_tokens?: RemovedToken[] }>(
        route('games.play.turns.store', props.game.uuid),
        {
            strategy_points: t.strategy_points,
            strategy_bonus_used: t.strategy_bonus_used,
            scheme_points: t.scheme_points,
            scheme_action: t.scheme_action,
            next_scheme_id: t.next_scheme_id,
            next_scheme_notes: t.next_scheme_notes,
            ...(t.identified_scheme_id ? { identified_scheme_id: t.identified_scheme_id } : {}),
            ...(t.identified_scheme_id ? { identified_scheme_id: t.identified_scheme_id } : {}),
            ...(props.game.is_solo ? { slot: t.slot } : {}),
        },
    );
    turnScoring.value = false;
    if (!res.ok) {
        toast.error(res.data.error ?? 'The turn could not be scored.');
        return;
    }
    turnDialog.value = false;
    toast.success(res.data.both_done ? 'Turn scored. The next turn begins.' : 'Turn scored. Waiting for the other player.');
    removedTokensToast(res.data.removed_tokens);
    router.reload({ only: ['game_info', 'turn', 'models', 'game'] });
}

// Fixing a mistake: the turn that has just finished, or a wrongly picked scheme (the play screen's two corrections, same endpoints)
const fixDialog = ref(false);
const fixBusy = ref(false);
async function editTurn(t: EditedTurn) {
    if (props.read_only) return;
    fixBusy.value = true;
    const res = await gameApi.patch<{ error?: string }>(route('games.play.turns.edit', { game: props.game.uuid, turn: t.turn_id }), {
        strategy_points: t.strategy_points,
        scheme_points: t.scheme_points,
        ...(props.game.is_solo ? { slot: t.slot } : {}),
    });
    fixBusy.value = false;
    if (!res.ok) return void toast.error(res.data.error ?? 'The score could not be changed.');
    toast.success('Score corrected.');
    router.reload({ only: ['game_info', 'game'] });
}
async function changeScheme(c: ChangedScheme) {
    if (props.read_only) return;
    fixBusy.value = true;
    const res = await gameApi.patch<{ error?: string }>(route('games.play.scheme.change', props.game.uuid), {
        scheme_id: c.scheme_id,
        ...(props.game.is_solo ? { slot: c.slot } : {}),
    });
    fixBusy.value = false;
    if (!res.ok) return void toast.error(res.data.error ?? 'The scheme could not be changed.');
    toast.success('Scheme changed.');
    router.reload({ only: ['game_info', 'game'] });
}

// Finishing: both players ask to finish early, or someone abandons. Ending the game from the table, with the same endpoints as the play screen.
const confirm = useConfirm();
const summaryUrl = computed(() => route('games.show', props.game.uuid) + '?tracker=1');
/** A solo game ends at once, after saying which scheme the opponent was playing (or leaving it hidden). */
const finishSoloDialog = ref(false);
const finishSoloPool = computed<Opening>(() => ({ pool: game_info_scoring_pool.value, sides: { 2: { chosen: false } } }));
const game_info_scoring_pool = computed(() => props.game_info?.scoring?.[2]?.pool ?? []);
async function completeGame() {
    const res = await gameApi.post<{ error?: string }>(route('games.play.complete', props.game.uuid));
    if (!res.ok) toast.error(res.data.error ?? 'That did not work.');
    router.reload({ only: ['game', 'game_info', 'turn', 'models'] });
}
async function finishSolo(c?: SchemeChoice) {
    if (props.read_only) return;
    schemeBusy.value = true;
    if (c) {
        const named = await gameApi.post<{ error?: string }>(route('games.setup.scheme', props.game.uuid), { scheme_id: c.scheme_id, slot: 2 });
        if (!named.ok) {
            schemeBusy.value = false;
            return void toast.error(named.data.error ?? 'The scheme could not be saved.');
        }
    }
    await completeGame();
    schemeBusy.value = false;
    finishSoloDialog.value = false;
}
async function finishGame() {
    if (props.read_only) return;
    if (props.game.is_solo) {
        finishSoloDialog.value = true;
        return;
    }
    const ok = await confirm({
        title: 'Finish the game?',
        message: 'Both players have to ask to finish before the game is scored as it stands. You can take it back until the other player does too.',
        confirmLabel: 'Finish the game',
    });
    if (!ok) return;
    await completeGame();
}
async function takeBackFinish() {
    if (props.read_only) return;
    await gameApi.post(route('games.play.cancel_complete', props.game.uuid));
    router.reload({ only: ['game', 'game_info'] });
}
async function abandonGame() {
    if (props.read_only) return;
    const ok = await confirm({
        title: 'Abandon this game?',
        message: 'The game is ended for both players without a winner. This cannot be undone.',
        confirmLabel: 'Abandon game',
        destructive: true,
    });
    if (!ok) return;
    await gameApi.post(route('games.abandon', props.game.uuid));
    router.reload({ only: ['game', 'game_info', 'turn', 'models'] });
}

// When every model has activated the stepper's End my turn button comes up; the window is not opened for you (it covered the table at the wrong moment)

// The opening scheme: chosen on the table, sent as the play screen's scheme step sends it. Opens by itself once, then from the Game tab.
const schemeDialog = ref(false);
const schemeBusy = ref(false);
const openSchemeDialog = () => (schemeDialog.value = true);
let openedOpening = false;
watch(
    openingInfo,
    (o) => {
        if (props.read_only || openedOpening || !o || !Object.values(o.sides).some((side) => !side.chosen)) return;
        openedOpening = true;
        schemeDialog.value = true;
    },
    { immediate: true },
);
async function submitScheme(c: SchemeChoice) {
    if (props.read_only) return;
    schemeBusy.value = true;
    const res = await gameApi.post<{ error?: string }>(route('games.setup.scheme', props.game.uuid), {
        scheme_id: c.scheme_id,
        ...(props.game.is_solo ? { slot: c.slot } : {}),
        ...(c.scheme_notes ? { scheme_notes: c.scheme_notes } : {}),
    });
    schemeBusy.value = false;
    if (!res.ok) {
        toast.error(res.data.error ?? 'The scheme could not be chosen.');
        return;
    }
    schemeDialog.value = false;
    toast.success('Scheme chosen.');
    router.reload({ only: ['game', 'game_info', 'turn', 'models'] });
}

// The turn bar: pass, and choose initiative (the server keeps the rules)
const turnBusy = ref(false);
async function turnCall(name: 'pass' | 'accomplice' | 'initiative', body: Record<string, unknown>) {
    if (props.read_only) return;
    turnBusy.value = true;
    const res = await gameApi.post<{ error?: string }>(route(`games.play.turn.${name}`, props.game.uuid), body);
    turnBusy.value = false;
    if (!res.ok) toast.error(res.data.error ?? 'That did not work.');
    router.reload({ only: ['turn', 'models'] });
}
const passTurn = (slot: number) => turnCall('pass', { slot });
const accompliceTurn = (slot: number) => turnCall('accomplice', { slot });
const chooseInitiative = (chooser: number, initiative: number) => turnCall('initiative', { slot: chooser, initiative });

// Scheme notes (private to the player): a model or marker picked on the board is saved into the scheme notes the play screen shows.
const schemeNotes = ref<Record<number, SchemeNotes>>(
    Object.fromEntries(props.players.filter((p) => p.mine).map((p) => [p.slot, p.scheme_notes ?? {}])),
);
async function schemeTarget(kind: 'model' | 'marker', slot: number, name: string | null) {
    if (props.read_only || viewing.value) return;
    const current = schemeNotes.value[slot] ?? {};
    const next = { ...current, ...(kind === 'model' ? { selected_model: name } : { selected_marker: name }) };
    schemeNotes.value = { ...schemeNotes.value, [slot]: next };
    const res = await gameApi.patch<{ error?: string }>(route('games.play.scheme-notes', props.game.uuid), { scheme_notes: next, slot });
    if (!res.ok) {
        toast.error(res.data.error ?? 'That was not saved.');
        schemeNotes.value = { ...schemeNotes.value, [slot]: current };
    }
}

const playerFor = (slot: number) => props.players.find((p) => p.slot === slot);
const sideRoles = computed(() => ({ a: playerFor(1)?.role ?? null, b: playerFor(2)?.role ?? null }));
const sideNames = computed(() => ({ a: playerFor(1)?.name ?? 'Player 1', b: playerFor(2)?.name ?? 'Player 2' }));

// The game's Fate deck: the server's, loaded when the section is first opened. A watcher sees the public cards and neither hand.
const fate = useFateGame(props.game.uuid, props.read_only === true);
const fateNames = computed(() => ({ 1: sideNames.value.a, 2: sideNames.value.b }));

/** Models with no saved position line up along their side's table edge (slot 1 on top, slot 2 on the bottom), 1.5" apart at least. */
function defaultSpot(model: BoardModel): { x: number; y: number } {
    // match by id: the models on the table are copies of the props, so identity would not find them
    const row = liveModels.value.filter((m) => m.slot === model.slot);
    const index = row.findIndex((m) => m.id === model.id);
    const step = Math.min(4, (TABLE_SIZE - 2) / Math.max(row.length, 1));
    const start = (TABLE_SIZE - step * (row.length - 1)) / 2;
    return { x: start + step * index, y: model.slot === 1 ? 2 + baseRadius(model.base_mm) : TABLE_SIZE - 2 - baseRadius(model.base_mm) };
}

// Looking back: the table as it stood at the end of a turn (read-only), instead of as it is now.
const viewTurn = ref<number | null>(null);
const historyTurns = computed(() =>
    Object.keys(props.history ?? {})
        .map(Number)
        .sort((a, b) => a - b),
);
const viewing = computed(() => viewTurn.value !== null && !!props.history?.[String(viewTurn.value)]);
const shownPositions = computed(() => (viewing.value ? props.history![String(viewTurn.value)].positions : live.value));
/** The crew as it is, or as it stood at the end of the turn being looked at (health, tokens, killed). */
const modelsShown = computed<BoardModel[]>(() => {
    const snap = viewing.value ? props.history![String(viewTurn.value)].models : undefined;
    if (!snap) return liveModels.value;
    return liveModels.value.map((m) => (snap[String(m.id)] ? { ...m, ...snap[String(m.id)], activated: false } : m));
});
const shownMarkers = computed(() => (viewing.value ? props.history![String(viewTurn.value)].markers : placed.value));
const markerTokens = computed<Token[]>(() =>
    shownMarkers.value.map((pm): Token => {
        const option = props.markers.find((m) => m.id === pm.marker_id);
        // the server leaves out a null, so a generic model comes back with no marker_id at all: `== null` covers both
        if (pm.marker_id == null && pm.base_mm) {
            return {
                id: pm.id,
                name: pm.name ?? 'Model',
                side: pm.owner === 2 ? 'b' : 'a',
                baseMm: pm.base_mm,
                x: pm.x,
                y: pm.y,
                generic: true,
                count: pm.count,
                info: { health: pm.health, maxHealth: pm.max_health, tokens: [] },
                locked: props.read_only || viewing.value || !playerFor(pm.owner)?.mine,
            };
        }
        return {
            id: pm.id,
            name: option?.name ?? 'Marker',
            side: pm.owner === 2 ? 'b' : pm.owner === 1 ? 'a' : 'n',
            baseMm: option?.base_mm ?? 30,
            x: pm.x,
            y: pm.y,
            marker: true,
            markerId: pm.marker_id ?? undefined,
            count: pm.count,
            strategy: option?.strategy || undefined,
            counts: option?.strategy ? (pm.counts ?? [0, 0]) : undefined,
            // a Strategy marker is shared: either player may move or turn it over
            locked:
                props.read_only ||
                viewing.value ||
                (!option?.strategy && !playerFor(pm.owner)?.mine) ||
                (!!option?.strategy && !props.players.some((p) => p.mine)),
        };
    }),
);

/** The sides this viewer places markers for: their own, or both in a solo game. */
const placeAs = computed(() =>
    props.players.filter((p) => p.mine).map((p) => ({ side: p.slot === 1 ? ('a' as const) : ('b' as const), label: p.name })),
);

/** A group of models is being placed (the first, the attacker's crew, or the rest). */
const isPlacing = computed(() => !!deployState.value && ['first', 'attacker', 'second'].includes(deployState.value.phase));
/** The crew is being divided or a group chosen: no model can be moved yet (the server would refuse it). */
const deployHoldsAll = computed(() => !!deployState.value && ['split', 'choose'].includes(deployState.value.phase));

const tokens = computed<Token[]>(() => [
    // markers first, so they draw underneath the models and a model on top of one is the one you pick up
    ...markerTokens.value,
    ...modelsShown.value.map((m): Token => {
        const at = shownPositions.value[String(m.id)] ?? defaultSpot(m);
        return {
            id: String(m.id),
            name: m.name,
            side: m.slot === 1 ? 'a' : 'b',
            baseMm: m.base_mm,
            sz: m.sz ?? undefined,
            sp: m.sp ?? undefined,
            x: at.x,
            y: at.y,
            under: 'under' in at ? at.under : undefined,
            // what the player set, else what its card says it always ignores
            ignores:
                'ignores' in at
                    ? at.ignores
                    : props.model_effects?.[String(m.id)]?.ignores?.length
                      ? [...props.model_effects[String(m.id)].ignores]
                      : undefined,
            cardEffects: props.model_effects?.[String(m.id)]?.effects,
            killed: m.killed,
            peon: m.member.station === 'peon',
            // a summoned model nobody has set on the table yet
            unplaced: !!m.member.is_summoned && !(String(m.id) in live.value),
            info: {
                health: m.health ?? undefined,
                maxHealth: m.max_health ?? undefined,
                activated: m.activated,
                tokens: m.tokens,
                notes: m.notes ?? undefined,
            },
            // while the crews are being deployed only the group being placed can be picked up
            locked:
                props.read_only ||
                viewing.value ||
                !playerFor(m.slot)?.mine ||
                deployHoldsAll.value ||
                (isPlacing.value && !deployState.value!.placing.includes(m.id)),
        };
    }),
]);

// The models of this phase that are not completely inside their own zone (the rulebook deploys "completely within"). Side A is slot 1's zone.
/** The deployment the table uses: while it is being chosen the players may change it, so the deployment step's own copy is the newest. */
const deploymentType = computed(() => (deployState.value?.deployment ?? props.game.deployment) as DeploymentKind | null);
const deployZones = computed(() => (deploymentType.value ? deploymentZones(deploymentType.value, variant.value) : null));
const outsideIds = computed<number[]>(() => {
    const d = deployState.value;
    const zones = deployZones.value;
    if (!d || !zones || !isPlacing.value) return [];
    return tokens.value
        .filter((t) => !t.marker && d.placing.includes(Number(t.id)))
        .filter((t) => !baseInsideZone(t.side === 'a' ? zones.a : zones.b, t.x, t.y, t.baseMm))
        .map((t) => Number(t.id));
});
/** The models being placed that stand on another model's base: not a legal deployment (p.20), and named in the panel with a way out. */
const overlappingIds = computed<number[]>(() => {
    const d = deployState.value;
    if (!d || !isPlacing.value) return [];
    return tokens.value
        .filter((t) => !t.marker && d.placing.includes(Number(t.id)) && overlapProblems(t, tokens.value).length > 0)
        .map((t) => Number(t.id));
});
/** Move each overlapping model to the nearest spot that is clear of the others, and still inside its zone while the zone allows it. */
function fixOverlaps() {
    const zones = deployZones.value;
    const moves: Token[] = [];
    let stuck = 0;
    for (const id of overlappingIds.value) {
        const t = tokens.value.find((x) => x.id === String(id));
        if (!t) continue;
        const zone = zones ? (t.side === 'a' ? zones.a : zones.b) : null;
        const others = tokens.value.map((x) => moves.find((m) => m.id === x.id) ?? x);
        const spot =
            nearestLegalSpot(t, others, liveTerrain.value, 14, 0.25, null, zone ? (x, y) => baseInsideZone(zone, x, y, t.baseMm) : undefined) ??
            nearestLegalSpot(t, others, liveTerrain.value);
        if (!spot) {
            stuck++;
            continue;
        }
        const next = { ...t, x: spot.x, y: spot.y };
        moves.push(next);
        live.value = { ...live.value, [t.id]: { ...(live.value[t.id] ?? {}), x: spot.x, y: spot.y } };
        moved(next);
    }
    if (stuck) toast.error(stuck === 1 ? 'There is no clear spot near that model.' : `There is no clear spot near ${stuck} of the models.`);
}
/** Models the panel is pointing at (ticked, or the group being looked at), and while a group is being placed, that group. */
const panelSpot = ref<number[]>([]);
const spotlightIds = computed(() => (isPlacing.value ? deployState.value!.placing : panelSpot.value).map(String));
const deployModels = computed(() => liveModels.value.map((m) => ({ id: m.id, name: m.name, slot: m.slot })));
const splitCrew = (later: number[]) => deployPost('games.deploy.split', { later });
const chooseFirst = (first: 'now' | 'later') => deployPost('games.deploy.choose', { first });
const chooseType = (deployment: string) => deployPost('games.deploy.type', { deployment });
const finishPlacing = () => {
    const d = deployState.value;
    if (!d) return;
    const positions = Object.fromEntries(
        tokens.value
            .filter((t) => !t.marker && d.placing.includes(Number(t.id)))
            .map((t) => [t.id, { x: Math.round(t.x * 100) / 100, y: Math.round(t.y * 100) / 100 }]),
    );
    deployPost('games.deploy.done', { positions });
};
const skipDeployment = () => deployPost('games.deploy.skip');

function terrainChanged(pieces: TerrainPiece[]) {
    liveTerrain.value = pieces;
    router.put(
        route('games.board.terrain', props.game.uuid),
        { terrain: JSON.parse(JSON.stringify(pieces)) },
        { preserveScroll: true, preserveState: true, only: ['terrain'] },
    );
}

/** One request per change: upsert some markers and/or remove some. The server merges, so the other player's edits are kept. */
type MarkerUpsert = {
    id: string;
    marker_id?: number;
    base_mm?: number;
    name?: string;
    health?: number;
    max_health?: number;
    owner: number;
    x: number;
    y: number;
    count?: number;
    counts?: [number, number];
};
function saveMarkers(change: { upsert?: MarkerUpsert[]; remove?: string[] }) {
    router.put(route('games.board.markers', props.game.uuid), JSON.parse(JSON.stringify(change)), {
        preserveScroll: true,
        preserveState: true,
        async: true,
        only: ['placed_markers'],
    });
}

function addMarker(m: { markerId: number; side: 'a' | 'b' | 'n'; x: number; y: number }) {
    const owner = m.side === 'a' ? 1 : m.side === 'b' ? 2 : 0;
    const id = `m${Date.now().toString(36)}${Math.floor(Math.random() * 1296).toString(36)}`;
    placed.value = [...placed.value, { id, marker_id: m.markerId, owner, x: m.x, y: m.y }];
    saveMarkers({ upsert: [{ id, marker_id: m.markerId, owner, x: m.x, y: m.y }] });
}

/** One request per change, like markers: the server merges, so the other player's shared auras are kept. */
function auraChange(change: { upsert?: Aura[]; remove?: string[] }) {
    const gone = new Set([...(change.remove ?? []), ...(change.upsert ?? []).map((a) => a.id)]);
    const upsert = (change.upsert ?? []).map((a) => ({
        id: a.id,
        owner_id: a.ownerId,
        range: a.range,
        locked: a.locked,
        ...(a.locked ? { x: a.x, y: a.y } : {}),
    }));
    sharedAuras.value = [...sharedAuras.value.filter((a) => !gone.has(a.id)), ...(change.upsert ?? []).map((a) => ({ ...a, shared: undefined }))];
    router.put(route('games.board.auras', props.game.uuid), JSON.parse(JSON.stringify({ upsert, remove: change.remove })), {
        preserveScroll: true,
        preserveState: true,
        only: ['shared_auras'],
    });
}

function removeToken(id: string) {
    // Only markers can be picked up; the crews come from the game itself.
    if (!placed.value.some((pm) => pm.id === id)) return;
    placed.value = placed.value.filter((pm) => pm.id !== id);
    // its shared auras go with it (the server drops them too)
    sharedAuras.value = sharedAuras.value.filter((a) => a.ownerId !== id);
    saveMarkers({ remove: [id] });
}

/** A model with no card, set down by base size (campaign and co-op figures): named and given health in its options. */
function addGeneric(g: { side: 'a' | 'b'; baseMm: number; name: string; health: number; x: number; y: number }) {
    const owner = g.side === 'a' ? 1 : 2;
    const id = `g${Date.now().toString(36)}${Math.floor(Math.random() * 1296).toString(36)}`;
    const entry = { id, marker_id: null, base_mm: g.baseMm, name: g.name, health: g.health, max_health: g.health, owner, x: g.x, y: g.y };
    placed.value = [...placed.value, entry];
    saveMarkers({ upsert: [{ id, base_mm: g.baseMm, name: g.name, health: g.health, max_health: g.health, owner, x: g.x, y: g.y }] });
}

/**
 * Moves wait a moment and go out together: a group dropped at once is one request, not one per model (a new request cancels the one before
 * it, so separate ones could lose all but the last), and a tap on one model costs one round trip.
 */
const pendingMoves = new Map<string, Token>();
let movesTimer: ReturnType<typeof setTimeout> | null = null;
/** A Strategy marker turned over or counted on: saved at once, for both players. */
function markerChanged(id: string, change: { side?: 'a' | 'b' | 'n'; counts?: [number, number] }) {
    const pm = placed.value.find((m) => m.id === id);
    if (!pm) return;
    const next: PlacedMarker = {
        ...pm,
        ...(change.side ? { owner: change.side === 'a' ? 1 : change.side === 'b' ? 2 : 0 } : {}),
        ...(change.counts ? { counts: change.counts } : {}),
    };
    placed.value = placed.value.map((m) => (m.id === id ? next : m));
    saveMarkers({
        upsert: [
            { id, marker_id: pm.marker_id ?? undefined, owner: next.owner, x: next.x, y: next.y, ...(next.counts ? { counts: next.counts } : {}) },
        ],
    });
}
function moved(t: Token) {
    pendingMoves.set(t.id, { ...t });
    if (!movesTimer) movesTimer = setTimeout(flushMoves, 40);
}
function flushMoves() {
    movesTimer = null;
    const batch = [...pendingMoves.values()];
    pendingMoves.clear();
    const generics = batch.filter((t) => t.generic);
    const markers = batch.filter((t) => !t.generic && t.marker && t.markerId !== undefined);
    const models = batch.filter((t) => !t.generic && !(t.marker && t.markerId !== undefined));
    if (generics.length) {
        placed.value = placed.value.map((pm) => {
            const t = generics.find((g) => g.id === pm.id);
            return t ? { ...pm, base_mm: t.baseMm, name: t.name, health: t.info?.health, max_health: t.info?.maxHealth, x: t.x, y: t.y } : pm;
        });
        saveMarkers({
            upsert: generics.map((t) => ({
                id: t.id,
                owner: t.side === 'b' ? 2 : 1,
                base_mm: t.baseMm,
                name: t.name,
                health: t.info?.health,
                max_health: t.info?.maxHealth,
                x: t.x,
                y: t.y,
            })),
        });
    }
    if (markers.length) {
        placed.value = placed.value.map((pm) => {
            const t = markers.find((m) => m.id === pm.id);
            return t ? { ...pm, x: t.x, y: t.y, count: t.count } : pm;
        });
        saveMarkers({
            upsert: markers.map((t) => ({
                id: t.id,
                marker_id: t.markerId!,
                owner: t.side === 'b' ? 2 : t.side === 'a' ? 1 : 0,
                x: t.x,
                y: t.y,
                count: t.count ?? 0,
                ...(t.counts ? { counts: t.counts } : {}),
            })),
        });
    }
    if (!models.length) return;
    router.put(
        route('games.board.update', props.game.uuid),
        {
            positions: Object.fromEntries(
                models.map((t) => [
                    t.id,
                    { x: t.x, y: t.y, ...(t.under ? { under: true } : {}), ...(t.ignores?.length ? { ignores: t.ignores } : {}) },
                ]),
            ),
        },
        { preserveScroll: true, preserveState: true, async: true, only: ['positions'] },
    );
}
onUnmounted(() => {
    if (movesTimer) {
        clearTimeout(movesTimer);
        flushMoves();
    }
});
</script>

<template>
    <Head title="Game board (preview)" />
    <PageBanner title="Game board">
        <template #subtitle>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 px-2 text-sm text-muted-foreground">
                <Button as-child variant="outline" size="sm" class="max-sm:min-h-11">
                    <Link :href="read_only ? route('games.observe', game.uuid) : route('games.show', { game: game.uuid, tracker: 1 })"
                        ><ArrowLeft class="mr-1 size-4" />The play screen</Link
                    >
                </Button>
                <ReleaseStatusBadge :status="game.release_status" />
                <span v-if="read_only" class="line-clamp-1 sm:line-clamp-none" data-testid="watch-note">
                    You are watching: the board refreshes by itself and cannot be changed from here.
                </span>
                <span v-else class="max-sm:hidden">Drag your own models; the other crew is locked. Everything is saved to the game.</span>
            </div>
        </template>
    </PageBanner>
    <div class="container mx-auto mt-2 px-2 max-lg:pb-24 sm:mt-4 sm:px-4 lg:px-6">
        <div v-if="clock || turn || historyTurns.length" class="mb-3 flex flex-wrap items-start gap-2">
            <GameRoundClock v-if="clock" class="basis-full" :clock="clock" />
            <TurnStepper
                v-if="turn && !viewing && !read_only"
                class="basis-full"
                :turn="turn"
                :mine="players.filter((p) => p.mine).map((p) => p.slot)"
                :names="Object.fromEntries(players.map((p) => [p.slot, p.name]))"
                :scoring="game_info?.scoring"
                @start-phase="fatePrompt?.open()"
                @end-turn="openTurnDialog"
            />
            <GameTurnBar
                v-if="turn && !viewing"
                class="min-w-[18rem] flex-1"
                :turn="turn"
                :names="Object.fromEntries(players.map((p) => [p.slot, p.name]))"
                :mine="players.filter((p) => p.mine).map((p) => p.slot)"
                :busy="turnBusy"
                @pass="passTurn"
                @accomplice="accompliceTurn"
                @initiative="chooseInitiative"
            />
            <!-- a look back at where everything stood at the end of each turn -->
            <div v-if="historyTurns.length" class="flex shrink-0 flex-wrap items-center gap-2 py-1 text-sm" data-testid="history-bar">
                <label class="flex items-center gap-2">
                    <span class="text-muted-foreground">Look back</span>
                    <select
                        class="rounded-md border bg-background px-2 py-1.5 max-sm:min-h-11"
                        data-testid="history-select"
                        :value="viewTurn ?? ''"
                        @change="viewTurn = ($event.target as HTMLSelectElement).value ? Number(($event.target as HTMLSelectElement).value) : null"
                    >
                        <option value="">Now</option>
                        <option v-for="n in historyTurns" :key="n" :value="n">End of turn {{ n }}</option>
                    </select>
                </label>
                <span v-if="viewing" class="text-xs text-muted-foreground" data-testid="history-note">
                    The table at the end of turn {{ viewTurn }}. Nothing can be changed while you look back.
                </span>
            </div>
        </div>
        <DeploymentPanel
            v-if="deployState && !read_only"
            :state="deployState"
            :players="players"
            :models="deployModels"
            :outside="outsideIds"
            :overlapping="overlappingIds"
            :busy="deployBusy"
            :game-uuid="game.uuid"
            @split="splitCrew"
            @choose="chooseFirst"
            @done="finishPlacing"
            @skip="skipDeployment"
            @rotate="variantChanged((variant + 1) % 4)"
            @fix-overlaps="fixOverlaps"
            @spotlight="(ids: number[]) => (panelSpot = ids)"
            @type="chooseType"
        />
        <!-- a new turn: the start phase asks what to discard, then draws -->
        <FateTurnPrompt ref="fatePrompt" :feed="fate" :turn="turn?.turn ?? null" :names="fateNames" :read-only="read_only" />
        <BoardSchemeDialog
            v-model:open="schemeDialog"
            :opening="openingInfo ?? { pool: [], sides: {} }"
            :names="Object.fromEntries(players.map((p) => [p.slot, p.name]))"
            :models="turnModels"
            :markers="game_info?.markers ?? []"
            :busy="schemeBusy"
            @submit="submitScheme"
        />
        <BoardSchemeDialog
            v-model:open="finishSoloDialog"
            :opening="finishSoloPool"
            :names="{ 2: 'Opponent' }"
            :models="[]"
            :markers="[]"
            :busy="schemeBusy"
            title="Finish the game"
            description="Which scheme was the opponent playing at the end? It is counted in the record of the game. You can leave it hidden."
            submit-label="Name it and finish"
            skip-label="Keep it hidden and finish"
            @submit="finishSolo"
            @skip="finishSolo()"
        />
        <BoardFixDialog
            v-model:open="fixDialog"
            :scoring="game_info?.scoring ?? {}"
            :names="Object.fromEntries(players.map((p) => [p.slot, p.name]))"
            :busy="fixBusy"
            @edit-turn="editTurn"
            @change-scheme="changeScheme"
        />
        <BoardTurnDialog
            v-model:open="turnDialog"
            :scoring="game_info?.scoring ?? {}"
            :names="Object.fromEntries(players.map((p) => [p.slot, p.name]))"
            :models="turnModels"
            :markers="game_info?.markers ?? []"
            :turn="turn?.turn ?? null"
            :start-slot="turnDialogSlot"
            :busy="turnScoring"
            @submit="submitTurn"
        />
        <TabletopBoard
            @end-turn="openTurnDialog"
            @choose-scheme="openSchemeDialog"
            @fix="fixDialog = true"
            :summary-url="summaryUrl"
            @finish="finishGame"
            @take-back-finish="takeBackFinish"
            @abandon="abandonGame"
            :crew-cards="crew_cards"
            :can-attach="canAttach"
            :is-campaign="!!game.is_campaign"
            @open-upgrades="(id: string) => crewUpgrades?.openUpgrades(Number(id))"
            @open-injury="(id: string) => crewUpgrades?.openInjury(Number(id))"
            :place-anchors="placeAnchors"
            @placed="forgetAnchor"
            :tokens="tokens"
            :terrain="liveTerrain"
            :markers="markers"
            :place-as="placeAs"
            :shared-auras="sharedAuras"
            :read-only="read_only || viewing"
            :token-options="token_options"
            :crew="crew"
            :fate="fate"
            :game-info="gameTabInfo"
            @model-change="modelChange"
            @replace-model="openReplace"
            :can-add-generic="!read_only && game.status === 'in_progress'"
            :can-summon="!read_only && game.status === 'in_progress'"
            @summon="openSummon"
            :move-requests="game.is_solo || read_only ? undefined : moveRequests"
            :remote-pings="pings"
            :remote-measures="measures"
            :can-signal="!read_only"
            @ping="sendPing"
            @measure="sendMeasure"
            @add-generic="addGeneric"
            @ask-move="askMove"
            @answer-move="answerMove"
            @kill-change="killChange"
            @soulstones="changeSoulstones"
            :scheme-notes="schemeNotes"
            @scheme-target="schemeTarget"
            @aura-change="auraChange"
            :deployment-variant="variant"
            @variant-changed="variantChanged"
            :table-images="table_images"
            :layouts="layouts ?? []"
            :layouts-loading="layouts === undefined"
            :layout-target="{ kind: 'game', uuid: game.uuid }"
            :signed-in="!!page.props.auth.user"
            :table-image="tableImage"
            :terrain-images="terrain_images"
            @table-image-changed="tableImageChanged"
            @add-marker="addMarker"
            @marker-change="markerChanged"
            :reference-token-ids="reference_token_ids"
            @remove="removeToken"
            @terrain-changed="terrainChanged"
            :storage-key="game.uuid"
            :deployment="deploymentType ?? undefined"
            :side-names="sideNames"
            :spotlight="spotlightIds"
            :side-roles="sideRoles"
            @moved="moved"
        >
            <template #fate="{ terrain }">
                <FateDock :feed="fate" :names="fateNames" :read-only="read_only" :collapsed="terrain" />
            </template>
        </TabletopBoard>
    </div>
    <GameCrewUpgrades
        v-if="canAttach"
        ref="crewUpgrades"
        :game-uuid="game.uuid"
        :members="crewMembers"
        :upgrades="character_upgrades ?? []"
        :injuries="character_injuries ?? []"
        :reference-ids="referenceUpgradeIds"
        @attached="() => router.reload({ only: ['models'] })"
    />
    <GameReplaceOnDeathDialog
        v-if="!read_only"
        :open="deathOpen"
        :replacements="deathReplacements"
        :warnings="deathWarnings"
        :has-selected="hasSelectedDeath"
        @update:open="deathOpen = $event"
        @toggle="
            (rid: number) => {
                const r = deathReplacements.find((x) => x.id === rid);
                if (r) r.selected = !r.selected;
            }
        "
        @confirm="confirmDeath"
        @dismiss="dismissDeath"
    />
    <GameSummonDialog
        v-if="!read_only"
        :open="summonOpen"
        :reference-characters="summonReferences"
        :results="summonResults"
        :search="summonSearch"
        :loading="summonLoading"
        :crew-count="summonCrewCount"
        @update:open="summonOpen = $event"
        @update:search="searchSummon"
        @select="summonModel"
    />
    <GameReplaceDialog
        v-if="!read_only"
        :open="replaceOpen"
        :member="replaceTarget"
        :reference-characters="[]"
        :results="replaceResults"
        :search="replaceSearch"
        :loading="replaceLoading"
        @update:open="replaceOpen = $event"
        @update:search="searchReplace"
        @select="replaceWith"
    />
</template>
