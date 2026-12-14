<script setup>
import { reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    CheckCircle2,
    Loader2,
    RefreshCw,
} from '@lucide/vue';
import StudioLayout from '../../Layouts/StudioLayout.vue';

const props = defineProps({
    errors: {
        type: Object,
        default: () => ({}),
    },
    report: {
        type: Object,
        required: true,
    },
});

const filters = reactive({
    start_date: props.report.filters.start_date,
    end_date: props.report.filters.end_date,
});

const loading = ref(false);
const reconciling = ref(false);

function applyRange(reconcile = false) {
    loading.value = !reconcile;
    reconciling.value = reconcile;

    router.get(
        '/admin/reports',
        {
            start_date: filters.start_date,
            end_date: filters.end_date,
            reconcile: reconcile ? 1 : 0,
        },
        {
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                loading.value = false;
                reconciling.value = false;
            },
        },
    );
}

function setPresetDays(days) {
    const end = new Date();
    const start = new Date(Date.UTC(end.getUTCFullYear(), end.getUTCMonth(), end.getUTCDate() - (days - 1)));
    filters.start_date = start.toISOString().slice(0, 10);
    filters.end_date = end.toISOString().slice(0, 10);
    applyRange(false);
}
</script>

<template>
    <StudioLayout>
        <Head title="Admin Report" />
        <div class="space-y-6">
            <!-- Header & Controls -->
            <div class="flex flex-wrap items-end justify-between gap-4 border-b border-zinc-800/80 pb-5">
                <div>
                    <h1 class="text-lg font-semibold tracking-tight text-zinc-100">Operator Profit & Usage Report</h1>
                    <p class="mt-0.5 text-xs text-zinc-400">
                        Successful generations by completion date, {{ report.filters.start_date }} to {{ report.filters.end_date }} UTC.
                    </p>
                </div>

                <div class="flex w-full flex-wrap items-end gap-3 sm:w-auto">
                    <div class="flex w-full items-center gap-1 rounded-lg border border-zinc-800 bg-zinc-900/70 p-0.5 sm:w-auto">
                        <button
                            v-for="days in [1, 7, 30]"
                            :key="days"
                            type="button"
                            :disabled="loading || reconciling"
                            class="flex-1 rounded-md px-2.5 py-2.5 text-xs whitespace-nowrap text-zinc-300 transition-colors hover:bg-zinc-800 hover:text-zinc-100 disabled:opacity-50 sm:flex-none sm:py-1.5"
                            @click="setPresetDays(days)"
                        >
                            {{ days === 1 ? 'Today UTC' : `${days} days` }}
                        </button>
                    </div>

                    <form
                        class="flex w-full min-w-0 flex-wrap items-end gap-2 sm:w-auto"
                        @submit.prevent="applyRange($event.submitter?.value === 'reconcile')"
                    >
                        <div class="grid w-full min-w-0 gap-2 min-[380px]:grid-cols-2 sm:w-auto">
                            <label
                                v-for="(label, field) in { start_date: 'Start date (UTC)', end_date: 'End date (UTC)' }"
                                :key="field"
                                class="grid min-w-0 gap-1 text-xs font-medium text-zinc-300"
                            >
                                {{ label }}
                                <input
                                    v-model="filters[field]"
                                    :name="field"
                                    type="date"
                                    required
                                    :aria-invalid="Boolean(errors[field])"
                                    :aria-describedby="errors[field] ? 'range-errors' : undefined"
                                    class="h-10 w-full min-w-0 rounded-lg border border-zinc-700 bg-zinc-900 px-2 text-base text-zinc-100 focus:border-amber-400 focus:outline-none aria-invalid:border-rose-400 sm:h-9 sm:text-xs"
                                />
                            </label>
                        </div>

                        <button
                            type="submit"
                            :disabled="loading || reconciling"
                            class="h-10 rounded-lg border border-zinc-700 bg-zinc-900 px-3 text-xs font-medium text-zinc-200 transition-colors hover:bg-zinc-800 disabled:opacity-50 sm:h-9"
                        >
                            {{ loading ? 'Loading...' : 'Apply' }}
                        </button>

                        <button
                            type="submit"
                            value="reconcile"
                            :disabled="loading || reconciling"
                            class="inline-flex min-h-10 grow items-center justify-center gap-1.5 rounded-lg bg-amber-400 px-3 py-1.5 text-xs font-semibold text-zinc-950 transition-colors hover:bg-amber-300 disabled:opacity-50 sm:min-h-9 sm:grow-0"
                        >
                            <Loader2 v-if="reconciling" class="h-3.5 w-3.5 animate-spin" />
                            <RefreshCw v-else class="h-3.5 w-3.5" />
                            {{ reconciling ? 'Reconciling…' : 'Reconcile with Pixelforge' }}
                        </button>
                    </form>
                    <div v-if="errors.start_date || errors.end_date" id="range-errors" role="alert" class="w-full text-xs text-rose-300">
                        <p v-if="errors.start_date">{{ errors.start_date }}</p>
                        <p v-if="errors.end_date">{{ errors.end_date }}</p>
                    </div>
                </div>
            </div>

            <!-- Live Reconciliation Banner -->
            <div
                v-if="report.reconciliation"
                role="status"
                :class="[
                    'rounded-xl border p-4 wrap-anywhere',
                    !report.reconciliation.ok
                        ? 'border-rose-500/30 bg-rose-500/10'
                        : report.reconciliation.matched
                            ? 'border-emerald-500/30 bg-emerald-500/10'
                            : 'border-amber-400/30 bg-amber-400/10',
                ]"
            >
                <div v-if="!report.reconciliation.ok" class="flex items-start gap-2.5 text-xs text-rose-300">
                    <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
                    <div>
                        <p class="font-semibold">Reconciliation failed against GET /v1/usage</p>
                        <p class="mt-0.5 opacity-90">{{ report.reconciliation.error }}</p>
                    </div>
                </div>

                <div v-else class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-start gap-2.5">
                        <CheckCircle2
                            v-if="report.reconciliation.matched"
                            class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400"
                        />
                        <AlertTriangle
                            v-else
                            class="mt-0.5 h-4 w-4 shrink-0 text-amber-300"
                        />
                        <div>
                            <p :class="['text-xs font-semibold', report.reconciliation.matched ? 'text-emerald-300' : 'text-amber-200']">
                                {{ report.reconciliation.matched ? 'Exact match with Pixelforge GET /v1/usage' : 'Discrepancy detected against Pixelforge GET /v1/usage' }}
                            </p>
                            <p class="mt-0.5 text-[11px] text-zinc-400">
                                Completed images · Studio {{ report.reconciliation.local_generations }} · Pixelforge {{ report.reconciliation.remote_generations }}
                            </p>
                        </div>
                    </div>

                    <dl class="grid w-full gap-2 text-xs tabular-nums sm:w-auto sm:grid-cols-3 sm:gap-4 sm:text-right">
                        <div class="flex flex-wrap items-baseline justify-between gap-1 sm:block">
                            <dt class="text-zinc-300">Local provider cost</dt>
                            <dd class="font-mono text-zinc-100">{{ report.reconciliation.local_provider_cost_exact }}</dd>
                        </div>
                        <div class="flex flex-wrap items-baseline justify-between gap-1 sm:block">
                            <dt class="text-zinc-300">Pixelforge usage</dt>
                            <dd class="font-mono text-zinc-100">{{ report.reconciliation.remote_provider_cost_exact }}</dd>
                        </div>
                        <div class="flex flex-wrap items-baseline justify-between gap-1 sm:block">
                            <dt class="text-zinc-300">Delta</dt>
                            <dd :class="['font-mono font-semibold', report.reconciliation.delta_nanodollars === 0 ? 'text-emerald-300' : 'text-rose-300']">
                                {{ report.reconciliation.delta_exact }}
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>

            <!-- KPI Summary -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-zinc-800/80 bg-zinc-900/50 p-4">
                    <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400">User spend (billed)</p>
                    <p class="mt-1.5 font-mono text-2xl font-semibold tabular-nums text-zinc-100">
                        {{ report.summary.billed_cost_display }}
                    </p>
                    <p class="mt-1 font-mono text-[11px] tabular-nums text-zinc-400">{{ report.summary.billed_cost_exact }}</p>
                </div>

                <div class="rounded-xl border border-zinc-800/80 bg-zinc-900/50 p-4">
                    <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400">Provider cost</p>
                    <p class="mt-1.5 font-mono text-2xl font-semibold tabular-nums text-zinc-100">
                        {{ report.summary.provider_cost_display }}
                    </p>
                    <p class="mt-1 font-mono text-[11px] tabular-nums text-zinc-400">{{ report.summary.provider_cost_exact }}</p>
                </div>

                <div class="rounded-xl border border-zinc-800/80 bg-zinc-900/50 p-4">
                    <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400">Net profit</p>
                    <p class="mt-1.5 font-mono text-2xl font-semibold tabular-nums text-emerald-400">
                        {{ report.summary.profit_display }}
                    </p>
                    <p class="mt-1 font-mono text-[11px] tabular-nums text-zinc-400">{{ report.summary.profit_exact }}</p>
                </div>

                <div class="rounded-xl border border-zinc-800/80 bg-zinc-900/50 p-4">
                    <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400">Completed generations</p>
                    <p class="mt-1.5 font-mono text-2xl font-semibold tabular-nums text-zinc-100">
                        {{ report.summary.generations.toLocaleString() }}
                    </p>
                    <p class="mt-1 font-mono text-[11px] tabular-nums text-zinc-400">
                        {{ report.summary.total_tokens.toLocaleString() }} total tokens
                    </p>
                </div>
            </div>

            <!-- Daily UTC Table -->
            <div class="overflow-hidden rounded-xl border border-zinc-800/80 bg-zinc-900/50">
                <div class="border-b border-zinc-800/80 px-5 py-3.5">
                    <h2 id="daily-heading" class="text-sm font-semibold text-zinc-100">Daily breakdown (UTC)</h2>
                    <p class="mt-1 flex items-center gap-1 text-xs text-zinc-400 lg:hidden">
                        Scroll across for more columns <ArrowRight class="h-3.5 w-3.5" />
                    </p>
                </div>
                <div class="overflow-x-auto" tabindex="0" role="region" aria-labelledby="daily-heading">
                    <table class="w-full text-left text-xs whitespace-nowrap">
                        <thead class="border-b border-zinc-800/80 bg-zinc-950/60 text-[11px] uppercase tracking-wider text-zinc-400">
                            <tr>
                                <th scope="col" class="sticky left-0 bg-zinc-950 px-3 py-3 font-medium sm:px-5">UTC Date</th>
                                <th class="px-4 py-3 text-right font-medium">Generations</th>
                                <th class="px-4 py-3 text-right font-medium">Tokens</th>
                                <th class="px-4 py-3 text-right font-medium">User Spend</th>
                                <th class="px-4 py-3 text-right font-medium">Provider Cost</th>
                                <th class="px-4 py-3 text-right font-medium">Profit</th>
                                <th v-if="report.reconciliation?.ok" class="px-4 py-3 text-right font-medium">Pixelforge</th>
                                <th v-if="report.reconciliation?.ok" class="px-5 py-3 text-right font-medium">Delta</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-800/60 font-mono tabular-nums">
                            <tr
                                v-for="day in report.daily"
                                :key="day.date"
                                :class="day.generations === 0 ? 'text-zinc-400' : 'text-zinc-200 hover:bg-zinc-900/80'"
                            >
                                <th scope="row" class="sticky left-0 bg-zinc-900 px-3 py-2.5 font-normal sm:px-5">{{ day.date }}</th>
                                <td class="px-4 py-2.5 text-right">{{ day.generations }}</td>
                                <td class="px-4 py-2.5 text-right">{{ day.total_tokens.toLocaleString() }}</td>
                                <td class="px-4 py-2.5 text-right" :title="day.billed_cost_exact">{{ day.billed_cost_display }}</td>
                                <td class="px-4 py-2.5 text-right" :title="day.provider_cost_exact">{{ day.provider_cost_exact }}</td>
                                <td class="px-4 py-2.5 text-right text-emerald-400/90" :title="day.profit_exact">{{ day.profit_display }}</td>
                                <td v-if="report.reconciliation?.ok" class="px-4 py-2.5 text-right text-zinc-300">
                                    {{ report.reconciliation.daily_by_date[day.date]?.remote_cost_exact ?? '$0.000000000' }}
                                </td>
                                <td
                                    v-if="report.reconciliation?.ok"
                                    :class="[
                                        'px-5 py-2.5 text-right',
                                        report.reconciliation.daily_by_date[day.date]?.matched ? 'text-emerald-400' : 'text-rose-400',
                                    ]"
                                >
                                    {{ report.reconciliation.daily_by_date[day.date]?.delta_exact ?? '$0.000000000' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Per-User Table -->
            <div class="overflow-hidden rounded-xl border border-zinc-800/80 bg-zinc-900/50">
                <div class="border-b border-zinc-800/80 px-5 py-3.5">
                    <h2 id="users-heading" class="text-sm font-semibold text-zinc-100">Per-user breakdown</h2>
                    <p class="mt-1 flex items-center gap-1 text-xs text-zinc-400 lg:hidden">
                        Scroll across for more columns <ArrowRight class="h-3.5 w-3.5" />
                    </p>
                </div>
                <div class="overflow-x-auto" tabindex="0" role="region" aria-labelledby="users-heading">
                    <table class="w-full text-left text-xs whitespace-nowrap">
                        <thead class="border-b border-zinc-800/80 bg-zinc-950/60 text-[11px] uppercase tracking-wider text-zinc-400">
                            <tr>
                                <th scope="col" class="sticky left-0 bg-zinc-950 px-3 py-3 font-medium sm:px-5">User</th>
                                <th class="px-4 py-3 text-right font-medium">Succeeded</th>
                                <th class="px-4 py-3 text-right font-medium">Failed</th>
                                <th class="px-4 py-3 text-right font-medium">Balance</th>
                                <th class="px-4 py-3 text-right font-medium">User Spend</th>
                                <th class="px-4 py-3 text-right font-medium">Provider Cost</th>
                                <th class="px-5 py-3 text-right font-medium">Profit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-800/60">
                            <tr
                                v-for="row in report.users"
                                :key="row.user_id"
                                class="text-zinc-200 hover:bg-zinc-900/80"
                            >
                                <th scope="row" class="sticky left-0 bg-zinc-900 px-3 py-3 font-normal wrap-anywhere whitespace-normal sm:px-5">
                                    <div class="w-28 sm:w-48">
                                        <p class="font-medium text-zinc-100">{{ row.name }}</p>
                                        <p class="text-[11px] text-zinc-400">{{ row.email }}</p>
                                    </div>
                                </th>
                                <td class="px-4 py-3 text-right font-mono tabular-nums">{{ row.succeeded_generations }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums text-zinc-400">{{ row.failed_generations }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums text-zinc-300">{{ row.balance_display }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums" :title="row.billed_cost_exact">{{ row.billed_cost_display }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums text-zinc-300" :title="row.provider_cost_exact">{{ row.provider_cost_exact }}</td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums text-emerald-400" :title="row.profit_exact">{{ row.profit_display }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </StudioLayout>
</template>
