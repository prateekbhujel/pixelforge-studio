<script setup>
import { useForm } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import StudioDialog from './StudioDialog.vue';

defineProps({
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
</script>

<template>
    <StudioDialog title="Buy studio credits" @close="emit('close')">
        <template #subtitle>
            <p class="mt-1 text-xs text-zinc-400">
                Exact balance <span class="font-mono tabular-nums text-zinc-200">{{ currentBalance }}</span>
            </p>
        </template>

        <form class="space-y-4 p-4 sm:p-5" @submit.prevent="submit">
            <div class="grid grid-cols-3 gap-2">
                <button
                    v-for="amount in amounts"
                    :key="amount"
                    :aria-pressed="form.amount_usd === amount"
                    type="button"
                    :class="[
                        'relative flex flex-col items-center justify-center rounded-lg border px-1 pt-5 pb-3 transition-colors',
                        form.amount_usd === amount
                            ? 'border-amber-400/60 bg-amber-400/10 text-amber-200'
                            : 'border-zinc-800 bg-zinc-950/60 text-zinc-300 hover:border-zinc-700 hover:bg-zinc-950',
                    ]"
                    @click="form.amount_usd = amount"
                >
                    <Check
                        v-if="form.amount_usd === amount"
                        class="absolute top-1 right-1 h-3.5 w-3.5 text-amber-300"
                    />
                    <span class="font-mono text-base sm:text-lg font-semibold tabular-nums">+${{ amount }}</span>
                    <span class="mt-0.5 text-[11px] text-zinc-400">USD</span>
                </button>
            </div>

            <p v-if="form.errors.amount_usd" class="text-xs text-rose-400">
                {{ form.errors.amount_usd }}
            </p>

            <p class="rounded-lg border border-zinc-800/80 bg-zinc-950/60 px-3 py-2.5 text-xs leading-relaxed text-zinc-400">
                These are simulated credits. No payment will be taken.
            </p>

            <div class="flex items-center justify-end gap-2 pt-1">
                <button
                    type="button"
                    class="rounded-lg border border-zinc-800 px-3.5 py-2.5 text-xs font-medium text-zinc-300 transition-colors hover:bg-zinc-800"
                    @click="emit('close')"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-amber-400 px-4 py-2.5 text-xs font-semibold text-zinc-950 transition-colors hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <span>{{ form.processing ? 'Adding...' : `Add $${form.amount_usd}.00` }}</span>
                </button>
            </div>
        </form>
    </StudioDialog>
</template>
