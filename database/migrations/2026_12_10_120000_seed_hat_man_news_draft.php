<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const TITLE = 'The Hat Man: look up The Other Side in Discord';

    /**
     * Adds The Hat Man announcement to Site News as a DRAFT, so an editor can read it, add an image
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
            'excerpt' => 'The Hat Man is a Discord bot for The Other Side. Type a name and it answers with the card: units, Assets, Stratagems '
                .'and Allegiance cards, plus Actions, Abilities and Triggers, straight from the BiggerHat database.',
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

        $invite = 'https://discord.com/oauth2/authorize?client_id=1578402353307062413&permissions=274877991936&integration_type=0&scope=bot+applications.commands';

        return ['type' => 'doc', 'content' => [
            $p($text('The Hat Man is a Discord bot for '), $bold('The Other Side'), $text('. Type a name and it answers with the card: a unit\'s combined card, an Asset, a Stratagem or an Allegiance card, straight from the BiggerHat database, so everyone at the table sees the same thing.')),
            $p($bold('Add it to your server: '), $link('invite The Hat Man', $invite), $text('. The full command list is on the '), $link('documentation page', 'https://biggerhat.net/tools/hat_man'), $text('.')),

            $h2('Getting started'),
            $ul(
                [$text('Add the bot with the invite link above. It asks for the basics only: seeing channels, sending messages, embeds, threads and message history. It needs no admin rights and no special intents.')],
                [$text('Type '), $code('/unit'), $text(' and start on a name. Discord suggests matches as you type, for example '), $code('/unit Dokkaebi'), $text('.')],
                [$text('Prefer typing in chat? Mention the bot with a command: '), $code('@The Hat Man unit Dokkaebi'), $text('. There is no '), $code('!'), $text(' prefix.')],
                [$code('/help'), $text(' lists every command, and only you see the answer.')],
            ),

            $h2('The commands'),
            $table(['Command', 'What you get'], [
                [[$code('/unit')], 'A unit\'s combined card, showing both of its sides'],
                [[$code('/asset')], 'The Asset card'],
                [[$code('/stratagem')], 'The Stratagem card'],
                [[$code('/card')], 'The Allegiance card'],
                [[$code('/action')], 'An Action: its AV, range and strength, the rules text, and the Triggers that go with it'],
                [[$code('/ability')], 'An Ability, who can use it and any usage limit'],
                [[$code('/trigger')], 'A Trigger, the Fate suits it needs and when it happens'],
                [[$code('/rule')], 'A special unit rule such as Commander, Titan or Fireteam'],
                [[$code('/allegiance')], 'An Allegiance, with its type and logo'],
                [[$code('/help'), $text(', '), $code('/ping'), $text(', '), $code('/botstats')], 'The command list, the bot\'s latency and how many servers it is in'],
            ]),

            $h2('Good to know'),
            $ul(
                [$text('If several things match what you typed, you get a list to pick from. Type the full name to jump straight to it.')],
                [$text('The slash version suggests names as you type. Mention commands do not, so use the slash version when you are not sure of the spelling.')],
                [$text('Everything comes from the BiggerHat database. Answers are kept for a few minutes, so new and corrected content shows up shortly after it goes live on the site.')],
                [$text('A unit or card without an image falls back to its text, so you always get an answer.')],
                [$text('There is a short pause of a few seconds between your commands, and the bot never pings anyone. It keeps no database of its own: it only looks things up.')],
            ),

            $p($text('Looking for Malifaux? '), $link('Hat Gamin', 'https://biggerhat.net/tools/hat_gamin'), $text(' does the same for Malifaux, and '), $link('HoneyBot', 'https://biggerhat.net/tools/honeybot'), $text(' is the play-money casino and trivia bot.')),

            $h2('Under the hood'),
            $p($text('The Hat Man is open source, written in JavaScript with discord.js, and it reads the public BiggerHat API. The code is on '), $link('GitHub', 'https://github.com/biggerhat/hat_man'), $text('.')),
        ]];
    }
};
