
@props(['title' => 'KampusLMS'])

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $title ?? 'KampusLMS' }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-slate-100 pt-14 text-slate-800">

    <nav class="fixed top-0 left-0 right-0 z-50 w-full border-b border-slate-200 bg-white">
        <div class="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-4 px-6 py-4">

            <a
                href="{{ route('dashboard') }}"
                class="{{ request()->routeIs('dashboard')
                    ? 'font-semibold text-slate-900'
                    : 'text-slate-600 hover:text-slate-900' }}
                    transition"
            >
                KampusLMS
            </a>

            <div class="flex flex-wrap items-center gap-4 text-sm font-medium sm:gap-6">

                <a
                    href="{{ route('dashboard') }}"
                    class="text-slate-600 transition hover:text-slate-900"
                >
                    Dashboard
                </a>

                @auth
                    @if (auth()->user()->role === 'admin')
                        <a
                            href="{{ route('admin.courses.index') }}"
                            class="{{ request()->routeIs('admin.courses.*')
                                ? 'font-semibold text-slate-900'
                                : 'text-slate-600 hover:text-slate-900' }} transition"
                        >
                            Mata Kuliah
                        </a>

                        <a
                            href="{{ route('admin.users.index') }}"
                            class="{{ request()->routeIs('admin.users.*')
                                ? 'font-semibold text-slate-900'
                                : 'text-slate-600 hover:text-slate-900' }} transition"
                        >
                            Pengguna
                        </a>

                    @elseif (auth()->user()->role === 'dosen')
                        <a
                            href="{{ route('dosen.courses.index') }}"
                            class="{{ request()->routeIs('dosen.courses.*')
                                ? 'font-semibold text-slate-900'
                                : 'text-slate-600 hover:text-slate-900' }} transition"
                        >
                            Mata Kuliah Saya
                        </a>

                    @elseif (auth()->user()->role === 'mahasiswa')
                        <a
                            href="{{ route('mahasiswa.courses.index') }}"
                            class="{{ request()->routeIs('mahasiswa.courses.*')
                                ? 'font-semibold text-slate-900'
                                : 'text-slate-600 hover:text-slate-900' }} transition"
                        >
                            Mata Kuliah Saya
                        </a>

                        <a
                            href="{{ route('mahasiswa.grades.index') }}"
                            class="{{ request()->routeIs('mahasiswa.grades.*')
                                ? 'font-semibold text-slate-900'
                                : 'text-slate-600 hover:text-slate-900' }} transition"
                        >
                            Nilai Saya
                        </a>
                    @endif
                @endauth

                <a
                    href="{{ route('tentang') }}"
                    class="{{ request()->routeIs('tentang')
                        ? 'font-semibold text-slate-900'
                        : 'text-slate-600 hover:text-slate-900' }} transition"
                >
                    Tentang
                </a>

                @auth
                    @if (auth()->user()->role === 'mahasiswa')
                        <livewire:mahasiswa.notification-bell />
                    @endif
                    <details class="group relative shrink-0">
                        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-lg px-2 py-2 text-sm text-slate-700 transition hover:bg-slate-100 [&::-webkit-details-marker]:hidden">
                            <span class="max-w-[220px] truncate">
                                Hello,
                                <span class="font-semibold text-slate-900">
                                    {{ auth()->user()->name }}
                                </span>
                            </span>
                            <svg
                                class="h-4 w-4 shrink-0 text-slate-500 transition-transform group-open:rotate-180"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="2"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="m19 9-7 7-7-7"
                                />
                            </svg>

                        </summary>

                        <div class="absolute right-0 z-50 mt-2 w-60 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">

                            <div class="border-b border-slate-200 px-4 py-3">
                                <p class="text-sm font-semibold text-slate-900">
                                    {{ auth()->user()->name }}
                                </p>

                                <p class="mt-1 truncate text-xs text-slate-500">
                                    {{ auth()->user()->email }}
                                </p>
                            </div>

                            <div class="p-2">
                                <form action="{{ route('logout') }}" method="POST">
                                    @csrf

                                    <button
                                        type="submit"
                                        class="flex w-full rounded-lg px-3 py-2 text-left text-sm font-medium text-red-600 transition hover:bg-red-50"
                                    >
                                        Logout
                                    </button>
                                </form>
                            </div>

                        </div>

                    </details>
                @endauth

            </div>
        </div>
    </nav>

    <div class="h-14" aria-hidden="true"></div>

    <main class="mx-auto max-w-7xl px-6 py-8">

        @if (session('success'))
            <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ session('error') }}
            </div>
        @endif

        {{ $slot }}

    </main>

</body>
</html>
