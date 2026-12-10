<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Input Data Permit to Work</title>
        <script src="https://cdn.tailwindcss.com"></script>
        @include('partials.form-dark-mode')
    </head>
    <body class="bg-slate-100 text-slate-800 antialiased">
        <div class="mx-auto max-w-3xl px-4 py-12">
            <div class="relative overflow-hidden rounded-2xl bg-white p-6 shadow-lg ring-1 ring-slate-200 md:p-8">
                <div class="absolute inset-x-0 top-0 h-1.5" style="background: linear-gradient(90deg, #10b981, #06b6d4 50%, #2563eb);" aria-hidden="true"></div>
                <div class="mb-6">
                    <h1 class="mt-2 text-3xl font-bold text-slate-900">Input Data Permit to Work</h1>
                    <p class="mt-1 text-sm text-slate-500">Formulir pengajuan izin kerja keselamatan (PTW) untuk Karyawan dan Kontraktor.</p>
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

                <form id="ptw-input-form" action="{{ route('permit-work.store') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
                    @csrf

                    <div class="grid gap-5 md:grid-cols-2">
                        <div>
                            <label for="tanggal" class="mb-1 block text-sm font-medium text-slate-700">Tanggal</label>
                            <input type="date" id="tanggal" name="tanggal" value="{{ old('tanggal', now()->timezone('Asia/Jakarta')->format('Y-m-d')) }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        </div>

                        <div>
                            <label for="nama" class="mb-1 block text-sm font-medium text-slate-700">Nama Pemohon</label>
                            <input type="text" id="nama" name="nama" value="{{ old('nama') }}" placeholder="contoh: Rudi Hermawan" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        </div>
                    </div>

                    <div class="grid gap-5 md:grid-cols-2">
                        <div>
                            <label for="jumlah_pekerja" class="mb-1 block text-sm font-medium text-slate-700">Jumlah yang Bekerja</label>
                            <input type="text" id="jumlah_pekerja" name="jumlah_pekerja" value="{{ old('jumlah_pekerja') }}" placeholder="contoh: 4 orang" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        </div>

                        <div>
                            <label for="instansi" class="mb-1 block text-sm font-medium text-slate-700">Nama Instansi</label>
                            <input type="text" id="instansi" name="instansi" value="{{ old('instansi') }}" placeholder="contoh: PT Prysmian / PT Kyodo Utama Indonesia" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        </div>
                    </div>

                    <div class="grid gap-5 md:grid-cols-2">
                        <div>
                            <label for="sebagai" class="mb-1 block text-sm font-medium text-slate-700">Sebagai</label>
                            <select id="sebagai" name="sebagai" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                                <option value="">Pilih status pemohon</option>
                                <option value="Karyawan" {{ old('sebagai') === 'Karyawan' ? 'selected' : '' }}>Karyawan</option>
                                <option value="Kontraktor" {{ old('sebagai') === 'Kontraktor' ? 'selected' : '' }}>Kontraktor</option>
                            </select>
                        </div>

                        <div>
                            <label for="jenis_pekerjaan" class="mb-1 block text-sm font-medium text-slate-700">Jenis Pekerjaan</label>
                            <select id="jenis_pekerjaan" name="jenis_pekerjaan" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                                <option value="">Pilih jenis pekerjaan...</option>
                                <option value="General Safety" {{ old('jenis_pekerjaan') === 'General Safety' ? 'selected' : '' }}>General Safety</option>
                                <option value="Working at Height" {{ old('jenis_pekerjaan') === 'Working at Height' ? 'selected' : '' }}>Working at Height</option>
                                <option value="Hot Work" {{ old('jenis_pekerjaan') === 'Hot Work' ? 'selected' : '' }}>Hot Work</option>
                                <option value="Confined Space" {{ old('jenis_pekerjaan') === 'Confined Space' ? 'selected' : '' }}>Confined Space</option>
                                <option value="Flammable Chamber Test" {{ old('jenis_pekerjaan') === 'Flammable Chamber Test' ? 'selected' : '' }}>Flammable Chamber Test</option>
                                <option value="Working Alone" {{ old('jenis_pekerjaan') === 'Working Alone' ? 'selected' : '' }}>Working Alone</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="deskripsi" class="mb-1 block text-sm font-medium text-slate-700">Deskripsi</label>
                        <textarea id="deskripsi" name="deskripsi" rows="2" placeholder="Jelaskan aktivitas kerja yang akan dilakukan" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">{{ old('deskripsi') }}</textarea>
                    </div>

                    <div>
                        <label for="lokasi" class="mb-1 block text-sm font-medium text-slate-700">Lokasi</label>
                        <input type="text" id="lokasi" name="lokasi" value="{{ old('lokasi') }}" placeholder="contoh: Produksi - Mesin AR1 / Warehouse - Loading Bay" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    </div>

                    <div>
                        <label for="foto_jsa" class="mb-1 block text-sm font-medium text-slate-700">Foto JSA</label>
                        <input type="file" id="foto_jsa" name="foto_jsa" accept="image/*" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-blue-700 hover:file:bg-blue-100 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        <p class="mt-1 text-xs text-slate-500">Opsional. Format foto: JPG, JPEG, PNG, atau WEBP (maks. 8 MB).</p>
                        <div id="foto-jsa-preview-wrap" class="mt-3 hidden items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-2.5">
                            <img id="foto-jsa-preview" src="" alt="Preview Foto JSA" class="h-16 w-16 rounded-md object-cover border border-slate-200">
                            <div class="min-w-0 flex-1">
                                <p id="foto-jsa-filename" class="truncate text-xs font-medium text-slate-700"></p>
                                <p id="foto-jsa-filesize" class="text-[11px] text-slate-500"></p>
                            </div>
                            <button type="button" id="btn-clear-foto" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-100">Hapus</button>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-4">
                        <a href="{{ route('permit-work') }}#h-riwayat-ptw" class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-slate-50 min-h-[44px] px-[18px] text-[15px] font-medium text-slate-700 transition-all hover:bg-slate-100 hover:border-slate-400">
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
            const sebagaiSelect = document.getElementById('sebagai');
            const instansiInput = document.getElementById('instansi');

            if (sebagaiSelect && instansiInput) {
                sebagaiSelect.addEventListener('change', function() {
                    if (sebagaiSelect.value === 'Karyawan' && !instansiInput.value.trim()) {
                        instansiInput.value = 'PT Prysmian Cables Indonesia';
                    }
                });
            }

            const ptwForm = document.getElementById('ptw-input-form');
            const submitBtn = document.getElementById('btn-submit-form');
            const spinnerIcon = document.getElementById('btn-spinner');
            const submitText = document.getElementById('btn-text');
            const fotoInput = document.getElementById('foto_jsa');
            const previewWrap = document.getElementById('foto-jsa-preview-wrap');
            const previewImg = document.getElementById('foto-jsa-preview');
            const previewName = document.getElementById('foto-jsa-filename');
            const previewSize = document.getElementById('foto-jsa-filesize');
            const clearFotoBtn = document.getElementById('btn-clear-foto');

            function setFotoPreview(file) {
                if (!file) {
                    previewWrap.classList.add('hidden');
                    previewWrap.classList.remove('flex');
                    previewImg.src = '';
                    return;
                }
                if (previewName) previewName.textContent = file.name;
                if (previewSize) previewSize.textContent = (file.size / 1024 / 1024).toFixed(2) + ' MB';
                const reader = new FileReader();
                reader.onload = function(ev) {
                    previewImg.src = ev.target.result;
                    previewWrap.classList.remove('hidden');
                    previewWrap.classList.add('flex');
                };
                reader.readAsDataURL(file);
            }

            function compressImageIfLarge(file, callback) {
                if (!file || !file.type || !file.type.startsWith('image/') || file.size <= 900 * 1024 || typeof DataTransfer === 'undefined') {
                    callback(file);
                    return;
                }
                const img = new Image();
                const objUrl = URL.createObjectURL(file);
                img.onload = function() {
                    URL.revokeObjectURL(objUrl);
                    try {
                        const maxDim = 1600;
                        let w = img.naturalWidth || img.width;
                        let h = img.naturalHeight || img.height;
                        if (w > maxDim || h > maxDim) {
                            if (w >= h) {
                                h = Math.round((h * maxDim) / w);
                                w = maxDim;
                            } else {
                                w = Math.round((w * maxDim) / h);
                                h = maxDim;
                            }
                        }
                        const canvas = document.createElement('canvas');
                        canvas.width = w;
                        canvas.height = h;
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(img, 0, 0, w, h);
                        canvas.toBlob(function(blob) {
                            if (!blob || blob.size >= file.size) {
                                callback(file);
                                return;
                            }
                            const baseName = file.name.replace(/\.[^.]+$/, '') || 'foto_jsa';
                            const compressed = new File([blob], baseName + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
                            callback(compressed);
                        }, 'image/jpeg', 0.82);
                    } catch (e) {
                        callback(file);
                    }
                };
                img.onerror = function() {
                    URL.revokeObjectURL(objUrl);
                    callback(file);
                };
                img.src = objUrl;
            }

            if (fotoInput && previewWrap && previewImg) {
                fotoInput.addEventListener('change', function() {
                    const file = fotoInput.files && fotoInput.files[0];
                    if (!file) {
                        setFotoPreview(null);
                        return;
                    }
                    if (submitBtn && file.size > 900 * 1024) {
                        submitBtn.disabled = true;
                        submitBtn.classList.add('opacity-80', 'cursor-wait');
                        if (submitText) submitText.textContent = 'Memproses foto...';
                    }
                    compressImageIfLarge(file, function(finalFile) {
                        if (finalFile !== file) {
                            try {
                                const dt = new DataTransfer();
                                dt.items.add(finalFile);
                                fotoInput.files = dt.files;
                            } catch (e) {}
                        }
                        if (submitBtn && submitBtn.dataset.submitting !== '1') {
                            submitBtn.disabled = false;
                            submitBtn.classList.remove('opacity-80', 'cursor-wait');
                            if (submitText) submitText.textContent = 'Simpan';
                        }
                        setFotoPreview(finalFile);
                    });
                });
            }

            if (clearFotoBtn && fotoInput && previewWrap && previewImg) {
                clearFotoBtn.addEventListener('click', function() {
                    fotoInput.value = '';
                    previewImg.src = '';
                    previewWrap.classList.add('hidden');
                    previewWrap.classList.remove('flex');
                });
            }

            function resetSubmitState() {
                if (!submitBtn) return;
                submitBtn.dataset.submitting = '0';
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-80', 'cursor-wait');
                if (spinnerIcon) spinnerIcon.classList.add('hidden');
                if (submitText) submitText.textContent = 'Simpan';
            }

            if (ptwForm && submitBtn) {
                ptwForm.addEventListener('submit', function(e) {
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
