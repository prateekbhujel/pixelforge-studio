<script setup>
import { ref } from 'vue';
import { Download } from '@lucide/vue';
import PosterArtwork from './PosterArtwork.vue';

defineProps({
    design: { type: Object, required: true },
    photo: { type: Object, default: null },
    compact: Boolean,
});

const artwork = ref(null);
</script>

<template>
    <div :class="compact ? 'contents' : 'flex flex-col items-center gap-3 bg-zinc-950 p-3 sm:p-5'">
        <div class="flex min-w-0 items-center justify-center" :class="compact ? 'bg-zinc-950 p-2 sm:p-3' : 'w-full flex-1'">
            <PosterArtwork
                ref="artwork"
                :design="design"
                :photo="photo"
                :class="compact ? 'max-h-56' : 'max-h-[37dvh] md:max-h-[62dvh]'"
            />
        </div>
        <div :class="compact ? 'min-w-0 space-y-3 p-4 sm:p-5' : 'w-full'">
            <slot />
            <button
                type="button"
                :disabled="!artwork?.ready"
                class="inline-flex min-h-10 w-full flex-wrap items-center justify-center gap-x-2 gap-y-1 rounded-lg bg-amber-400 px-3 py-2 text-xs font-semibold text-zinc-950 transition-colors hover:bg-amber-300 disabled:opacity-60"
                @click="artwork.download()"
            >
                <Download class="size-4" /> Download PNG
                <span class="font-mono text-[11px]">{{ design.size.replace('x', ' × ') }}</span>
            </button>
        </div>
    </div>
</template>
