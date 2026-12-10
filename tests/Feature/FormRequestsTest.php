<?php

use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\Finder\Finder;

/*
 * Guards every FormRequest against broken rule definitions (missing imports,
 * bad enum/model references) — mechanical conversions are the usual culprit.
 */
function formRequestClasses(): array
{
    $classes = [];
    foreach ((new Finder)->files()->in(app_path('Http/Requests'))->name('*.php') as $file) {
        $class = 'App\\Http\\Requests\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
        if (is_subclass_of($class, FormRequest::class)) {
            $classes[] = $class;
        }
    }

    return $classes;
}

it('builds rules for every form request', function () {
    // Rules that read the bound route model / signed-in user can't be built without a real request.
    $needsContext = [
        App\Http\Requests\Games\UpdateCrewMemberRequest::class,
        App\Http\Requests\Admin\RenameUserRequest::class,
        App\Http\Requests\Settings\ProfileUpdateRequest::class,
        App\Http\Requests\Tournaments\TournamentAwardRequest::class, // scopes the recipient to the route's tournament
    ];
    // Deliberately rule-less (authorization only).
    $noRules = [
        App\Http\Requests\Campaign\RemoveEquipmentRequest::class,
        App\Http\Requests\Campaign\RemoveArsenalModelRequest::class,
        App\Http\Requests\Campaign\RemoveManualInjuryRequest::class,
        App\Http\Requests\Campaign\RemoveMutagenAbilityRequest::class,
        App\Http\Requests\Campaign\RemoveCrewCardItemRequest::class,
        App\Http\Requests\Campaign\RemoveLeaderTotemInjuryRequest::class,
        App\Http\Requests\BattleReports\DismissBattleReportFlagsRequest::class, // a moderator only: authorization, no input
        App\Http\Requests\Collection\CollectionDeleteModelRequest::class, // the owner of the model only: authorization, no input
        App\Http\Requests\Games\SwapRolesRequest::class, // creator of a solo game only: authorization, no input
        App\Http\Requests\Admin\RemoveCampaignGameRequest::class, // super_admin or manage_campaign_games, and the game in this campaign: authorization, no input
    ];

    $broken = [];
    foreach (array_diff(formRequestClasses(), $needsContext) as $class) {
        if ((new ReflectionClass($class))->isAbstract()) {
            continue; // a shared base (Games\Fate\FateRequest), not a request on its own
        }
        try {
            $request = $class::create('/', 'POST');
            $request->setContainer(app());
            $rules = $request->rules();
            if (! is_array($rules) || ($rules === [] && ! in_array($class, $noRules, true))) {
                $broken[] = "{$class}: no rules";
            }
            // Rule objects must be constructible and validators buildable.
            validator([], $rules)->passes();
        } catch (Throwable $e) {
            $broken[] = "{$class}: ".$e->getMessage();
        }
    }

    expect($broken)->toBe([]);
});
