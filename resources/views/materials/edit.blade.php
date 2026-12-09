
<x-layout>
    @php
        $routePrefix = auth()->user()->role;
    @endphp

    <div class="mx-auto max-w-4xl px-4 py-8">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-slate-900">Edit Materi</h1>
            <p class="mt-2 text-sm text-slate-500">
                Mata Kuliah: <span class="font-medium text-slate-700">{{ $course->name }}</span>
            </p>
        </div>

        <form
            action="{{ route($routePrefix . '.materials.update', $material) }}"
            method="POST"
            enctype="multipart/form-data"
            class="space-y-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8"
        >
            @csrf
            @method('PUT')

            <div>
                <label for="title" class="mb-2 block text-sm font-semibold text-slate-700">
                    Judul Materi
                </label>
                <input
                    type="text"
                    id="title"
                    name="title"
                    value="{{ old('title', $material->title) }}"
                    required
                    class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm focus:border-slate-500 focus:outline-none focus:ring-4 focus:ring-slate-100"
                >
                @error('title')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="description" class="mb-2 block text-sm font-semibold text-slate-700">
                    Deskripsi
                </label>
                <textarea
                    id="description"
                    name="description"
                    rows="4"
                    class="block min-h-32 w-full resize-y rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm focus:border-slate-500 focus:outline-none focus:ring-4 focus:ring-slate-100"
                >{{ old('description', $material->description) }}</textarea>
                @error('description')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="type" class="mb-2 block text-sm font-semibold text-slate-700">
                    Tipe Materi
                </label>
                <select
                    id="type"
                    name="type"
                    required
                    class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm focus:border-slate-500 focus:outline-none focus:ring-4 focus:ring-slate-100"
                >
                    <option value="file" {{ old('type', $material->type) === 'file' ? 'selected' : '' }}>File</option>
                    <option value="link" {{ old('type', $material->type) === 'link' ? 'selected' : '' }}>Link</option>
                </select>
                @error('type')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            {{-- Ganti file materi --}}
            <div>
                <label for="file" class="mb-2 block text-sm font-semibold text-slate-700">
                    Ganti File Materi
                </label>

                <input
                    type="file"
                    id="file"
                    name="file"
                    accept=".pdf,.pptx"
                    aria-describedby="file-help"
                    class="block w-full cursor-pointer rounded-xl border border-dashed border-slate-300 bg-slate-50 p-3 text-sm text-slate-600 transition
                           file:mr-4 file:cursor-pointer file:rounded-lg file:border-0
                           file:bg-slate-800 file:px-4 file:py-2 file:text-sm file:font-semibold
                           file:text-white hover:border-slate-400 hover:bg-slate-100
                           hover:file:bg-slate-700"
                >

                <p id="file-help" class="mt-2 text-xs leading-5 text-slate-500">
                    Kosongkan jika ingin mempertahankan file yang sekarang. Format yang diperbolehkan: PDF atau PPTX.
                </p>

                @if ($material->type === 'file' && $material->original_name)
                    <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
                        <span class="font-semibold text-slate-700">File saat ini:</span>
                        <span class="break-all">{{ $material->original_name }}</span>
                    </div>
                @endif

                @error('file')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="external_url" class="mb-2 block text-sm font-semibold text-slate-700">
                    URL Materi
                </label>
                <input
                    type="url"
                    id="external_url"
                    name="external_url"
                    value="{{ old('external_url', $material->external_url) }}"
                    placeholder="https://..."
                    class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm placeholder:text-slate-400 focus:border-slate-500 focus:outline-none focus:ring-4 focus:ring-slate-100"
                >
                @error('external_url')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-6 sm:flex-row sm:items-center sm:justify-between">
                <a
                    href="{{ route($routePrefix . '.materials.show', $material) }}"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900"
                >
                    Batal
                </a>

                <button
                    type="submit"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl bg-slate-800 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-700 focus:outline-none focus:ring-4 focus:ring-slate-200"
                >
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

    {{-- Styling tambahan tombol pilih file --}}
    <style>
        #file::file-selector-button {
            margin-right: 1rem;
            border: 0;
            border-radius: 0.5rem;
            background-color: #1e293b;
            padding: 0.5rem 1rem;
            color: #ffffff;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.15s ease-in-out;
        }

        #file::file-selector-button:hover {
            background-color: #334155;
        }
    </style>
</x-layout>
