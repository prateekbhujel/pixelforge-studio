<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Head, useForm, usePoll } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ChevronDown,
    ChevronUp,
    ImageOff,
    ImagePlus,
    Info,
    Loader2,
    Plus,
    Sparkles,
    Trash2,
} from '@lucide/vue';
import StudioLayout from '../../Layouts/StudioLayout.vue';
import GenerationCard from '../../Components/GenerationCard.vue';
import PosterStudio from '../../Components/PosterStudio.vue';
import StudioDialog from '../../Components/StudioDialog.vue';
import { countUnicodeChars, estimateCost, formatExactNanodollars } from '../../lib/pricing';

const props = defineProps({
    balance: {
        type: Object,
        required: true,
    },
    generations: {
        type: Array,
        required: true,
    },
    pricing: {
        type: Object,
        default: null,
    },
    pricingError: {
        type: String,
        default: null,
    },
    options: {
        type: Object,
        required: true,
    },
});

const layoutRef = ref(null);
const filterStatus = ref('all');
const gallery = ref(null);
const posters = ref(null);
const showBreakdown = ref(false);
const showAllTags = ref(false);
const inspectedGeneration = ref(null);
const inspectedImageFailed = ref(false);

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [],
});

const testKeywords = ['[succeed]', '[fail]', '[blocked]', '[slow]', '[overloaded]', '[duplicate]'];

const promptText = computed(() => form.prompt.trim());
const posterPrompt = computed(() => promptText.value || props.generations.find(item => item.status === 'succeeded')?.prompt || '');
const unicodeCharCount = computed(() => countUnicodeChars(promptText.value));
const isPromptOverLimit = computed(() => unicodeCharCount.value > 4000);

const activeReferenceCount = computed(
    () => form.reference_images.filter((url) => typeof url === 'string' && url.trim() !== '').length,
);

const estimate = computed(() =>
    estimateCost(promptText.value, form.size, form.quality, activeReferenceCount.value, props.pricing),
);

const balanceNano = computed(() => BigInt(props.balance?.nanodollars ?? 0));

const canAfford = computed(() => {
    if (!estimate.value) {
        return true;
    }
    return balanceNano.value >= estimate.value.maxBilledNano;
});

const canSubmit = computed(() => {
    return (
        !form.processing &&
        unicodeCharCount.value > 0 &&
        !isPromptOverLimit.value &&
        props.pricing !== null &&
        canAfford.value
    );
});

const hasActiveGenerations = computed(() => props.generations.some((item) => item.is_active));

const { start, stop } = usePoll(
    2500,
    { only: ['generations', 'balance'] },
    { autoStart: false },
);

watch(
    hasActiveGenerations,
    (active) => {
        if (active) {
            start();
        } else {
            stop();
        }
    },
    { immediate: true },
);

const filteredGenerations = computed(() => {
    if (filterStatus.value === 'all') {
        return props.generations;
    }
    if (filterStatus.value === 'active') {
        return props.generations.filter((g) => g.is_active);
    }
    return props.generations.filter((g) => g.status === filterStatus.value);
});

const activeCount = computed(() => props.generations.filter((g) => g.is_active).length);

function addReferenceUrl() {
    if (form.reference_images.length < 4) {
        form.reference_images.push('');
    }
}

function removeReferenceUrl(index) {
    form.reference_images.splice(index, 1);
}

function appendKeyword(keyword) {
    const trimmed = form.prompt.trimEnd();
    form.prompt = trimmed ? `${trimmed} ${keyword}` : `${keyword} `;
}

async function showLatestGeneration() {
    filterStatus.value = 'all';
    await nextTick();
    gallery.value?.scrollIntoView({ block: 'start' });
}

function submitGeneration() {
    form.post('/generations', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('prompt', 'reference_images');
            showLatestGeneration();
        },
    });
}

function inspectGeneration(generation) {
    inspectedImageFailed.value = false;
    inspectedGeneration.value = generation;
}

function openBuyCredits() {
    layoutRef.value?.openCreditsModal();
}
</script>

<template>
    <StudioLayout
        ref="layoutRef"
        :balance-override="balance"
        :top-up-amounts="options.topUpAmounts"
    >
        <Head title="Studio" />
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <!-- Left Composer Rail -->
            <section class="lg:col-span-5 xl:col-span-4">
                <div class="space-y-3 rounded-xl border border-zinc-800/80 bg-zinc-900/50 p-4 sm:p-5 lg:sticky lg:top-20">
                    <div class="flex items-center justify-between">
                        <div>
                            <h1 class="text-sm font-semibold tracking-tight text-zinc-100">Create image</h1>
                            <p class="mt-1 text-xs leading-relaxed text-zinc-400">
                                Pixelforge simulates generation with abstract images. For a finished design, try the
                                <button type="button" class="font-medium text-amber-300 hover:underline" @click="posters.edit()">free poster designer</button>.
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="pricingError"
                        class="flex items-start gap-2 rounded-lg border border-rose-500/30 bg-rose-500/10 p-3 text-xs text-rose-300"
                    >
                        <AlertTriangle class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                        <span>Could not load live Pixelforge pricing: {{ pricingError }}</span>
                    </div>

                    <form class="space-y-3" @submit.prevent="submitGeneration">
                        <!-- Prompt -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <label for="prompt" class="text-xs font-medium text-zinc-300">Prompt</label>
                                <span
                                    :class="[
                                        'font-mono text-[11px] tabular-nums',
                                        isPromptOverLimit ? 'text-rose-400' : 'text-zinc-400',
                                    ]"
                                >
                                    {{ unicodeCharCount.toLocaleString() }} / 4,000
                                </span>
                            </div>
                            <textarea
                                id="prompt"
                                v-model="form.prompt"
                                rows="3"
                                placeholder="A brutalist concrete observatory overlooking a foggy fjord at dusk, warm interior glow..."
                                class="w-full resize-y rounded-lg border border-zinc-800 bg-zinc-950 px-3 py-2.5 text-base leading-relaxed text-zinc-100 placeholder-zinc-400 sm:text-sm transition-colors focus:border-amber-400/60 focus:outline-none"
                            />
                            <p v-if="form.errors.prompt" class="text-xs text-rose-400">{{ form.errors.prompt }}</p>

                            <!-- Subtle test keyword shortcuts -->
                            <div role="group" aria-label="Test tags" class="flex flex-wrap items-center gap-1 pt-0.5">
                                <span class="hidden text-[11px] text-zinc-400 min-[375px]:inline">Test tags</span>
                                <button
                                    v-for="tag in showAllTags ? testKeywords : testKeywords.slice(0, 2)"
                                    :key="tag"
                                    type="button"
                                    class="rounded border border-zinc-800/80 bg-zinc-950 px-1.5 py-1.5 font-mono text-[11px] text-zinc-400 transition-colors hover:border-zinc-700 hover:text-zinc-200"
                                    @click="appendKeyword(tag)"
                                >
                                    {{ tag }}
                                </button>
                                <button
                                    type="button"
                                    :aria-expanded="showAllTags"
                                    class="inline-flex items-center gap-1 rounded px-1.5 py-2 text-[11px] font-medium text-zinc-300 hover:bg-zinc-800"
                                    @click="showAllTags = !showAllTags"
                                >
                                    {{ showAllTags ? 'Fewer tags' : 'More tags' }}
                                    <ChevronUp v-if="showAllTags" class="size-3" />
                                    <ChevronDown v-else class="size-3" />
                                </button>
                            </div>
                        </div>

                        <!-- Size Selector -->
                        <div class="space-y-1.5">
                            <p id="dimensions-label" class="text-xs font-medium text-zinc-300">Dimensions</p>
                            <div role="group" aria-labelledby="dimensions-label" class="grid grid-cols-3 gap-2">
                                <button
                                    v-for="size in options.sizes"
                                    :key="size.value"
                                    :aria-pressed="form.size === size.value"
                                    type="button"
                                    :class="[
                                        'flex flex-col items-center gap-1.5 rounded-lg border px-1 py-2 text-center transition-colors',
                                        form.size === size.value
                                            ? 'border-amber-400/60 bg-amber-400/10 text-amber-200'
                                            : 'border-zinc-800 bg-zinc-950/70 text-zinc-400 hover:border-zinc-700 hover:text-zinc-200',
                                    ]"
                                    @click="form.size = size.value"
                                >
                                    <span
                                        :class="[
                                            'rounded-[2px] border',
                                            form.size === size.value ? 'border-amber-300/70 bg-amber-300/15' : 'border-zinc-700 bg-zinc-900',
                                            size.value === '1024x1024' ? 'h-4 w-4' : size.value === '1536x1024' ? 'h-3.5 w-5' : 'h-5 w-3.5',
                                        ]"
                                    />
                                    <span class="font-mono text-[11px] font-medium">{{ size.value }}</span>
                                    <span class="text-[11px]">{{ size.aspect }}</span>
                                </button>
                            </div>
                            <p v-if="form.errors.size" class="text-xs text-rose-400">{{ form.errors.size }}</p>
                        </div>

                        <!-- Quality Selector -->
                        <div class="space-y-1.5">
                            <p id="quality-label" class="text-xs font-medium text-zinc-300">Quality</p>
                            <div role="group" aria-labelledby="quality-label" class="grid grid-cols-3 gap-2">
                                <button
                                    v-for="quality in options.qualities"
                                    :key="quality.value"
                                    :aria-pressed="form.quality === quality.value"
                                    type="button"
                                    :class="[
                                        'rounded-lg border px-3 py-2 text-xs font-medium transition-colors',
                                        form.quality === quality.value
                                            ? 'border-amber-400/60 bg-amber-400/10 text-amber-200'
                                            : 'border-zinc-800 bg-zinc-950/70 text-zinc-400 hover:border-zinc-700 hover:text-zinc-200',
                                    ]"
                                    @click="form.quality = quality.value"
                                >
                                    {{ quality.label }}
                                </button>
                            </div>
                            <p v-if="form.errors.quality" class="text-xs text-rose-400">{{ form.errors.quality }}</p>
                        </div>

                        <!-- Reference Image URLs -->
                        <div role="group" aria-labelledby="references-label" class="space-y-2">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-1.5">
                                    <span id="references-label" class="text-xs font-medium text-zinc-300">Reference images</span>
                                    <span class="text-[11px] text-zinc-400">({{ form.reference_images.length }}/4)</span>
                                </div>
                                <button
                                    v-if="form.reference_images.length < 4"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-md border border-zinc-800 bg-zinc-950 px-2 py-1 text-[11px] font-medium text-zinc-300 transition-colors hover:border-zinc-700 hover:text-zinc-100"
                                    @click="addReferenceUrl"
                                >
                                    <ImagePlus class="h-3 w-3" />
                                    Add URL
                                </button>
                            </div>

                            <div v-if="form.reference_images.length > 0" class="space-y-2">
                                <div
                                    v-for="(_, index) in form.reference_images"
                                    :key="index"
                                    class="space-y-1"
                                >
                                    <div class="flex items-center gap-1.5">
                                        <input
                                            v-model="form.reference_images[index]"
                                            :name="`reference_images[${index}]`"
                                            type="url"
                                            :aria-label="`Reference image URL ${index + 1}`"
                                            placeholder="https://example.com/reference.png"
                                            class="min-w-0 flex-1 rounded-lg border border-zinc-800 bg-zinc-950 px-2.5 py-1.5 font-mono text-base text-zinc-200 placeholder-zinc-400 sm:text-xs focus:border-amber-400/60 focus:outline-none"
                                        />
                                        <button
                                            type="button"
                                            title="Remove reference URL"
                                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-zinc-800 bg-zinc-950 text-zinc-400 transition-colors hover:border-rose-500/40 hover:text-rose-300"
                                            @click="removeReferenceUrl(index)"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                    <p v-if="form.errors[`reference_images.${index}`]" class="text-[11px] text-rose-400">
                                        {{ form.errors[`reference_images.${index}`] }}
                                    </p>
                                </div>
                            </div>
                            <p v-else class="text-[11px] text-zinc-400">
                                Each public image URL adds {{ pricing?.tokens?.per_reference_image ?? 765 }} input tokens.
                            </p>
                            <p v-if="form.errors.reference_images" class="text-xs text-rose-400">{{ form.errors.reference_images }}</p>
                        </div>

                        <!-- Live Cost Breakdown Card -->
                        <div v-if="estimate" class="rounded-lg border border-zinc-800 bg-zinc-950/90 p-3.5">
                            <div class="flex flex-wrap items-start justify-between gap-2" aria-live="polite" aria-atomic="true">
                                <div>
                                    <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400">Estimated cost</p>
                                    <p class="mt-0.5 font-mono text-base font-semibold tabular-nums text-zinc-100 sm:text-lg">
                                        {{ estimate.expectedBilledDisplay }}
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400">Max hold</p>
                                    <p class="mt-0.5 font-mono text-base font-medium tabular-nums text-amber-300 sm:text-lg">
                                        {{ estimate.maxBilledDisplay }}
                                    </p>
                                </div>
                            </div>

                            <!-- Insufficient balance banner -->
                            <div
                                v-if="!canAfford || form.errors.balance"
                                class="mt-3 flex items-center justify-between gap-3 rounded-lg border border-amber-400/30 bg-amber-400/10 px-3 py-2.5 text-xs text-amber-200"
                            >
                                <span>{{ form.errors.balance || `Balance (${balance.display}) is below the ${estimate?.maxBilledDisplay} max hold.` }}</span>
                                <button
                                    type="button"
                                    class="inline-flex shrink-0 items-center gap-1 rounded-md bg-amber-400 px-2.5 py-1 text-[11px] font-semibold text-zinc-950 hover:bg-amber-300"
                                    @click="openBuyCredits"
                                >
                                    <Plus class="h-3 w-3" />
                                    Buy
                                </button>
                            </div>

                            <button
                                type="submit"
                                :disabled="!canSubmit"
                                class="mt-3 flex w-full items-center justify-center gap-2 rounded-lg bg-amber-400 px-4 py-3 text-sm font-semibold text-zinc-950 transition-colors hover:bg-amber-300 disabled:cursor-not-allowed disabled:bg-zinc-800 disabled:text-zinc-400"
                            >
                                <Loader2 v-if="form.processing" class="h-3.5 w-3.5 animate-spin" />
                                <Sparkles v-else class="h-3.5 w-3.5" />
                                <span>{{ form.processing ? 'Submitting...' : 'Generate demo image' }}</span>
                            </button>

                            <button
                                type="button"
                                class="mt-2.5 flex w-full items-center justify-between border-t border-zinc-800/80 pt-2 text-[11px] text-zinc-400 transition-colors hover:text-zinc-200"
                                :aria-expanded="showBreakdown"
                                @click="showBreakdown = !showBreakdown"
                            >
                                <span class="inline-flex items-center gap-1">
                                    <Info class="h-3 w-3" />
                                    Token & rate breakdown
                                </span>
                                <ChevronUp v-if="showBreakdown" class="h-3.5 w-3.5" />
                                <ChevronDown v-else class="h-3.5 w-3.5" />
                            </button>

                            <dl v-if="showBreakdown" class="mt-2.5 space-y-1.5 text-[11px]">
                                <div class="flex items-center justify-between text-zinc-400">
                                    <dt>Input text ({{ estimate.expectedInputTextTokens }}–{{ estimate.maxInputTextTokens }} tok @ ${{ pricing.rates.input_text_tokens }}/1M)</dt>
                                    <dd class="font-mono tabular-nums text-zinc-300">±15%</dd>
                                </div>
                                <div v-if="estimate.inputImageTokens > 0" class="flex items-center justify-between text-zinc-400">
                                    <dt>Reference images ({{ estimate.inputImageTokens.toLocaleString() }} tok @ ${{ pricing.rates.input_image_tokens }}/1M)</dt>
                                    <dd class="font-mono tabular-nums text-zinc-300">exact</dd>
                                </div>
                                <div class="flex items-center justify-between text-zinc-400">
                                    <dt>Output image ({{ estimate.outputTokens.toLocaleString() }} tok @ ${{ pricing.rates.output_tokens }}/1M)</dt>
                                    <dd class="font-mono tabular-nums text-zinc-300">exact</dd>
                                </div>
                                <div class="flex items-center justify-between text-zinc-400">
                                    <dt>Reasoning ({{ estimate.minReasoningTokens.toLocaleString() }}–{{ estimate.maxReasoningTokens.toLocaleString() }} tok @ ${{ pricing.rates.reasoning_tokens }}/1M)</dt>
                                    <dd class="font-mono tabular-nums text-zinc-300">variable</dd>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-x-2 border-t border-zinc-800/70 pt-1.5 text-zinc-400">
                                    <dt>Provider base (est / max)</dt>
                                    <dd class="font-mono tabular-nums text-zinc-300">{{ estimate.expectedProviderDisplay }} / {{ estimate.maxProviderDisplay }}</dd>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-x-2 text-zinc-400">
                                    <dt>Studio markup (+{{ estimate.markupPercent }}%)</dt>
                                    <dd class="font-mono tabular-nums text-zinc-300">included above</dd>
                                </div>
                            </dl>

                            <p class="mt-2.5 border-t border-zinc-800/70 pt-2 text-[11px] leading-relaxed text-zinc-400">
                                Includes a {{ pricing?.markup_percent ?? 25 }}% studio fee. Unused credits are returned automatically. Failed generations get a full refund.
                            </p>
                        </div>
                    </form>
                </div>
            </section>

            <section class="min-w-0 space-y-4 lg:col-span-7 xl:col-span-8">
                <PosterStudio ref="posters" :prompt="posterPrompt" :size="form.size" />
                <div ref="gallery" class="flex scroll-mt-28 flex-wrap items-center justify-between gap-3 md:scroll-mt-20">
                    <div class="flex items-center gap-3">
                        <h2 class="text-sm font-semibold tracking-tight text-zinc-100">Pixelforge generations</h2>
                        <span class="rounded-full border border-zinc-800 bg-zinc-900 px-2 py-0.5 font-mono text-[11px] tabular-nums text-zinc-400">
                            {{ generations.length }}
                        </span>
                        <span
                            v-if="hasActiveGenerations"
                            class="inline-flex items-center gap-1.5 rounded-full border border-amber-400/25 bg-amber-400/10 px-2.5 py-0.5 text-[11px] text-amber-300"
                        >
                            <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-amber-400" />
                            Live syncing ({{ activeCount }})
                        </span>
                    </div>

                    <div class="flex items-center gap-1 rounded-lg border border-zinc-800/80 bg-zinc-900/60 p-0.5">
                        <button
                            v-for="tab in [
                                { id: 'all', label: 'All' },
                                { id: 'active', label: 'Active' },
                                { id: 'succeeded', label: 'Succeeded' },
                                { id: 'failed', label: 'Failed' },
                            ]"
                            :key="tab.id"
                            :aria-pressed="filterStatus === tab.id"
                            type="button"
                            :class="[
                                'rounded-md px-2.5 py-2 text-xs font-medium transition-colors',
                                filterStatus === tab.id
                                    ? 'bg-zinc-800 text-zinc-100'
                                    : 'text-zinc-400 hover:text-zinc-200',
                            ]"
                            @click="filterStatus = tab.id"
                        >
                            {{ tab.label }}
                        </button>
                    </div>
                </div>

                <div
                    v-if="filteredGenerations.length === 0"
                    class="flex min-h-[380px] flex-col items-center justify-center rounded-xl border border-dashed border-zinc-800/90 bg-zinc-900/20 p-10 text-center"
                >
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl border border-zinc-800 bg-zinc-900 text-zinc-400">
                        <Sparkles class="h-5 w-5" />
                    </span>
                    <p class="mt-3 text-sm font-medium text-zinc-300">
                        {{ filterStatus === 'all' ? 'No generations yet' : `No ${filterStatus} generations` }}
                    </p>
                    <p class="mt-1 max-w-xs text-xs text-zinc-400">
                        {{ filterStatus === 'all' ? 'Enter a prompt to preview the cost, then generate your first image.' : 'Choose All to see your full history.' }}
                    </p>
                </div>

                <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <GenerationCard
                        v-for="generation in filteredGenerations"
                        :key="generation.id"
                        :generation="generation"
                        @inspect="inspectGeneration"
                        @design="posters.edit(generation)"
                        @retried="showLatestGeneration"
                    />
                </div>
            </section>
        </div>

        <!-- Lightbox / Usage Details Modal -->
        <StudioDialog
            v-if="inspectedGeneration"
            wide
            title="Pixelforge image and receipt"
            @close="inspectedGeneration = null"
        >
            <template #subtitle>
                <p v-if="inspectedGeneration.provider_id" class="mt-1 font-mono text-[11px] wrap-anywhere text-zinc-400">
                    {{ inspectedGeneration.provider_id }}
                </p>
            </template>
            <div class="grid grid-cols-1 md:grid-cols-12">
                <div class="flex items-center justify-center bg-zinc-950 p-4 md:col-span-7">
                    <img
                        v-if="inspectedGeneration.image_url && !inspectedGeneration.is_image_expired && !inspectedImageFailed"
                        :src="inspectedGeneration.image_url"
                        :alt="inspectedGeneration.prompt"
                        class="max-h-[38dvh] w-auto rounded-lg object-contain md:max-h-[70dvh]"
                        @error="inspectedImageFailed = true"
                    />
                    <div v-else class="flex flex-col items-center gap-2 py-16 text-center">
                        <ImageOff class="h-7 w-7 text-zinc-400" />
                        <p class="text-xs text-zinc-400">{{ inspectedGeneration.is_image_expired ? 'Image link expired.' : 'Image unavailable.' }}</p>
                    </div>
                </div>

                <div class="min-w-0 space-y-4 border-t border-zinc-800 p-4 sm:p-5 md:col-span-5 md:border-t-0 md:border-l">
                    <p class="rounded-lg border border-zinc-800 bg-zinc-950/70 p-3 text-xs leading-relaxed wrap-anywhere text-zinc-200">
                        {{ inspectedGeneration.prompt }}
                    </p>

                    <dl class="space-y-2 text-xs">
                        <div class="flex flex-wrap justify-between gap-x-2 gap-y-1">
                            <dt class="text-zinc-400">Size and quality</dt>
                            <dd class="font-mono text-zinc-200">{{ inspectedGeneration.size }} · {{ inspectedGeneration.quality }}</dd>
                        </div>
                        <div class="flex flex-wrap justify-between gap-x-2 gap-y-1">
                            <dt class="text-zinc-400">Estimated user cost</dt>
                            <dd class="font-mono tabular-nums text-zinc-300">{{ formatExactNanodollars(inspectedGeneration.estimated_billed_nanodollars) }}</dd>
                        </div>
                        <div class="flex flex-wrap justify-between gap-x-2 gap-y-1">
                            <dt class="text-zinc-400">Held maximum</dt>
                            <dd class="font-mono tabular-nums text-zinc-300">{{ formatExactNanodollars(inspectedGeneration.held_cost_nanodollars) }}</dd>
                        </div>
                        <div class="flex flex-wrap justify-between gap-x-2 gap-y-1 border-t border-zinc-800 pt-2">
                            <dt class="text-zinc-400">Provider cost (exact)</dt>
                            <dd class="font-mono tabular-nums text-zinc-300">{{ inspectedGeneration.provider_cost_exact }}</dd>
                        </div>
                        <div class="flex flex-wrap justify-between gap-x-2 gap-y-1">
                            <dt class="font-medium text-zinc-200">Billed to user (exact)</dt>
                            <dd class="font-mono font-semibold tabular-nums text-amber-300">{{ inspectedGeneration.billed_cost_exact }}</dd>
                        </div>
                    </dl>

                    <div v-if="inspectedGeneration.usage" class="space-y-1.5 border-t border-zinc-800 pt-3">
                        <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400">Settled token usage</p>
                        <dl class="space-y-1 text-xs">
                            <div class="flex justify-between text-zinc-400">
                                <dt>Input text</dt>
                                <dd class="font-mono tabular-nums text-zinc-200">{{ inspectedGeneration.usage.input_text_tokens.toLocaleString() }}</dd>
                            </div>
                            <div class="flex justify-between text-zinc-400">
                                <dt>Input images</dt>
                                <dd class="font-mono tabular-nums text-zinc-200">{{ inspectedGeneration.usage.input_image_tokens.toLocaleString() }}</dd>
                            </div>
                            <div class="flex justify-between text-zinc-400">
                                <dt>Output</dt>
                                <dd class="font-mono tabular-nums text-zinc-200">{{ inspectedGeneration.usage.output_tokens.toLocaleString() }}</dd>
                            </div>
                            <div class="flex justify-between text-zinc-400">
                                <dt>Reasoning</dt>
                                <dd class="font-mono tabular-nums text-zinc-200">{{ inspectedGeneration.usage.reasoning_tokens.toLocaleString() }}</dd>
                            </div>
                            <div class="flex justify-between border-t border-zinc-800/70 pt-1 font-medium text-zinc-200">
                                <dt>Total tokens</dt>
                                <dd class="font-mono tabular-nums">{{ inspectedGeneration.usage.total_tokens.toLocaleString() }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>
        </StudioDialog>
    </StudioLayout>
</template>
