<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Sparkles } from '@lucide/vue';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

function submit() {
    form.post('/register', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head title="Create account" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-zinc-950 px-4 py-12">
        <div class="w-full max-w-sm space-y-6">
            <div class="flex flex-col items-center gap-2 text-center">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-amber-400/30 bg-amber-400/10 text-amber-300">
                    <Sparkles class="h-5 w-5" />
                </span>
                <h1 class="text-lg font-semibold tracking-tight text-zinc-100">Create your studio account</h1>
                <p class="text-xs text-zinc-400">Add simulated credits inside the studio to start generating.</p>
            </div>

            <form
                class="space-y-4 rounded-xl border border-zinc-800/80 bg-zinc-900/60 p-6"
                @submit.prevent="submit"
            >
                <div class="space-y-1.5">
                    <label for="name" class="text-xs font-medium text-zinc-300">Name</label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        required
                        autofocus
                        autocomplete="name"
                        class="w-full rounded-lg border border-zinc-800 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder-zinc-600 focus:border-amber-400/60 focus:outline-none"
                    />
                    <p v-if="form.errors.name" class="text-xs text-rose-400">{{ form.errors.name }}</p>
                </div>

                <div class="space-y-1.5">
                    <label for="email" class="text-xs font-medium text-zinc-300">Email</label>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        required
                        autocomplete="username"
                        class="w-full rounded-lg border border-zinc-800 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder-zinc-600 focus:border-amber-400/60 focus:outline-none"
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
                        autocomplete="new-password"
                        class="w-full rounded-lg border border-zinc-800 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder-zinc-600 focus:border-amber-400/60 focus:outline-none"
                    />
                    <p v-if="form.errors.password" class="text-xs text-rose-400">{{ form.errors.password }}</p>
                </div>

                <div class="space-y-1.5">
                    <label for="password_confirmation" class="text-xs font-medium text-zinc-300">Confirm password</label>
                    <input
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="w-full rounded-lg border border-zinc-800 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder-zinc-600 focus:border-amber-400/60 focus:outline-none"
                    />
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-lg bg-zinc-100 px-4 py-2.5 text-xs font-semibold text-zinc-950 transition-colors hover:bg-white disabled:opacity-50"
                >
                    {{ form.processing ? 'Creating account...' : 'Create account' }}
                </button>
            </form>

            <p class="text-center text-xs text-zinc-500">
                Already have an account?
                <Link href="/login" class="font-medium text-zinc-200 underline underline-offset-4 hover:text-amber-300">
                    Sign in
                </Link>
            </p>
        </div>
    </div>
</template>
