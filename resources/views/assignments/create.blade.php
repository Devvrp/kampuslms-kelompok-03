<x-layout>
    @php
        $routePrefix = auth()->user()->role;
    @endphp

    <div class="mx-auto max-w-4xl px-4 py-8">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-slate-900">Tambah Tugas</h1>
            <p class="mt-2 text-sm text-slate-500">
                Mata Kuliah: <span class="font-medium text-slate-700">{{ $course->name }}</span>
            </p>
        </div>

        <form
            action="{{ route($routePrefix . '.courses.assignments.store', $course) }}"
            method="POST"
            class="space-y-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8"
        >
            @csrf

            <div>
                <label for="title" class="mb-2 block text-sm font-semibold text-slate-700">
                    Judul Tugas
                </label>
                <input
                    type="text"
                    id="title"
                    name="title"
                    value="{{ old('title') }}"
                    required
                    placeholder="Masukkan judul tugas"
                    class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm placeholder:text-slate-400 focus:border-slate-500 focus:outline-none focus:ring-4 focus:ring-slate-100"
                >
                @error('title')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="instructions" class="mb-2 block text-sm font-semibold text-slate-700">
                    Instruksi
                </label>
                <textarea
                    id="instructions"
                    name="instructions"
                    rows="5"
                    required
                    placeholder="Tuliskan instruksi pengerjaan tugas..."
                    class="block min-h-36 w-full resize-y rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm placeholder:text-slate-400 focus:border-slate-500 focus:outline-none focus:ring-4 focus:ring-slate-100"
                >{{ old('instructions') }}</textarea>
                @error('instructions')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="due_at" class="mb-2 block text-sm font-semibold text-slate-700">
                    Deadline
                </label>
                <input
                    type="datetime-local"
                    id="due_at"
                    name="due_at"
                    value="{{ old('due_at') }}"
                    required
                    class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm focus:border-slate-500 focus:outline-none focus:ring-4 focus:ring-slate-100"
                >
                @error('due_at')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="max_score" class="mb-2 block text-sm font-semibold text-slate-700">
                    Nilai Maksimum
                </label>
                <input
                    type="number"
                    id="max_score"
                    name="max_score"
                    value="{{ old('max_score', 100) }}"
                    min="0"
                    max="100"
                    required
                    class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm focus:border-slate-500 focus:outline-none focus:ring-4 focus:ring-slate-100"
                >
                @error('max_score')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="mb-2 block text-sm font-semibold text-slate-700">
                    Pengumpulan Terlambat
                </label>

                <input type="hidden" name="allow_late" value="0">

                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600 transition hover:bg-slate-100">
                    <input
                        type="checkbox"
                        name="allow_late"
                        value="1"
                        {{ old('allow_late', '1') == '1' ? 'checked' : '' }}
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-slate-800 focus:ring-2 focus:ring-slate-300"
                    >
                    <span>Izinkan mahasiswa mengumpulkan setelah deadline</span>
                </label>

                @error('allow_late')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="status" class="mb-2 block text-sm font-semibold text-slate-700">
                    Status
                </label>
                <select
                    id="status"
                    name="status"
                    required
                    class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm focus:border-slate-500 focus:outline-none focus:ring-4 focus:ring-slate-100"
                >
                    <option value="draft" {{ old('status', 'draft') === 'draft' ? 'selected' : '' }}>Draft</option>
                    <option value="published" {{ old('status') === 'published' ? 'selected' : '' }}>Published</option>
                </select>
                @error('status')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-6 sm:flex-row sm:items-center sm:justify-between">
                <a
                    href="{{ route($routePrefix . '.courses.assignments.index', $course) }}"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900"
                >
                    Kembali
                </a>

                <button
                    type="submit"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl bg-slate-800 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-700 focus:outline-none focus:ring-4 focus:ring-slate-200"
                >
                    Simpan Tugas
                </button>
            </div>
        </form>
    </div>
</x-layout>