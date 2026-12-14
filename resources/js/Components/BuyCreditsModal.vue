<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Check, Coins, X } from '@lucide/vue';

const props = defineProps({
    open: {
        type: Boolean,
        required: true,
    },
    amounts: {
        type: Array,
        default: () => [5, 25, 100],
    },
    currentBalance: {
        type: String,
        default: '$0.00',
    },
});

const emit = defineEmits(['close']);

const form = useForm({
    amount_usd: 25,
});

function submit() {
    form.post('/credits/top-up', {
        preserveScroll: true,
        onSuccess: () => {
            emit('close');
        },
    });
}

function handleKeydown(event) {
    if (event.key === 'Escape' && props.open) {
        emit('close');
    }
}

onMounted(() => window.addEventListener('keydown', handleKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeydown));
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
            @click.self="emit('close')"
        >
            <div class="w-full max-w-md rounded-xl border border-zinc-800 bg-zinc-900 shadow-2xl">
                <div class="flex items-center justify-between border-b border-zinc-800/80 px-5 py-4">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg border border-amber-400/25 bg-amber-400/10 text-amber-300">
                            <Coins class="h-4 w-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-semibold text-zinc-100">Buy studio credits</h2>
                            <p class="text-xs text-zinc-400">Current balance: <span class="font-mono tabular-nums text-zinc-200">{{ currentBalance }}</span></p>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="rounded-md p-1 text-zinc-400 transition-colors hover:bg-zinc-800 hover:text-zinc-200"
                        @click="emit('close')"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <form class="space-y-4 p-5" @submit.prevent="submit">
                    <div class="grid grid-cols-3 gap-2.5">
                        <button
                            v-for="amount in amounts"
                            :key="amount"
                            type="button"
                            :class="[
                                'relative flex flex-col items-center justify-center rounded-lg border px-3 py-4 transition-all',
                                form.amount_usd === amount
                                    ? 'border-amber-400/60 bg-amber-400/10 text-amber-200'
                                    : 'border-zinc-800 bg-zinc-950/60 text-zinc-300 hover:border-zinc-700 hover:bg-zinc-950',
                            ]"
                            @click="form.amount_usd = amount"
                        >
                            <Check
                                v-if="form.amount_usd === amount"
                                class="absolute top-2 right-2 h-3.5 w-3.5 text-amber-300"
                            />
                            <span class="font-mono text-lg font-semibold tabular-nums">+${{ amount }}</span>
                            <span class="mt-0.5 text-[11px] text-zinc-400">USD credits</span>
                        </button>
                    </div>

                    <p v-if="form.errors.amount_usd" class="text-xs text-rose-400">
                        {{ form.errors.amount_usd }}
                    </p>

                    <p class="rounded-lg border border-zinc-800/80 bg-zinc-950/60 px-3 py-2.5 text-xs leading-relaxed text-zinc-400">
                        Simulated purchase for assessment testing. No real payment method is charged, and every top-up is recorded in the append-only credit ledger.
                    </p>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button
                            type="button"
                            class="rounded-lg border border-zinc-800 px-3.5 py-2 text-xs font-medium text-zinc-300 transition-colors hover:bg-zinc-800"
                            @click="emit('close')"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-amber-400 px-4 py-2 text-xs font-semibold text-zinc-950 transition-colors hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <span>{{ form.processing ? 'Adding...' : `Add $${form.amount_usd}.00` }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
