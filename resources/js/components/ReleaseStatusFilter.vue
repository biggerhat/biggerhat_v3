<script setup lang="ts">
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import type { Table } from '@tanstack/vue-table';
import { ref, watch } from 'vue';

/** Filters an admin index table by the row's `release_status` column (see `releaseStatusColumn`). */
const props = defineProps<{ table: Table<any> }>();

const value = ref('all');
watch(value, (v) => props.table.getColumn('release_status')?.setFilterValue(v === 'all' ? undefined : v));
</script>

<template>
    <Select v-model="value">
        <SelectTrigger class="w-[150px]" aria-label="Release status">
            <SelectValue placeholder="Status" />
        </SelectTrigger>
        <SelectContent>
            <SelectItem value="all">Any status</SelectItem>
            <SelectItem value="beta">Beta</SelectItem>
            <SelectItem value="spoiler">Spoiler</SelectItem>
            <SelectItem value="released">Released</SelectItem>
        </SelectContent>
    </Select>
</template>
