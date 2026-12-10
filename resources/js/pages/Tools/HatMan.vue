<script setup lang="ts">
import HeadingEyebrow from '@/components/HeadingEyebrow.vue';
import PageBanner from '@/components/PageBanner.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Head, Link } from '@inertiajs/vue3';
import { Boxes, ExternalLink, Ghost, Hexagon, ImageIcon, MessageSquare, ScrollText, Search, Swords } from 'lucide-vue-next';

const inviteUrl =
    'https://discord.com/oauth2/authorize?client_id=1578402353307062413&permissions=274877991936&integration_type=0&scope=bot+applications.commands';

interface CommandInfo {
    name: string;
    description: string;
    example?: string;
}

const categories: { title: string; icon: any; commands: CommandInfo[] }[] = [
    {
        title: 'Cards',
        icon: ImageIcon,
        commands: [
            {
                name: '/unit',
                description: 'Show a unit’s combined card, with both of its sides. If a unit has no card image, you get its stats and rules as text.',
                example: '/unit Dokkaebi',
            },
            { name: '/asset', description: 'Show an Asset card', example: '/asset Active Defenses Armor' },
            { name: '/stratagem', description: 'Show a Stratagem card (mention alias: strat)', example: '/stratagem Disorienting Spell' },
            { name: '/card', description: 'Show an Allegiance card', example: '/card Abyssinia' },
        ],
    },
    {
        title: 'Rules Lookup',
        icon: ScrollText,
        commands: [
            {
                name: '/action',
                description: 'An Action with its AV, range, strength, rules text and the Triggers you can use with it',
                example: '/action Bangmangi',
            },
            {
                name: '/ability',
                description: 'An Ability and who can use it, with its usage limit if it has one',
                example: '/ability Elemental Guardian',
            },
            { name: '/trigger', description: 'A Trigger, the Fate suits it needs and when it happens', example: '/trigger Stability' },
            {
                name: '/rule',
                description: 'A special unit rule such as Commander, Titan or Fireteam (mention alias: sur)',
                example: '/rule Commander',
            },
            { name: '/allegiance', description: 'An Allegiance, with its type and logo', example: '/allegiance Kimon' },
        ],
    },
    {
        title: 'Utility',
        icon: Hexagon,
        commands: [
            { name: '/help', description: 'List every command. Only you see it.' },
            { name: '/ping', description: 'Check the bot’s latency. Only you see it.' },
            { name: '/botstats', description: 'How many servers The Hat Man is in. Only you see it.' },
        ],
    },
];
</script>

<template>
    <Head title="The Hat Man - Discord Bot" />
    <div class="relative">
        <div
            class="pointer-events-none absolute inset-x-0 top-0 h-64 opacity-[0.07] dark:opacity-[0.12]"
            :style="{ background: 'radial-gradient(ellipse at top, hsl(var(--primary)) 0%, transparent 70%)' }"
        />

        <PageBanner title="The Hat Man" class="mb-2">
            <template #logo>
                <div class="flex size-16 items-center justify-center md:size-20">
                    <Ghost class="size-10 text-primary md:size-14" />
                </div>
            </template>
            <template #subtitle>
                <div class="my-auto px-2 py-0 text-xs text-muted-foreground md:py-2 md:text-sm md:text-foreground">
                    The Other Side lookup Discord bot
                </div>
            </template>
        </PageBanner>

        <div class="container mx-auto pb-8 sm:px-4">
            <!-- Hero card -->
            <Card class="mb-6 overflow-hidden">
                <CardContent class="p-6">
                    <div class="flex flex-col items-center gap-4 text-center sm:flex-row sm:text-left">
                        <div class="flex size-16 shrink-0 items-center justify-center rounded-2xl bg-primary/10">
                            <Ghost class="size-8 text-primary" />
                        </div>
                        <div class="flex-1">
                            <h2 class="text-xl font-bold">The Hat Man</h2>
                            <p class="mt-1 text-sm text-muted-foreground">
                                Look up The Other Side without leaving Discord. Pull up a unit’s card, an Asset, a Stratagem or an Allegiance card, or
                                check an Action, Ability, Trigger or special rule in the middle of a game. Everything comes straight from the
                                BiggerHat database, so it is always current.
                            </p>
                            <div class="mt-3 flex flex-wrap items-center justify-center gap-2 sm:justify-start">
                                <Badge variant="secondary">Slash Commands</Badge>
                                <Badge variant="secondary">@Mention Commands</Badge>
                                <Badge variant="secondary">Card Images</Badge>
                                <Badge variant="secondary">Autocomplete</Badge>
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
                        <ImageIcon class="mx-auto mb-2 size-6 text-primary" />
                        <div class="font-semibold">The Card, Not a Wall of Text</div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Units, Assets, Stratagems and Allegiance cards answer with the card itself, so everyone at the table sees the same thing.
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent class="p-4 text-center">
                        <Search class="mx-auto mb-2 size-6 text-primary" />
                        <div class="font-semibold">Search as You Type</div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Start typing a name and Discord suggests matches. If several things match, you get a list to pick from. Type the full name
                            to jump straight to it.
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent class="p-4 text-center">
                        <Swords class="mx-auto mb-2 size-6 text-primary" />
                        <div class="font-semibold">Rules at the Table</div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Check an Action, Ability or Trigger mid-game. Game symbols are shown as words and suit icons so the text reads in chat.
                        </p>
                    </CardContent>
                </Card>
            </div>

            <!-- Getting started -->
            <Card class="mb-6">
                <CardContent class="p-4">
                    <div class="flex items-center gap-2 font-semibold"><Boxes class="size-4 text-primary" /> Getting started</div>
                    <ol class="mt-2 list-inside list-decimal space-y-1 text-sm text-muted-foreground">
                        <li>Add The Hat Man to your server with the button above.</li>
                        <li>Type <code>/unit</code> and start on a name, for example <code>/unit Dokkaebi</code>.</li>
                        <li>
                            Prefer typing in chat? Mention the bot with a command instead: <code>@The Hat Man unit Dokkaebi</code>. There is no
                            <code>!</code> prefix.
                        </li>
                        <li>Run <code>/help</code> any time for the full list of commands.</li>
                    </ol>
                    <p class="mt-3 text-xs text-muted-foreground">
                        Looking for Malifaux instead? <Link :href="route('tools.hat_gamin')" class="underline">Hat Gamin</Link> does the same for
                        Malifaux, and <Link :href="route('tools.honeybot')" class="underline">HoneyBot</Link> is a play-money casino and trivia bot.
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

            <!-- Mentions -->
            <Card class="mt-4">
                <CardContent class="p-4">
                    <div class="flex items-center gap-2 font-semibold"><MessageSquare class="size-4 text-primary" /> Mention commands</div>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Every lookup also works by mentioning the bot, followed by the command and a name, for example
                        <code>@The Hat Man stratagem Disorienting Spell</code>. Mention commands do not suggest names as you type, so use the slash
                        version if you are not sure of the spelling.
                    </p>
                </CardContent>
            </Card>

            <!-- Bottom CTA -->
            <div class="mt-8 text-center">
                <a :href="inviteUrl" target="_blank" rel="noopener noreferrer">
                    <Button size="lg" class="gap-2">
                        <Ghost class="size-5" />
                        Add The Hat Man to Your Server
                    </Button>
                </a>
                <p class="mt-2 text-xs text-muted-foreground">Free to use. Everything comes from the BiggerHat database.</p>
            </div>
        </div>
    </div>
</template>
