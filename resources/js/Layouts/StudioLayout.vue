<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { BarChart3, LogOut, Plus, Sparkles, Wallet } from '@lucide/vue';
import BuyCreditsModal from '../Components/BuyCreditsModal.vue';

const props = defineProps({
    balanceOverride: {
        type: Object,
        default: null,
    },
    topUpAmounts: {
        type: Array,
        default: () => [5, 25, 100],
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const flashSuccess = computed(() => page.props.flash?.success ?? null);
const flashError = computed(() => page.props.flash?.error ?? null);

const balanceDisplay = computed(() => {
    if (props.balanceOverride?.display) {
        return props.balanceOverride.display;
    }
    return user.value?.balance_display ?? '$0.00';
});

const balanceExact = computed(() => {
    if (props.balanceOverride?.exact) {
        return props.balanceOverride.exact;
    }
    return user.value?.balance_exact ?? '$0.000000000';
});

const showCreditsModal = ref(false);

function openCreditsModal() {
    showCreditsModal.value = true;
}

function logout() {
    router.post('/logout');
}

defineExpose({ openCreditsModal });
</script>

<template>
    <div class="min-h-screen bg-zinc-950 text-zinc-100">
        <header class="sticky top-0 z-30 border-b border-zinc-800/80 bg-zinc-950/90 backdrop-blur-md">
            <div class="mx-auto flex min-h-14 max-w-[1440px] flex-wrap items-center justify-between gap-x-2 gap-y-1 px-3 py-2 sm:px-6 md:gap-4">
                <div class="contents md:flex md:items-center md:gap-6">
                    <Link href="/" class="flex items-center gap-1.5 text-sm font-semibold tracking-tight text-zinc-100 sm:gap-2.5">
                        <span class="flex h-7 w-7 items-center justify-center rounded-md border border-amber-400/30 bg-amber-400/10 text-amber-300">
                            <Sparkles class="h-3.5 w-3.5" />
                        </span>
                        <span>Pixelforge</span>
                    </Link>

                    <nav v-if="user" class="order-last flex w-full items-center gap-1 md:w-auto">
                        <Link
                            href="/"
                            :class="[
                                'flex min-h-9 flex-1 items-center justify-center rounded-md px-2.5 py-1.5 text-xs md:flex-none font-medium transition-colors',
                                page.component === 'Studio/Index'
                                    ? 'bg-zinc-800/90 text-zinc-100'
                                    : 'text-zinc-400 hover:bg-zinc-900 hover:text-zinc-200',
                            ]"
                        >
                            Studio
                        </Link>
                        <Link
                            v-if="user.is_admin"
                            href="/admin/reports"
                            :class="[
                                'inline-flex min-h-9 flex-1 items-center justify-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs md:flex-none font-medium transition-colors',
                                page.component === 'Admin/Reports'
                                    ? 'bg-zinc-800/90 text-zinc-100'
                                    : 'text-zinc-400 hover:bg-zinc-900 hover:text-zinc-200',
                            ]"
                        >
                            <BarChart3 class="h-3.5 w-3.5" />
                            Admin Report
                        </Link>
                    </nav>
                </div>

                <div v-if="user" class="ml-auto flex items-center gap-1 sm:gap-2.5">
                    <button
                        type="button"
                        :title="`Exact balance: ${balanceExact}`"
                        class="group inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-zinc-800 bg-zinc-900/90 px-2 py-1.5 text-xs transition-colors hover:border-zinc-700 hover:bg-zinc-900 sm:gap-2 sm:px-3"
                        @click="openCreditsModal"
                    >
                        <Wallet class="hidden h-3.5 w-3.5 text-zinc-400 transition-colors group-hover:text-amber-300 sm:block" />
                        <span class="font-mono font-medium tabular-nums text-zinc-100">{{ balanceDisplay }}</span>
                        <span class="inline-flex items-center gap-0.5 rounded bg-amber-400/15 px-1.5 py-0.5 text-[11px] font-medium text-amber-300">
                            <Plus class="h-3 w-3" />
                            Buy
                        </span>
                    </button>

                    <div class="hidden items-center gap-2 border-l border-zinc-800/80 pl-3 lg:flex">
                        <span class="max-w-[140px] truncate text-xs text-zinc-400">{{ user.name }}</span>
                    </div>

                    <button
                        type="button"
                        title="Sign out"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-transparent text-zinc-400 transition-colors hover:border-zinc-800 hover:bg-zinc-900 hover:text-zinc-100"
                        @click="logout"
                    >
                        <LogOut class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>
        </header>

        <div v-if="flashSuccess || flashError" class="mx-auto max-w-[1440px] px-4 pt-4 sm:px-6">
            <div
                v-if="flashSuccess"
                role="status"
                class="rounded-lg border border-emerald-500/25 bg-emerald-500/10 px-3.5 py-2.5 text-xs text-emerald-300"
            >
                {{ flashSuccess }}
            </div>
            <div
                v-if="flashError"
                role="alert"
                class="rounded-lg border border-rose-500/25 bg-rose-500/10 px-3.5 py-2.5 text-xs text-rose-300"
            >
                {{ flashError }}
            </div>
        </div>

        <main class="mx-auto max-w-[1440px] px-3 py-4 sm:px-6 sm:py-6">
            <slot :open-credits-modal="openCreditsModal" />
        </main>

        <BuyCreditsModal
            v-if="showCreditsModal"
            :amounts="topUpAmounts"
            :current-balance="balanceExact"
            @close="showCreditsModal = false"
        />
    </div>
</template>
