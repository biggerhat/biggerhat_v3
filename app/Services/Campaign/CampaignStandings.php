<?php

namespace App\Services\Campaign;

use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignGame;
use App\Services\Standings\StandingsRanker;
use App\Services\Standings\StrengthOfScheduleCalculator;
use App\Tournaments\Rulesets\RulesetRegistry;
use App\Tournaments\ScoringEngine;
use Illuminate\Database\Eloquent\Collection;

/**
 * Campaign standings the way the tournament tracker scores an event: tournament points (TP) for each game from the default ruleset's scoring
 * (win / tie / loss), then that ruleset's tiebreakers (DIFF, then VP), with joint placing. Built from the games themselves, so a deleted or
 * corrected game moves the table; it does not use the crew's stored win counter.
 */
class CampaignStandings
{
    public function __construct(
        private readonly StandingsRanker $ranker = new StandingsRanker,
        private readonly StrengthOfScheduleCalculator $sos = new StrengthOfScheduleCalculator,
    ) {}

    /**
     * @return array<int, array{id: int, share_code: string|null, name: string, player: string|null, rank: int, games: int, wins: int, losses: int, ties: int, tp: int, diff: int, vp: int, scrip: int}>
     */
    public function compute(Campaign $campaign): array
    {
        $ruleset = app(RulesetRegistry::class)->default();
        $scoring = new ScoringEngine($ruleset->scoring);

        /** @var Collection<int, CampaignCrew> $crews */
        $crews = $campaign->crews()->with('user:id,name')->get()->sortBy('name')->values();
        $games = CampaignGame::query()->where('campaign_id', $campaign->id)->where('status', '!=', 'setup')->get();

        $rows = [];
        $opponents = [];
        foreach ($crews as $crew) {
            $row = ['games' => 0, 'wins' => 0, 'losses' => 0, 'ties' => 0, 'tp' => 0, 'diff' => 0, 'vp' => 0];
            $opponents[$crew->id] = [];
            foreach ($games as $game) {
                $isA = $game->crew_a_id === $crew->id;
                if (! $isA && $game->crew_b_id !== $crew->id) {
                    continue;
                }
                $opponent = $isA ? $game->crew_b_id : $game->crew_a_id;
                if ($opponent !== null) {
                    $opponents[$crew->id][] = $opponent;
                }
                $mine = (int) ($isA ? $game->vp_a : $game->vp_b);
                $theirs = (int) ($isA ? $game->vp_b : $game->vp_a);
                $result = $scoring->forOutcome(self::resultFor($game, $crew->id), $mine, $theirs);

                $row['games']++;
                $row['tp'] += $result['tp'];
                $row['diff'] += $result['diff'];
                $row['vp'] += $result['vp'];
                match ($result['outcome']) {
                    'win' => $row['wins']++,
                    'tie' => $row['ties']++,
                    'loss' => $row['losses']++,
                };
            }
            $rows[] = [
                'id' => $crew->id,
                'share_code' => $crew->share_code,
                'name' => $crew->name,
                'player' => $crew->user?->name,
                'is_ringer' => false,
                'player_id' => $crew->id,
                'total_tp' => $row['tp'],
                'total_diff' => $row['diff'],
                'total_vp' => $row['vp'],
                'games' => $row['games'],
                'wins' => $row['wins'],
                'losses' => $row['losses'],
                'ties' => $row['ties'],
                'scrip' => (int) $crew->scrip,
            ];
        }

        $ranked = $this->ranker->rank($this->sos->annotate($rows, $opponents), $ruleset->tiebreakers);

        return array_map(fn (array $r) => [
            'id' => $r['id'],
            'share_code' => $r['share_code'],
            'name' => $r['name'],
            'player' => $r['player'],
            'rank' => (int) $r['rank'],
            'games' => $r['games'],
            'wins' => $r['wins'],
            'losses' => $r['losses'],
            'ties' => $r['ties'],
            'tp' => $r['total_tp'],
            'diff' => $r['total_diff'],
            'vp' => $r['total_vp'],
            'scrip' => $r['scrip'],
        ], $ranked);
    }

    /**
     * How a game went for one crew: 'win', 'tie' or 'loss'. The recorded winner decides it; a crew that withdrew loses; with neither, the VP
     * decide (more wins, level is a tie), so a score never counts as a loss for the crew that scored more. The admin screen uses this too.
     *
     * @return 'win'|'tie'|'loss'
     */
    public static function resultFor(CampaignGame $game, int $crewId): string
    {
        $isA = $game->crew_a_id === $crewId;
        $mine = (int) ($isA ? $game->vp_a : $game->vp_b);
        $theirs = (int) ($isA ? $game->vp_b : $game->vp_a);

        if ($game->winner_crew_id !== null) {
            return $game->winner_crew_id === $crewId ? 'win' : 'loss';
        }
        if ($game->withdrew_crew_id !== null) {
            return $game->withdrew_crew_id === $crewId ? 'loss' : 'win';
        }

        return $mine === $theirs ? 'tie' : ($mine > $theirs ? 'win' : 'loss');
    }
}
