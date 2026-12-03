/**
 * Shared types for the tournament tracker. Keeping these in one place stops
 * the various Manage / View / per-tab components from drifting when the
 * server-side payload changes.
 */

export interface TournamentMeta {
    id: number;
    name: string;
    slug?: string;
}

/** How a game's result is recorded. Only the first three count toward standings. */
export type TournamentGameResult = 'pending' | 'completed' | 'agreed' | 'forfeited';
const SCORED_RESULTS: readonly string[] = ['completed', 'agreed', 'forfeited'];
/** Whether a result is official (scored, agreed or forfeited) rather than still waiting. */
export const isScoredResult = (result: string | null | undefined): boolean => SCORED_RESULTS.includes(result ?? '');

/** An organizer's view of the Crew Builder crew a player brings to one game, with anything worth a second look. */
export interface CrewListSummary {
    id: number;
    name: string;
    share_code: string;
    master: string | null;
    faction: string;
    encounter_size: number;
    release_status?: string;
    problems: string[];
}

export interface TournamentPlayer {
    id: number;
    display_name: string;
    faction: string | null;
    checked_in_at?: string | null;
    allegiance_id?: number | null;
    allegiance?: { id: number; slug: string; name: string } | null;
    garrison?: { name: string; share_code?: string | null; is_public: boolean } | null;
    user: { id: number; name: string; meta?: TournamentMeta | null } | null;
    meta?: TournamentMeta | null;
    is_ringer: boolean;
    is_disqualified: boolean;
    dropped_after_round: number | null;
}

export interface TournamentGame {
    id: number;
    player_one_id: number;
    player_two_id: number | null;
    player_one: TournamentPlayer;
    player_two: TournamentPlayer | null;
    player_one_faction: string | null;
    player_one_master: string | null;
    player_one_title: string | null;
    player_one_vp: number | null;
    player_two_faction: string | null;
    player_two_master: string | null;
    player_two_title: string | null;
    player_two_vp: number | null;
    /** A player-submitted result that isn't official yet (self-reporting). */
    report_status?: 'pending' | 'disputed' | null;
    reported_by_player_id?: number | null;
    reported_score?: { player_one: Record<string, number>; player_two: Record<string, number>; agreed: boolean } | null;
    report_note?: string | null;
    /** Per-side score components keyed by the ruleset's score-field keys. */
    score_breakdown: { player_one?: Record<string, number>; player_two?: Record<string, number> } | null;
    is_bye: boolean;
    is_forfeit: boolean;
    forfeit_player_id: number | null;
    result: TournamentGameResult;
    table_number: number | null;
    is_manual?: boolean;
    /** Organizer payload only: the crew each side is bringing to this game, with flags. */
    crew_one?: CrewListSummary | null;
    crew_two?: CrewListSummary | null;
    tracker_game?: {
        id: number;
        uuid: string;
        status: string;
        is_solo: boolean;
        current_turn: number | null;
        max_turns: number | null;
        winner_id: number | null;
        is_tie: boolean;
    } | null;
}

export interface TournamentRound {
    id: number;
    round_number: number;
    /** Top-cut (single elimination) round. */
    is_cut?: boolean;
    /** "Round 3", or the cut stage: Finals / Semifinals / Quarterfinals. */
    label?: string;
    /** "R3", or F / SF / QF for the cut. */
    short_label?: string;
    /** The raw enum value on the Manage page (the public View payload hydrates it into an object). */
    deployment: string | null;
    strategy: { id: number; name: string } | null;
    scheme_pool: number[] | null;
    /** Ruleset-defined scenario ids (TOS: operation_id + deployment_id). */
    scenario?: { operation_id?: number; deployment_id?: number } | null;
    status: 'setup' | 'in_progress' | 'completed';
    started_at: string | null;
    games: TournamentGame[];
}

/** The reference lists the organizer's scenario pickers read (strategies/schemes arrive deferred, hence null). */
export interface ScenarioOptions {
    strategies: { id: number; name: string; slug: string; image_url: string | null }[] | null;
    schemes:
        | {
              id: number;
              name: string;
              slug: string;
              image_url: string | null;
              prerequisite: string | null;
              reveal: string | null;
              scoring: string | null;
          }[]
        | null;
    deployments: { value: string; label: string; description: string | null; image_url: string | null }[];
    tosOperations: TosOperationInfo[];
    tosDeployments: TosDeploymentInfo[];
}

export interface StandingEntry {
    /** Final top-cut result once the cut is decided: Champion, Finalist, "Top 4", ... */
    cut_finish?: string | null;
    rank: number | null;
    player_id: number;
    display_name: string;
    faction: string | null;
    /** Team events: names of the people on the team. */
    members?: string[];
    /** TOS rulesets: the player's declared Allegiance. */
    allegiance?: { slug: string; name: string } | null;
    is_ringer: boolean;
    is_dropped: boolean;
    total_tp: number;
    total_diff: number;
    total_vp: number;
    total_sos: number;
    rounds_played: number;
    has_bye?: boolean;
    wins?: number;
    losses?: number;
    ties?: number;
}

export interface MasterOption {
    name: string;
    faction: string;
    second_faction: string | null;
    titles: { id: number; display_name: string; title: string | null }[];
}

export type TiebreakerMode = 'diff_vp' | 'sos';

/** Scoring parameters for a ruleset (mirrors App\Tournaments\ScoringConfig::toArray()). */
export interface RulesetScoring {
    base_tp: number;
    win_tp: number;
    tie_tp: number;
    loss_tp: number;
    diff_adds_to_tp: boolean;
    diff_cap: number | null;
    bye_tp: number;
    bye_diff: number;
    bye_vp: number;
    forfeit_vp: number;
    forfeit_loser_tp: number;
}

/** An optional rule variant a TO can enable (mirrors Ruleset::$variants). */
export interface RulesetVariant {
    key: string;
    label: string;
    description: string;
    param: { label: string; min: number; max: number; default: number } | null;
}

/** Ruleset descriptor (mirrors App\Tournaments\Rulesets\Ruleset::toArray()). */
export interface RulesetInfo {
    key: string;
    label: string;
    game_system: string;
    scoring: RulesetScoring;
    /** Ordered standings keys applied after TP. */
    tiebreakers: ('sos' | 'diff' | 'vp')[];
    tiebreaker_toggle: boolean;
    suggested_rounds: [number, number | null, number][];
    default_round_time_limit: number | null;
    game_size: { label: string; unit: string; default: number; min: number; max: number; step: number };
    uses_season: boolean;
    uses_encounter_type: boolean;
    /** Components a player's score is entered as; their sum is the player's VP. */
    score_fields: { key: string; label: string; min: number; max: number }[];
    /** Scenario components required on a round before pairing ('strategy' | 'deployment' | 'scheme_pool'). */
    scenario_fields: string[];
    /** 'faction' (Malifaux), 'allegiance' (TOS, optional Garrison) or 'none'. */
    declaration: 'faction' | 'allegiance' | 'none';
    requires_declaration: boolean;
    /** Whether score entry records each side's leader (Malifaux master + title). */
    tracks_leaders: boolean;
    supports_tracker: boolean;
    variants: RulesetVariant[];
    /** Whether events can be run as team events (teams of 2–4). */
    supports_teams: boolean;
    /** Whether the TO can describe each table (name, terrain notes, photo). */
    supports_table_details: boolean;
    /** One sentence on what running this format means (Create form). */
    blurb: string;
    /** Round-clock wording shown to players; null = the format has no such rule. */
    time_rules: { last_turn_minutes: number; last_turn: string | null; time_called: string | null };
}

/** A tournament's ruleset: `scoring`/`tiebreakers` are effective values, `default_scoring` the ruleset's own. */
export interface TournamentRuleset extends RulesetInfo {
    default_scoring: RulesetScoring;
    /** The ruleset's own tiebreaker order (`tiebreakers` is the event's effective order). */
    default_tiebreakers: ('sos' | 'diff' | 'vp')[];
    /** Enabled variants: `true`, or the number for parameterised ones. */
    active_variants: Record<string, boolean | number>;
    /** True when scoring or tiebreakers differ from the ruleset's own. */
    scoring_customized: boolean;
}

export const TIEBREAKER_LABELS: Record<string, string> = { sos: 'Strength of Schedule', diff: 'Differential', vp: 'Victory Points' };

/** TOS Operation / Deployment reference rows shown on a round (mirrors TournamentController payloads). */
export interface TosOperationInfo {
    id: number;
    name: string;
    source: string | null;
    flavor: string | null;
    additional_setup: string | null;
    special_rules: string | null;
    victory_conditions: string | null;
    image_url: string | null;
}

export interface TosDeploymentInfo {
    id: number;
    name: string;
    suit: string | null;
    description: string | null;
    image_url: string | null;
}

/** Plain-text body for the reference drawer: each non-empty section under a heading. */
export function tosOperationText(o: TosOperationInfo): string {
    return [
        o.flavor,
        o.additional_setup ? `Additional Setup\n${o.additional_setup}` : '',
        o.special_rules ? `Special Rules\n${o.special_rules}` : '',
        o.victory_conditions ? `Victory Conditions\n${o.victory_conditions}` : '',
    ]
        .filter(Boolean)
        .join('\n\n');
}

/** "50ss" for Malifaux, "40 Scrip" for TOS: short units attach, word units get a space. */
export function formatGameSize(ruleset: Pick<RulesetInfo, 'game_size'>, size: number): string {
    const unit = ruleset.game_size.unit;
    return unit.length <= 2 ? `${size}${unit}` : `${size} ${unit}`;
}

/** Tiebreaker orders a TO can choose (after TP). Values are comma-joined keys. */
export const TIEBREAKER_PRESETS: { value: string; label: string }[] = [
    { value: 'diff,vp', label: 'Differential → VP' },
    { value: 'vp,diff', label: 'VP → Differential' },
    { value: 'sos,diff,vp', label: 'Strength of Schedule → Differential → VP' },
    { value: 'sos,vp,diff', label: 'Strength of Schedule → VP → Differential' },
    { value: 'sos,diff', label: 'Strength of Schedule → Differential' },
    { value: 'sos', label: 'Strength of Schedule only' },
    { value: 'diff', label: 'Differential only' },
    { value: 'vp', label: 'VP only' },
];

/** A person on a team, as the team editor holds it while being edited (declaration fields are form strings). */
export interface TeamMemberDraft {
    /** Present when editing an existing member, so the server updates it in place. */
    id?: number | null;
    display_name: string;
    user_id: number | null;
    user_name?: string | null;
    faction: string | null;
    /** Allegiance id as a string (what the select holds). */
    allegiance: string | null;
    garrison_code: string;
    /** The code the form was opened with, so an unchanged (possibly hidden) private code isn't re-sent. */
    garrison_original: string;
}

/** A team member as the server sends it (Tournament players payload). */
export interface TeamMember {
    id: number;
    display_name: string;
    user_id: number | null;
    user?: { id: number; name: string } | null;
    faction: string | null;
    allegiance_id: number | null;
    allegiance?: { id: number; slug: string; name: string } | null;
    garrison?: { name: string; share_code?: string | null; is_public: boolean } | null;
    position: number;
}

/** A player's tournament record for their public profile (App\Tournaments\TournamentHistory). */
interface HistoryRecord {
    won: number;
    lost: number;
    tied: number;
}
export interface TournamentHistory {
    summary: HistoryRecord & {
        events: number;
        wins: number;
        podiums: number;
        games: number;
        win_rate: number | null;
        best_finish: number | null;
        awards: number;
    };
    by_faction: (HistoryRecord & { faction: string; label: string; games: number })[];
    rivals: (HistoryRecord & { name: string; slug: string | null; games: number })[];
    events: (HistoryRecord & {
        uuid: string;
        name: string;
        event_date: string;
        ruleset: string;
        is_team: boolean;
        team_name: string | null;
        rank: number | null;
        of: number;
        tp: number;
        faction: string | null;
        awards: string[];
    })[];
}

/** A side award (best painted, sportsmanship, ...). Public pages only receive the ones that have a recipient. */
export interface TournamentAward {
    id: number;
    name: string;
    note: string | null;
    player_id: number | null;
    player_name: string | null;
}

/** What the organizer says about one table (keyed by table number in the page payload; `[]` when the ruleset has none). */
export interface TableDetail {
    number: number;
    name: string | null;
    description: string | null;
    image_url: string | null;
    /** A saved Tabletop layout the organizer attached. */
    layout?: { uuid: string; name: string } | null;
}

export type TableDetails = Record<string, TableDetail>;

/** "Table 3 — The Mill" / "Table 3". */
export function tableLabel(number: number, details: TableDetails | undefined): string {
    const name = details?.[number]?.name;
    return name ? `Table ${number} — ${name}` : `Table ${number}`;
}

/** A round's display name; cut rounds are named for their stage ("Semifinals"). */
export function roundName(round: { round_number: number; label?: string }): string {
    return round.label ?? `Round ${round.round_number}`;
}

/** Compact round name for tabs and chips ("R3", "SF"). */
export function roundShortName(round: { round_number: number; short_label?: string }): string {
    return round.short_label ?? `R${round.round_number}`;
}

/** Where the top cut stands (Manage payload). */
export interface CutState {
    size: number | null;
    started: boolean;
    available_sizes: number[];
    block_reason: string | null;
}

/** How the games under one strategy scored. */
export interface InsightStrategyRow {
    name: string;
    rounds: number;
    games: number;
    avg_vp: number | null;
    avg_margin: number | null;
    components: Record<string, number | null>;
}

/** How one scheme fared on Game Tracker games: picked = scored + discarded. */
export interface InsightSchemeRow {
    name: string;
    picked: number;
    scored: number;
    discarded: number;
    points: number;
    avg_points: number | null;
    score_rate: number | null;
}

export interface InsightSchemes {
    coverage: { tracked: number; total: number };
    rows: InsightSchemeRow[];
}

/** One row of a breakdown by faction (or Allegiance, or leader). */
export interface InsightBreakdownRow {
    label: string;
    players: number;
    games: number;
    wins: number;
    losses: number;
    ties: number;
    win_rate: number | null;
}

interface InsightGameLine {
    round: string;
    table: number | null;
    winner: string;
    loser: string;
    winner_vp: number;
    loser_vp: number;
    margin: number;
}

/** The organizer's read-out for one event (the Insights tab on Manage). */
export interface EventInsightsData {
    is_team: boolean;
    field: {
        rsvps: number;
        registered: number;
        checked_in: number;
        played: number;
        dropped: number;
        disqualified: number;
        ringers: number;
        with_accounts: number;
        returning: number;
        new: number;
    };
    games: {
        contested: number;
        byes: number;
        forfeits: number;
        ties: number;
        avg_vp: number | null;
        avg_margin: number | null;
        close: number;
        close_pct: number | null;
        margin_buckets: { label: string; count: number }[];
        components: { key: string; label: string; avg: number | null }[];
    };
    rounds: {
        round_number: number;
        label: string;
        status: string;
        games: number;
        avg_vp: number | null;
        avg_margin: number | null;
        forfeits: number;
        minutes: number | null;
        strategy: string | null;
        deployment: string | null;
    }[];
    time_limit: number | null;
    avg_round_minutes: number | null;
    factions: InsightBreakdownRow[];
    leaders: InsightBreakdownRow[];
    strategies: InsightStrategyRow[];
    schemes: InsightSchemes;
    tracks_leaders: boolean;
    highlights: {
        biggest_win: InsightGameLine | null;
        high_score: (InsightGameLine & { vp: number }) | null;
        undefeated: string[];
    };
}

/** Everything one organizer has run (the Tournaments > Analytics page). */
export interface OrganizerInsightsData {
    range: string;
    ranges: { value: string; label: string }[];
    summary: {
        events: number;
        completed: number;
        unique_players: number;
        entries: number;
        avg_attendance: number | null;
        largest: number | null;
        avg_rounds: number | null;
        games: number;
        avg_margin: number | null;
        repeat_players: number;
        repeat_pct: number | null;
        returning_pct: number | null;
    };
    events: {
        uuid: string;
        name: string;
        date: string | null;
        status: string;
        players: number;
        returning: number;
        new: number;
        rounds: number;
        games: number;
        ruleset: string;
    }[];
    factions: InsightBreakdownRow[];
    rulesets: { label: string; events: number }[];
    regulars: { name: string; events: number }[];
    strategies: InsightStrategyRow[];
    schemes: InsightSchemes;
}
