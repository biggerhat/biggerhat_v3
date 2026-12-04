<script setup lang="ts">
import HeadingEyebrow from '@/components/HeadingEyebrow.vue';
import PageBanner from '@/components/PageBanner.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Head } from '@inertiajs/vue3';
import { Brain, Coins, Dices, ExternalLink, Hexagon, ShoppingBag, Wallet, Wrench } from 'lucide-vue-next';

const inviteUrl =
    'https://discord.com/oauth2/authorize?client_id=879072686196817934&permissions=274878254080&integration_type=0&scope=bot+applications.commands';

interface CommandInfo {
    name: string;
    description: string;
    example?: string;
}

const categories: { title: string; icon: any; commands: CommandInfo[] }[] = [
    {
        title: 'Wallet & Rewards',
        icon: Wallet,
        commands: [
            {
                name: '/daily',
                description: 'Collect your Soulstones once per UTC day. Consecutive days build a streak bonus.',
            },
            { name: '/balance', description: 'Show your wallet and rank, or someone else’s', example: '/balance @friend' },
            { name: '/stats', description: 'Your casino record per game, biggest win, jackpots, trivia results and streak' },
            { name: '/leaderboard', description: 'The richest players. Add weekly:true for this week’s top earners.' },
            { name: '/give', description: 'Gift Soulstones to another player (up to 500 per day)', example: '/give @friend 100' },
            {
                name: '/profile',
                description: 'Set a blurb for your /balance, a victory line, a favorite bet, or post a card showing your title, color and look',
            },
        ],
    },
    {
        title: 'Casino Games',
        icon: Dices,
        commands: [
            {
                name: '/slots',
                description: 'Three reels of suits, Soulstones and the Red Joker. Three Red Jokers on a bet of 10 or more wins the server jackpot.',
                example: '/slots 50',
            },
            {
                name: '/blackjack',
                description:
                    'Blackjack on the Fate deck: Hit, Stand or Double, and blackjack pays 3:2. The Red Joker is a wild 1 and the Black Joker busts whoever draws it.',
                example: '/blackjack 100',
            },
            {
                name: '/flip',
                description:
                    'Cheat Fate: beat the House’s card. Pay half your bet to flip a second card and keep the better one, or risk it for a bigger payout.',
                example: '/flip 25',
            },
            {
                name: '/highlow',
                description:
                    'Call the next card higher or lower. Every right call multiplies your bet, and you can cash out any time before you miss.',
                example: '/highlow 40',
            },
            {
                name: '/poker',
                description:
                    'Five-card draw on the Fate deck against the House, or head to head against another player with a shared pot. Red Joker is wild.',
                example: '/poker 50 opponent:@friend',
            },
            {
                name: '/duel',
                description: 'Challenge another player: highest card takes the pot. A small cut of the pot feeds the jackpot.',
                example: '/duel @friend 100',
            },
            { name: '/jackpot', description: 'See the server’s current jackpot and the slots pay table' },
        ],
    },
    {
        title: 'Trivia',
        icon: Brain,
        commands: [
            {
                name: '/trivia play',
                description:
                    'Anyone can answer a Malifaux question for 30 seconds. Harder and faster answers earn more points and Soulstones. Pick a category or leave it random.',
            },
            { name: '/trivia submit', description: 'Suggest a question. If an admin approves it, you earn Soulstones.' },
            { name: '/trivia fifty', description: 'Spend a 50/50 to hide two wrong answers on today’s daily question, for half points' },
            { name: '/trivia stats', description: 'Your trivia record, including the daily streak' },
            { name: '/trivia leaderboard', description: 'The best trivia players on the server' },
        ],
    },
    {
        title: 'Shop',
        icon: ShoppingBag,
        commands: [
            { name: '/shop list', description: 'See what is for sale: titles, embed colors, slot reel themes, blackjack card backs and more' },
            { name: '/shop buy', description: 'Buy an item. Half of everything spent feeds the jackpot.', example: '/shop buy Streak shield' },
            { name: '/shop equip', description: 'Use a cosmetic you own' },
            { name: '/shop unequip', description: 'Go back to the default look' },
            { name: '/shop mine', description: 'What you own and have in stock' },
        ],
    },
    {
        title: 'Server Admins',
        icon: Wrench,
        commands: [
            {
                name: '/triviaadmin',
                description:
                    'Needs Manage Server. Set the channel and hour for the daily question, post one now, review submitted questions, take questions in or out of the pool, or check status.',
            },
            {
                name: '/casinoadmin',
                description: 'Needs Manage Server. Limit the casino games to one channel (or lift it), and clear a player’s blurb and victory line.',
            },
        ],
    },
    {
        title: 'Help',
        icon: Hexagon,
        commands: [{ name: '/help', description: 'Player help by topic. Only you see it.' }],
    },
];
</script>

<template>
    <Head title="HoneyBot - Discord Bot" />
    <div class="relative">
        <div
            class="pointer-events-none absolute inset-x-0 top-0 h-64 opacity-[0.07] dark:opacity-[0.12]"
            :style="{ background: 'radial-gradient(ellipse at top, hsl(var(--primary)) 0%, transparent 70%)' }"
        />

        <PageBanner title="HoneyBot" class="mb-2">
            <template #logo>
                <div class="flex size-16 items-center justify-center md:size-20">
                    <Coins class="size-10 text-primary md:size-14" />
                </div>
            </template>
            <template #subtitle>
                <div class="my-auto px-2 py-0 text-xs text-muted-foreground md:py-2 md:text-sm md:text-foreground">
                    Malifaux casino and trivia Discord bot
                </div>
            </template>
        </PageBanner>

        <div class="container mx-auto pb-8 sm:px-4">
            <!-- Hero card -->
            <Card class="mb-6 overflow-hidden">
                <CardContent class="p-6">
                    <div class="flex flex-col items-center gap-4 text-center sm:flex-row sm:text-left">
                        <div class="flex size-16 shrink-0 items-center justify-center rounded-2xl bg-primary/10">
                            <Coins class="size-8 text-primary" />
                        </div>
                        <div class="flex-1">
                            <h2 class="text-xl font-bold">HoneyBot</h2>
                            <p class="mt-1 text-sm text-muted-foreground">
                                The Honeypot Casino and Malifaux trivia, in your Discord server. Play games on the Fate deck, answer questions and
                                spend your Soulstones in the shop. One wallet is shared across the casino and trivia.
                            </p>
                            <div class="mt-3 flex flex-wrap items-center justify-center gap-2 sm:justify-start">
                                <Badge variant="secondary">Slash Commands</Badge>
                                <Badge variant="secondary">Fate Deck Games</Badge>
                                <Badge variant="secondary">Daily Trivia</Badge>
                                <Badge variant="secondary">Play Money Only</Badge>
                            </div>
                        </div>
                        <a :href="inviteUrl" target="_blank" rel="noopener noreferrer">
                            <Button size="lg" class="gap-2">
                                <ExternalLink class="size-4" />
                                Add to Server
                            </Button>
                        </a>
                    </div>
                </CardContent>
            </Card>

            <!-- Features -->
            <div class="mb-6 grid gap-3 sm:grid-cols-3">
                <Card>
                    <CardContent class="p-4 text-center">
                        <Dices class="mx-auto mb-2 size-6 text-primary" />
                        <div class="font-semibold">Casino on the Fate Deck</div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Slots, blackjack, Cheat Fate, high-low, poker and duels, all played with Malifaux cards. The Red Joker is the best card,
                            the Black Joker the worst.
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent class="p-4 text-center">
                        <Brain class="mx-auto mb-2 size-6 text-primary" />
                        <div class="font-semibold">Malifaux Trivia</div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Thousands of questions about factions, stats, keywords and upgrades, a daily question with streaks, and community
                            submissions.
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent class="p-4 text-center">
                        <Coins class="mx-auto mb-2 size-6 text-primary" />
                        <div class="font-semibold">Soulstones Are Play Money</div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            You can’t buy Soulstones or cash them out. Stakes are held safely during a game and refunded if the bot restarts.
                        </p>
                    </CardContent>
                </Card>
            </div>

            <!-- Getting started -->
            <Card class="mb-6">
                <CardContent class="p-4">
                    <div class="flex items-center gap-2 font-semibold"><Wallet class="size-4 text-primary" /> Getting started</div>
                    <ol class="mt-2 list-inside list-decimal space-y-1 text-sm text-muted-foreground">
                        <li>Add HoneyBot to your server with the button above.</li>
                        <li>Run <code>/daily</code> to collect your first Soulstones, then <code>/balance</code> to see your wallet.</li>
                        <li>Try <code>/trivia play</code> to earn more, or <code>/slots</code> and <code>/blackjack</code> to gamble them.</li>
                        <li>Server admins can pick a channel for the daily question with <code>/triviaadmin channel</code>.</li>
                    </ol>
                    <p class="mt-3 text-xs text-muted-foreground">
                        Each Monday the top three earners of the previous week win a prize, announced in the casino or trivia channel.
                    </p>
                </CardContent>
            </Card>

            <!-- Command reference -->
            <h2 class="mb-4 text-lg font-bold">Command Reference</h2>
            <div class="space-y-4">
                <Card v-for="category in categories" :key="category.title">
                    <CardHeader class="pb-2">
                        <HeadingEyebrow class="flex items-center gap-2">
                            <component :is="category.icon" class="size-4" />
                            {{ category.title }}
                        </HeadingEyebrow>
                    </CardHeader>
                    <CardContent class="px-0 pb-2">
                        <div v-for="cmd in category.commands" :key="cmd.name" class="border-t px-4 py-3 sm:px-6">
                            <div class="flex flex-wrap items-center gap-2">
                                <code class="rounded bg-primary/10 px-2 py-0.5 text-sm font-bold text-primary">{{ cmd.name }}</code>
                            </div>
                            <p class="mt-1 text-sm text-muted-foreground">{{ cmd.description }}</p>
                            <div v-if="cmd.example" class="mt-1.5">
                                <code class="text-xs text-muted-foreground">{{ cmd.example }}</code>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Bottom CTA -->
            <div class="mt-8 text-center">
                <a :href="inviteUrl" target="_blank" rel="noopener noreferrer">
                    <Button size="lg" class="gap-2">
                        <Coins class="size-5" />
                        Add HoneyBot to Your Server
                    </Button>
                </a>
                <p class="mt-2 text-xs text-muted-foreground">Free to use. Play money only. Questions generated from the BiggerHat database.</p>
            </div>
        </div>
    </div>
</template>
