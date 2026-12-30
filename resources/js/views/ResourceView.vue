<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useToast } from 'vue-toastification';
import { Plus } from 'lucide-vue-next';
import AppLayout from '../components/layout/AppLayout.vue';
import AppCard from '../components/ui/AppCard.vue';
import AppButton from '../components/ui/AppButton.vue';
import AppInput from '../components/ui/AppInput.vue';
import AppSelect from '../components/ui/AppSelect.vue';
import AppModal from '../components/ui/AppModal.vue';
import AppTable from '../components/ui/AppTable.vue';
import AppBadge from '../components/ui/AppBadge.vue';
import AppConfirmModal from '../components/ui/AppConfirmModal.vue';
import ExpenseFormSheet from '../components/ui/ExpenseFormSheet.vue';
import api from '../services/api';
import { money } from '../utils/currency';
import { date } from '../utils/date';

const props = defineProps({ slug: String });
const toast = useToast();
const mode = ref(['categories', 'income-categories'].includes(props.slug) ? 'categories' : 'entries');
const rows = ref([]);
const categories = ref([]);
const summary = ref(null);
const meta = ref({});
const loading = ref(false);
const busy = ref('');
const modal = ref(false);
const editing = ref(null);
const pending = ref(null);
const errors = ref({});
const filters = reactive({ search: '', category_id: '', source_id: '', date_from: '', date_to: '', is_blocked: '', month: new Date().toISOString().slice(0, 7), page: 1 });
const form = ref({});
const selectedIds = ref([]);

// Expense entry gets its own mobile-first sheet with category suggestions.
const expenseSheetOpen = ref(false);
const expenseEditing = ref(null);
const expenseErrors = ref({});
const expenseOptions = ref({ suggestions: [], categories: [], defaults: {}, payment_methods: [] });

const isIncome = computed(() => props.slug === 'income' || props.slug === 'income-categories');
const isExpense = computed(() => props.slug === 'expenses' || props.slug === 'categories');
const categoryEndpoint = computed(() => isIncome.value ? '/income-sources' : '/expense-categories');
const entryEndpoint = computed(() => isIncome.value ? '/income' : '/expenses');
const title = computed(() => isIncome.value ? 'Income' : 'Expense');
const activeCategories = computed(() => categories.value.filter((item) => !item.is_blocked));
const categoryOptions = computed(() => [{ label: 'All categories', value: '' }, ...categories.value.map((item) => ({ label: item.name, value: item.id }))]);
const activeCategoryOptions = computed(() => activeCategories.value.map((item) => ({ label: item.name, value: item.id })));
const statusOptions = [{ label: 'All statuses', value: '' }, { label: 'Active', value: 0 }, { label: 'Blocked', value: 1 }];
const currentEndpoint = computed(() => mode.value === 'categories' ? categoryEndpoint.value : entryEndpoint.value);
const visibleIds = computed(() => rows.value.map((row) => row.id));
const selectedRows = computed(() => rows.value.filter((row) => selectedIds.value.includes(row.id)));
const allVisibleSelected = computed(() => visibleIds.value.length > 0 && visibleIds.value.every((id) => selectedIds.value.includes(id)));

const resetForm = () => {
    errors.value = {};
    editing.value = null;
    if (mode.value === 'categories') form.value = { name: '', type: isIncome.value ? 'active' : undefined, color: '#2563EB' };
    else form.value = { amount: '', [isIncome.value ? 'source_id' : 'category_id']: '', [isIncome.value ? 'received_date' : 'expense_date']: new Date().toISOString().slice(0, 10), description: '', is_blocked: false };
};

const loadCategories = async () => {
    const { data } = await api.get(categoryEndpoint.value, { params: { per_page: 100, search: filters.search, is_blocked: filters.is_blocked } });
    categories.value = data.data ?? data;
};

/** Category suggestions + smart defaults for the quick-entry sheet. */
const loadExpenseOptions = async () => {
    const { data } = await api.get('/expenses/form-options');
    expenseOptions.value = data;
};

const load = async () => {
    loading.value = true;
    selectedIds.value = [];
    try {
        await loadCategories();
        if (mode.value === 'categories') {
            rows.value = categories.value;
            meta.value = {};
        } else {
            const params = { search: filters.search, date_from: filters.date_from, date_to: filters.date_to, is_blocked: filters.is_blocked, page: filters.page };
            params[isIncome.value ? 'source_id' : 'category_id'] = filters.category_id || filters.source_id;
            const [list, extra] = await Promise.all([
                api.get(entryEndpoint.value, { params }),
                isIncome.value ? api.get('/income/summary', { params }) : Promise.resolve(null),
            ]);
            rows.value = list.data.data ?? list.data;
            meta.value = list.data.meta ?? {};
            summary.value = extra?.data ?? null;
        }
    } catch (error) {
        toast.error(error.response?.data?.message ?? 'Unable to load entries. Please try again.');
    } finally {
        loading.value = false;
    }
};

const runWithProgress = async (key, action) => {
    busy.value = key;
    try {
        return await action();
    } finally {
        busy.value = '';
    }
};

// ------------------------------------------------------- expense quick entry

const openExpenseSheet = (row = null) => {
    expenseErrors.value = {};
    expenseEditing.value = row;
    expenseSheetOpen.value = true;
};

const closeExpenseSheet = () => {
    expenseSheetOpen.value = false;
    expenseEditing.value = null;
    expenseErrors.value = {};
};

const saveExpense = async (payload) => {
    await runWithProgress('expense-save', async () => {
        const { category_name, ...body } = payload;

        try {
            if (expenseEditing.value) {
                await api.put(`/expenses/${expenseEditing.value.id}`, body);
                toast.success('Expense updated');
            } else {
                await api.post('/expenses', body);
                toast.success(`${category_name ?? 'Expense'} · ${money(body.amount)} added`);
            }

            closeExpenseSheet();
            // Refresh suggestions so the sheet learns from what was just logged.
            await Promise.all([load(), loadExpenseOptions()]);
        } catch (error) {
            expenseErrors.value = error.response?.data?.errors ?? {};
            toast.error(error.response?.data?.message ?? 'Unable to save the expense');
        }
    });
};

const toggleSelectAll = () => {
    selectedIds.value = allVisibleSelected.value ? [] : [...visibleIds.value];
};

const validate = () => {
    const next = {};
    if (mode.value === 'categories' && !form.value.name) next.name = 'Name is required.';
    if (mode.value === 'entries') {
        if (!form.value.amount || Number(form.value.amount) <= 0) next.amount = 'Amount must be greater than zero.';
        if (!form.value[isIncome.value ? 'source_id' : 'category_id']) next.category_id = 'Category is required.';
        if (isIncome.value && !form.value.received_date) next.received_date = 'Date is required.';
        if (isExpense.value && !form.value.expense_date) next.expense_date = 'Date is required.';
    }
    errors.value = next;
    return !Object.keys(next).length;
};

const openCreate = () => {
    // Expenses use the dedicated mobile-first sheet with category suggestions.
    if (isExpense.value && mode.value === 'entries') {
        openExpenseSheet(null);
        return;
    }
    resetForm();
    modal.value = true;
};

const openEdit = (row) => {
    if (isExpense.value && mode.value === 'entries') {
        openExpenseSheet(row);
        return;
    }
    editing.value = row;
    errors.value = {};
    form.value = { ...row, source_id: row.source_id ?? row.source?.id, category_id: row.category_id ?? row.category?.id };
    modal.value = true;
};

const save = async () => {
    if (!validate()) return;
    await runWithProgress('save', async () => {
        const endpoint = mode.value === 'categories' ? categoryEndpoint.value : entryEndpoint.value;
        const payload = { ...form.value };
        try {
            if (editing.value) await api.put(`${endpoint}/${editing.value.id}`, payload);
            else await api.post(endpoint, payload);
            toast.success(`${title.value} saved`);
            modal.value = false;
            await load();
        } catch (error) {
            errors.value = error.response?.data?.errors ?? {};
            toast.error(error.response?.data?.message ?? 'Unable to save');
        }
    });
};

const ask = (action, row = null) => {
    const rowsForAction = row ? [row] : selectedRows.value;
    if (!rowsForAction.length) {
        toast.error('Select at least one row first');
        return;
    }
    pending.value = { action, rows: rowsForAction, row };
};
const confirmAction = async () => {
    await runWithProgress('confirm', async () => {
        const { action, rows: targetRows } = pending.value;
        const endpoint = currentEndpoint.value;

        if (action === 'delete') {
            await Promise.all(targetRows.map((row) => api.delete(`${endpoint}/${row.id}`)));
        }

        if (action === 'toggle') {
            await Promise.all(targetRows.map((row) => api.put(`${endpoint}/${row.id}`, { is_blocked: !row.is_blocked })));
        }

        if (action === 'block') {
            await Promise.all(targetRows.map((row) => api.put(`${endpoint}/${row.id}`, { is_blocked: true })));
        }

        if (action === 'unblock') {
            await Promise.all(targetRows.map((row) => api.put(`${endpoint}/${row.id}`, { is_blocked: false })));
        }

        toast.success(action === 'delete' ? 'Deleted' : 'Status updated');
        pending.value = null;
        selectedIds.value = [];
        await load();
    });
};

const applyFilters = () => {
    filters.page = 1;
    return runWithProgress('apply', load);
};

const changePage = (direction) => {
    filters.page += direction;
    return runWithProgress(direction < 0 ? 'previous' : 'next', load);
};

const needsExpenseOptions = computed(() => props.slug === 'expenses');

const bootstrap = async () => {
    resetForm();
    await load();
    if (needsExpenseOptions.value) await loadExpenseOptions();
};

watch(() => props.slug, async () => {
    mode.value = ['categories', 'income-categories'].includes(props.slug) ? 'categories' : 'entries';
    filters.page = 1;
    selectedIds.value = [];
    expenseSheetOpen.value = false;
    await bootstrap();
});

watch(mode, async () => {
    filters.page = 1;
    selectedIds.value = [];
    resetForm();
    await load();
    if (needsExpenseOptions.value && mode.value === 'entries') await loadExpenseOptions();
});

onMounted(bootstrap);
</script>

<template>
    <AppLayout>
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">{{ title }}</h1>
                <p class="text-sm text-slate-500">Manage {{ title.toLowerCase() }} entries and categories.</p>
            </div>
            <div class="flex w-full flex-wrap gap-2 sm:w-auto">
                <AppButton class="flex-1 text-xs sm:flex-none sm:text-sm" :variant="mode === 'entries' ? 'primary' : 'secondary'" @click="mode = 'entries'">Entries</AppButton>
                <AppButton class="flex-1 text-xs sm:flex-none sm:text-sm" :variant="mode === 'categories' ? 'primary' : 'secondary'" @click="mode = 'categories'">Categories</AppButton>
                <AppButton class="text-xs sm:text-sm" :class="isExpense && mode === 'entries' ? 'hidden lg:inline-flex' : 'w-full sm:w-auto'" @click="openCreate">
                    {{ isExpense && mode === 'entries' ? 'Add expense' : `Add ${mode === 'categories' ? 'Category' : title}` }}
                </AppButton>
            </div>
        </div>

        <AppCard class="mb-6">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <AppInput v-model="filters.search" label="Search" />
                <AppSelect v-if="mode === 'entries'" v-model="filters.category_id" :label="isIncome ? 'Source' : 'Category'" :options="categoryOptions" />
                <AppInput v-if="mode === 'entries'" v-model="filters.date_from" label="From" type="date" />
                <AppInput v-if="mode === 'entries'" v-model="filters.date_to" label="To" type="date" />
                <AppSelect v-model="filters.is_blocked" label="Status" :options="statusOptions" />
                <AppButton variant="secondary" class="w-full self-end text-xs sm:w-auto sm:text-sm" :loading="busy === 'apply'" @click="applyFilters">Apply filters</AppButton>
            </div>
        </AppCard>

        <div v-if="isIncome && mode === 'entries' && summary" class="mb-6 grid gap-6 md:grid-cols-2">
            <AppCard><p class="text-sm text-slate-500">Total income for period</p><p class="mt-2 font-mono text-2xl font-semibold">{{ money(summary.total) }}</p></AppCard>
            <AppCard><p class="mb-3 text-sm text-slate-500">Breakdown by category</p><div v-for="row in summary.by_category" :key="row.category" class="flex justify-between py-1"><span>{{ row.category }}</span><strong>{{ money(row.total) }}</strong></div></AppCard>
        </div>

        <AppCard>
            <div v-if="loading" class="py-10 text-center text-sm text-slate-500" role="status" aria-live="polite">Loading {{ mode === 'categories' ? 'categories' : 'entries' }}...</div>
            <div v-if="!loading && selectedIds.length" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-800">
                <span class="text-sm font-medium text-slate-700 dark:text-slate-200">{{ selectedIds.length }} selected</span>
                <div class="flex flex-wrap gap-2">
                    <AppButton variant="secondary" class="text-xs sm:text-sm" @click="ask('block')">Block</AppButton>
                    <AppButton variant="secondary" class="text-xs sm:text-sm" @click="ask('unblock')">Unblock</AppButton>
                    <AppButton variant="secondary" class="text-xs sm:text-sm" @click="ask('delete')">Delete</AppButton>
                </div>
            </div>
            <div v-if="!loading && !rows.length" class="py-12 text-center">
                <p class="font-medium text-slate-800 dark:text-slate-100">
                    No {{ mode === 'categories' ? 'categories' : `${title.toLowerCase()} entries` }} found
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ filters.search ? 'Try a different search or clear your filters.' : `Add your first ${mode === 'categories' ? 'category' : title.toLowerCase()} to get started.` }}
                </p>
                <AppButton v-if="!filters.search" class="mt-4" @click="openCreate">
                    {{ mode === 'categories' ? 'Add category' : `Add ${title.toLowerCase()}` }}
                </AppButton>
            </div>

            <ul v-if="!loading && mode === 'categories' && rows.length" class="grid gap-3" :class="isExpense ? 'xl:hidden' : 'lg:hidden'">
                <li v-for="row in rows" :key="row.id" class="rounded-2xl border border-slate-200 p-4 dark:border-slate-700">
                    <div class="flex items-center gap-3">
                        <span
                            class="grid h-10 w-10 shrink-0 place-items-center rounded-xl text-sm font-bold text-white"
                            :style="{ backgroundColor: row.color || '#6366F1' }"
                        >
                            {{ (row.name || '?').charAt(0).toUpperCase() }}
                        </span>
                        <button type="button" class="min-w-0 flex-1 break-words text-left text-sm font-semibold" @click="openEdit(row)">
                            {{ row.name }}
                        </button>
                        <input
                            v-model="selectedIds"
                            class="h-4 w-4 rounded border-slate-300 text-indigo-600"
                            type="checkbox"
                            :value="row.id"
                            :aria-label="`Select ${row.name}`"
                        >
                    </div>
                    <div class="mt-3 space-y-2">
                        <AppBadge>{{ row.is_blocked ? 'Blocked' : 'Active' }}</AppBadge>
                        <div class="grid grid-cols-3 gap-1.5">
                            <button type="button" class="min-h-10 rounded-lg border border-slate-200 px-1 py-2 text-[11px] font-semibold text-indigo-600 transition hover:bg-indigo-50 sm:text-xs dark:border-slate-700 dark:text-indigo-300 dark:hover:bg-indigo-500/10" :aria-label="`Edit ${row.name}`" @click="openEdit(row)">Edit</button>
                            <button type="button" class="min-h-10 rounded-lg border border-slate-200 px-1 py-2 text-[11px] font-semibold text-amber-600 transition hover:bg-amber-50 sm:text-xs dark:border-slate-700 dark:text-amber-300 dark:hover:bg-amber-500/10" :aria-label="`${row.is_blocked ? 'Unblock' : 'Block'} ${row.name}`" @click="ask('toggle', row)">{{ row.is_blocked ? 'Unblock' : 'Block' }}</button>
                            <button type="button" class="min-h-10 rounded-lg border border-slate-200 px-1 py-2 text-[11px] font-semibold text-red-600 transition hover:bg-red-50 sm:text-xs dark:border-slate-700 dark:text-red-300 dark:hover:bg-red-500/10" :aria-label="`Delete ${row.name}`" @click="ask('delete', row)">Delete</button>
                        </div>
                    </div>
                </li>
            </ul>

            <!-- Compact layouts use cards; wide screens use tables below. -->
            <ul v-if="!loading && mode === 'entries' && rows.length" class="grid gap-3" :class="isExpense ? 'xl:hidden' : 'lg:hidden'">
                <li v-for="row in rows" :key="row.id" class="rounded-2xl border border-slate-200 p-3 dark:border-slate-700">
                    <div class="flex items-start gap-3">
                        <span
                            v-if="!isIncome"
                            class="grid h-10 w-10 shrink-0 place-items-center rounded-xl text-xs font-bold text-white"
                            :style="{ backgroundColor: row.category?.color || '#6366F1' }"
                        >
                            {{ (row.category?.name || '?').charAt(0).toUpperCase() }}
                        </span>
                        <span v-else class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-emerald-50 text-xs font-bold text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400">
                            {{ (row.source?.name || '?').charAt(0).toUpperCase() }}
                        </span>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="break-words text-xs font-semibold sm:text-sm">{{ row.category?.name || row.source?.name || 'Uncategorised' }}</p>
                                    <p class="break-words text-[11px] text-slate-500 sm:text-xs">
                                        {{ date(row.expense_date || row.received_date) }}<template v-if="row.description"> · {{ row.description }}</template>
                                    </p>
                                </div>
                                <input
                                    v-model="selectedIds"
                                    class="mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 text-indigo-600"
                                    type="checkbox"
                                    :value="row.id"
                                    :aria-label="`Select ${row.description || row.category?.name || row.source?.name || 'entry'}`"
                                >
                            </div>
                            <div class="mt-2 flex items-center justify-end gap-2">
                                <p class="font-mono text-xs font-semibold sm:text-sm" :class="isIncome ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-slate-100'">{{ money(row.amount) }}</p>
                                <p v-if="row.is_blocked" class="text-[11px] font-medium text-amber-600 dark:text-amber-400">Blocked</p>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 grid grid-cols-3 gap-2 border-t border-slate-100 pt-3 dark:border-slate-700">
                        <button type="button" class="min-h-11 rounded-lg px-2 text-xs font-semibold text-indigo-600 transition hover:bg-indigo-50 dark:hover:bg-indigo-500/10" :aria-label="`Edit ${isIncome ? 'income' : 'expense'}`" @click="openEdit(row)">Edit</button>
                        <button type="button" class="min-h-11 rounded-lg px-2 text-xs font-semibold text-amber-600 transition hover:bg-amber-50 dark:hover:bg-amber-500/10" @click="ask('toggle', row)">{{ row.is_blocked ? 'Unblock' : 'Block' }}</button>
                        <button type="button" class="min-h-11 rounded-lg px-2 text-xs font-semibold text-red-600 transition hover:bg-red-50 dark:hover:bg-red-500/10" :aria-label="`Delete ${isIncome ? 'income' : 'expense'}`" @click="ask('delete', row)">Delete</button>
                    </div>
                </li>
            </ul>

            <AppTable v-if="!loading && mode === 'categories'" :class="isExpense ? 'hidden xl:block' : 'hidden lg:block'">
                <template #head>
                    <tr>
                        <th class="w-12 px-4 py-3">
                            <input class="h-4 w-4 rounded border-slate-300 text-indigo-600" type="checkbox" :checked="allVisibleSelected" @change="toggleSelectAll">
                        </th>
                        <th class="px-4 py-3">{{ mode === 'categories' ? 'Name' : 'Category' }}</th>
                        <th v-if="mode === 'entries'" class="px-4 py-3">Amount</th>
                        <th v-if="mode === 'entries'" class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </template>
                <tr v-for="row in rows" :key="row.id" class="hover:bg-slate-50 dark:hover:bg-slate-700/50">
                    <td class="px-4 py-3">
                        <input v-model="selectedIds" class="h-4 w-4 rounded border-slate-300 text-indigo-600" type="checkbox" :value="row.id">
                    </td>
                    <td class="px-4 py-3">{{ mode === 'categories' ? row.name : row.source?.name || row.category?.name }}</td>
                    <td v-if="mode === 'entries'" class="px-4 py-3 font-mono font-semibold">{{ money(row.amount) }}</td>
                    <td v-if="mode === 'entries'" class="px-4 py-3">{{ date(row.received_date || row.expense_date || row.start_date) }}</td>
                    <td class="px-4 py-3"><AppBadge>{{ row.is_blocked ? 'Blocked' : 'Active' }}</AppBadge></td>
                    <td class="px-4 py-3"><div class="flex flex-wrap gap-3"><button class="text-indigo-600" @click="openEdit(row)">Edit</button><button class="text-amber-600" @click="ask('toggle', row)">{{ row.is_blocked ? 'Unblock' : 'Block' }}</button><button class="text-red-500" @click="ask('delete', row)">Delete</button></div></td>
                </tr>
            </AppTable>

            <!-- Desktop table for expenses (the mobile list above replaces it) -->
            <AppTable v-if="!loading && mode === 'entries' && isExpense && rows.length" class="hidden xl:block" table-class="table-fixed">
                <template #head>
                    <tr>
                        <th class="w-12 px-3 py-3">
                            <input class="h-4 w-4 rounded border-slate-300 text-indigo-600" type="checkbox" :checked="allVisibleSelected" @change="toggleSelectAll">
                        </th>
                        <th class="w-40 px-3 py-3">Category</th>
                        <th class="px-3 py-3">Note</th>
                        <th class="w-36 px-3 py-3">Amount</th>
                        <th class="w-36 px-3 py-3">Date</th>
                        <th class="w-28 px-3 py-3">Method</th>
                        <th class="w-52 px-3 py-3">Actions</th>
                    </tr>
                </template>
                <tr v-for="row in rows" :key="row.id" class="hover:bg-slate-50 dark:hover:bg-slate-700/50">
                    <td class="px-3 py-3">
                        <input v-model="selectedIds" class="h-4 w-4 rounded border-slate-300 text-indigo-600" type="checkbox" :value="row.id">
                    </td>
                    <td class="px-3 py-3">
                        <span class="flex min-w-0 items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: row.category?.color || '#6366F1' }" />
                            <span class="min-w-0 break-words">{{ row.category?.name || 'Uncategorised' }}</span>
                        </span>
                    </td>
                    <td class="break-words px-3 py-3 text-slate-500">{{ row.description || '—' }}</td>
                    <td class="whitespace-nowrap px-3 py-3 font-mono font-semibold">{{ money(row.amount) }}</td>
                    <td class="whitespace-nowrap px-3 py-3">{{ date(row.expense_date) }}</td>
                    <td class="break-words px-3 py-3 capitalize text-slate-500">{{ row.payment_method || 'cash' }}<span v-if="row.is_blocked" class="ml-2 text-amber-600">blocked</span></td>
                    <td class="px-3 py-3"><div class="flex flex-wrap gap-x-2 gap-y-1"><button class="text-indigo-600" @click="openEdit(row)">Edit</button><button class="text-amber-600" @click="ask('toggle', row)">{{ row.is_blocked ? 'Unblock' : 'Block' }}</button><button class="text-red-500" @click="ask('delete', row)">Delete</button></div></td>
                </tr>
            </AppTable>

            <AppTable v-if="!loading && mode === 'entries' && isIncome && rows.length" class="hidden lg:block">
                <template #head>
                    <tr>
                        <th class="w-12 px-4 py-3">
                            <input class="h-4 w-4 rounded border-slate-300 text-indigo-600" type="checkbox" :checked="allVisibleSelected" @change="toggleSelectAll">
                        </th>
                        <th class="px-4 py-3">Source</th>
                        <th class="px-4 py-3">Note</th>
                        <th class="px-4 py-3">Date received</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </template>
                <tr v-for="row in rows" :key="row.id" class="hover:bg-slate-50 dark:hover:bg-slate-700/50">
                    <td class="px-4 py-3">
                        <input v-model="selectedIds" class="h-4 w-4 rounded border-slate-300 text-indigo-600" type="checkbox" :value="row.id">
                    </td>
                    <td class="px-4 py-3">{{ row.source?.name || 'Uncategorised' }}</td>
                    <td class="px-4 py-3 text-slate-500">{{ row.description || '—' }}</td>
                    <td class="px-4 py-3">{{ date(row.received_date) }}</td>
                    <td class="px-4 py-3 font-mono font-semibold">{{ money(row.amount) }}</td>
                    <td class="px-4 py-3"><AppBadge>{{ row.is_blocked ? 'Blocked' : 'Active' }}</AppBadge></td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap gap-3">
                            <button class="text-indigo-600" @click="openEdit(row)">Edit</button>
                            <button class="text-amber-600" @click="ask('toggle', row)">{{ row.is_blocked ? 'Unblock' : 'Block' }}</button>
                            <button class="text-red-500" @click="ask('delete', row)">Delete</button>
                        </div>
                    </td>
                </tr>
            </AppTable>

            <div v-if="mode === 'entries' && (meta.last_page ?? 1) > 1" class="mt-4 flex flex-col gap-3 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between">
                <span>Page {{ meta.current_page ?? 1 }} of {{ meta.last_page ?? 1 }}</span>
                <div class="flex gap-2">
                    <AppButton variant="secondary" :loading="busy === 'previous'" :disabled="(meta.current_page ?? 1) <= 1" @click="changePage(-1)">Previous</AppButton>
                    <AppButton variant="secondary" :loading="busy === 'next'" :disabled="(meta.current_page ?? 1) >= (meta.last_page ?? 1)" @click="changePage(1)">Next</AppButton>
                </div>
            </div>
        </AppCard>

        <AppModal :open="modal" :title="`${editing ? 'Edit' : 'Add'} ${mode === 'categories' ? 'Category' : title}`" @close="modal = false">
            <form class="grid gap-4" @submit.prevent="save">
                <template v-if="mode === 'categories'">
                    <AppInput v-model="form.name" label="Name" :error="errors.name?.[0] || errors.name" />
                    <AppSelect v-if="isIncome" v-model="form.type" label="Type" :options="[{ label: 'Active', value: 'active' }, { label: 'Passive', value: 'passive' }]" />
                    <AppInput v-if="isExpense" v-model="form.color" label="Color" type="color" />
                </template>
                <template v-else-if="isIncome">
                    <AppInput v-model="form.amount" label="Amount" type="number" :error="errors.amount?.[0] || errors.amount" />
                    <AppSelect v-model="form.source_id" label="Category" :options="activeCategoryOptions" :error="errors.source_id?.[0] || errors.category_id?.[0]" />
                    <AppInput v-model="form.received_date" label="Date" type="date" :error="errors.received_date?.[0] || errors.received_date" />
                    <AppInput v-model="form.description" label="Note" />
                </template>
                <AppButton :loading="busy === 'save'">Save</AppButton>
            </form>
        </AppModal>
        <AppConfirmModal
            :open="Boolean(pending)"
            :title="pending?.action === 'delete' ? 'Confirm delete' : 'Confirm status change'"
            :action-label="pending?.action === 'delete' ? 'Delete' : (pending?.action === 'unblock' || pending?.row?.is_blocked ? 'Unblock' : 'Block')"
            :message="pending?.action === 'delete' ? `This will permanently delete ${pending?.rows?.length ?? 1} selected item(s).` : `This will update ${pending?.rows?.length ?? 1} selected item(s).`"
            :loading="busy === 'confirm'"
            @close="pending = null"
            @confirm="confirmAction"
        />

        <!-- Thumb-reachable quick entry on phones -->
        <button
            v-if="isExpense && mode === 'entries'"
            type="button"
            class="fixed bottom-20 right-4 z-40 grid h-14 w-14 place-items-center rounded-2xl bg-indigo-600 text-white shadow-xl shadow-indigo-600/30 transition active:scale-95 lg:hidden"
            aria-label="Add expense"
            @click="openExpenseSheet(null)"
        >
            <Plus class="h-7 w-7" />
        </button>

        <ExpenseFormSheet
            v-if="isExpense && mode === 'entries'"
            :open="expenseSheetOpen"
            :options="expenseOptions"
            :editing="expenseEditing"
            :loading="busy === 'expense-save'"
            :errors="expenseErrors"
            @close="closeExpenseSheet"
            @saved="saveExpense"
        />
    </AppLayout>
</template>
