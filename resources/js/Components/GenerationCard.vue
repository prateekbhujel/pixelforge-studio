<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { formatExactNanodollars } from '../lib/pricing';
import {
    AlertCircle,
    CheckCircle2,
    Clock,
    Expand,
    ImageOff,
    Loader2,
    Pencil,
    RotateCcw,
} from '@lucide/vue';

const props = defineProps({
    generation: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['inspect', 'retried', 'design']);

const imageLoadFailed = ref(false);
const retrying = ref(false);

watch(
    () => props.generation.image_url,
    () => {
        imageLoadFailed.value = false;
    },
);

const isExpiredOrBroken = computed(() => {
    if (props.generation.status !== 'succeeded') {
        return false;
    }

    return props.generation.is_image_expired || !props.generation.image_url || imageLoadFailed.value;
});

const statusStyle = computed(() => {
    switch (props.generation.status) {
        case 'succeeded':
            return 'border-emerald-500/25 bg-zinc-950/90 text-emerald-300';
        case 'failed':
            return 'border-rose-500/25 bg-rose-500/10 text-rose-300';
        case 'processing':
            return 'border-amber-400/30 bg-amber-400/10 text-amber-300';
        default:
            return 'border-zinc-700/80 bg-zinc-800/80 text-zinc-300';
    }
});

const frameAspect = computed(() => {
    if (props.generation.size === '1536x1024') {
        return 'aspect-[3/2]';
    }
    if (props.generation.size === '1024x1536') {
        return 'aspect-[2/3]';
    }
    return 'aspect-square';
});

function formatTimestamp(iso) {
    if (!iso) {
        return '';
    }
    try {
        return new Intl.DateTimeFormat('en-US', {
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
            timeZone: 'UTC',
        }).format(new Date(iso)) + ' UTC';
    } catch {
        return iso;
    }
}

function retryGeneration() {
    if (retrying.value) {
        return;
    }
    retrying.value = true;
    router.post(
        `/generations/${props.generation.id}/retry`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => emit('retried'),
            onFinish: () => {
                retrying.value = false;
            },
        },
    );
}
</script>

<template>
    <article class="group flex flex-col overflow-hidden rounded-xl border border-zinc-800/80 bg-zinc-900/50 transition-colors hover:border-zinc-700/80">
        <!-- Media / Status Frame -->
        <div class="relative w-full bg-zinc-950">
            <!-- Succeeded with active image -->
            <button
                v-if="generation.status === 'succeeded' && !isExpiredOrBroken"
                type="button"
                aria-label="View image and receipt"
                :class="['relative block w-full cursor-zoom-in overflow-hidden focus-visible:outline-offset-[-3px]', frameAspect]"
                @click="emit('inspect', generation)"
            >
                <img
                    :src="generation.image_url"
                    :alt="generation.prompt"
                    loading="lazy"
                    class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.01]"
                    @error="imageLoadFailed = true"
                />
                <span class="absolute right-2.5 bottom-2.5 inline-flex items-center gap-1.5 rounded-md border border-zinc-700 bg-zinc-950/90 px-2.5 py-2 text-xs font-medium text-zinc-100">
                    <Expand class="size-3.5" />
                    View receipt
                </span>
            </button>

            <!-- Succeeded with expired signed URL fallback -->
            <div
                v-else-if="generation.status === 'succeeded' && isExpiredOrBroken"
                class="flex min-h-60 flex-col items-center justify-center gap-2.5 px-4 pt-12 pb-5 text-center"
            >
                <span class="flex h-10 w-10 items-center justify-center rounded-full border border-zinc-800 bg-zinc-900 text-zinc-400">
                    <ImageOff class="h-4 w-4" />
                </span>
                <div class="space-y-1">
                    <p class="text-xs font-medium text-zinc-300">{{ generation.is_image_expired ? 'Image link expired' : 'Image unavailable' }}</p>
                    <p class="max-w-[220px] text-[11px] leading-relaxed text-zinc-400">
                        Your receipt and token usage are still available.
                    </p>
                </div>
                <button
                    type="button"
                    class="mt-1 rounded-md border border-zinc-800 bg-zinc-900 px-3 py-2 text-xs text-zinc-300 transition-colors hover:border-zinc-700 hover:text-zinc-100"
                    @click="emit('inspect', generation)"
                >
                    View receipt
                </button>
            </div>

            <!-- Failed state -->
            <div
                v-else-if="generation.status === 'failed'"
                class="flex min-h-60 flex-col items-center justify-center gap-3 px-4 pt-12 pb-5 text-center wrap-anywhere"
            >
                <span class="flex h-10 w-10 items-center justify-center rounded-full border border-rose-500/25 bg-rose-500/10 text-rose-400">
                    <AlertCircle class="h-4 w-4" />
                </span>
                <div class="space-y-1">
                    <span
                        v-if="generation.error_code"
                        class="inline-block rounded bg-zinc-900 px-1.5 py-0.5 font-mono text-[10px] text-rose-300"
                    >
                        {{ generation.error_code }}
                    </span>
                    <p class="max-w-[260px] text-xs leading-relaxed text-zinc-300">
                        {{ generation.error_message || 'Generation failed before completion.' }}
                    </p>
                    <p class="text-[11px] text-emerald-400/90">
                        $0.00 charged · Hold refunded
                    </p>
                </div>
                <button
                    v-if="generation.can_retry"
                    type="button"
                    :disabled="retrying"
                    class="mt-1 inline-flex items-center gap-1.5 rounded-lg border border-zinc-700 bg-zinc-900 px-3 py-2.5 text-xs font-medium text-zinc-100 transition-colors hover:border-amber-400/50 hover:bg-zinc-800 disabled:opacity-50"
                    @click="retryGeneration"
                >
                    <RotateCcw :class="['h-3.5 w-3.5', retrying ? 'animate-spin' : '']" />
                    {{ retrying ? 'Retrying...' : 'Retry generation' }}
                </button>
            </div>

            <!-- Active state (pending_submission / queued / processing) -->
            <div
                v-else
                class="flex min-h-60 flex-col items-center justify-center gap-3 px-4 pt-12 pb-5 text-center wrap-anywhere"
            >
                <span class="flex h-10 w-10 items-center justify-center rounded-full border border-zinc-800 bg-zinc-900/90 text-amber-300">
                    <Loader2 class="h-4 w-4 animate-spin" />
                </span>
                <div class="space-y-1">
                    <p class="text-xs font-medium text-zinc-200">
                        {{ generation.status === 'processing' ? 'Rendering image on Pixelforge...' : generation.status === 'queued' ? 'Waiting in Pixelforge queue...' : 'Submitting request...' }}
                    </p>
                    <p class="text-[11px] text-zinc-400">
                        Holding <span class="font-mono tabular-nums text-zinc-200">{{ formatExactNanodollars(generation.held_cost_nanodollars) }}</span> until settled
                    </p>
                </div>
            </div>

            <!-- Floating top-left status badge -->
            <div class="pointer-events-none absolute top-2.5 left-2.5">
                <span :class="['inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium backdrop-blur-md', statusStyle]">
                    <Loader2 v-if="generation.is_active" class="h-3 w-3 animate-spin" />
                    <CheckCircle2 v-else-if="generation.status === 'succeeded'" class="h-3 w-3" />
                    <AlertCircle v-else class="h-3 w-3" />
                    {{ generation.status_label }}
                </span>
            </div>
        </div>

        <!-- Card Body -->
        <div class="flex flex-1 flex-col justify-between gap-3 p-4">
            <div class="space-y-2">
                <p class="line-clamp-2 wrap-anywhere text-xs leading-relaxed text-zinc-200" :title="generation.prompt">
                    {{ generation.prompt }}
                </p>

                <button
                    v-if="generation.status === 'succeeded'"
                    type="button"
                    class="inline-flex min-h-9 items-center gap-2 rounded-lg border border-zinc-700 px-3 text-xs font-medium text-amber-300 hover:bg-zinc-800"
                    @click="emit('design')"
                >
                    <Pencil class="size-3.5" /> Make a poster from this prompt
                </button>

                <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-zinc-400">
                    <span class="rounded border border-zinc-800 bg-zinc-950/70 px-1.5 py-0.5 font-mono">{{ generation.size }}</span>
                    <span class="rounded border border-zinc-800 bg-zinc-950/70 px-1.5 py-0.5 capitalize">{{ generation.quality }}</span>
                    <span
                        v-if="generation.reference_images && generation.reference_images.length > 0"
                        class="rounded border border-zinc-800 bg-zinc-950/70 px-1.5 py-0.5"
                    >
                        {{ generation.reference_images.length }} ref
                    </span>
                </div>
            </div>

            <!-- Cost & Timestamp Footer -->
            <div class="flex flex-wrap items-end justify-between gap-x-3 gap-y-2 border-t border-zinc-800/70 pt-3">
                <div class="space-y-0.5">
                    <div class="flex flex-wrap items-center gap-2 text-[11px] text-zinc-400">
                        <span>Est. <span class="font-mono tabular-nums text-zinc-400">{{ generation.estimated_billed_display }}</span></span>
                        <span class="text-zinc-700">·</span>
                        <span>Max <span class="font-mono tabular-nums text-zinc-400">{{ generation.held_cost_display }}</span></span>
                    </div>
                    <div class="flex items-center gap-1.5 text-xs">
                        <span class="text-zinc-400">Actual</span>
                        <span
                            v-if="generation.billed_cost_display !== null"
                            :title="`Exact billed: ${generation.billed_cost_exact} | Provider: ${generation.provider_cost_exact}`"
                            :class="[
                                'font-mono font-medium tabular-nums',
                                generation.status === 'failed' ? 'text-zinc-400' : 'text-zinc-100',
                            ]"
                        >
                            {{ generation.billed_cost_display }}
                        </span>
                        <span v-else class="font-mono text-amber-300/90 tabular-nums">Pending</span>
                    </div>
                </div>

                <div class="flex items-center gap-1 text-[11px] text-zinc-400">
                    <Clock class="h-3 w-3" />
                    <span class="tabular-nums">{{ formatTimestamp(generation.completed_at || generation.created_at) }}</span>
                </div>
            </div>
        </div>
    </article>
</template>
