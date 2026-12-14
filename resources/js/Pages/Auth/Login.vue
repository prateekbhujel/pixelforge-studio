<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Sparkles } from '@lucide/vue';

const form = useForm({
    email: '',
    password: '',
    remember: true,
});

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <div class="flex min-h-screen flex-col items-center justify-center bg-zinc-950 px-4 py-12">
        <Head title="Sign in" />
        <div class="w-full max-w-sm space-y-6">
            <div class="flex flex-col items-center gap-2 text-center">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-amber-400/30 bg-amber-400/10 text-amber-300">
                    <Sparkles class="h-5 w-5" />
                </span>
                <h1 class="text-lg font-semibold tracking-tight text-zinc-100">Sign in to Pixelforge Studio</h1>
                <p class="text-xs text-zinc-400">Token-metered image generation with exact nanodollar billing.</p>
            </div>

            <form
                class="space-y-4 rounded-xl border border-zinc-800/80 bg-zinc-900/60 p-6"
                @submit.prevent="submit"
            >
                <div class="space-y-1.5">
                    <label for="email" class="text-xs font-medium text-zinc-300">Email</label>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        required
                        autofocus
                        autocomplete="username"
                        class="w-full rounded-lg border border-zinc-800 bg-zinc-950 px-3 py-2 text-base text-zinc-100 sm:text-sm focus:border-amber-400/60 focus:outline-none"
                    />
                    <p v-if="form.errors.email" class="text-xs text-rose-400">{{ form.errors.email }}</p>
                </div>

                <div class="space-y-1.5">
                    <label for="password" class="text-xs font-medium text-zinc-300">Password</label>
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        required
                        autocomplete="current-password"
                        class="w-full rounded-lg border border-zinc-800 bg-zinc-950 px-3 py-2 text-base text-zinc-100 sm:text-sm focus:border-amber-400/60 focus:outline-none"
                    />
                    <p v-if="form.errors.password" class="text-xs text-rose-400">{{ form.errors.password }}</p>
                </div>

                <label class="flex items-center gap-2 text-xs text-zinc-400">
                    <input
                        v-model="form.remember"
                        name="remember"
                        type="checkbox"
                        class="rounded border-zinc-700 bg-zinc-950 text-amber-400 focus:ring-0"
                    />
                    Keep me signed in
                </label>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-lg bg-zinc-100 px-4 py-2.5 text-xs font-semibold text-zinc-950 transition-colors hover:bg-white disabled:opacity-50"
                >
                    {{ form.processing ? 'Signing in...' : 'Sign in' }}
                </button>
            </form>

            <p class="text-center text-xs text-zinc-400">
                New to Pixelforge Studio?
                <Link href="/register" class="font-medium text-zinc-200 underline underline-offset-4 hover:text-amber-300">
                    Create an account
                </Link>
            </p>
        </div>
    </div>
</template>
