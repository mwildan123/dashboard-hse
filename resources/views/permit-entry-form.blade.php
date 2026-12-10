<!--  --><!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Input Data Permit to Entry</title>
        <script src="https://cdn.tailwindcss.com"></script>
        @include('partials.form-dark-mode')
    </head>
    <body class="bg-slate-100 text-slate-800 antialiased">
        <div class="mx-auto max-w-3xl px-4 py-12">
            <div class="relative overflow-hidden rounded-2xl bg-white p-6 shadow-lg ring-1 ring-slate-200 md:p-8">
                <div class="absolute inset-x-0 top-0 h-1.5" style="background: linear-gradient(90deg, #10b981, #06b6d4 50%, #2563eb);" aria-hidden="true"></div>
                <div class="mb-6">
                    <h1 class="mt-2 text-3xl font-bold text-slate-900">Input Data Permit to Entry</h1>
                    <p class="mt-1 text-sm text-slate-500">Catat akses masuk harian vendor, kontraktor, atau tamu operasional.</p>
                </div>

                @if (session('success'))
                    <div class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                        {{ session('success') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                        <ul class="list-disc pl-5 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form id="pte-input-form" action="{{ route('permit-entry.store') }}" method="POST" class="space-y-5">
                    @csrf

                    <div class="grid gap-5 md:grid-cols-2">
                        <div>
                            <label for="tanggal" class="mb-1 block text-sm font-medium text-slate-700">Tanggal</label>
                            <input type="date" id="tanggal" name="tanggal" value="{{ old('tanggal', now()->timezone('Asia/Jakarta')->format('Y-m-d')) }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        </div>

                        <div>
                            <label for="nama" class="mb-1 block text-sm font-medium text-slate-700">Nama</label>
                            <input type="text" id="nama" name="nama" value="{{ old('nama') }}" placeholder="contoh: Budi Santoso" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        </div>
                    </div>

                    <div>
                        <label for="instansi" class="mb-1 block text-sm font-medium text-slate-700">Instansi (PT / CV)</label>
                        <input type="text" id="instansi" name="instansi" value="{{ old('instansi') }}" placeholder="contoh: PT Maju Jaya" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    </div>

                    <div class="grid gap-5 md:grid-cols-3">
                        <div>
                            <label for="jam_masuk" class="mb-1 block text-sm font-medium text-slate-700">Jam Masuk</label>
                            <input type="time" id="jam_masuk" name="jam_masuk" value="{{ old('jam_masuk', now()->timezone('Asia/Jakarta')->format('H:i')) }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        </div>

                        <div>
                            <label for="jam_keluar" class="mb-1 block text-sm font-medium text-slate-700">Jam Keluar</label>
                            <input type="time" id="jam_keluar" name="jam_keluar" value="{{ old('jam_keluar') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        </div>

                        <div>
                            <label for="total_durasi" class="mb-1 block text-sm font-medium text-slate-700">Total Durasi</label>
                            <input type="text" id="total_durasi" placeholder="otomatis dari Jam Masuk & Keluar" readonly class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-slate-500 cursor-not-allowed focus:outline-none">
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-4">
                        <a href="{{ route('permit-entry') }}#h-riwayat" class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-slate-50 min-h-[44px] px-[18px] text-[15px] font-medium text-slate-700 transition-all hover:bg-slate-100 hover:border-slate-400">
                            Lihat Dashboard
                        </a>
                        <button type="submit" id="btn-submit-form" class="inline-flex items-center justify-center rounded-lg bg-gradient-to-br from-[#2563eb] to-[#1e40af] border border-[#2563eb] min-h-[44px] px-[18px] text-[15px] font-medium text-white shadow-[0_3px_8px_rgba(37,99,235,0.35)] transition-all hover:from-[#1e40af] hover:to-[#2563eb] hover:shadow-[0_7px_16px_rgba(37,99,235,0.4)] hover:-translate-y-[1px]">
                            <svg id="btn-spinner" class="hidden mr-2 h-4 w-4 animate-spin text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span id="btn-text">Simpan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            const jamMasukInput = document.getElementById('jam_masuk');
            const jamKeluarInput = document.getElementById('jam_keluar');
            const durasiInput = document.getElementById('total_durasi');

            function syncDurasi() {
                if (!jamMasukInput || !jamKeluarInput || !durasiInput) return;
                const masuk = jamMasukInput.value.trim();
                const keluar = jamKeluarInput.value.trim();
                if (!masuk || !keluar) {
                    durasiInput.value = '-';
                    return;
                }

                const [hIn, mIn] = masuk.split(':').map(Number);
                const [hOut, mOut] = keluar.split(':').map(Number);
                if (!Number.isFinite(hIn) || !Number.isFinite(mIn) || !Number.isFinite(hOut) || !Number.isFinite(mOut)) {
                    durasiInput.value = '-';
                    return;
                }

                let diff = (hOut * 60 + mOut) - (hIn * 60 + mIn);
                if (diff < 0) diff += 1440;

                if (diff < 60) {
                    durasiInput.value = diff + ' Menit';
                } else {
                    const jam = Math.floor(diff / 60);
                    const menit = diff % 60;
                    durasiInput.value = menit > 0 ? `${jam} Jam ${menit} Menit` : `${jam} Jam`;
                }
            }

            if (jamMasukInput) jamMasukInput.addEventListener('input', syncDurasi);
            if (jamKeluarInput) jamKeluarInput.addEventListener('input', syncDurasi);
            syncDurasi();

            const pteForm = document.getElementById('pte-input-form');
            const submitBtn = document.getElementById('btn-submit-form');
            const spinnerIcon = document.getElementById('btn-spinner');
            const submitText = document.getElementById('btn-text');

            function resetSubmitState() {
                if (!submitBtn) return;
                submitBtn.dataset.submitting = '0';
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-80', 'cursor-wait');
                if (spinnerIcon) spinnerIcon.classList.add('hidden');
                if (submitText) submitText.textContent = 'Simpan';
            }

            if (pteForm && submitBtn) {
                pteForm.addEventListener('submit', function(e) {
                    if (submitBtn.dataset.submitting === '1') {
                        e.preventDefault();
                        return;
                    }
                    submitBtn.dataset.submitting = '1';
                    submitBtn.disabled = true;
                    submitBtn.classList.add('opacity-80', 'cursor-wait');
                    if (spinnerIcon) spinnerIcon.classList.remove('hidden');
                    if (submitText) submitText.textContent = 'Menyimpan...';
                });
            }
            window.addEventListener('pageshow', resetSubmitState);
        </script>
    </body>
</html>
