<script setup>
import { reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Calendar,
    CheckCircle2,
    Loader2,
    RefreshCw,
} from '@lucide/vue';
import StudioLayout from '../../Layouts/StudioLayout.vue';

const props = defineProps({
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
    <Head title="Admin Report" />

    <StudioLayout>
        <div class="space-y-6">
            <!-- Header & Controls -->
            <div class="flex flex-wrap items-end justify-between gap-4 border-b border-zinc-800/80 pb-5">
                <div>
                    <h1 class="text-lg font-semibold tracking-tight text-zinc-100">Operator Profit & Usage Report</h1>
                    <p class="mt-0.5 text-xs text-zinc-400">
                        All succeeded generations grouped by UTC <code class="font-mono text-zinc-300">completed_at</code> to match Pixelforge billing.
                    </p>
                </div>

                <div class="flex flex-wrap items-end gap-2">
                    <div class="flex items-center gap-1 rounded-lg border border-zinc-800 bg-zinc-900/70 p-0.5">
                        <button
                            type="button"
                            class="rounded-md px-2.5 py-1.5 text-xs text-zinc-400 transition-colors hover:bg-zinc-800 hover:text-zinc-200"
                            @click="setPresetDays(1)"
                        >
                            Today UTC
                        </button>
                        <button
                            type="button"
                            class="rounded-md px-2.5 py-1.5 text-xs text-zinc-400 transition-colors hover:bg-zinc-800 hover:text-zinc-200"
                            @click="setPresetDays(7)"
                        >
                            7d
                        </button>
                        <button
                            type="button"
                            class="rounded-md px-2.5 py-1.5 text-xs text-zinc-400 transition-colors hover:bg-zinc-800 hover:text-zinc-200"
                            @click="setPresetDays(30)"
                        >
                            30d
                        </button>
                    </div>

                    <form class="flex flex-wrap items-end gap-2" @submit.prevent="applyRange(false)">
                        <div class="flex items-center gap-1.5 rounded-lg border border-zinc-800 bg-zinc-900/80 px-2.5 py-1.5 text-xs">
                            <Calendar class="h-3.5 w-3.5 text-zinc-500" />
                            <input
                                v-model="filters.start_date"
                                type="date"
                                class="bg-transparent font-mono text-xs text-zinc-200 focus:outline-none"
                            />
                            <span class="text-zinc-600">to</span>
                            <input
                                v-model="filters.end_date"
                                type="date"
                                class="bg-transparent font-mono text-xs text-zinc-200 focus:outline-none"
                            />
                        </div>

                        <button
                            type="submit"
                            :disabled="loading"
                            class="rounded-lg border border-zinc-700 bg-zinc-900 px-3 py-1.5 text-xs font-medium text-zinc-200 transition-colors hover:bg-zinc-800 disabled:opacity-50"
                        >
                            {{ loading ? 'Loading...' : 'Apply' }}
                        </button>

                        <button
                            type="button"
                            :disabled="reconciling"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-amber-400 px-3.5 py-1.5 text-xs font-semibold text-zinc-950 transition-colors hover:bg-amber-300 disabled:opacity-50"
                            @click="applyRange(true)"
                        >
                            <Loader2 v-if="reconciling" class="h-3.5 w-3.5 animate-spin" />
                            <RefreshCw v-else class="h-3.5 w-3.5" />
                            Reconcile with Pixelforge
                        </button>
                    </form>
                </div>
            </div>

            <!-- Live Reconciliation Banner -->
            <div
                v-if="report.reconciliation"
                :class="[
                    'rounded-xl border p-4',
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
                                Local: {{ report.reconciliation.local_generations }} generations · Pixelforge: {{ report.reconciliation.remote_generations }} generations
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-4 text-right font-mono text-xs tabular-nums">
                        <div>
                            <p class="font-sans text-[10px] uppercase tracking-wider text-zinc-500">Local provider</p>
                            <p class="mt-0.5 text-zinc-200">{{ report.reconciliation.local_provider_cost_exact }}</p>
                        </div>
                        <div>
                            <p class="font-sans text-[10px] uppercase tracking-wider text-zinc-500">Pixelforge usage</p>
                            <p class="mt-0.5 text-zinc-200">{{ report.reconciliation.remote_provider_cost_exact }}</p>
                        </div>
                        <div>
                            <p class="font-sans text-[10px] uppercase tracking-wider text-zinc-500">Delta</p>
                            <p :class="['mt-0.5 font-semibold', report.reconciliation.delta_nanodollars === 0 ? 'text-emerald-300' : 'text-rose-300']">
                                {{ report.reconciliation.delta_exact }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- KPI Summary -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-zinc-800/80 bg-zinc-900/50 p-4">
                    <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-500">User spend (billed)</p>
                    <p class="mt-1.5 font-mono text-2xl font-semibold tabular-nums text-zinc-100">
                        {{ report.summary.billed_cost_display }}
                    </p>
                    <p class="mt-1 font-mono text-[11px] tabular-nums text-zinc-500">{{ report.summary.billed_cost_exact }}</p>
                </div>

                <div class="rounded-xl border border-zinc-800/80 bg-zinc-900/50 p-4">
                    <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-500">Provider cost</p>
                    <p class="mt-1.5 font-mono text-2xl font-semibold tabular-nums text-zinc-100">
                        {{ report.summary.provider_cost_display }}
                    </p>
                    <p class="mt-1 font-mono text-[11px] tabular-nums text-zinc-500">{{ report.summary.provider_cost_exact }}</p>
                </div>

                <div class="rounded-xl border border-zinc-800/80 bg-zinc-900/50 p-4">
                    <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-500">Net profit</p>
                    <p class="mt-1.5 font-mono text-2xl font-semibold tabular-nums text-emerald-400">
                        {{ report.summary.profit_display }}
                    </p>
                    <p class="mt-1 font-mono text-[11px] tabular-nums text-zinc-500">{{ report.summary.profit_exact }}</p>
                </div>

                <div class="rounded-xl border border-zinc-800/80 bg-zinc-900/50 p-4">
                    <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-500">Completed generations</p>
                    <p class="mt-1.5 font-mono text-2xl font-semibold tabular-nums text-zinc-100">
                        {{ report.summary.generations.toLocaleString() }}
                    </p>
                    <p class="mt-1 font-mono text-[11px] tabular-nums text-zinc-500">
                        {{ report.summary.total_tokens.toLocaleString() }} total tokens
                    </p>
                </div>
            </div>

            <!-- Daily UTC Table -->
            <div class="overflow-hidden rounded-xl border border-zinc-800/80 bg-zinc-900/50">
                <div class="border-b border-zinc-800/80 px-5 py-3.5">
                    <h2 class="text-sm font-semibold text-zinc-100">Daily breakdown (UTC completed_at)</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-zinc-800/80 bg-zinc-950/60 text-[11px] uppercase tracking-wider text-zinc-500">
                            <tr>
                                <th class="px-5 py-3 font-medium">UTC Date</th>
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
                                :class="day.generations === 0 ? 'text-zinc-600' : 'text-zinc-200 hover:bg-zinc-900/80'"
                            >
                                <td class="px-5 py-2.5">{{ day.date }}</td>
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
                    <h2 class="text-sm font-semibold text-zinc-100">Per-user breakdown</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-zinc-800/80 bg-zinc-950/60 text-[11px] uppercase tracking-wider text-zinc-500">
                            <tr>
                                <th class="px-5 py-3 font-medium">User</th>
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
                                <td class="px-5 py-3">
                                    <p class="font-medium text-zinc-100">{{ row.name }}</p>
                                    <p class="text-[11px] text-zinc-500">{{ row.email }}</p>
                                </td>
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
