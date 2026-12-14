<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { X } from '@lucide/vue';

defineProps({
    title: {
        type: String,
        required: true,
    },
    wide: Boolean,
});

defineEmits(['close']);

const dialog = ref(null);

onMounted(() => dialog.value.showModal());
onBeforeUnmount(() => dialog.value.close());
</script>

<template>
    <dialog
        ref="dialog"
        :aria-label="title"
        :class="[
            'm-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] overflow-y-auto overscroll-contain rounded-xl border border-zinc-800 bg-zinc-900 text-zinc-100 shadow-2xl backdrop:bg-black/80 backdrop:backdrop-blur-sm',
            wide ? 'max-w-4xl' : 'max-w-md',
        ]"
        @cancel.prevent="$emit('close')"
        @click.self="$emit('close')"
    >
        <div class="sticky top-0 z-10 flex items-center justify-between gap-2 border-b border-zinc-800 bg-zinc-900 px-4 py-3 sm:px-5">
            <div class="min-w-0">
                <h2 class="text-sm font-semibold">{{ title }}</h2>
                <slot name="subtitle" />
            </div>
            <button
                type="button"
                aria-label="Close"
                class="flex size-9 shrink-0 items-center justify-center rounded-md text-zinc-400 hover:bg-zinc-800 hover:text-zinc-100"
                @click="$emit('close')"
            >
                <X class="size-4" />
            </button>
        </div>
        <slot />
    </dialog>
</template>
