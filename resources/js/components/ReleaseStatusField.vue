<script setup lang="ts">
import ReleaseStatusBadge from '@/components/ReleaseStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useToast } from '@/composables/useToast';
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/**
 * Release status (Beta / Spoiler / Released) on an admin form. On a new item it is a select for the starting status; on an existing item it
 * shows the status and the moves that are allowed (forward only; a super admin can also withdraw a Released item to Beta, with a reason).
 * Only people holding manage_release_status see it. Status never goes through the form's Save: each move posts on its own.
 */
const props = defineProps<{
    /** The kind of content: character, miniature, keyword, ability, action, trigger, upgrade, token, marker. */
    type: string;
    /** The saved item (null while creating). */
    item?: Record<string, any> | null;
}>();

const startingStatus = defineModel<string>({ default: 'released' });

interface Related {
    type: string;
    type_label: string;
    id: number;
    name: string;
    release_status: string;
}

const page = usePage();
const toast = useToast();

const canManage = computed(() => (page.props.auth as any).permissions?.includes('manage_release_status') ?? false);
const isSuperAdmin = computed(() => !!(page.props.auth as any).is_super_admin);

const current = computed(() => props.item?.release_status ?? 'released');
const labels: Record<string, string> = { released: 'Released', spoiler: 'Spoiler', beta: 'Beta' };
const forward: Record<string, string[]> = { beta: ['spoiler', 'released'], spoiler: ['released'], released: [] };
const nextSteps = computed(() => forward[current.value] ?? []);
const releasedOn = computed(() => (props.item?.released_at ? new Date(props.item.released_at).toLocaleDateString() : null));

const open = ref(false);
const target = ref('released');
const related = ref<Related[]>([]);
const alsoMove = ref(true);
const note = ref('');
const busy = ref(false);
const isWithdraw = computed(() => current.value === 'released' && target.value === 'beta');

async function start(status: string) {
    target.value = status;
    note.value = '';
    alsoMove.value = true;
    related.value = [];

    if (status !== 'beta') {
        try {
            const res = await fetch(route('admin.release_status.dependencies', { type: props.type, id: props.item!.id, status }), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (res.ok) related.value = (await res.json()).items ?? [];
        } catch {
            // The list is a convenience; the move itself still works without it.
        }
    }
    open.value = true;
}

function confirmMove() {
    if (isWithdraw.value && !note.value.trim()) {
        toast.error('Say why this is being withdrawn.');
        return;
    }
    busy.value = true;
    router.post(
        route('admin.release_status.update', { type: props.type, id: props.item!.id }),
        { status: target.value, note: note.value || null, with_dependencies: alsoMove.value && related.value.length > 0 },
        {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
            onFinish: () => (busy.value = false),
        },
    );
}
</script>

<template>
    <div v-if="canManage" class="flex flex-col space-y-1.5">
        <Label>Release status</Label>

        <template v-if="!item">
            <Select v-model="startingStatus">
                <SelectTrigger>
                    <SelectValue placeholder="Release status" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="released">Released - everyone sees and plays it</SelectItem>
                    <SelectItem value="spoiler">Spoiler - public, flagged as not released yet</SelectItem>
                    <SelectItem value="beta">Beta - only people with beta access</SelectItem>
                </SelectContent>
            </Select>
            <p class="text-xs text-muted-foreground">Where it starts. After saving it can only move forward: Beta, then Spoiler, then Released.</p>
        </template>

        <template v-else>
            <div class="flex flex-wrap items-center gap-2 rounded-md border p-3">
                <ReleaseStatusBadge :status="current" show-released />
                <span v-if="current === 'released' && releasedOn" class="text-xs text-muted-foreground">since {{ releasedOn }}</span>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button v-for="step in nextSteps" :key="step" type="button" size="sm" variant="outline" @click="start(step)">
                        {{ step === 'released' ? 'Release' : `Move to ${labels[step]}` }}
                    </Button>
                    <Button v-if="current === 'released' && isSuperAdmin" type="button" size="sm" variant="outline" @click="start('beta')">
                        Withdraw to Beta
                    </Button>
                </div>
            </div>
            <p class="text-xs text-muted-foreground">Moves save straight away, separately from the Save button below.</p>
        </template>

        <Dialog v-model:open="open">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        isWithdraw ? 'Withdraw to Beta' : target === 'released' ? 'Release this' : `Move to ${labels[target]}`
                    }}</DialogTitle>
                    <DialogDescription>
                        <template v-if="isWithdraw"
                            >It disappears for everyone without beta access. Crews and games that use it are marked Beta too, so people without beta
                            access can no longer open them.</template
                        >
                        <template v-else-if="target === 'released'">Everyone will see it without a flag.</template>
                        <template v-else>Everyone will see it, flagged as a Spoiler.</template>
                    </DialogDescription>
                </DialogHeader>

                <div v-if="related.length" class="space-y-2 text-sm">
                    <div class="flex items-start gap-2">
                        <Checkbox id="also-move" v-model="alsoMove" class="mt-0.5" />
                        <Label for="also-move" class="font-normal">
                            Also move the {{ related.length }} related {{ related.length === 1 ? 'item' : 'items' }} that
                            {{ related.length === 1 ? 'is' : 'are' }} behind it
                        </Label>
                    </div>
                    <ul class="max-h-40 list-inside list-disc overflow-y-auto rounded-md border p-2 text-muted-foreground">
                        <li v-for="r in related" :key="`${r.type}-${r.id}`">
                            {{ r.type_label }}: {{ r.name }} <span class="text-xs">({{ labels[r.release_status] }})</span>
                        </li>
                    </ul>
                    <p class="text-xs text-muted-foreground">Left out, they stay hidden or flagged on the public card.</p>
                </div>

                <div class="space-y-1.5">
                    <Label for="release-note">{{ isWithdraw ? 'Why (required)' : 'Note (optional)' }}</Label>
                    <Textarea id="release-note" v-model="note" rows="2" placeholder="Kept in the activity log." />
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                    <Button type="button" :disabled="busy" :variant="isWithdraw ? 'destructive' : 'default'" @click="confirmMove">Confirm</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
