<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useToast } from 'vue-toastification';
import dayjs from 'dayjs';
import {
    AlertCircle, BellRing, CalendarClock, Check, CheckCircle2, ChevronLeft, ChevronRight,
    Circle, Clock3, Pencil, Plus, Search, Sparkles, TimerReset, Trash2,
} from 'lucide-vue-next';
import AppLayout from '../components/layout/AppLayout.vue';
import AppButton from '../components/ui/AppButton.vue';
import AppInput from '../components/ui/AppInput.vue';
import AppSelect from '../components/ui/AppSelect.vue';
import AppModal from '../components/ui/AppModal.vue';
import AppConfirmModal from '../components/ui/AppConfirmModal.vue';
import api from '../services/api';
import { date, relativeDays } from '../utils/date';
import { money } from '../utils/currency';

const toast = useToast();
const rows = ref([]);
const summary = ref({ total: 0, overdue: 0, today: 0, upcoming: 0, completed: 0 });
const meta = ref({});
const loading = ref(false);
const busy = ref('');
const modal = ref(false);
const editing = ref(null);
const pending = ref(null);
const errors = ref({});
const pageError = ref('');
const selectedIds = ref([]);
const activeView = ref('all');
const filters = reactive({ search: '', date_from: '', date_to: '', is_paid: '', page: 1 });
const form = ref({});

const frequencyOptions = [
    { label: 'Does not repeat', value: 'once' },
    { label: 'Every day', value: 'daily' },
    { label: 'Every week', value: 'weekly' },
    { label: 'Every month', value: 'monthly' },
    { label: 'Every year', value: 'yearly' },
];

const views = computed(() => [
    { id: 'all', label: 'All reminders', count: summary.value.total },
    { id: 'overdue', label: 'Overdue', count: summary.value.overdue },
    { id: 'today', label: 'Due today', count: summary.value.today },
    { id: 'upcoming', label: 'Upcoming', count: summary.value.upcoming },
    { id: 'completed', label: 'Completed', count: summary.value.completed },
]);

const visibleIds = computed(() => rows.value.map((row) => row.id));
const selectedRows = computed(() => rows.value.filter((row) => selectedIds.value.includes(row.id)));
const allVisibleSelected = computed(() => visibleIds.value.length > 0 && visibleIds.value.every((id) => selectedIds.value.includes(id)));
const firstItem = computed(() => ((meta.value.current_page ?? 1) - 1) * (meta.value.per_page ?? rows.value.length) + (rows.value.length ? 1 : 0));
const lastItem = computed(() => Math.min((meta.value.current_page ?? 1) * (meta.value.per_page ?? rows.value.length), meta.value.total ?? rows.value.length));

const resetForm = () => {
    editing.value = null;
    errors.value = {};
    form.value = {
        title: '',
        amount: '',
        due_date: dayjs().format('YYYY-MM-DD'),
        due_time: '',
        notify_before_days: 1,
        frequency: 'once',
        is_paid: false,
    };
};

const load = async () => {
    loading.value = true;
    pageError.value = '';
    selectedIds.value = [];

    try {
        const [list, totals] = await Promise.all([
            api.get('/reminders', { params: filters }),
            api.get('/reminders/summary', { params: { today: dayjs().format('YYYY-MM-DD') } }),
        ]);
        rows.value = list.data.data ?? list.data;
        meta.value = list.data.meta ?? {};
        summary.value = totals.data;
    } catch (error) {
        pageError.value = error.response?.data?.message ?? 'We could not load your reminders. Please try again.';
        toast.error(pageError.value);
    } finally {
        loading.value = false;
    }
};

const run = async (key, action) => {
    busy.value = key;
    try {
        return await action();
    } finally {
        busy.value = '';
    }
};

const applyFilters = () => {
    filters.page = 1;
    return run('apply', load);
};

const clearFilters = () => {
    filters.search = '';
    filters.date_from = '';
    filters.date_to = '';
    filters.is_paid = '';
    activeView.value = 'all';
    return applyFilters();
};

const selectView = (view) => {
    activeView.value = view;
    filters.page = 1;
    filters.date_from = '';
    filters.date_to = '';
    filters.is_paid = '';

    const today = dayjs().format('YYYY-MM-DD');
    if (view === 'overdue') {
        filters.date_to = dayjs().subtract(1, 'day').format('YYYY-MM-DD');
        filters.is_paid = 0;
    } else if (view === 'today') {
        filters.date_from = today;
        filters.date_to = today;
        filters.is_paid = 0;
    } else if (view === 'upcoming') {
        filters.date_from = dayjs().add(1, 'day').format('YYYY-MM-DD');
        filters.is_paid = 0;
    } else if (view === 'completed') {
        filters.is_paid = 1;
    }

    return run('view', load);
};

const changePage = (direction) => {
    filters.page += direction;
    return run(direction < 0 ? 'previous' : 'next', load);
};

const toggleSelectAll = () => {
    selectedIds.value = allVisibleSelected.value ? [] : [...visibleIds.value];
};

const openCreate = () => {
    resetForm();
    modal.value = true;
};

const openEdit = (row) => {
    editing.value = row;
    errors.value = {};
    form.value = {
        ...row,
        due_date: String(row.due_date).slice(0, 10),
        due_time: row.due_time ? String(row.due_time).slice(0, 5) : '',
        amount: row.amount ?? '',
        notify_before_days: row.notify_before_days ?? 0,
        frequency: row.frequency || 'once',
    };
    modal.value = true;
};

const validate = () => {
    const next = {};
    if (!form.value.title?.trim()) next.title = ['Add a short title so this is easy to find.'];
    if (!form.value.due_date) next.due_date = ['Choose a due date.'];
    errors.value = next;
    return !Object.keys(next).length;
};

const save = async () => {
    if (!validate()) return;

    await run('save', async () => {
        const payload = { ...form.value, title: form.value.title.trim() };
        try {
            if (editing.value) await api.put(`/reminders/${editing.value.id}`, payload);
            else await api.post('/reminders', payload);
            toast.success(editing.value ? 'Reminder updated' : 'Reminder created');
            modal.value = false;
            await load();
        } catch (error) {
            errors.value = error.response?.data?.errors ?? {};
            toast.error(error.response?.data?.message ?? 'Unable to save this reminder.');
        }
    });
};

const toggleStatus = async (row) => {
    await run(`status-${row.id}`, async () => {
        try {
            await api.put(`/reminders/${row.id}`, { is_paid: !row.is_paid });
            toast.success(row.is_paid ? 'Reminder moved back to pending' : 'Reminder completed');
            await load();
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Unable to update this reminder.');
        }
    });
};

const snoozeUntilTomorrow = async (row) => {
    await run(`snooze-${row.id}`, async () => {
        try {
            await api.put(`/reminders/${row.id}`, { due_date: dayjs().add(1, 'day').format('YYYY-MM-DD') });
            toast.success('Reminder snoozed until tomorrow');
            await load();
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Unable to snooze this reminder.');
        }
    });
};

const ask = (action, row = null) => {
    const targetRows = row ? [row] : selectedRows.value;
    if (!targetRows.length) {
        toast.error('Select at least one reminder first.');
        return;
    }
    pending.value = { action, rows: targetRows };
};

const confirmAction = async () => {
    if (!pending.value) return;

    await run('confirm', async () => {
        const { action, rows: targetRows } = pending.value;
        try {
            if (action === 'delete') {
                await Promise.all(targetRows.map((row) => api.delete(`/reminders/${row.id}`)));
            } else {
                const is_paid = action === 'complete';
                await Promise.all(targetRows.map((row) => api.put(`/reminders/${row.id}`, { is_paid })));
            }
            toast.success(action === 'delete' ? 'Reminder deleted' : 'Reminder status updated');
            pending.value = null;
            await load();
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Unable to update the selected reminders.');
        }
    });
};

const reminderState = (row) => {
    if (row.is_paid) return { label: 'Completed', style: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300' };

    const daysUntil = dayjs(row.due_date).startOf('day').diff(dayjs().startOf('day'), 'day');
    if (daysUntil < 0) {
        return { label: `${Math.abs(daysUntil)}d overdue`, style: 'bg-rose-50 text-rose-700 dark:bg-rose-400/10 dark:text-rose-300' };
    }
    if (daysUntil === 0) return { label: 'Due today', style: 'bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300' };
    if (daysUntil <= 3) return { label: `In ${daysUntil} day${daysUntil === 1 ? '' : 's'}`, style: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-400/10 dark:text-indigo-300' };
    return { label: 'Upcoming', style: 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' };
};

const frequencyLabel = (frequency) => frequencyOptions.find((option) => option.value === frequency)?.label ?? 'Does not repeat';
const canSnooze = (row) => !row.is_paid && dayjs(row.due_date).startOf('day').diff(dayjs().startOf('day'), 'day') <= 0;

onMounted(() => {
    resetForm();
    load();
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto max-w-7xl space-y-6 pb-8">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3">
                    <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-indigo-600 text-white shadow-lg shadow-indigo-600/20">
                        <BellRing :size="22" />
                    </div>
                    <div>
                        <p class="mb-1 text-xs font-bold uppercase tracking-[0.16em] text-indigo-600 dark:text-indigo-300">Stay ahead</p>
                        <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white sm:text-3xl">Reminders</h1>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Know what needs attention, and take care of it in a tap.</p>
                    </div>
                </div>
                <AppButton class="w-full sm:w-auto" @click="openCreate"><span class="inline-flex items-center gap-2"><Plus :size="17" /> New reminder</span></AppButton>
            </header>

            <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Reminder overview">
                <button class="rounded-2xl border p-4 text-left transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-700" :class="activeView === 'overdue' ? 'border-rose-300 bg-rose-50/80 dark:border-rose-500/50 dark:bg-rose-400/10' : 'border-slate-200 bg-white dark:bg-slate-800'" @click="selectView('overdue')">
                    <div class="flex items-center justify-between"><span class="text-sm font-medium text-slate-500 dark:text-slate-400">Needs attention</span><AlertCircle :size="18" class="text-rose-500" /></div>
                    <div class="mt-3 flex items-end justify-between"><strong class="text-3xl tracking-tight text-slate-900 dark:text-white">{{ summary.overdue }}</strong><span class="text-xs font-medium text-rose-600 dark:text-rose-300">overdue</span></div>
                </button>
                <button class="rounded-2xl border p-4 text-left transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-700" :class="activeView === 'today' ? 'border-amber-300 bg-amber-50/80 dark:border-amber-500/50 dark:bg-amber-400/10' : 'border-slate-200 bg-white dark:bg-slate-800'" @click="selectView('today')">
                    <div class="flex items-center justify-between"><span class="text-sm font-medium text-slate-500 dark:text-slate-400">On your plate</span><Clock3 :size="18" class="text-amber-500" /></div>
                    <div class="mt-3 flex items-end justify-between"><strong class="text-3xl tracking-tight text-slate-900 dark:text-white">{{ summary.today }}</strong><span class="text-xs font-medium text-amber-600 dark:text-amber-300">due today</span></div>
                </button>
                <button class="rounded-2xl border p-4 text-left transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-700" :class="activeView === 'upcoming' ? 'border-indigo-300 bg-indigo-50/80 dark:border-indigo-500/50 dark:bg-indigo-400/10' : 'border-slate-200 bg-white dark:bg-slate-800'" @click="selectView('upcoming')">
                    <div class="flex items-center justify-between"><span class="text-sm font-medium text-slate-500 dark:text-slate-400">Coming up</span><CalendarClock :size="18" class="text-indigo-500" /></div>
                    <div class="mt-3 flex items-end justify-between"><strong class="text-3xl tracking-tight text-slate-900 dark:text-white">{{ summary.upcoming }}</strong><span class="text-xs font-medium text-indigo-600 dark:text-indigo-300">still ahead</span></div>
                </button>
                <button class="rounded-2xl border p-4 text-left transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-700" :class="activeView === 'completed' ? 'border-emerald-300 bg-emerald-50/80 dark:border-emerald-500/50 dark:bg-emerald-400/10' : 'border-slate-200 bg-white dark:bg-slate-800'" @click="selectView('completed')">
                    <div class="flex items-center justify-between"><span class="text-sm font-medium text-slate-500 dark:text-slate-400">All caught up</span><CheckCircle2 :size="18" class="text-emerald-500" /></div>
                    <div class="mt-3 flex items-end justify-between"><strong class="text-3xl tracking-tight text-slate-900 dark:text-white">{{ summary.completed }}</strong><span class="text-xs font-medium text-emerald-600 dark:text-emerald-300">completed</span></div>
                </button>
            </section>

            <section v-if="summary.overdue > 0" class="flex items-start gap-3 rounded-2xl border border-rose-200 bg-rose-50 p-4 dark:border-rose-400/20 dark:bg-rose-400/10">
                <div class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-rose-100 text-rose-600 dark:bg-rose-400/15 dark:text-rose-300"><AlertCircle :size="18" /></div>
                <div class="min-w-0 flex-1">
                    <h2 class="font-semibold text-rose-900 dark:text-rose-100">A quick follow-up could clear your backlog</h2>
                    <p class="mt-1 text-sm text-rose-800/80 dark:text-rose-200/80">{{ summary.overdue }} reminder{{ summary.overdue === 1 ? '' : 's' }} past due. Review them, mark them done, or snooze what can wait.</p>
                </div>
                <button class="shrink-0 rounded-lg px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-100 dark:text-rose-200 dark:hover:bg-rose-400/10" @click="selectView('overdue')">Review</button>
            </section>
            <section v-else class="flex items-center gap-3 rounded-2xl border border-indigo-100 bg-indigo-50/70 p-4 dark:border-indigo-400/20 dark:bg-indigo-400/10">
                <Sparkles :size="19" class="shrink-0 text-indigo-600 dark:text-indigo-300" />
                <p class="text-sm text-indigo-900 dark:text-indigo-100">
                    <strong>{{ summary.today ? 'You have something due today.' : 'You’re all clear for today.' }}</strong>
                    <span class="ml-1 text-indigo-800/80 dark:text-indigo-200/80">{{ summary.upcoming ? `${summary.upcoming} item${summary.upcoming === 1 ? '' : 's'} coming up next.` : 'Add a reminder whenever you need a nudge.' }}</span>
                </p>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="border-b border-slate-100 px-4 pt-3 dark:border-slate-700 sm:px-6">
                    <nav class="-mb-px flex gap-5 overflow-x-auto" aria-label="Reminder views">
                        <button v-for="view in views" :key="view.id" class="flex shrink-0 items-center gap-2 border-b-2 px-1 py-4 text-sm font-semibold transition" :class="activeView === view.id ? 'border-indigo-600 text-indigo-700 dark:border-indigo-400 dark:text-indigo-300' : 'border-transparent text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'" @click="selectView(view.id)">
                            {{ view.label }}<span class="rounded-full px-2 py-0.5 text-xs" :class="activeView === view.id ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-400/15 dark:text-indigo-200' : 'bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-300'">{{ view.count }}</span>
                        </button>
                    </nav>
                </div>

                <div class="grid gap-3 border-b border-slate-100 p-4 dark:border-slate-700 sm:grid-cols-[minmax(220px,1fr)_auto] sm:items-end sm:px-6">
                    <label class="grid gap-1.5 text-sm font-medium text-slate-700 dark:text-slate-200">
                        <span class="sr-only">Search reminders</span>
                        <span class="relative">
                            <Search :size="17" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input v-model="filters.search" class="fw-input pl-10" type="search" placeholder="Search a reminder..." @keyup.enter="applyFilters">
                        </span>
                    </label>
                    <div class="grid grid-cols-2 gap-2 sm:flex sm:items-end">
                        <AppInput v-model="filters.date_from" label="From" type="date" />
                        <AppInput v-model="filters.date_to" label="To" type="date" />
                        <AppButton variant="secondary" class="col-span-2 sm:mb-0.5" :loading="busy === 'apply'" @click="applyFilters">Filter dates</AppButton>
                        <button class="col-span-2 px-3 py-2 text-sm font-medium text-slate-500 hover:text-indigo-600 sm:mb-0.5 sm:whitespace-nowrap" @click="clearFilters">Clear filters</button>
                    </div>
                </div>

                <div v-if="selectedIds.length && !loading" class="flex flex-wrap items-center justify-between gap-3 border-b border-indigo-100 bg-indigo-50/70 px-4 py-3 dark:border-indigo-400/20 dark:bg-indigo-400/10 sm:px-6">
                    <span class="text-sm font-semibold text-indigo-900 dark:text-indigo-100">{{ selectedIds.length }} selected</span>
                    <div class="flex flex-wrap gap-2">
                        <AppButton variant="secondary" @click="ask('complete')">Mark complete</AppButton>
                        <AppButton variant="secondary" @click="ask('pending')">Mark pending</AppButton>
                        <AppButton variant="secondary" @click="ask('delete')">Delete</AppButton>
                    </div>
                </div>

                <div v-if="pageError" class="m-4 flex items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-400/20 dark:bg-rose-400/10 dark:text-rose-200 sm:m-6">
                    <span>{{ pageError }}</span>
                    <button class="font-semibold underline" @click="load">Try again</button>
                </div>
                <div v-else-if="loading" class="grid place-items-center gap-3 px-4 py-16 text-center text-sm text-slate-500">
                    <span class="h-8 w-8 animate-spin rounded-full border-2 border-indigo-200 border-t-indigo-600"></span>
                    Loading your reminders...
                </div>
                <div v-else-if="!rows.length" class="px-6 py-16 text-center">
                    <div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-700 dark:text-slate-300"><BellRing :size="24" /></div>
                    <h2 class="mt-4 text-lg font-semibold text-slate-900 dark:text-white">{{ filters.search || filters.date_from || filters.date_to ? 'No reminders match these filters' : activeView === 'all' ? 'Nothing on your list yet' : `No ${views.find((view) => view.id === activeView)?.label.toLowerCase()} reminders` }}</h2>
                    <p class="mx-auto mt-1 max-w-md text-sm text-slate-500 dark:text-slate-400">{{ activeView === 'all' && !filters.search ? 'Add a bill, appointment, or money task so it’s easy to remember later.' : 'Try another view or clear your filters to see more reminders.' }}</p>
                    <AppButton v-if="activeView === 'all' && !filters.search" class="mt-5" @click="openCreate"><span class="inline-flex items-center gap-2"><Plus :size="16" /> Add your first reminder</span></AppButton>
                    <button v-else class="mt-4 text-sm font-semibold text-indigo-600 hover:text-indigo-700 dark:text-indigo-300" @click="clearFilters">Clear filters</button>
                </div>

                <div v-else>
                    <div class="flex items-center gap-3 border-b border-slate-100 bg-slate-50/70 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:border-slate-700 dark:bg-slate-900/30 dark:text-slate-400 sm:px-6">
                        <input type="checkbox" :checked="allVisibleSelected" aria-label="Select all reminders on this page" @change="toggleSelectAll">
                        <span>Your list</span>
                        <span class="ml-auto font-normal normal-case tracking-normal">{{ meta.total ?? rows.length }} total</span>
                    </div>
                    <article v-for="row in rows" :key="row.id" class="group flex flex-col gap-3 border-b border-slate-100 p-4 transition last:border-b-0 hover:bg-slate-50/70 dark:border-slate-700 dark:hover:bg-slate-700/20 sm:flex-row sm:items-center sm:gap-4 sm:px-6">
                        <input v-model="selectedIds" type="checkbox" :value="row.id" :aria-label="`Select ${row.title}`" class="shrink-0">
                        <button class="grid h-9 w-9 shrink-0 place-items-center rounded-full transition disabled:opacity-60" :class="row.is_paid ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300' : 'border-2 border-slate-300 text-transparent hover:border-indigo-500 hover:text-indigo-500 dark:border-slate-600 dark:hover:border-indigo-400 dark:hover:text-indigo-300'" :disabled="busy === `status-${row.id}`" :aria-label="row.is_paid ? `Reopen ${row.title}` : `Complete ${row.title}`" @click="toggleStatus(row)">
                            <Check v-if="row.is_paid" :size="17" />
                            <Circle v-else :size="17" />
                        </button>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="truncate font-semibold text-slate-900 dark:text-white" :class="{ 'text-slate-400 line-through dark:text-slate-500': row.is_paid }">{{ row.title }}</h3>
                                <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="reminderState(row).style">{{ reminderState(row).label }}</span>
                            </div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                                <span>{{ date(row.due_date) }}<template v-if="row.due_time"> · {{ String(row.due_time).slice(0, 5) }}</template></span>
                                <span>{{ relativeDays(row.due_date) }}</span>
                                <span v-if="row.frequency && row.frequency !== 'once'">{{ frequencyLabel(row.frequency) }}</span>
                                <span v-if="row.notify_before_days">{{ row.notify_before_days }}d lead time</span>
                            </div>
                        </div>
                        <div v-if="Number(row.amount) > 0" class="text-sm font-semibold text-slate-700 dark:text-slate-200 sm:min-w-28 sm:text-right">{{ money(row.amount) }}</div>
                        <div class="flex items-center gap-1 sm:ml-2">
                            <button v-if="canSnooze(row)" class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-50 disabled:opacity-50 dark:text-indigo-300 dark:hover:bg-indigo-400/10 sm:px-3" :disabled="busy === `snooze-${row.id}`" :aria-label="`Snooze ${row.title} until tomorrow`" title="Snooze until tomorrow" @click="snoozeUntilTomorrow(row)"><TimerReset :size="15" /><span class="hidden md:inline">Tomorrow</span></button>
                            <button class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700 sm:px-3" :aria-label="`Edit ${row.title}`" title="Edit reminder" @click="openEdit(row)"><Pencil :size="15" /><span class="hidden md:inline">Edit</span></button>
                            <button class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 dark:text-rose-300 dark:hover:bg-rose-400/10 sm:px-3" :aria-label="`Delete ${row.title}`" title="Delete reminder" @click="ask('delete', row)"><Trash2 :size="15" /><span class="hidden md:inline">Delete</span></button>
                        </div>
                    </article>
                    <footer class="flex flex-col gap-3 border-t border-slate-100 px-4 py-4 dark:border-slate-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Showing {{ firstItem }}–{{ lastItem }} of {{ meta.total ?? rows.length }}</p>
                        <div class="flex items-center justify-between gap-3 sm:justify-end">
                            <span class="text-xs text-slate-500 dark:text-slate-400">Page {{ meta.current_page ?? 1 }} of {{ meta.last_page ?? 1 }}</span>
                            <div class="flex gap-2">
                                <AppButton variant="secondary" :loading="busy === 'previous'" :disabled="(meta.current_page ?? 1) <= 1" aria-label="Previous page" @click="changePage(-1)"><ChevronLeft :size="17" /></AppButton>
                                <AppButton variant="secondary" :loading="busy === 'next'" :disabled="(meta.current_page ?? 1) >= (meta.last_page ?? 1)" aria-label="Next page" @click="changePage(1)"><ChevronRight :size="17" /></AppButton>
                            </div>
                        </div>
                    </footer>
                </div>
            </section>
        </div>

        <AppModal :open="modal" :title="editing ? 'Edit reminder' : 'Create a reminder'" @close="modal = false">
            <form class="grid gap-4" @submit.prevent="save">
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ editing ? 'Update the details so your list stays useful.' : 'Add the details you’ll want when it’s time to follow up.' }}</p>
                <AppInput v-model="form.title" label="What do you need to remember?" :error="errors.title?.[0] || errors.title" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <AppInput v-model="form.due_date" label="Due date" type="date" :error="errors.due_date?.[0] || errors.due_date" />
                    <AppInput v-model="form.due_time" label="Time (optional)" type="time" />
                </div>
                <AppSelect v-model="form.frequency" label="Repeat" :options="frequencyOptions" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <AppInput v-model="form.notify_before_days" label="Lead time (days)" type="number" />
                    <AppInput v-model="form.amount" label="Amount (optional)" type="number" />
                </div>
                <label class="flex items-center gap-2 rounded-xl bg-slate-50 p-3 text-sm font-medium text-slate-700 dark:bg-slate-700/50 dark:text-slate-200"><input v-model="form.is_paid" type="checkbox"> Mark as already completed</label>
                <div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                    <AppButton type="button" variant="secondary" @click="modal = false">Cancel</AppButton>
                    <AppButton :loading="busy === 'save'">{{ editing ? 'Save changes' : 'Create reminder' }}</AppButton>
                </div>
            </form>
        </AppModal>
        <AppConfirmModal
            :open="Boolean(pending)"
            :title="pending?.action === 'delete' ? 'Delete reminder?' : 'Change reminder status?'"
            :action-label="pending?.action === 'delete' ? 'Delete' : 'Confirm'"
            :message="pending?.action === 'delete' ? `Delete ${pending?.rows?.length ?? 1} reminder(s)? This cannot be undone.` : `Update ${pending?.rows?.length ?? 1} reminder(s)?`"
            :loading="busy === 'confirm'"
            @close="pending = null"
            @confirm="confirmAction"
        />
    </AppLayout>
</template>
