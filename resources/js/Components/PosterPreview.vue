<script setup>
import { ref, watch } from 'vue';
import { Download } from '@lucide/vue';
import lakeUrl from '../../images/phewa-sunrise.webp';
import { drawPoster } from '../lib/posterCanvas';
import { posterFilename } from '../lib/poster';

const props = defineProps({
    design: { type: Object, required: true },
    photo: { type: Object, default: null },
    compact: Boolean,
});

const canvas = ref(null);
const ready = ref(false);
const error = ref('');
const lake = new Image();

watch([() => props.design, () => props.photo], (_, __, cleanup) => {
    ready.value = false;
    error.value = '';
    let cancelled = false;
    const timer = setTimeout(async () => {
        try {
            if (props.design.art === 'phewa' && !lake.src) lake.src = lakeUrl;
            await Promise.all([
                props.design.art === 'phewa' && lake.decode(),
                document.fonts.ready,
            ]);
            if (cancelled) return;
            drawPoster(canvas.value, props.design, props.design.art === 'phewa' ? lake : props.photo);
            ready.value = true;
        } catch {
            if (!cancelled) error.value = 'Preview unavailable. Try another background.';
        }
    }, 100);
    cleanup(() => {
        cancelled = true;
        clearTimeout(timer);
    });
}, { immediate: true, deep: true });

function download() {
    if (!ready.value) return;
    const filename = posterFilename(props.design);
    canvas.value.toBlob(blob => {
        if (!blob) {
            error.value = 'Could not export this design. Try a smaller photo.';
            return;
        }
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filename;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 60000);
    }, 'image/png');
}
</script>

<template>
    <div :class="compact ? 'contents' : 'flex flex-col items-center gap-3 bg-zinc-950 p-3 sm:p-5'">
        <div class="flex min-w-0 items-center justify-center" :class="compact ? 'bg-zinc-950 p-2 sm:p-3' : 'w-full flex-1'">
            <p v-if="error" role="alert" class="text-xs text-rose-300">{{ error }}</p>
            <canvas
                v-show="!error"
                ref="canvas"
                role="img"
                :aria-label="'Poster preview: ' + design.title"
                :style="{ aspectRatio: design.size.replace('x', '/') }"
                :class="['h-auto max-w-full rounded-md object-contain shadow-lg', compact ? 'max-h-48' : 'max-h-[37dvh] md:max-h-[62dvh]']"
            />
        </div>
        <div :class="compact ? 'min-w-0 space-y-3 p-4 sm:p-5' : 'w-full'">
            <slot />
            <button
                type="button"
                :disabled="!ready"
                class="inline-flex min-h-10 w-full flex-wrap items-center justify-center gap-x-2 gap-y-1 rounded-lg bg-amber-400 px-3 py-2 text-xs font-semibold text-zinc-950 transition-colors hover:bg-amber-300 disabled:opacity-60"
                @click="download"
            >
                <Download class="size-4" /> Download PNG
                <span class="font-mono text-[11px]">{{ design.size.replace('x', ' × ') }}</span>
            </button>
        </div>
    </div>
</template>
