<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const TITLE = 'HoneyBot: a Malifaux Fate-deck casino for your Discord server';

    /**
     * Adds the HoneyBot announcement to Site News as a DRAFT, so an editor can read it, add an image
     * and publish it from the news editor. The body is TipTap/ProseMirror JSON, the same shape the editor
     * saves, and only uses nodes the editor and BlogContent.vue support. Safe to run twice: it does nothing if
     * the post (by slug) already exists, and nothing at all on a database with no users yet.
     */
    public function up(): void
    {
        $slug = Str::slug(self::TITLE);
        if (DB::table('blog_posts')->where('slug', $slug)->exists()) {
            return;
        }

        $userId = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'super_admin')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->orderBy('model_has_roles.model_id')
            ->value('model_has_roles.model_id')
            ?? DB::table('users')->orderBy('id')->value('id');
        if ($userId === null) {
            return;
        }

        DB::table('blog_categories')->insertOrIgnore([
            'name' => 'Site Updates',
            'slug' => 'site-updates',
            'description' => 'Official site updates, how-tos, and announcements.',
            'is_news' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('blog_posts')->insert([
            'title' => self::TITLE,
            'slug' => $slug,
            'excerpt' => 'HoneyBot turns a Discord server into the Honeypot Casino: slots, blackjack, poker, duels, a High-Low ladder, '
                .'trivia and a shop, all played with the Malifaux Fate deck and paid in play-money Soulstones. Here is everything it does.',
            'content' => json_encode(self::content()),
            'status' => 'draft',
            'blog_category_id' => DB::table('blog_categories')->where('slug', 'site-updates')->value('id'),
            'user_id' => $userId,
            'published_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Only remove the post while it is still the untouched draft: never destroy a published or edited article.
        DB::table('blog_posts')
            ->where('slug', Str::slug(self::TITLE))
            ->where('status', 'draft')
            ->whereColumn('created_at', 'updated_at')
            ->delete();
    }

    /** @return array<string, mixed> */
    private static function content(): array
    {
        $text = fn (string $text, array $marks = []): array => ['type' => 'text', 'text' => $text] + ($marks ? ['marks' => array_map(fn ($m) => ['type' => $m], $marks)] : []);
        $bold = fn (string $t): array => $text($t, ['bold']);
        $code = fn (string $t): array => $text($t, ['code']);
        $link = fn (string $t, string $href): array => ['type' => 'text', 'text' => $t, 'marks' => [['type' => 'link', 'attrs' => ['href' => $href]]]];
        $p = fn (array ...$parts): array => ['type' => 'paragraph', 'content' => $parts];
        $h2 = fn (string $t): array => ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [$text($t)]];
        $ul = fn (array ...$items): array => ['type' => 'bulletList', 'content' => array_map(
            fn ($parts) => ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => $parts]]],
            $items,
        )];
        $table = fn (array $head, array $rows): array => ['type' => 'table', 'content' => array_merge(
            [['type' => 'tableRow', 'content' => array_map(
                fn ($c) => ['type' => 'tableHeader', 'attrs' => ['colspan' => 1, 'rowspan' => 1], 'content' => [['type' => 'paragraph', 'content' => [$text($c)]]]],
                $head,
            )]],
            array_map(fn ($row) => ['type' => 'tableRow', 'content' => array_map(
                fn ($cell) => ['type' => 'tableCell', 'attrs' => ['colspan' => 1, 'rowspan' => 1], 'content' => [['type' => 'paragraph', 'content' => is_array($cell) ? $cell : [$text($cell)]]]],
                $row,
            )], $rows),
        )];

        return ['type' => 'doc', 'content' => [
            $p($text('HoneyBot is a Discord bot that turns your server into the '), $bold('Honeypot Casino'), $text('. Every game is played with the Malifaux Fate deck (four suits numbered 1 to 13, plus the Red and Black Jokers) and paid in '), $bold('Soulstones'), $text(': one wallet per server, shared by every game, the trivia and the shop.')),
            $p($bold('Soulstones are play money.'), $text(' They cannot be bought and they cannot be cashed out. It is all for fun.')),

            $p($bold('Add it to your server: '), $link('invite HoneyBot', 'https://discord.com/oauth2/authorize?client_id=879072686196817934&permissions=274878254080&integration_type=0&scope=bot+applications.commands'), $text('. It only asks for the basics: seeing channels, sending messages, embeds, emoji and message history.')),

            $h2('Getting started'),
            $ul(
                [$text('You start with '), $bold('100 Soulstones'), $text('. '), $code('/daily'), $text(' pays 50 or more every day, and claiming on consecutive days builds a streak bonus.')],
                [$code('/balance'), $text(' shows your wallet and rank (only you see it), '), $code('/stats'), $text(' your record, and '), $code('/leaderboard'), $text(' the richest players, or this week\'s top earners with '), $code('weekly:true'), $text('.')],
                [$code('/give'), $text(' gifts Soulstones to a friend, up to 500 a day.')],
                [$code('/help'), $text(' has the full guide.')],
            ),

            $h2('The games'),
            $table(['Command', 'What it is'], [
                [[$code('/slots')], 'Three reels of Malifaux symbols. Pairs and triples pay, and three Red Jokers on a bet of 10 or more wins the whole server\'s jackpot.'],
                [[$code('/blackjack')], 'Hit, Stand or Double on the Fate deck. Blackjack pays 3:2. The Red Joker is a wild ace, and the Black Joker busts whoever draws it, the dealer included.'],
                [[$code('/flip')], 'Beat the House\'s card. Cheat Fate to flip a second card, or, when you are ahead, Risk it for a bigger payout.'],
                [[$code('/highlow')], 'A ladder: call the next card higher or lower, and every right call multiplies your bet. Cash out whenever you like.'],
                [[$code('/poker')], 'Five-card draw. Hold what you like, draw once, and get paid for your hand, against the House or head to head against another player.'],
                [[$code('/duel')], 'Challenge another player: highest card takes the pot.'],
            ]),
            $p($text('Bets run from 1 to 10,000 Soulstones, and you play one game at a time. Your bet is held safely while you play and refunded if the bot restarts mid-game.')),

            $h2('Worth knowing'),
            $ul(
                [$bold('The Jokers matter.'), $text(' The Red Joker is the best card in the deck and the jackpot symbol on the slots. The Black Joker is the worst: in '), $code('/flip'), $text(' whoever flips it loses on the spot, with no chance to cheat or flip again.')],
                [$bold('Cheat Fate and Risk it.'), $text(' Cheat Fate costs the same as your bet and flips a second card, keeping the better one. When you are already winning, '), $bold('Risk it'), $text(' throws away your card and flips a new one, for the same price, with a payout shown on the button: match or beat the House\'s card and you win it, miss and you lose everything. The payout is worked out from the cards still in the deck, so a safe call pays little and a long shot pays a lot. The House wins ties.')],
                [$bold('High-Low ladder.'), $text(' Each step pays from the real odds of the cards left. Ties lose, the Red Joker is always a right call, the Black Joker busts you, and the ladder pays out automatically at 25x.')],
                [$bold('Poker head to head.'), $text(' Challenge someone with '), $code('/poker bet:100 opponent:@friend'), $text('. You both ante, each of you sees only your own cards (press "Look at your hand"), you draw once from one shared deck, and the better hand takes the pot. A tie returns both stakes, and a small cut feeds the jackpot.')],
                [$bold('A fair House.'), $text(' Every card shuffle uses a cryptographic random source, and each game\'s odds are simulated and tested so the House keeps a small edge, not a big one.')],
            ),
            $p($bold('Fate poker pays')),
            $table(['Hand', 'Pays (stake included)'], [
                ['Pair of 11s or better', '1x (your bet back)'],
                ['Two pair, or three of a kind', '2x'],
                ['Straight', '3x'],
                ['Flush', '4x'],
                ['Full house', '5x'],
                ['Four of a kind', '10x'],
                ['Straight flush', '25x'],
                ['Five of a kind (needs the Red Joker)', '50x'],
                ['Royal Fate (a 9 to 13 straight flush)', '100x'],
            ]),
            $p($text('The Red Joker is wild in poker and the Black Joker is a blank that never makes a pair, straight or flush. '), $text('A "Suggest holds" button picks your holds if you want a hand.')),

            $h2('Trivia'),
            $ul(
                [$code('/trivia play'), $text(' asks a Malifaux question anyone can answer for 30 seconds. Harder and faster answers earn more Soulstones; pick a category or leave it random.')],
                [$text('With a daily channel set, the bot posts one question a day with answer buttons. You get one try, and answering correctly on consecutive days builds a streak bonus.')],
                [$bold('Players write the questions.'), $text(' '), $code('/trivia submit'), $text(' suggests a question, with an optional difficulty from 1 to 3 that sets how much it pays when it is played. If a moderator approves it, you earn '), $bold('250 Soulstones'), $text(' in the server you sent it from, and the question joins one pool shared by every server that uses the bot. You can have up to 25 waiting at a time, and community questions come up in about half of all random rounds.')],
                [$text('A question will not be asked again in the same server for 24 hours, and trivia pays out for up to 10 correct answers an hour, so it stays a game and not a farm.')],
            ),

            $h2('Shop and profile'),
            $ul(
                [$bold('Cosmetics.'), $text(' Titles beside your name, embed colors (including the rare Soulstone Gold, Brilliance, Black Joker and Red Joker), slot reel themes, blackjack card backs, and a victory line the casino shouts when you win big. Your color tints your game cards, your profile and the leaderboard.')],
                [$bold('Consumables.'), $text(' A streak shield saves your daily streak across a missed day, and a Trivia 50/50 hides two wrong answers. Hold up to five of each, and buy them in bulk with '), $code('/shop buy'), $text('.')],
                [$code('/profile show'), $text(' posts a card with your title, color, wallet and look. '), $code('/profile bet'), $text(' saves a favorite bet, so you can leave the bet out of a solo game and it uses yours.')],
                [$text('Half of everything spent in the shop feeds the server jackpot, and every Monday the top three earners of the week win a prize.')],
            ),

            $h2('For server admins'),
            $ul(
                [$code('/casinoadmin channel'), $text(' limits the games to one channel, so the rest of your server stays quiet.')],
                [$code('/triviaadmin channel'), $text(' sets where the daily question posts, and '), $code('post-now'), $text(' posts one straight away.')],
                [$text('You do not have to moderate trivia: questions players submit are reviewed by the bot\'s moderators in one main server, so a bad one never reaches your members.')],
                [$text('The bot needs no privileged intents and only uses slash commands.')],
            ),

            $h2('Under the hood'),
            $p($text('HoneyBot is open source, written in JavaScript with discord.js and SQLite. The game rules are plain functions with their own tests, which is how the odds above were checked. The code is on '), $link('GitHub', 'https://github.com/biggerhat/honeybot'), $text('.')),
        ]];
    }
};
