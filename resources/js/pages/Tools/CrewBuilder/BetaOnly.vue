<script setup lang="ts">
import PageBanner from '@/components/PageBanner.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Head } from '@inertiajs/vue3';
import { FlaskConical } from 'lucide-vue-next';
</script>

<template>
    <Head title="Beta Crew - Crew Builder" />

    <div class="relative pb-12">
        <PageBanner title="Crew Builder" />

        <div class="container mx-auto mt-6 sm:px-4 lg:px-6">
            <div class="mx-auto max-w-md">
                <Card>
                    <CardContent class="flex flex-col items-center gap-3 p-8 text-center">
                        <div class="flex size-12 items-center justify-center rounded-full bg-muted">
                            <FlaskConical class="size-6 text-muted-foreground" />
                        </div>
                        <h2 class="text-lg font-semibold">This crew uses beta content</h2>
                        <p class="text-sm text-muted-foreground">
                            It includes cards that are still being playtested, which only people with beta access can see. You can build your own crew
                            from what is released.
                        </p>
                        <Button as="a" :href="`${route('tools.crew_builder.editor')}?new`" class="mt-2"> Build Your Own Crew </Button>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
