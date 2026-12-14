<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import lakeUrl from '../../images/phewa-sunrise.webp';
import { drawPoster } from '../lib/posterCanvas';
import { posterFilename } from '../lib/poster';

const props = defineProps({
    design: { type: Object, required: true },
    photo: { type: Object, default: null },
    thumbnail: Boolean,
});

const canvas = ref(null);
const ready = ref(false);
const error = ref('');
const lake = new Image();

// History can contain 50 jobs. Defer artwork until each card approaches the viewport.
const visible = ref(!props.thumbnail);
let observer;
onMounted(() => {
    if (!props.thumbnail) return;
    observer = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return;
        visible.value = true;
        observer.disconnect();
    }, { rootMargin: '400px' });
    observer.observe(canvas.value);
});
onBeforeUnmount(() => observer?.disconnect());

watch([visible, () => props.design, () => props.photo], (_, __, cleanup) => {
    if (!visible.value) return;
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
            const background = props.design.art === 'phewa' ? lake : props.photo;
            drawPoster(canvas.value, props.design, background, props.thumbnail ? 0.5 : 1);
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

defineExpose({ ready, download });
</script>

<template>
    <div class="flex min-w-0 items-center justify-center">
        <p v-if="error" role="alert" class="p-3 text-xs text-rose-300">{{ error }}</p>
        <canvas
            v-show="!error"
            ref="canvas"
            role="img"
            :aria-label="'Poster preview: ' + design.title"
            :style="{ aspectRatio: design.size.replace('x', '/') }"
            class="h-auto max-h-[inherit] max-w-full rounded-md object-contain"
        />
    </div>
</template>
