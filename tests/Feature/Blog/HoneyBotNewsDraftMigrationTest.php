<?php

use App\Enums\RoleEnum;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

const HONEYBOT_SLUG = 'honeybot-a-malifaux-fate-deck-casino-for-your-discord-server';

function honeybotMigration(): object
{
    static $migration = null;

    return $migration ??= require database_path('migrations/2026_12_09_120000_seed_honeybot_casino_news_draft.php');
}

it('adds the HoneyBot article to Site News as an unpublished draft', function () {
    $author = User::factory()->create();

    honeybotMigration()->up();

    $post = BlogPost::where('slug', HONEYBOT_SLUG)->firstOrFail();
    expect($post->status->value)->toBe('draft')
        ->and($post->published_at)->toBeNull()
        ->and($post->user_id)->toBe($author->id)
        ->and($post->category->is_news)->toBeTrue()
        ->and($post->excerpt)->not->toBeEmpty();
    expect(BlogPost::news()->count())->toBe(1);
    expect(BlogPost::published()->count())->toBe(0);

    $text = $post->plainTextContent();
    foreach (['Soulstones', '/slots', '/blackjack', '/flip', '/highlow', '/poker', '/duel', '/trivia submit', '/shop buy', '/casinoadmin channel', 'Royal Fate'] as $needle) {
        expect($text)->toContain($needle);
    }
});

it('credits a super admin as the author when there is one', function () {
    User::factory()->create();
    $admin = User::factory()->create();
    $admin->assignRole(Role::firstOrCreate(['name' => RoleEnum::SuperAdmin->value]));

    honeybotMigration()->up();

    expect(BlogPost::where('slug', HONEYBOT_SLUG)->value('user_id'))->toBe($admin->id);
});

it('only uses the blocks and marks the news editor and renderer support', function () {
    User::factory()->create();
    honeybotMigration()->up();
    $doc = BlogPost::where('slug', HONEYBOT_SLUG)->firstOrFail()->content;

    $nodes = ['doc', 'paragraph', 'heading', 'bulletList', 'listItem', 'table', 'tableRow', 'tableHeader', 'tableCell', 'text'];
    $marks = ['bold', 'code', 'link'];
    $walk = function (array $node) use (&$walk, $nodes, $marks): void {
        expect($nodes)->toContain($node['type']);
        foreach ($node['marks'] ?? [] as $mark) {
            expect($marks)->toContain($mark['type']);
        }
        if ($node['type'] === 'text') {
            expect($node['text'])->not->toBe('');
        }
        foreach ($node['content'] ?? [] as $child) {
            $walk($child);
        }
    };
    $walk($doc);

    expect($doc['type'])->toBe('doc');
    $levels = collect($doc['content'])->where('type', 'heading')->pluck('attrs.level')->unique()->all();
    expect($levels)->toBe([2]);
});

it('is safe to run twice and does nothing on a database with no users', function () {
    honeybotMigration()->up();
    expect(BlogPost::where('slug', HONEYBOT_SLUG)->exists())->toBeFalse();

    User::factory()->create();
    honeybotMigration()->up();
    honeybotMigration()->up();
    expect(BlogPost::where('slug', HONEYBOT_SLUG)->count())->toBe(1);
});

it('rolls back only the untouched draft, never an edited or published article', function () {
    User::factory()->create();
    honeybotMigration()->up();
    honeybotMigration()->down();
    expect(BlogPost::where('slug', HONEYBOT_SLUG)->exists())->toBeFalse();

    honeybotMigration()->up();
    DB::table('blog_posts')->where('slug', HONEYBOT_SLUG)->update(['status' => 'published', 'published_at' => now(), 'updated_at' => now()->addMinute()]);
    honeybotMigration()->down();
    expect(BlogPost::where('slug', HONEYBOT_SLUG)->exists())->toBeTrue();
});
