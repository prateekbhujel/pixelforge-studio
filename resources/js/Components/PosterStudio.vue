<script setup>
import { ref, shallowRef, watch } from 'vue';
import { ImagePlus, Pencil, Shuffle } from '@lucide/vue';
import PosterPreview from './PosterPreview.vue';
import StudioDialog from './StudioDialog.vue';
import { formats, posterFromPrompt } from '../lib/poster';

const props = defineProps({
    prompt: { type: String, required: true },
    size: { type: String, required: true },
});

const editorOpen = ref(false);
const design = ref(posterFromPrompt(props.prompt, props.size));
const photo = shallowRef(null);
const photoPicker = ref(null);
const error = ref('');
const loadingPhoto = ref(false);
const backgrounds = { phewa: 'Phewa Lake', landscape: 'Mountains', graphic: 'Sound waves' };

watch(() => props.prompt, prompt => {
    design.value = posterFromPrompt(prompt, props.size);
});
watch(() => props.size, size => {
    design.value.size = size;
});

function edit(generation) {
    if (generation) design.value = posterFromPrompt(generation.prompt, generation.size);
    error.value = '';
    editorOpen.value = true;
}
defineExpose({ edit });

async function importPhoto(event) {
    const file = event.target.files[0];
    if (!file) return;
    event.target.value = '';
    error.value = '';
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 10 * 1024 * 1024) {
        error.value = 'Choose a JPEG, PNG or WebP up to 10 MB.';
        return;
    }
    loadingPhoto.value = true;
    try {
        const image = await createImageBitmap(file);
        photo.value?.close();
        photo.value = image;
        design.value.art = 'photo';
    } catch {
        error.value = 'This photo could not be opened. Try another file.';
    } finally {
        loadingPhoto.value = false;
    }
}
</script>

<template>
    <section class="overflow-hidden rounded-xl border border-zinc-800 bg-zinc-900/60" aria-label="Poster designer">
        <div class="grid sm:grid-cols-[minmax(0,1fr)_minmax(16rem,1.1fr)]">
            <PosterPreview :design="design" :photo="photo" compact>
                <div class="space-y-1">
                    <h2 class="flex flex-wrap items-center gap-2 text-sm font-semibold">
                        Poster designer
                        <span class="rounded bg-emerald-400/10 px-1.5 py-0.5 text-[11px] font-medium text-emerald-300">Free</span>
                    </h2>
                    <p class="text-xs leading-relaxed text-zinc-400">
                        Type a headline in the prompt. Add a <span class="font-mono text-amber-300">|</span> for event details, or customize the artwork and text here.
                    </p>
                </div>
                <button type="button" class="flex min-h-10 w-full items-center justify-center gap-2 rounded-lg border border-zinc-700 bg-zinc-900 px-3 text-xs font-medium hover:border-zinc-500" @click="edit()">
                    <Pencil class="size-3.5" /> Edit poster
                </button>
            </PosterPreview>
        </div>

        <StudioDialog v-if="editorOpen" wide title="Edit poster" @close="editorOpen = false">
            <template #subtitle>
                <p class="text-xs text-zinc-400">Designed in this browser. No credits used.</p>
            </template>
            <div class="grid md:grid-cols-[minmax(0,1fr)_21rem]">
                <PosterPreview :design="design" :photo="photo" />
                <div class="space-y-4 p-4 text-xs sm:p-5">
                    <fieldset>
                        <legend class="mb-1.5 font-medium text-zinc-300">Background</legend>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="(name, key) in backgrounds"
                                :key="key"
                                type="button"
                                :aria-pressed="design.art === key"
                                class="min-h-9 rounded-lg border border-zinc-700 px-2 hover:border-zinc-500 aria-pressed:border-amber-400/60 aria-pressed:bg-amber-400/10 aria-pressed:text-amber-200"
                                @click="design.art = key"
                            >{{ name }}</button>
                            <button
                                v-if="photo"
                                type="button"
                                :aria-pressed="design.art === 'photo'"
                                class="min-h-9 rounded-lg border border-zinc-700 px-2 aria-pressed:border-amber-400/60 aria-pressed:text-amber-200"
                                @click="design.art = 'photo'"
                            >My photo</button>
                            <button
                                v-if="['landscape', 'graphic'].includes(design.art)"
                                type="button"
                                class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-zinc-700 px-2 hover:border-zinc-500"
                                @click="design.variation++"
                            ><Shuffle class="size-3.5" /> Variation</button>
                        </div>
                    </fieldset>
                    <div>
                        <button type="button" :disabled="loadingPhoto" class="inline-flex min-h-9 items-center gap-2 font-medium text-amber-300 hover:underline" @click="photoPicker.click()">
                            <ImagePlus class="size-4" /> {{ photo ? 'Replace photo' : 'Use my photo' }}
                        </button>
                        <input ref="photoPicker" type="file" name="poster-photo" aria-label="Poster photo" accept="image/png,image/jpeg,image/webp" hidden @change="importPhoto" />
                        <p class="text-[11px] leading-relaxed text-zinc-400">Photos stay on this device. Up to 10 MB.</p>
                        <p v-if="error" role="alert" class="text-rose-300">{{ error }}</p>
                    </div>
                    <label v-for="(field, key) in {
                        label: { name: 'Top line', placeholder: 'Location or brand', limit: 42 },
                        title: { name: 'Headline', placeholder: 'Event or story title', limit: 72 },
                        caption: { name: 'Details', placeholder: 'Date, time or call to action', limit: 84 },
                    }" :key="key" class="grid gap-1.5 font-medium text-zinc-300">
                        {{ field.name }}
                        <input
                            v-model="design[key]"
                            :name="'poster-' + key"
                            :maxlength="field.limit"
                            :placeholder="field.placeholder"
                            class="min-w-0 rounded-lg border border-zinc-700 bg-zinc-950 px-2.5 py-2 text-base text-zinc-100 placeholder-zinc-500 focus:border-amber-400 focus:outline-none sm:text-sm"
                        />
                    </label>
                    <fieldset>
                        <legend class="mb-1.5 font-medium text-zinc-300">Format</legend>
                        <div class="grid grid-cols-3 gap-1.5">
                            <button
                                v-for="(format, key) in formats"
                                :key="key"
                                type="button"
                                :aria-pressed="design.size === key"
                                class="min-h-10 rounded-lg border border-zinc-700 px-2 hover:border-zinc-500 aria-pressed:border-amber-400/60 aria-pressed:bg-amber-400/10 aria-pressed:text-amber-200"
                                @click="design.size = key"
                            >{{ format }}</button>
                        </div>
                    </fieldset>
                    <p class="text-[11px] leading-relaxed text-zinc-400">
                        {{ design.art === 'phewa' ? 'Phewa Lake uses a built-in AI illustration.' : design.art === 'photo' ? 'Your photo is cropped to fit.' : 'Artwork is drawn from the headline. Try a variation for a different look.' }}
                        Download to keep your edits.
                    </p>
                </div>
            </div>
        </StudioDialog>
    </section>
</template>
