<script setup lang="ts">
import { sortableHeader, releaseStatusColumn } from '@/lib/adminTable';
import ReleaseStatusFilter from '@/components/ReleaseStatusFilter.vue';
import AdminActions from '@/components/AdminActions.vue';
import PageBanner from '@/components/PageBanner.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { valueUpdater } from '@/lib/utils';
import { Head, router } from '@inertiajs/vue3';
import type { ColumnDef, ColumnFiltersState } from '@tanstack/vue-table';
import { h, ref } from 'vue';

import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

import { FlexRender, getCoreRowModel, getSortedRowModel, getFilteredRowModel, getPaginationRowModel, useVueTable } from '@tanstack/vue-table';
import { Ban, Check } from 'lucide-vue-next';

/** Rows come straight from the server payload; their fields are read by the column definitions below. */
type TableRow = Record<string, any>;

const columns: ColumnDef<TableRow>[] = [
    {
        accessorKey: 'id',
        header: sortableHeader('ID'),
        cell: ({ row }) => {
            return h('div', {}, row.getValue('id'));
        },
    },
    {
        accessorKey: 'display_name',
        header: sortableHeader('Miniature'),
        cell: ({ row }) => {
            return h('div', {}, row.getValue('display_name'));
        },
    },
    {
        accessorKey: 'character_name',
        header: sortableHeader('Character'),
        cell: ({ row }) => {
            return h('div', {}, row.getValue('character_name'));
        },
    },
    {
        accessorKey: 'front_image',
        header: sortableHeader('Front Image'),
        cell: ({ row }) => {
            return h('div', {}, row.getValue('front_image') ? h(Check) : h(Ban));
        },
    },
    {
        accessorKey: 'back_image',
        header: sortableHeader('Back Image'),
        cell: ({ row }) => {
            return h('div', {}, row.getValue('back_image') ? h(Check) : h(Ban));
        },
    },
    {
        accessorKey: 'version',
        header: sortableHeader('Version'),
        cell: ({ row }) => {
            return h('div', {}, row.getValue('version'));
        },
    },
    releaseStatusColumn(),
    {
        id: 'actions',
        enableHiding: false,
        header: () => h('div', { class: 'text-right' }, 'Actions'),
        cell: ({ row }) => {
            const miniature = row.original;

            return h(
                'div',
                { class: 'relative' },
                h(AdminActions, {
                    name: miniature.display_name,
                    editRoute: route('admin.miniatures.edit', miniature.id),
                    deleteRoute: route('admin.miniatures.delete', miniature.id),
                }),
            );
        },
    },
];

const props = defineProps<{
    miniatures: TableRow[];
}>();

const columnFilters = ref<ColumnFiltersState>([]);

const table = useVueTable({
    get data() {
        return props.miniatures;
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
    <Head title="Miniatures - Admin" />

    <PageBanner title="Miniatures" class="mb-2">
        <template #actions>
            <Button class="my-auto mr-2" @click="router.get(route('admin.miniatures.create'))"> Create New Miniature </Button>
        </template>
    </PageBanner>

    <div class="container mx-auto mt-6 h-full">
        <div class="flex items-center justify-between py-4">
            <Input
                class="max-w-sm"
                placeholder="Filter Miniatures"
                :model-value="table.getColumn('display_name')?.getFilterValue() as string"
                @update:model-value="table.getColumn('display_name')?.setFilterValue($event)"
            />
            <ReleaseStatusFilter :table="table" />
            <div>Total {{ props.miniatures.length }}</div>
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
