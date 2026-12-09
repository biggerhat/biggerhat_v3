<?php

use App\Http\Controllers\BattleReportController;
use App\Http\Controllers\BonanzaLootDeckController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\CommandController;
use App\Http\Controllers\CompareController;
use App\Http\Controllers\CrewBuilderController;
use App\Http\Controllers\CustomCharacterController;
use App\Http\Controllers\CustomUpgradeController;
use App\Http\Controllers\Database\AbilityController;
use App\Http\Controllers\Database\ActionController;
use App\Http\Controllers\Database\BlogController;
use App\Http\Controllers\Database\BlueprintController;
use App\Http\Controllers\Database\CharacterController;
use App\Http\Controllers\Database\FactionController;
use App\Http\Controllers\Database\KeywordController;
use App\Http\Controllers\Database\LoreController;
use App\Http\Controllers\Database\MarkerController;
use App\Http\Controllers\Database\NewsController;
use App\Http\Controllers\Database\PackageController;
use App\Http\Controllers\Database\SchemeController;
use App\Http\Controllers\Database\SearchController;
use App\Http\Controllers\Database\SeasonController;
use App\Http\Controllers\Database\StrategyController;
use App\Http\Controllers\Database\TokenController;
use App\Http\Controllers\Database\TriggerController;
use App\Http\Controllers\Database\UpgradeController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\FriendshipController;
use App\Http\Controllers\Game\GameBoardController;
use App\Http\Controllers\Game\GameController;
use App\Http\Controllers\Game\GameFateController;
use App\Http\Controllers\Game\GamePlayController;
use App\Http\Controllers\Game\GameSetupController;
use App\Http\Controllers\Game\LoggedGameController;
use App\Http\Controllers\HatGaminController;
use App\Http\Controllers\HatManController;
use App\Http\Controllers\HoneyBotController;
use App\Http\Controllers\MetaController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PDFController;
use App\Http\Controllers\PrintBonanzaLootDeckController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\RandomCharacterController;
use App\Http\Controllers\ScenarioGeneratorController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\SupportersController;
use App\Http\Controllers\Tournament\TournamentAnalyticsController;
use App\Http\Controllers\Tournament\TournamentAnnouncementController;
use App\Http\Controllers\Tournament\TournamentAwardController;
use App\Http\Controllers\Tournament\TournamentCalendarController;
use App\Http\Controllers\Tournament\TournamentCheckInController;
use App\Http\Controllers\Tournament\TournamentController;
use App\Http\Controllers\Tournament\TournamentCutController;
use App\Http\Controllers\Tournament\TournamentDetailsController;
use App\Http\Controllers\Tournament\TournamentDiscordController;
use App\Http\Controllers\Tournament\TournamentGameController;
use App\Http\Controllers\Tournament\TournamentGameCrewController;
use App\Http\Controllers\Tournament\TournamentGameReportController;
use App\Http\Controllers\Tournament\TournamentImportController;
use App\Http\Controllers\Tournament\TournamentInsightsExportController;
use App\Http\Controllers\Tournament\TournamentJudgeCallController;
use App\Http\Controllers\Tournament\TournamentOrganizerController;
use App\Http\Controllers\Tournament\TournamentPlayerController;
use App\Http\Controllers\Tournament\TournamentResultsController;
use App\Http\Controllers\Tournament\TournamentRoundController;
use App\Http\Controllers\Tournament\TournamentRsvpController;
use App\Http\Controllers\Tournament\TournamentScorerController;
use App\Http\Controllers\Tournament\TournamentSelfDropController;
use App\Http\Controllers\Tournament\TournamentSeriesController;
use App\Http\Controllers\Tournament\TournamentTableController;
use App\Http\Controllers\Tournament\TournamentUserSearchController;
use App\Http\Controllers\TransmissionController;
use App\Http\Controllers\UserSearchController;
use App\Http\Controllers\WishlistController;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\BlogPost;
use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\Keyword;
use App\Models\Miniature;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Inertia\Inertia;

Broadcast::routes(['middleware' => ['web', 'auth']]);

// Impersonation routes (lab404/laravel-impersonate). The package-side guard
// honors User::canImpersonate() / User::canBeImpersonated() — only super_admins
// can take, and they can't take other super_admins.
Route::middleware(['auth'])->group(function () {
    Route::impersonate();

    // Shared user-name search, reused by the Campaign "invite an existing
    // player" picker and the friend-request search box.
    Route::get('/users/search', UserSearchController::class)->name('users.search');

    Route::get('/friends', [FriendshipController::class, 'index'])->name('friends.index');
    Route::get('/friends/accepted', [FriendshipController::class, 'accepted'])->name('friends.accepted');
    Route::post('/friends', [FriendshipController::class, 'store'])->name('friends.store');
    Route::post('/friends/{friendship}/accept', [FriendshipController::class, 'accept'])->name('friends.accept');
    Route::delete('/friends/{friendship}', [FriendshipController::class, 'destroy'])->name('friends.destroy');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/recent', [NotificationController::class, 'recent'])->name('notifications.recent');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
});

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::get('/', function () {
    return Inertia::render('Index', [
        'featured_character' => fn () => Character::with(['standardMiniatures' => fn ($q) => $q->limit(1), 'keywords:id,name,slug'])
            ->whereHas('standardMiniatures')
            ->inRandomOrder()
            ->first(),
        'recent_crews' => fn () => CrewBuild::where('is_public', true)
            ->with('user:id,name', 'master:id,name,title,display_name,slug')
            ->latest()
            ->take(6)
            ->get()
            ->map(fn (CrewBuild $build) => [
                'id' => $build->id,
                'name' => $build->name,
                'faction' => $build->faction->value,
                'faction_label' => $build->faction->label(),
                'faction_logo' => $build->faction->logo(),
                'master_name' => $build->master?->display_name,
                'encounter_size' => $build->encounter_size,
                'share_code' => $build->share_code,
                'user_name' => $build->user?->name,
                'created_at' => $build->created_at->diffForHumans(),
            ]),
        'recent_articles' => fn () => BlogPost::published()
            ->excludingNews()
            ->with('category:id,name')
            ->latest('published_at')
            ->take(4)
            ->get()
            ->map(fn (BlogPost $post) => [
                'title' => $post->title,
                'slug' => $post->slug,
                'category' => $post->category?->name,
                'published_at' => $post->published_at->diffForHumans(),
            ]),
        'recent_news' => fn () => BlogPost::published()
            ->news()
            ->with('category:id,name')
            ->latest('published_at')
            ->take(4)
            ->get()
            ->map(fn (BlogPost $post) => [
                'title' => $post->title,
                'slug' => $post->slug,
                'category' => $post->category?->name,
                'published_at' => $post->published_at->diffForHumans(),
            ]),
        'recent_transmissions' => fn () => \App\Models\Transmission::with('channel:id,name,slug,image')
            ->latest('release_date')
            ->take(4)
            ->get()
            ->map(fn (\App\Models\Transmission $t) => [
                'id' => $t->id,
                'title' => $t->title,
                'description' => $t->description,
                'release_date' => $t->release_date->diffForHumans(),
                'channel_name' => $t->channel?->name,
                'channel_slug' => $t->channel?->slug,
                'channel_image' => $t->channel?->image,
            ]),
        'stats' => fn () => [
            'characters' => Character::count(),
            'keywords' => Keyword::count(),
            'miniatures' => Miniature::count(),
        ],
    ]);
})->name('index');

// The commit this site is running, so a deploy can be told from the old code (the post-deploy check in .github/workflows/deploy-notify.yml polls it).
// Session-less and never cached; it says nothing but the hash.
Route::get('/version', fn () => response()->json(['sha' => \App\Support\Release::sha()])->header('Cache-Control', 'no-store'))
    ->name('version')
    ->middleware('throttle:60,1')
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        HandleAppearance::class,
        HandleInertiaRequests::class,
    ]);

// Public and cacheable, so it must not start a session: a cacheable response that carries Set-Cookie (session, XSRF) can be stored by a
// proxy/CDN and replayed to other visitors, which swaps their session cookie.
Route::get('/command', CommandController::class)->name('command')->withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    ValidateCsrfToken::class,
    HandleAppearance::class,
    HandleInertiaRequests::class,
]);

Route::get('/privacy', [PrivacyController::class, 'show'])->name('privacy');

Route::get('/roadmap', [\App\Http\Controllers\RoadmapController::class, 'show'])->name('roadmap');

Route::get('/supporters', [SupportersController::class, 'index'])->name('supporters.index');

Route::get('/feedback', [FeedbackController::class, 'show'])->name('feedback.show');
// 5 submissions per hour per IP keeps the inbox useful while still letting
// a motivated user follow up on a bug or file multiple reports in a session.
Route::post('/feedback', [FeedbackController::class, 'store'])->middleware('throttle:5,60')->name('feedback.store');

// Rate limited per IP and given a database time limit: the page needs no login and builds its query from the URL (App\Support\Search).
Route::get('/advanced', [SearchController::class, 'view'])->middleware(['throttle:search', 'search.time'])->name('search.view');
Route::post('/advanced/save', [SearchController::class, 'saveSearch'])->name('search.save')->middleware('auth');
Route::delete('/advanced/saved/{savedSearch}', [SearchController::class, 'deleteSavedSearch'])->name('search.delete')->middleware('auth');
Route::get('/advanced/export', [SearchController::class, 'export'])->middleware(['throttle:search-export', 'search.time'])->name('search.export');

Route::prefix('characters')->name('characters.')->group(function () {
    Route::get('/{character}/{miniature:id}/{slug}', [CharacterController::class, 'view'])->name('view');
    Route::get('/random', [CharacterController::class, 'random'])->name('random');
    Route::get('/{character}', function (Character $character) {
        $character->loadMissing('standardMiniatures');

        // A character with no standard miniature has no page to show.
        $miniature = $character->standardMiniatures->first();
        abort_if($miniature === null, 404);

        return \Route::dispatch(\Request::create(
            route('characters.view', ['character' => $character, 'miniature' => $miniature->id, 'slug' => $miniature->slug])
        ));
    });
    Route::get('/{character}/{miniature:id}/', function (Character $character, Miniature $miniature) {
        return \Route::dispatch(\Request::create(
            route('characters.view', ['character' => $character, 'miniature' => $miniature->id, 'slug' => $miniature->slug])
        ));
    });
});

Route::prefix('keywords')->name('keywords.')->group(function () {
    Route::get('/', [KeywordController::class, 'index'])->name('index');
    Route::get('/{keyword}', [KeywordController::class, 'view'])->name('view');
});

Route::prefix('markers')->name('markers.')->group(function () {
    Route::get('/', [MarkerController::class, 'index'])->name('index');
});

Route::prefix('tokens')->name('tokens.')->group(function () {
    Route::get('/', [TokenController::class, 'index'])->name('index');
});

Route::prefix('actions')->name('actions.')->group(function () {
    Route::get('/', [ActionController::class, 'index'])->name('index');
});

Route::prefix('triggers')->name('triggers.')->group(function () {
    Route::get('/', [TriggerController::class, 'index'])->name('index');
});

Route::prefix('abilities')->name('abilities.')->group(function () {
    Route::get('/', [AbilityController::class, 'index'])->name('index');
});

Route::prefix('factions')->name('factions.')->group(function () {
    Route::get('/{factionEnum}', [FactionController::class, 'view'])->name('view');
});

Route::prefix('upgrades')->name('upgrades.')->group(function () {
    Route::get('/crew', [UpgradeController::class, 'crewIndex'])->name('crew.index');
    Route::get('/character', [UpgradeController::class, 'characterIndex'])->name('character.index');
    Route::get('/{upgrade}', [UpgradeController::class, 'view'])->name('view');
});

Route::prefix('packages')->name('packages.')->group(function () {
    Route::get('/', [PackageController::class, 'index'])->name('index');
    Route::get('/contents', [PackageController::class, 'contents'])->name('contents');
    Route::get('/{package}', [PackageController::class, 'view'])->name('view');
});

Route::prefix('blueprints')->name('blueprints.')->group(function () {
    Route::get('/', [BlueprintController::class, 'index'])->name('index');
});

Route::prefix('lore')->name('lores.')->group(function () {
    Route::get('/', [LoreController::class, 'index'])->name('index');
});

Route::prefix('blog')->name('blog.')->group(function () {
    Route::get('/', [BlogController::class, 'index'])->name('index');
    Route::get('/{blogPost}', [BlogController::class, 'view'])->name('view');
});

Route::prefix('news')->name('news.')->group(function () {
    Route::get('/', [NewsController::class, 'index'])->name('index');
    Route::get('/{blogPost}', [NewsController::class, 'view'])->name('view');
});

Route::prefix('channels')->name('channels.')->group(function () {
    Route::get('/', [ChannelController::class, 'index'])->name('index');
    Route::get('/my-channels', [ChannelController::class, 'myChannels'])->middleware('auth')->name('my');
    Route::get('/{channel}', [ChannelController::class, 'view'])->name('view');
});

Route::middleware('auth')->prefix('channels/{channel}/transmissions')->name('transmissions.')->group(function () {
    Route::get('/create', [TransmissionController::class, 'create'])->name('create');
    Route::post('/store', [TransmissionController::class, 'store'])->name('store');
    Route::get('/edit/{transmission}', [TransmissionController::class, 'edit'])->name('edit');
    Route::post('/update/{transmission}', [TransmissionController::class, 'update'])->name('update');
    Route::post('/delete/{transmission}', [TransmissionController::class, 'delete'])->name('delete');
});

Route::prefix('seasons')->name('seasons.')->group(function () {
    Route::get('/', [SeasonController::class, 'index'])->name('index');
    Route::get('/{season}', [SeasonController::class, 'view'])->name('view');
});

Route::prefix('schemes')->name('schemes.')->group(function () {
    Route::get('/{scheme}', [SchemeController::class, 'view'])->name('view');
});

Route::prefix('strategies')->name('strategies.')->group(function () {
    Route::get('/{strategy}', [StrategyController::class, 'view'])->name('view');
});

Route::prefix('tools')->name('tools.')->group(function () {
    Route::get('/hat_gamin', HatGaminController::class)->name('hat_gamin');
    Route::get('/hat_man', HatManController::class)->name('hat_man');
    Route::get('/honeybot', HoneyBotController::class)->name('honeybot');
    Route::prefix('pdf')->name('pdf.')->group(function () {
        Route::get('/', [PDFController::class, 'index'])->name('index');
        Route::get('/download', [PDFController::class, 'download'])->name('download');
    });
    Route::get('/scenario-generator', [ScenarioGeneratorController::class, 'index'])->name('scenario_generator');
    Route::get('/scheme-paths', [\App\Http\Controllers\SchemePathController::class, 'index'])->name('scheme_paths');
    Route::get('/random-character', RandomCharacterController::class)->name('random_character');
    Route::get('/bonanza-loot-deck', BonanzaLootDeckController::class)->name('bonanza_loot_deck');
    Route::get('/bonanza-loot-deck/print', PrintBonanzaLootDeckController::class)->name('bonanza_loot_deck.print');
    Route::get('/compare', [CompareController::class, 'index'])->name('compare');
    Route::get('/tabletop', \App\Http\Controllers\TabletopController::class)->name('tabletop');
    // the help moved to /help/tabletop; the old address keeps working
    Route::get('/tabletop/help', fn () => redirect()->route('help.show', 'tabletop'))->name('tabletop.help');
    Route::get('/tabletop/characters', \App\Http\Controllers\TabletopCharactersController::class)->name('tabletop.characters')->middleware('throttle:60,1');
    Route::get('/tabletop/crews', [\App\Http\Controllers\TabletopCrewsController::class, 'index'])->middleware(['auth', 'throttle:60,1'])->name('tabletop.crews');
    Route::get('/tabletop/crews/{crewBuild}', [\App\Http\Controllers\TabletopCrewsController::class, 'show'])->middleware(['auth', 'throttle:60,1'])->name('tabletop.crews.show');
    Route::get('/tabletop/tables', \App\Http\Controllers\TabletopTablesController::class)->middleware('auth')->name('tabletop.tables');
    Route::middleware('auth')->prefix('tabletop/layouts')->name('tabletop.layouts.')->group(function () {
        Route::post('/', [\App\Http\Controllers\TabletopLayoutController::class, 'store'])->name('store')->middleware('throttle:30,1');
        Route::put('/{layout:uuid}', [\App\Http\Controllers\TabletopLayoutController::class, 'update'])->name('update')->middleware('throttle:60,1');
        Route::delete('/{layout:uuid}', [\App\Http\Controllers\TabletopLayoutController::class, 'destroy'])->name('destroy');
        Route::post('/{layout:uuid}/copy', [\App\Http\Controllers\TabletopLayoutController::class, 'copy'])->name('copy')->middleware('throttle:30,1');
    });
    Route::prefix('card-creator')->name('card_creator.')->group(function () {
        Route::get('/share/{shareCode}', [CustomCharacterController::class, 'share'])->name('share');
        Route::get('/upgrades/share/{shareCode}', [CustomUpgradeController::class, 'share'])->name('upgrades.share');
        Route::get('/upgrades/capture/{shareCode}', [CustomUpgradeController::class, 'capture'])->name('upgrades.capture');
        // Headless-Chrome capture target for App\Services\Campaign\LeaderCardImageGenerator —
        // bare front/back faces only, no page chrome. Public/unauthenticated like `share`
        // above (same unguessable share_code trust model), hit only by the queue worker.
        Route::get('/capture/{shareCode}', [CustomCharacterController::class, 'capture'])->name('capture');
        // The combined per-crew card (App\Services\Campaign\CombinedCrewCardImageGenerator).
        Route::get('/capture/crew-card-combined/{crew}', [\App\Http\Controllers\Campaign\CrewCardCaptureController::class, 'combined'])
            ->name('capture_crew_card_combined');

        Route::middleware('auth')->group(function () {
            Route::get('/', [CustomCharacterController::class, 'index'])->name('index');
            Route::get('/create', [CustomCharacterController::class, 'create'])->name('create');
            Route::get('/{customCharacter}/edit', [CustomCharacterController::class, 'edit'])->name('edit');

            Route::prefix('upgrades')->name('upgrades.')->group(function () {
                Route::get('/create', [CustomUpgradeController::class, 'create'])->name('create');
                Route::get('/{customUpgrade}/edit', [CustomUpgradeController::class, 'edit'])->name('edit');
            });

            // Writes get a shared per-user rate limit — generous enough for
            // normal iterative editing, tight enough to bound scripted
            // spam-creation once this is public (create/update had no
            // throttle at all before).
            Route::middleware('throttle:60,1')->group(function () {
                Route::post('/', [CustomCharacterController::class, 'store'])->name('store');
                Route::put('/{customCharacter}', [CustomCharacterController::class, 'update'])->name('update');
                Route::delete('/{customCharacter}', [CustomCharacterController::class, 'destroy'])->name('destroy');
                Route::post('/shared/{shareCode}/copy', [CustomCharacterController::class, 'copyShared'])->name('copy_shared');
                Route::post('/{customCharacter}/versions/{version}/restore', [CustomCharacterController::class, 'restoreVersion'])->name('restore_version');
                Route::post('/{customCharacter}/duplicate', [CustomCharacterController::class, 'duplicate'])->name('duplicate');
                Route::patch('/{customCharacter}/art', [CustomCharacterController::class, 'updateArt'])->name('art');
                Route::post('/{customCharacter}/render', [CustomCharacterController::class, 'rerender'])->middleware('throttle:10,1')->name('rerender');

                Route::prefix('upgrades')->name('upgrades.')->group(function () {
                    Route::post('/', [CustomUpgradeController::class, 'store'])->name('store');
                    Route::put('/{customUpgrade}', [CustomUpgradeController::class, 'update'])->name('update');
                    Route::delete('/{customUpgrade}', [CustomUpgradeController::class, 'destroy'])->name('destroy');
                    Route::post('/shared/{shareCode}/copy', [CustomUpgradeController::class, 'copyShared'])->name('copy_shared');
                    Route::post('/{customUpgrade}/versions/{version}/restore', [CustomUpgradeController::class, 'restoreVersion'])->name('restore_version');
                    Route::post('/{customUpgrade}/duplicate', [CustomUpgradeController::class, 'duplicate'])->name('duplicate');
                    Route::post('/{customUpgrade}/render', [CustomUpgradeController::class, 'rerender'])->middleware('throttle:10,1')->name('rerender');
                });
            });
        });
    });
    Route::prefix('crew-builder')->name('crew_builder.')->group(function () {
        Route::get('/', [CrewBuilderController::class, 'browse'])->name('index');
        Route::get('/editor', [CrewBuilderController::class, 'editor'])->name('editor');
        Route::get('/references', [CrewBuilderController::class, 'references'])->name('references');
        Route::get('/share/{shareCode}', [CrewBuilderController::class, 'share'])->name('share');
        Route::get('/quick-ref/{shareCode}', [CrewBuilderController::class, 'quickRef'])->name('quick_ref');
        Route::get('/{crewBuild}/details', [CrewBuilderController::class, 'details'])->name('details')->middleware('auth');
        Route::post('/', [CrewBuilderController::class, 'store'])->name('store')->middleware('auth');
        Route::put('/{crewBuild}', [CrewBuilderController::class, 'update'])->name('update')->middleware('auth');
        Route::delete('/{crewBuild}', [CrewBuilderController::class, 'destroy'])->name('destroy')->middleware('auth');
    });
});

// Help for the major features (text in resources/js/lib/help/topics; which topics exist and who sees them in App\Support\Help\HelpTopics)
Route::get('/help', [\App\Http\Controllers\HelpController::class, 'index'])->name('help.index');
Route::get('/help/{topic}', [\App\Http\Controllers\HelpController::class, 'show'])->name('help.show');

Route::prefix('wishlists')->name('wishlists.')->group(function () {
    Route::get('/share/{shareCode}', [WishlistController::class, 'share'])->name('share');

    Route::middleware('auth')->group(function () {
        Route::get('/', [WishlistController::class, 'index'])->name('index');
        Route::post('/', [WishlistController::class, 'store'])->name('store');
        Route::get('/{wishlist}', [WishlistController::class, 'show'])->name('show');
        Route::put('/{wishlist}', [WishlistController::class, 'update'])->name('update');
        Route::delete('/{wishlist}', [WishlistController::class, 'destroy'])->name('destroy');
        Route::post('/{wishlist}/items', [WishlistController::class, 'addItem'])->name('items.add');
        Route::delete('/{wishlist}/items/{wishlistItem}', [WishlistController::class, 'removeItem'])->name('items.remove');
        Route::patch('/{wishlist}/items/{wishlistItem}', [WishlistController::class, 'updateItem'])->name('items.update');
        Route::post('/{wishlist}/items/remove', [WishlistController::class, 'removeItems'])->name('items.remove_many');
        Route::post('/{wishlist}/items/acquire', [WishlistController::class, 'acquire'])->name('items.acquire');
        Route::get('/{wishlist}/search', [WishlistController::class, 'search'])->name('search')->middleware('throttle:90,1');
        Route::post('/{wishlist}/duplicate', [WishlistController::class, 'duplicate'])->name('duplicate');
        Route::post('/{wishlist}/add-keyword', [WishlistController::class, 'addKeyword'])->name('add_keyword');
        Route::post('/{wishlist}/toggle-public', [WishlistController::class, 'togglePublic'])->name('toggle_public');
    });
});

// Public game routes (no auth required)
Route::get('/games/public', [GameController::class, 'publicIndex'])->name('games.public');
Route::get('/games/{game:uuid}/observe', [GameController::class, 'observe'])->name('games.observe')->middleware('tracked.game');
Route::get('/games/{game:uuid}/board/watch', [GameBoardController::class, 'watch'])->name('games.board.watch')->middleware('tracked.game');
Route::get('/games/{game:uuid}/summary', [GameController::class, 'summary'])->name('games.summary')->middleware('tracked.game');

// Game join — outside auth so we can show a login prompt with return URL
Route::get('/games/{game:uuid}/join', [GameController::class, 'join'])->name('games.join')->middleware('tracked.game');

// Battle reports: public to read once the writer publishes; writing needs an account. /create and /image come before {report}.
Route::get('/battle-reports', [BattleReportController::class, 'index'])->name('battle-reports.index');
Route::middleware('auth')->prefix('battle-reports')->name('battle-reports.')->group(function () {
    Route::get('/create', [BattleReportController::class, 'create'])->name('create');
    Route::post('/', [BattleReportController::class, 'store'])->name('store')->middleware('throttle:30,60');
    Route::post('/image', [BattleReportController::class, 'uploadImage'])->name('image')->middleware('throttle:30,60');
    Route::get('/{report:uuid}/edit', [BattleReportController::class, 'edit'])->name('edit');
    Route::put('/{report:uuid}', [BattleReportController::class, 'update'])->name('update')->middleware('throttle:30,60');
    Route::delete('/{report:uuid}', [BattleReportController::class, 'destroy'])->name('destroy');
    Route::post('/{report:uuid}/appeal', [BattleReportController::class, 'appeal'])->name('appeal')->middleware('throttle:10,60');
    Route::post('/{report:uuid}/comments', [BattleReportController::class, 'comment'])->name('comment')->middleware('throttle:10,60');
    Route::post('/{report:uuid}/react', [BattleReportController::class, 'react'])->name('react')->middleware('throttle:60,60');
    Route::delete('/{report:uuid}/comments/{comment}', [BattleReportController::class, 'deleteComment'])->name('comment.destroy')->middleware('throttle:60,60');
    Route::post('/{report:uuid}/flag', [BattleReportController::class, 'flag'])->name('flag')->middleware('throttle:20,60');
});
Route::get('/battle-reports/{report:uuid}', [BattleReportController::class, 'show'])->name('battle-reports.show');

// Stats (public view, auth shortcut)
Route::get('/my-stats', [StatsController::class, 'myStats'])->name('stats.my')->middleware('auth');
Route::get('/stats/{user:slug}', [StatsController::class, 'show'])->name('stats.show');
Route::get('/stats/{user:slug}/analytics', [\App\Http\Controllers\GameAnalyticsController::class, 'show'])->name('stats.analytics');
Route::get('/stats/{user:slug}/analytics.csv', [\App\Http\Controllers\GameAnalyticsController::class, 'csv'])->name('stats.analytics_csv')->middleware('throttle:30,60');

// Games played elsewhere and entered by hand. Registered before the tracker's {game} routes so /games/log is not read as a game.
// A logged game's summary is public when its owner made it so; the rest needs an account.
Route::get('/games/logged/{game:uuid}', [LoggedGameController::class, 'show'])->name('games.logged.show');
Route::middleware('auth')->prefix('games')->name('games.logged.')->group(function () {
    Route::get('/log', [LoggedGameController::class, 'create'])->name('create');
    Route::get('/logged-characters', [LoggedGameController::class, 'characters'])->name('characters')->middleware('throttle:120,1');
    Route::post('/logged', [LoggedGameController::class, 'store'])->name('store')->middleware('throttle:30,60');
    Route::get('/logged/{game:uuid}/edit', [LoggedGameController::class, 'edit'])->name('edit');
    Route::put('/logged/{game:uuid}', [LoggedGameController::class, 'update'])->name('update')->middleware('throttle:30,60');
    Route::delete('/logged/{game:uuid}', [LoggedGameController::class, 'destroy'])->name('destroy');
    Route::post('/logged/{game:uuid}/confirm', [LoggedGameController::class, 'confirmLink'])->name('confirm');
    Route::post('/logged/{game:uuid}/decline', [LoggedGameController::class, 'declineLink'])->name('decline');
});

Route::prefix('games')->name('games.')->middleware(['auth', 'tracked.game'])->group(function () {
    Route::get('/', [GameController::class, 'index'])->name('index');
    Route::get('/create', [GameController::class, 'create'])->name('create');
    Route::post('/', [GameController::class, 'store'])->name('store')->middleware('throttle:30,60');
    Route::get('/{game:uuid}', [GameController::class, 'show'])->name('show');
    Route::put('/{game:uuid}/scenario', [GameController::class, 'updateScenario'])->name('scenario.update');
    Route::post('/{game:uuid}/regenerate', [GameController::class, 'regenerateScenario'])->name('scenario.regenerate');
    Route::delete('/{game:uuid}', [GameController::class, 'destroy'])->name('destroy');
    Route::get('/{game:uuid}/board', [GameBoardController::class, 'show'])->name('board');
    Route::put('/{game:uuid}/board', [GameBoardController::class, 'update'])->name('board.update')->middleware('throttle:120,1');
    Route::put('/{game:uuid}/board/terrain', [GameBoardController::class, 'updateTerrain'])->name('board.terrain')->middleware('throttle:60,1');
    Route::post('/{game:uuid}/board/layout', [\App\Http\Controllers\TabletopLayoutController::class, 'fromGame'])->name('board.layout')->middleware('throttle:30,1');
    Route::put('/{game:uuid}/board/markers', [GameBoardController::class, 'updateMarkers'])->name('board.markers')->middleware('throttle:120,1');
    Route::put('/{game:uuid}/board/setup', [GameBoardController::class, 'updateSetup'])->name('board.setup')->middleware('throttle:60,1');
    Route::put('/{game:uuid}/board/auras', [GameBoardController::class, 'updateAuras'])->name('board.auras')->middleware('throttle:120,1');
    Route::post('/{game:uuid}/board/move-requests', [GameBoardController::class, 'storeMoveRequest'])->name('board.move_requests.store')->middleware('throttle:60,1');
    Route::post('/{game:uuid}/board/move-requests/{moveRequest}', [GameBoardController::class, 'respondMoveRequest'])->name('board.move_requests.respond')->middleware('throttle:60,1');
    Route::post('/{game:uuid}/join', [GameController::class, 'confirmJoin'])->name('join.confirm')->middleware('throttle:20,1');
    Route::post('/{game:uuid}/abandon', [GameController::class, 'abandon'])->name('abandon');
    Route::post('/{game:uuid}/toggle-observable', [GameController::class, 'toggleObservable'])->name('toggle_observable');
    Route::patch('/{game:uuid}/settings', [GameController::class, 'updateSettings'])->name('settings.update');

    // Setup steps
    Route::prefix('/{game:uuid}/setup')->name('setup.')->group(function () {
        Route::post('/faction', [GameSetupController::class, 'submitFaction'])->name('faction');
        Route::post('/master', [GameSetupController::class, 'submitMaster'])->name('master');
        Route::post('/crew', [GameSetupController::class, 'submitCrew'])->name('crew');
        Route::post('/crew/skip', [GameSetupController::class, 'skipCrew'])->name('crew.skip');
        Route::post('/campaign-crew', [GameSetupController::class, 'submitCampaignCrew'])->name('campaign-crew');
        Route::post('/scheme', [GameSetupController::class, 'submitScheme'])->name('scheme');
        Route::post('/swap-roles', [GameSetupController::class, 'swapRoles'])->name('swap_roles');
        Route::post('/opponent-name', [GameSetupController::class, 'updateOpponentName'])->name('opponent_name');
    });

    // Deployment of a tabletop game (the setup step between crew and schemes); its own throttle bucket like the other board routes
    Route::prefix('/{game:uuid}/deploy')->name('deploy.')->middleware('throttle:60,1,deploy')->group(function () {
        Route::post('/type', [\App\Http\Controllers\Game\GameDeployController::class, 'type'])->name('type');
        Route::post('/split', [\App\Http\Controllers\Game\GameDeployController::class, 'split'])->name('split');
        Route::post('/choose', [\App\Http\Controllers\Game\GameDeployController::class, 'choose'])->name('choose');
        Route::post('/done', [\App\Http\Controllers\Game\GameDeployController::class, 'done'])->name('done');
        Route::post('/skip', [\App\Http\Controllers\Game\GameDeployController::class, 'skip'])->name('skip');
    });

    // The Fate deck and hands of a full game (pre-release): the server shuffles and deals, a hand goes only to its owner
    // its own throttle bucket (the third value): unprefixed throttles share one counter per user, so deck traffic would eat the allowance of saving a table
    Route::prefix('/{game:uuid}/fate')->name('fate.')->middleware('throttle:240,1,fate')->group(function () {
        Route::get('/', [GameFateController::class, 'show'])->name('show');
        Route::get('/log', [GameFateController::class, 'log'])->name('log');
        Route::post('/demand', [GameFateController::class, 'demand'])->name('demand');
        Route::post('/random-discard', [GameFateController::class, 'randomDiscard'])->name('random_discard');
        Route::post('/prompts/{prompt}/respond', [GameFateController::class, 'respond'])->whereNumber('prompt')->name('prompts.respond');
        Route::post('/prompts/{prompt}/dismiss', [GameFateController::class, 'dismiss'])->whereNumber('prompt')->name('prompts.dismiss');
        Route::post('/draw', [GameFateController::class, 'draw'])->name('draw');
        Route::post('/refill', [GameFateController::class, 'refill'])->name('refill');
        Route::post('/discard', [GameFateController::class, 'discard'])->name('discard');
        Route::post('/flip', [GameFateController::class, 'flip'])->name('flip');
        Route::post('/choose', [GameFateController::class, 'choose'])->name('choose');
        Route::post('/total', [GameFateController::class, 'total'])->name('total');
        Route::post('/cheat', [GameFateController::class, 'cheat'])->name('cheat');
        Route::post('/cheat/decline', [GameFateController::class, 'declineCheat'])->name('cheat.decline');
        Route::post('/resolve', [GameFateController::class, 'resolve'])->name('resolve');
        Route::post('/shuffle', [GameFateController::class, 'shuffle'])->name('shuffle');
        Route::post('/end-phase', [GameFateController::class, 'endPhase'])->name('end_phase');
        Route::post('/remove', [GameFateController::class, 'remove'])->name('remove');
        Route::post('/peek', [GameFateController::class, 'peek'])->name('peek');
        Route::post('/arrange', [GameFateController::class, 'arrange'])->name('arrange');
        Route::post('/put', [GameFateController::class, 'put'])->name('put');
        Route::post('/draw-from-discard', [GameFateController::class, 'drawFromDiscard'])->name('draw_from_discard');
        Route::post('/search', [GameFateController::class, 'search'])->name('search');
        Route::post('/search/take', [GameFateController::class, 'searchTake'])->name('search.take');
    });

    // Gameplay
    Route::prefix('/{game:uuid}/play')->name('play.')->group(function () {
        Route::patch('/crew/{gameCrewMember}', [GamePlayController::class, 'updateCrewMember'])->name('crew.update');
        Route::post('/crew/{gameCrewMember}/kill', [GamePlayController::class, 'killCrewMember'])->name('crew.kill');
        Route::post('/crew/{gameCrewMember}/revive', [GamePlayController::class, 'reviveCrewMember'])->name('crew.revive');
        Route::post('/crew/tokens/bulk', [GamePlayController::class, 'bulkAttachToken'])->name('crew.tokens.bulk');
        Route::post('/crew/tokens/restore', [GamePlayController::class, 'restoreTokens'])->name('crew.tokens.restore');
        Route::post('/crew/summon', [GamePlayController::class, 'summonCrewMember'])->name('crew.summon');
        Route::post('/crew/{gameCrewMember}/replace', [GamePlayController::class, 'replaceCrewMember'])->name('crew.replace');
        Route::post('/turn/pass', [GamePlayController::class, 'passTurn'])->name('turn.pass');
        Route::post('/turn/accomplice', [GamePlayController::class, 'accompliceTurn'])->name('turn.accomplice');
        Route::post('/turn/initiative', [GamePlayController::class, 'chooseInitiative'])->name('turn.initiative');
        Route::patch('/soulstones', [GamePlayController::class, 'updateSoulstonePool'])->name('soulstones');
        Route::patch('/crew-upgrade', [GamePlayController::class, 'swapCrewUpgrade'])->name('crew-upgrade');
        Route::patch('/crew-upgrade-power-bar', [GamePlayController::class, 'updateCrewUpgradePowerBar'])->name('crew-upgrade-power-bar');
        Route::patch('/bonanza-vp', [GamePlayController::class, 'adjustBonanzaVp'])->name('bonanza_vp');
        Route::post('/bonanza-next-turn', [GamePlayController::class, 'advanceBonanzaTurn'])->name('bonanza_next_turn');
        Route::post('/loot/draw', [GamePlayController::class, 'drawLoot'])->name('loot.draw');
        Route::post('/loot/select', [GamePlayController::class, 'selectLoot'])->name('loot.select');
        Route::post('/loot/attach', [GamePlayController::class, 'attachLoot'])->name('loot.attach');
        Route::post('/loot/yoink', [GamePlayController::class, 'yoinkLoot'])->name('loot.yoink');
        Route::patch('/scheme-notes', [GamePlayController::class, 'updateSchemeNotes'])->name('scheme-notes');
        Route::patch('/scheme', [GamePlayController::class, 'changeScheme'])->name('scheme.change');
        Route::post('/turns', [GamePlayController::class, 'submitTurnScore'])->name('turns.store');
        Route::patch('/turns/{turn}/score', [GamePlayController::class, 'editTurnScore'])->name('turns.edit');
        Route::post('/complete', [GamePlayController::class, 'markComplete'])->name('complete');
        Route::post('/cancel-complete', [GamePlayController::class, 'cancelComplete'])->name('cancel_complete');
    });
});

// Metas (player communities) — used by tournaments + profile picker
Route::middleware('auth')->group(function () {
    Route::get('/metas', [MetaController::class, 'index'])->name('metas.index');
    Route::post('/metas', [MetaController::class, 'store'])->name('metas.store');
});

// Tournaments
Route::get('/tournaments', [TournamentController::class, 'index'])->name('tournaments.index');
// Leagues (a series of events with one leaderboard). Registered before the `/tournaments/{tournament}` routes so "series" is never read as an event.
Route::get('/tournaments/series', [TournamentSeriesController::class, 'index'])->name('tournaments.series.index');
Route::middleware('auth')->group(function () {
    Route::get('/tournaments/series/create', [TournamentSeriesController::class, 'create'])->name('tournaments.series.create');
    Route::post('/tournaments/series', [TournamentSeriesController::class, 'store'])->name('tournaments.series.store')->middleware('throttle:20,60');
    Route::get('/tournaments/series/{series}/analytics', [TournamentSeriesController::class, 'analytics'])->name('tournaments.series.analytics');
    Route::get('/tournaments/series/{series}/analytics.csv', [TournamentInsightsExportController::class, 'series'])->name('tournaments.series.analytics_csv')->middleware('throttle:30,60');
    Route::get('/tournaments/series/{series}/edit', [TournamentSeriesController::class, 'edit'])->name('tournaments.series.edit');
    Route::put('/tournaments/series/{series}', [TournamentSeriesController::class, 'update'])->name('tournaments.series.update');
    Route::delete('/tournaments/series/{series}', [TournamentSeriesController::class, 'destroy'])->name('tournaments.series.destroy');
});
Route::get('/tournaments/series/{series}', [TournamentSeriesController::class, 'show'])->name('tournaments.series.show');
Route::get('/tournaments/{tournament}/view', [TournamentController::class, 'view'])->name('tournaments.view');
Route::get('/tournaments/{tournament}/display', [TournamentController::class, 'display'])->name('tournaments.display');
Route::get('/tournaments/{tournament}/event.ics', [TournamentCalendarController::class, 'ics'])->name('tournaments.calendar');
Route::get('/tournaments/{tournament}/results.pdf', [TournamentResultsController::class, 'pdf'])->name('tournaments.results_pdf')->middleware('throttle:20,1');
Route::prefix('tournaments')->name('tournaments.')->middleware('auth')->scopeBindings()->group(function () {
    Route::get('/create', [TournamentController::class, 'create'])->name('create');
    Route::get('/analytics', TournamentAnalyticsController::class)->name('analytics');
    Route::get('/analytics.csv', [TournamentInsightsExportController::class, 'organizer'])->name('analytics_csv')->middleware('throttle:30,60');
    Route::get('/import', [TournamentImportController::class, 'create'])->name('import.create');
    Route::get('/import/template/{ruleset}', [TournamentImportController::class, 'template'])->name('import.template');
    Route::post('/import/preview', [TournamentImportController::class, 'preview'])->name('import.preview')->middleware('throttle:30,60');
    Route::post('/import', [TournamentImportController::class, 'store'])->name('import.store')->middleware('throttle:10,60');
    // Open to any signed-in user; throttled so it can't be used to mass-create events.
    Route::post('/', [TournamentController::class, 'store'])->name('store')->middleware('throttle:20,60');
    Route::get('/{tournament}', [TournamentController::class, 'manage'])->name('manage');
    Route::get('/{tournament}/score', [TournamentController::class, 'score'])->name('score');
    Route::post('/{tournament}/scorers', [TournamentScorerController::class, 'store'])->name('scorers.add')->middleware('throttle:30,1');
    Route::delete('/{tournament}/scorers/{userId}', [TournamentScorerController::class, 'destroy'])->name('scorers.remove')->whereNumber('userId');
    Route::put('/{tournament}', [TournamentController::class, 'update'])->name('update');
    Route::delete('/{tournament}', [TournamentController::class, 'destroy'])->name('destroy');
    Route::put('/{tournament}/status', [TournamentController::class, 'updateStatus'])->name('status');
    Route::put('/{tournament}/announcement', [TournamentAnnouncementController::class, 'update'])->name('announcement');
    Route::post('/{tournament}/awards', [TournamentAwardController::class, 'store'])->name('awards.store')->middleware('throttle:30,1');
    Route::put('/{tournament}/awards/{award}', [TournamentAwardController::class, 'update'])->name('awards.update');
    Route::delete('/{tournament}/awards/{award}', [TournamentAwardController::class, 'destroy'])->name('awards.destroy');
    Route::put('/{tournament}/discord', [TournamentDiscordController::class, 'update'])->name('discord');
    Route::post('/{tournament}/discord/test', [TournamentDiscordController::class, 'test'])->name('discord.test')->middleware('throttle:6,1');
    Route::put('/{tournament}/series', [TournamentSeriesController::class, 'assign'])->name('series.assign');
    Route::put('/{tournament}/details', [TournamentDetailsController::class, 'update'])->name('details');
    Route::post('/{tournament}/details/image', [TournamentDetailsController::class, 'uploadImage'])->name('details.image')->middleware('throttle:30,60');
    Route::post('/{tournament}/tables/{number}', [TournamentTableController::class, 'save'])->name('tables.save')->whereNumber('number')->middleware('throttle:60,60');
    Route::delete('/{tournament}/tables/{number}', [TournamentTableController::class, 'destroy'])->name('tables.destroy')->whereNumber('number');

    // Organizers
    Route::post('/{tournament}/organizers', [TournamentOrganizerController::class, 'store'])->name('organizers.add')->middleware('throttle:30,1');
    Route::delete('/{tournament}/organizers/{userId}', [TournamentOrganizerController::class, 'destroy'])->name('organizers.remove');

    // RSVPs
    Route::post('/{tournament}/rsvp', [TournamentRsvpController::class, 'store'])->name('rsvp');
    Route::delete('/{tournament}/rsvp', [TournamentRsvpController::class, 'destroy'])->name('rsvp.cancel');

    // Check-in (players check themselves in; the TO does it from Manage)
    Route::post('/{tournament}/withdraw', [TournamentSelfDropController::class, 'store'])->name('withdraw');
    Route::post('/{tournament}/check-in', [TournamentCheckInController::class, 'store'])->name('check_in');
    Route::delete('/{tournament}/check-in', [TournamentCheckInController::class, 'destroy'])->name('check_in.cancel');

    // User search (used by Add Organizer + Link Player dialogs)
    Route::get('/{tournament}/users/search', TournamentUserSearchController::class)->name('users.search');

    // Players
    Route::post('/{tournament}/players', [TournamentPlayerController::class, 'store'])->name('players.add')->middleware('throttle:60,1');
    Route::put('/{tournament}/players/{player}', [TournamentPlayerController::class, 'update'])->name('players.update');
    Route::post('/{tournament}/players/check-in-all', [TournamentPlayerController::class, 'checkInAll'])->name('players.check_in_all');
    Route::delete('/{tournament}/players/{player}', [TournamentPlayerController::class, 'destroy'])->name('players.remove');

    // Rounds
    Route::post('/{tournament}/rounds', [TournamentRoundController::class, 'store'])->name('rounds.create');
    Route::post('/{tournament}/cut', [TournamentCutController::class, 'start'])->name('cut.start');
    Route::post('/{tournament}/cut/advance', [TournamentCutController::class, 'advance'])->name('cut.advance');
    Route::post('/{tournament}/rounds/generate-all', [TournamentRoundController::class, 'generateAll'])->name('rounds.generate_all');
    Route::put('/{tournament}/rounds/{round}', [TournamentRoundController::class, 'update'])->name('rounds.update');
    Route::delete('/{tournament}/rounds/{round}', [TournamentRoundController::class, 'destroy'])->name('rounds.delete');
    Route::post('/{tournament}/rounds/{round}/pair', [TournamentRoundController::class, 'pair'])->name('rounds.pair');
    Route::post('/{tournament}/rounds/{round}/reset', [TournamentRoundController::class, 'reset'])->name('rounds.reset');
    Route::post('/{tournament}/rounds/{round}/randomize', [TournamentRoundController::class, 'randomize'])->name('rounds.randomize');

    // Games / Scores
    Route::post('/{tournament}/rounds/{round}/games', [TournamentGameController::class, 'store'])->name('games.create');
    Route::post('/{tournament}/rounds/{round}/swap', [TournamentGameController::class, 'swapPlayers'])->name('games.swap');
    Route::post('/{tournament}/rounds/{round}/swap-tables', [TournamentGameController::class, 'swapTables'])->name('games.swap_tables');
    Route::put('/{tournament}/games/{game}', [TournamentGameController::class, 'updateScore'])->name('games.update');
    Route::delete('/{tournament}/games/{game}', [TournamentGameController::class, 'destroy'])->name('games.delete');
    Route::get('/{tournament}/games/{game}/events', [TournamentGameController::class, 'events'])->name('games.events');
    Route::post('/{tournament}/games/{game}/forfeit', [TournamentGameController::class, 'toggleForfeit'])->name('games.forfeit');
    // Player self-reporting (the opponent confirms or disputes; the TO's score entry always wins)
    Route::put('/{tournament}/games/{game}/crew', [TournamentGameCrewController::class, 'update'])->name('games.crew');
    Route::post('/{tournament}/games/{game}/judge', [TournamentJudgeCallController::class, 'store'])->name('games.judge')->middleware('throttle:10,1');
    Route::post('/{tournament}/games/{game}/report', [TournamentGameReportController::class, 'store'])->name('games.report');
    Route::post('/{tournament}/games/{game}/report/confirm', [TournamentGameReportController::class, 'confirm'])->name('games.report.confirm');
    Route::post('/{tournament}/games/{game}/report/dispute', [TournamentGameReportController::class, 'dispute'])->name('games.report.dispute');
    Route::delete('/{tournament}/games/{game}/report', [TournamentGameReportController::class, 'destroy'])->name('games.report.withdraw');
    Route::post('/{tournament}/games/{game}/complete-tracker', [TournamentGameController::class, 'completeTrackerGame'])->name('games.complete_tracker');
    Route::get('/{tournament}/insights.csv', [TournamentInsightsExportController::class, 'event'])->name('insights_csv')->middleware('throttle:30,60');
    Route::get('/{tournament}/export.csv', [\App\Http\Controllers\Tournament\TournamentController::class, 'exportCsv'])->name('export_csv');
});

Route::prefix('collection')->name('collection.')->group(function () {
    Route::get('/share/{shareCode}', [CollectionController::class, 'share'])->name('share');

    Route::middleware('auth')->group(function () {
        Route::get('/', [CollectionController::class, 'index'])->name('index');
        Route::get('/playable', [CollectionController::class, 'playable'])->name('playable');
        Route::post('/toggle', [CollectionController::class, 'toggle'])->name('toggle');
        Route::post('/toggle-public', [CollectionController::class, 'togglePublic'])->name('toggle_public');
        Route::post('/add-character', [CollectionController::class, 'addCharacter'])->name('add_character');
        Route::post('/add-characters', [CollectionController::class, 'addCharacters'])->name('add_characters');
        Route::post('/add-package', [CollectionController::class, 'addPackage'])->name('add_package');
        Route::post('/toggle-package', [CollectionController::class, 'togglePackage'])->name('toggle_package');
        Route::post('/update-status', [CollectionController::class, 'updateStatus'])->name('update_status');
        Route::post('/update-status-bulk', [CollectionController::class, 'updateStatusBulk'])->name('update_status_bulk');
        Route::post('/set-stage-bulk', [CollectionController::class, 'setStageBulk'])->name('set_stage_bulk');
        // One physical model of a miniature: add a copy, change its stage or note, take it out.
        Route::post('/models', [CollectionController::class, 'addModel'])->name('models.store')->middleware('throttle:120,1');
        Route::put('/models/{collectionModel}', [CollectionController::class, 'updateModel'])->name('models.update')->middleware('throttle:240,1');
        Route::delete('/models/{collectionModel}', [CollectionController::class, 'deleteModel'])->name('models.destroy')->middleware('throttle:120,1');
        Route::post('/remove', [CollectionController::class, 'remove'])->name('remove');
        Route::post('/remove-bulk', [CollectionController::class, 'removeBulk'])->name('remove_bulk');
    });
});

require __DIR__.'/api.php';
require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
require __DIR__.'/admin.php';
require __DIR__.'/tos.php';
require __DIR__.'/campaign.php';
require __DIR__.'/cooperative.php';
