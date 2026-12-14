<!DOCTYPE html>
<html lang="en" class="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Access denied · Pixelforge Studio</title>
        @vite('resources/css/app.css')
    </head>
    <body class="grid min-h-dvh place-items-center bg-zinc-950 p-6 text-center font-sans text-zinc-100">
        <main class="max-w-sm">
            <p class="font-mono text-sm text-amber-300">403</p>
            <h1 class="mt-3 text-xl font-semibold">Access denied</h1>
            <p class="mt-2 text-sm text-zinc-400">
                {{ request()->routeIs('admin.*') ? 'Only administrators can view this report.' : 'This account does not have access to this page.' }}
            </p>
            <a href="{{ route('studio.index') }}" class="mt-6 inline-block rounded-lg bg-amber-400 px-4 py-3 text-sm font-semibold text-zinc-950 hover:bg-amber-300">
                Back to studio
            </a>
        </main>
    </body>
</html>
