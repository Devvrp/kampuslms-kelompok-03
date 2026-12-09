
<div class="space-y-6">
    @if (session()->has('success'))
        <div role="status"
             class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @if ($existingSubmission)
        <section class="rounded-xl border border-slate-200 bg-slate-50 p-5">
            <h3 class="mb-4 text-lg font-semibold text-slate-800">
                Submission Sebelumnya
            </h3>

            <div class="space-y-3 text-sm">
                <div>
                    <p class="font-medium text-slate-500">Nama Berkas</p>
                    <p class="mt-1 break-all text-slate-800">
                        {{ $existingSubmission->original_name }}
                    </p>
                </div>

                @can('download', $existingSubmission)
                    <a href="{{ route('submissions.download', $existingSubmission) }}"
                       class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 font-medium text-slate-700 transition hover:bg-slate-100">
                        Unduh Berkas
                    </a>
                @endcan

                <div>
                    <p class="font-medium text-slate-500">Waktu Pengumpulan</p>
                    <p class="mt-1 text-slate-800">
                        {{ $existingSubmission->submitted_at?->format('d/m/Y H:i') }}
                    </p>
                </div>

                {{-- Status pengumpulan --}}
<div>
    <p class="font-medium text-slate-500">Status</p>

    @if ($existingSubmission->is_late)
        <p class="mt-1 text-sm font-semibold text-amber-700">
            Terlambat
        </p>
    @else
        <p class="mt-1 text-sm font-semibold text-green-700">
            Tepat waktu
        </p>
    @endif
</div>

            <p class="mt-4 border-t border-slate-200 pt-4 text-sm text-slate-600">
                Untuk mengumpulkan ulang, pilih berkas pengganti melalui formulir di bawah.
            </p>
        </section>
    @endif

    <section>
        <div class="mb-5">
            <h3 class="text-lg font-semibold text-slate-800">
                {{ $existingSubmission ? 'Kumpulkan Ulang Tugas' : 'Pengumpulan Tugas' }}
            </h3>
            <p class="mt-1 text-sm text-slate-500">
                Pilih berkas tugas dalam format PDF, DOC, atau DOCX dengan ukuran maksimal 5 MB.
            </p>
        </div>

        <form wire:submit="submit" class="space-y-5">
            <div>
                <label for="submission-file"
                       class="mb-2 block text-sm font-semibold text-slate-700">
                    Berkas Tugas
                </label>

                <input
    id="submission-file"
    type="file"
    wire:model="file"
    accept=".pdf,.doc,.docx"
    required
    class="block w-full cursor-pointer rounded-xl border border-dashed border-slate-300 bg-slate-50 p-3 text-sm text-slate-600 transition hover:border-slate-400 hover:bg-slate-100"
>

                @error('file')
                    <p role="alert" class="mt-2 text-sm text-red-600">
                        {{ $message }}
                    </p>
                @enderror

                <div wire:loading wire:target="file"
                     class="mt-2 rounded-lg bg-blue-50 px-3 py-2 text-sm text-blue-700">
                    Sedang mengunggah berkas...
                </div>
            </div>

            <div>
                <label for="submission-note"
                       class="mb-2 block text-sm font-semibold text-slate-700">
                    Catatan <span class="font-normal text-slate-400">(opsional)</span>
                </label>

                <textarea
                    id="submission-note"
                    wire:model="note"
                    rows="4"
                    placeholder="Tambahkan catatan untuk dosen jika diperlukan..."
                    class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm
                           placeholder:text-slate-400 focus:border-slate-500 focus:outline-none focus:ring-4 focus:ring-slate-100"
                ></textarea>

                @error('note')
                    <p role="alert" class="mt-2 text-sm text-red-600">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <div class="flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs text-slate-500">
                    Pastikan berkas yang dipilih sudah benar.
                </p>

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="submit"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl bg-slate-800 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-700 focus:outline-none focus:ring-4 focus:ring-slate-200 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    {{ $existingSubmission ? 'Kumpulkan Ulang' : 'Kumpulkan Tugas' }}
                </button>
            </div>

            <div wire:loading wire:target="submit"
                 class="rounded-lg bg-blue-50 px-3 py-2 text-sm text-blue-700">
                Sedang memproses pengumpulan tugas...
            </div>
        </form>
    </section>
    <style>
    #submission-file::file-selector-button {
        margin-right: 16px;
        border: none;
        border-radius: 8px;
        background-color: #1e293b;
        padding: 8px 16px;
        color: white;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.15s ease;
    }

    #submission-file::file-selector-button:hover {
        background-color: #334155;
    }
</style>
</div>