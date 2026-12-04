<script setup lang="ts">
import { humanize, sortableHeader, releaseStatusColumn } from '@/lib/adminTable';
import ReleaseStatusFilter from '@/components/ReleaseStatusFilter.vue';
import AdminActions from '@/components/AdminActions.vue';
import PageBanner from '@/components/PageBanner.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { valueUpdater } from '@/lib/utils';
import { Head, router } from '@inertiajs/vue3';
import type { ColumnDef, ColumnFiltersState } from '@tanstack/vue-table';
import { h, ref, watch } from 'vue';

import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

import { FlexRender, getCoreRowModel, getSortedRowModel, getFilteredRowModel, getPaginationRowModel, useVueTable } from '@tanstack/vue-table';

/** Rows come straight from the server payload; their fields are read by the column definitions below. */
type TableRow = Record<string, any>;

const columns: ColumnDef<TableRow>[] = [
    {
        accessorKey: 'display_name',
        header: sortableHeader('Character'),
        cell: ({ row }) => {
            return h('div', {}, row.getValue('display_name'));
        },
    },
    {
        accessorKey: 'faction',
        header: sortableHeader('Faction'),
        cell: ({ row }) => {
            return h('div', {}, humanize(row.getValue('faction')));
        },
    },
    {
        accessorKey: 'station',
        header: sortableHeader('Station'),
        cell: ({ row }) => {
            return h('div', {}, humanize(row.getValue('station')));
        },
    },
    {
        accessorKey: 'game_mode_type',
        header: sortableHeader('Game Mode'),
        cell: ({ row }) => {
            return h('div', { class: 'capitalize' }, row.getValue('game_mode_type') ?? 'standard');
        },
        filterFn: 'equalsString',
    },
    {
        accessorKey: 'cost',
        header: sortableHeader('Cost'),
        cell: ({ row }) => {
            return h('div', {}, row.getValue('cost') ?? '-');
        },
    },
    releaseStatusColumn(),
    {
        id: 'actions',
        enableHiding: false,
        header: () => h('div', { class: 'text-right' }, 'Actions'),
        cell: ({ row }) => {
            const character = row.original;

            return h(
                'div',
                { class: 'relative' },
                h(AdminActions, {
                    name: character.display_name,
                    editRoute: route('admin.characters.edit', character.slug),
                    deleteRoute: route('admin.characters.delete', character.slug),
                }),
            );
        },
    },
];

const props = defineProps<{
    characters: TableRow[];
}>();

const columnFilters = ref<ColumnFiltersState>([]);
const gameModeFilter = ref('all');

watch(gameModeFilter, (val) => {
    table.getColumn('game_mode_type')?.setFilterValue(val === 'all' ? undefined : val);
});

const table = useVueTable({
    get data() {
        return props.characters;
    },
    get columns() {
        return columns;
    },
    getCoreRowModel: getCoreRowModel(),
    getSortedRowModel: getSortedRowModel(),
    getPaginationRowModel: getPaginationRowModel(),
    initialState: { pagination: { pageSize: 50 } },
    onColumnFiltersChange: (updaterOrValue) => valueUpdater(updaterOrValue, columnFilters),
    getFilteredRowModel: getFilteredRowModel(),
    state: {
        get columnFilters() {
            return columnFilters.value;
        },
    },
});
</script>

<template>
    <Head title="Characters - Admin" />

    <PageBanner title="Characters" class="mb-2">
        <template #actions>
            <Button class="my-auto mr-2" @click="router.get(route('admin.characters.create'))"> Create New Character </Button>
        </template>
    </PageBanner>

    <div class="container mx-auto mt-6 h-full">
        <div class="flex items-center justify-between py-4">
            <div class="flex items-center gap-2">
                <Input
                    class="max-w-sm"
                    placeholder="Filter Characters"
                    :model-value="table.getColumn('display_name')?.getFilterValue() as string"
                    @update:model-value="table.getColumn('display_name')?.setFilterValue($event)"
                />
                <ReleaseStatusFilter :table="table" />
                <Select v-model="gameModeFilter">
                    <SelectTrigger class="w-[160px]">
                        <SelectValue placeholder="Game Mode" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All Modes</SelectItem>
                        <SelectItem value="standard">Standard</SelectItem>
                        <SelectItem value="campaign">Campaign</SelectItem>
                        <SelectItem value="cooperative">Cooperative</SelectItem>
                        <SelectItem value="custom">Custom</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div>Total {{ table.getFilteredRowModel().rows.length }}</div>
        </div>
        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow v-for="headerGroup in table.getHeaderGroups()" :key="headerGroup.id">
                        <TableHead v-for="header in headerGroup.headers" :key="header.id">
                            <FlexRender v-if="!header.isPlaceholder" :render="header.column.columnDef.header" :props="header.getContext()" />
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <template v-if="table.getRowModel().rows?.length">
                        <TableRow v-for="row in table.getRowModel().rows" :key="row.id" :data-state="row.getIsSelected() ? 'selected' : undefined">
                            <TableCell v-for="cell in row.getVisibleCells()" :key="cell.id">
                                <FlexRender :render="cell.column.columnDef.cell" :props="cell.getContext()" />
                            </TableCell>
                        </TableRow>
                    </template>
                    <template v-else>
                        <TableRow>
                            <TableCell :colspan="columns.length" class="h-24 text-center"> No results. </TableCell>
                        </TableRow>
                    </template>
                </TableBody>
            </Table>
        </div>
        <div class="flex items-center justify-end space-x-2 py-4">
            <Button variant="outline" size="sm" :disabled="!table.getCanPreviousPage()" @click="table.previousPage()"> Previous </Button>
            <Button variant="outline" size="sm" :disabled="!table.getCanNextPage()" @click="table.nextPage()"> Next </Button>
        </div>
    </div>
</template>
