@extends('layouts.app')

@section('title', 'Monitoring Permit to Entry')

@section('content')
<style>
    .chart-container-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }
    
    @media (max-width: 860px) {
        .chart-container-row {
            grid-template-columns: 1fr;
        }
    }

    /* Filter PTE bar sejajar & proporsional */
    .filter-bar.filter-pte-responsive {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
        align-items: flex-end;
    }
    .filter-bar.filter-pte-responsive .field-cari {
        grid-column: span 2;
    }
    .filter-bar.filter-pte-responsive .field-btn {
        grid-column: span 2;
        justify-content: flex-end;
    }
    @media (min-width: 640px) {
        .filter-bar.filter-pte-responsive {
            grid-template-columns: 155px 155px minmax(200px, 1fr) auto;
        }
        .filter-bar.filter-pte-responsive .field-cari,
        .filter-bar.filter-pte-responsive .field-btn {
            grid-column: auto;
            justify-content: auto;
        }
    }
</style>

<div class="page-head-row">
    <div class="page-title">
        <h1>Monitoring Permit to Entry</h1>
        <p>Pantau akses masuk harian ke area pabrik untuk vendor, kontraktor, dan tamu operasional.</p>
        <p class="sync-info" style="cursor: default;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v4"/><path d="m16.2 7.8 2.9-2.9"/><path d="M18 12h4"/><path d="m16.2 16.2 2.9 2.9"/><path d="M12 18v4"/><path d="m4.9 19.1 2.9-2.9"/><path d="M2 12h4"/><path d="m4.9 4.9 2.9 2.9"/></svg>
            @if($isDummy)
                Mode Pratinjau: <strong>Data Dummy Aktif</strong>
            @else
                Data ini sejak: <strong>29 Juni 2025</strong>
            @endif
        </p>
    </div>
    <div class="page-actions">
        <a href="{{ route('permit-entry.form') }}" class="btn btn-primary" style="text-decoration: none;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
            <span>Input Data</span>
        </a>
    </div>
</div>

<div class="stack">

<section class="panel" aria-labelledby="h-dashboard-permit">
    <div class="panel-head" style="display: flex; flex-direction: column; gap: 16px;">
        <div>
            <h2 id="h-dashboard-permit">Filter & Ringkasan Data</h2>
            <p>Saring data kunjungan berdasarkan tanggal, instansi (PT/CV), atau tipe kunjungan.</p>
        </div>
        
        <div class="filter-bar filter-pte-responsive">
            <div class="field">
                <label class="label" for="f_tanggal_mulai">Dari</label>
                <input class="input" type="date" id="f_tanggal_mulai">
            </div>
            <div class="field">
                <label class="label" for="f_tanggal_sampai">Sampai</label>
                <input class="input" type="date" id="f_tanggal_sampai">
            </div>
            <div class="field field-cari">
                <label class="label" for="f_cari">Cari Nama / Instansi</label>
                <input class="input" type="text" id="f_cari" placeholder="Ketik nama atau instansi...">
            </div>
            <div class="field field-btn" style="display:flex; align-items:flex-end;">
                <button type="button" class="btn btn-primary" onclick="applyFilter()" title="Terapkan Filter" style="padding: 0; min-width: 44px; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; cursor: pointer;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                </button>
            </div>
        </div>
    </div>
    
    <div class="panel-body">
        <div class="stat-row">
            <div class="stat-card">
                <span class="stat-label">Total Kunjungan</span>
                <span class="stat-value" id="stat_total_orang">0</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">Total Durasi Keseluruhan</span>
                <span class="stat-value" id="stat_total_jam" style="font-size: clamp(20px, 2vw, 28px);">0 Menit</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">Instansi Terlibat</span>
                <span class="stat-value" id="stat_total_instansi">0</span>
            </div>
        </div>
    </div>
</section>

<!-- Charts -->
<div class="chart-container-row">
    <section class="panel" style="margin-bottom: 0; display: flex; flex-direction: column;">
        <div class="panel-head" style="flex-shrink: 0;">
            <h2 id="h-chart-tren">Tren Kunjungan Harian</h2>
        </div>
        <div class="panel-body" style="flex: 1; padding: 20px; position: relative; min-height: 250px;">
            <canvas id="chartTren"></canvas>
        </div>
    </section>
    
    <section class="panel" style="margin-bottom: 0; display: flex; flex-direction: column;">
        <div class="panel-head" style="flex-shrink: 0;">
            <h2 id="h-chart-instansi">Total Jam Semua Instansi</h2>
        </div>
        <div class="panel-body" style="flex: 1; padding: 20px; position: relative; max-height: 380px; overflow-y: auto;">
            <div id="instansi-chart-wrapper" style="position: relative; min-height: 250px;">
                <canvas id="chartInstansi"></canvas>
            </div>
        </div>
    </section>
</div>

<!-- Data Table -->
<section class="panel">
    <div class="panel-head" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
        <div>
            <h2 id="h-riwayat">Riwayat Akses</h2>
            <p>Detail log kunjungan harian vendor dan kontraktor.</p>
        </div>
        <span id="pte-active-pill" class="hse-live-pill" style="display:none;">
            <span class="hse-live-dot"></span>
            <span id="pte-active-text"></span>
        </span>
    </div>
    <div class="table-scroll">
        <table class="data" id="table-permit">
            <thead>
                <tr>
                    <th>TANGGAL</th>
                    <th>NAMA</th>
                    <th>INSTANSI</th>
                    <th>JAM MASUK</th>
                    <th>JAM KELUAR</th>
                    <th>TOTAL DURASI</th>
                    <th class="print-action-col" style="width: 72px; text-align: center;">AKSI</th>
                </tr>
            </thead>
            <tbody id="table-body">
                <!-- Populated by JS -->
            </tbody>
        </table>
    </div>
    <div id="pag-permit" class="table-pagination"></div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    var dummyData = @json($dummyData);
    var pteCsrfToken = @json(csrf_token());
    var pteDeleteBaseUrl = @json(url('/permit-entry/delete'));
    var chartTrenInst = null;
    var chartInstansiInst = null;
    var pagPermit = null;

    function formatDurasi(row) {
        if (row.durasi && row.durasi !== '-') {
            return row.durasi;
        }

        // Calculate from jam_masuk & jam_keluar if available
        if (row.jam_masuk && row.jam_keluar && row.jam_masuk !== '-' && row.jam_keluar !== '-') {
            var pIn = row.jam_masuk.split(':');
            var pOut = row.jam_keluar.split(':');
            if (pIn.length >= 2 && pOut.length >= 2) {
                var mIn = parseInt(pIn[0], 10) * 60 + parseInt(pIn[1], 10);
                var mOut = parseInt(pOut[0], 10) * 60 + parseInt(pOut[1], 10);
                if (!isNaN(mIn) && !isNaN(mOut)) {
                    var diff = mOut - mIn;
                    if (diff < 0) diff += 1440; // Overnight
                    if (diff < 60) {
                        return diff + ' Menit';
                    }
                    var h = Math.floor(diff / 60);
                    var m = diff % 60;
                    return m > 0 ? (h + ' Jam ' + m + ' Menit') : (h + ' Jam');
                }
            }
        }

        if (row.jam_keluar === '-') {
            return '-';
        }

        // Fallback from decimal row.total_jam
        if (row.total_jam !== undefined && row.total_jam !== null && row.total_jam !== '') {
            var totalHours = parseFloat(row.total_jam);
            if (isNaN(totalHours) || totalHours <= 0) {
                return '0 Menit';
            }
            var totalMins = Math.round(totalHours * 60);
            if (totalMins < 60) {
                return totalMins + ' Menit';
            }
            var h = Math.floor(totalMins / 60);
            var m = totalMins % 60;
            return m > 0 ? (h + ' Jam ' + m + ' Menit') : (h + ' Jam');
        }

        return '-';
    }

    function formatTanggalSlash(dateStr) {
        if (!dateStr) return '-';
        var clean = String(dateStr).trim();
        if (clean.includes('/')) return clean;
        var parts = clean.split('-');
        if (parts.length === 3) {
            if (parts[0].length === 4) {
                return parts[2] + '/' + parts[1] + '/' + parts[0];
            }
            return parts[0] + '/' + parts[1] + '/' + parts[2];
        }
        return clean;
    }

    function formatTanggalIndo(dateStr) {
        if (!dateStr) return '-';
        var parts = dateStr.split('-');
        if (parts.length !== 3) return dateStr;
        var bulan = [
            '', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];
        var d = parseInt(parts[2], 10);
        var m = parseInt(parts[1], 10);
        var y = parts[0];
        if (isNaN(d) || isNaN(m)) return dateStr;
        return d + ' ' + (bulan[m] || parts[1]) + ' ' + y;
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function confirmDelete(btn) {
        Swal.fire({
            title: 'Hapus data ini?',
            text: "Data yang dihapus tidak bisa dikembalikan!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#94a3b8',
            confirmButtonText: 'Ya, hapus!',
            cancelButtonText: 'Batal',
            backdrop: 'rgba(15, 23, 42, 0.4)'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Menghapus...',
                    text: 'Mohon tunggu sebentar',
                    allowOutsideClick: false,
                    showConfirmButton: false,
                    backdrop: 'rgba(15, 23, 42, 0.4)',
                    didOpen: () => Swal.showLoading()
                });
                btn.closest('form').submit();
            }
        });
    }

    function getTodayJakartaYmd() {
        try {
            return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date());
        } catch (e) {
            return new Date().toISOString().slice(0, 10);
        }
    }

    function isVisitorInAreaToday(row, todayYmd) {
        var jk = String(row.jam_keluar || '').trim();
        var tgl = String(row.tanggal || '').trim();
        return (!jk || jk === '-') && tgl === todayYmd;
    }

    function renderTable(data) {
        var tbody = document.getElementById('table-body');
        tbody.innerHTML = '';
        var todayYmd = getTodayJakartaYmd();
        var activeTodayCount = 0;
        
        if (data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center" style="padding:20px; color:#6b7280;">Tidak ada data ditemukan.</td></tr>';
            var activePillEmpty = document.getElementById('pte-active-pill');
            if (activePillEmpty) activePillEmpty.style.display = 'none';
            if (pagPermit && typeof pagPermit.refresh === 'function') pagPermit.refresh();
            return;
        }

        data.forEach(function(row) {
            var tr = document.createElement('tr');
            var inAreaToday = isVisitorInAreaToday(row, todayYmd);
            if (inAreaToday) activeTodayCount++;

            var jamKeluarHtml = inAreaToday
                ? '<span class="badge good" style="display:inline-flex;align-items:center;gap:6px;"><span class="hse-live-dot"></span>Di Area</span>'
                : escapeHtml(row.jam_keluar);

            var durasiText = formatDurasi(row);
            var durasiHtml = (durasiText === '-')
                ? '<span style="color: var(--ink-3);">-</span>'
                : '<span class="badge warn">' + escapeHtml(durasiText) + '</span>';

            var aksiHtml = '<td class="print-action-col" style="text-align: center; color: #94a3b8; font-size: 12px;" title="Data permanen dari Google Spreadsheet">-</td>';
            if (row._source === 'form' && row._delete_key) {
                var actionUrl = pteDeleteBaseUrl + '/' + encodeURIComponent(row._delete_key);
                aksiHtml = `
                    <td class="print-action-col" style="text-align: center;">
                        <form action="${escapeHtml(actionUrl)}" method="POST" style="margin:0;">
                            <input type="hidden" name="_token" value="${escapeHtml(pteCsrfToken)}">
                            <input type="hidden" name="_method" value="DELETE">
                            <button type="button" style="background:none; border:none; padding:4px; color:#ef4444; cursor:pointer;" onclick="confirmDelete(this)" title="Hapus Data Input">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                            </button>
                        </form>
                    </td>
                `;
            }

            tr.innerHTML = `
                <td style="white-space: nowrap;">${escapeHtml(formatTanggalSlash(row.tanggal))}</td>
                <td style="font-weight: 500;">${escapeHtml(row.nama)}</td>
                <td><span class="badge slate">${escapeHtml(row.instansi)}</span></td>
                <td>${escapeHtml(row.jam_masuk)}</td>
                <td>${jamKeluarHtml}</td>
                <td>${durasiHtml}</td>
                ${aksiHtml}
            `;
            tbody.appendChild(tr);
        });

        var activePill = document.getElementById('pte-active-pill');
        var activeText = document.getElementById('pte-active-text');
        if (activePill && activeText) {
            if (activeTodayCount > 0) {
                activeText.textContent = activeTodayCount + ' pengunjung di area hari ini';
                activePill.style.display = 'inline-flex';
            } else {
                activePill.style.display = 'none';
            }
        }
        
        if (typeof window.initTablePagination === 'function') {
            if (pagPermit) {
                pagPermit.refresh();
            } else {
                pagPermit = window.initTablePagination('table-permit', 'pag-permit', 15);
            }
        }
    }

    function renderStats(data) {
        var totalOrang = data.length;
        
        var totalMins = 0;
        data.forEach(function(row) {
            if (row.jam_masuk && row.jam_keluar && row.jam_masuk !== '-' && row.jam_keluar !== '-') {
                var pIn = row.jam_masuk.split(':');
                var pOut = row.jam_keluar.split(':');
                if (pIn.length >= 2 && pOut.length >= 2) {
                    var mIn = parseInt(pIn[0], 10) * 60 + parseInt(pIn[1], 10);
                    var mOut = parseInt(pOut[0], 10) * 60 + parseInt(pOut[1], 10);
                    if (!isNaN(mIn) && !isNaN(mOut)) {
                        var diff = mOut - mIn;
                        if (diff < 0) diff += 1440;
                        totalMins += diff;
                        return;
                    }
                }
            }
            totalMins += Math.round(parseFloat(row.total_jam || 0) * 60);
        });
        
        var instansiSet = new Set();
        data.forEach(function(row) {
            var instName = (row.instansi || '').trim();
            if (instName !== '' && instName !== '-') {
                instansiSet.add(instName);
            }
        });
        
        document.getElementById('stat_total_orang').textContent = totalOrang.toLocaleString('id-ID');
        
        var formattedTotal = '0 Jam';
        if (totalMins > 0) {
            if (totalMins < 60) {
                formattedTotal = totalMins + ' Menit';
            } else {
                var h = Math.floor(totalMins / 60);
                var m = totalMins % 60;
                if (h >= 24) {
                    // Kalau durasi sudah 24 jam ke atas (atau ribuan jam), bulatkan ke jam terdekat agar rapi & proporsional
                    var roundedH = Math.round(totalMins / 60);
                    formattedTotal = roundedH.toLocaleString('id-ID') + ' Jam';
                } else {
                    // Kalau di bawah 24 jam (misal filter harian/personal), tampilkan detail jam dan menit presisi
                    formattedTotal = m > 0 ? (h.toLocaleString('id-ID') + ' Jam ' + m + ' Menit') : (h.toLocaleString('id-ID') + ' Jam');
                }
            }
        }
        document.getElementById('stat_total_jam').textContent = formattedTotal;
        document.getElementById('stat_total_instansi').textContent = instansiSet.size.toLocaleString('id-ID');
    }

    function renderCharts(data) {
        var startFilter = document.getElementById('f_tanggal_mulai').value;
        var endFilter = document.getElementById('f_tanggal_sampai').value;
        var chartData = data;
        
        // If no date filter is applied, restrict chart to current month
        if (startFilter === '' && endFilter === '') {
            var today = new Date();
            var currentMonth = today.getFullYear() + '-' + ('0' + (today.getMonth() + 1)).slice(-2);
            chartData = data.filter(row => row.tanggal && row.tanggal.startsWith(currentMonth));
        }

        // Prepare Tren Data (Line Chart)
        var trenCounts = {};
        chartData.forEach(row => {
            trenCounts[row.tanggal] = (trenCounts[row.tanggal] || 0) + 1;
        });
        
        // Sort dates ascending
        var sortedDates = Object.keys(trenCounts).sort();
        var trenLabels = sortedDates.map(function(d) { return formatTanggalSlash(d); });
        var trenData = sortedDates.map(d => trenCounts[d]);

        // Prepare Instansi by Jam (Horizontal Bar Chart)
        var instansiHours = {};
        chartData.forEach(row => {
            var instName = (row.instansi || '').trim();
            if (instName !== '' && instName !== '-') {
                instansiHours[instName] = (instansiHours[instName] || 0) + parseFloat(row.total_jam || 0);
            }
        });
        
        var sortedInstansi = Object.keys(instansiHours)
            .map(k => ({ name: k, hours: instansiHours[k] }))
            .sort((a, b) => b.hours - a.hours);
            
        var instansiLabels = sortedInstansi.map(o => o.name);
        var instansiData = sortedInstansi.map(o => o.hours);

        // Adjust chart wrapper height dynamically for scroll
        var chartWrapper = document.getElementById('instansi-chart-wrapper');
        var requiredHeight = Math.max(250, sortedInstansi.length * 30);
        chartWrapper.style.height = requiredHeight + 'px';

        // Chart Tren
        var ctxTren = document.getElementById('chartTren').getContext('2d');
        if (chartTrenInst) chartTrenInst.destroy();
        chartTrenInst = new Chart(ctxTren, {
            type: 'line',
            data: {
                labels: trenLabels,
                datasets: [{
                    label: 'Jumlah Pengunjung',
                    data: trenData,
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, ticks: { stepSize: 1 } },
                    x: { 
                        grid: { display: false },
                        ticks: {
                            autoSkip: true,
                            maxTicksLimit: 12,
                            maxRotation: 45,
                            minRotation: 0
                        }
                    }
                }
            }
        });

        // Chart Instansi
        var ctxInstansi = document.getElementById('chartInstansi').getContext('2d');
        if (chartInstansiInst) chartInstansiInst.destroy();
        chartInstansiInst = new Chart(ctxInstansi, {
            type: 'bar',
            data: {
                labels: instansiLabels,
                datasets: [{
                    label: 'Total Jam',
                    data: instansiData,
                    backgroundColor: '#10b981',
                    borderRadius: 4
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                var val = context.parsed.x || 0;
                                var totalM = Math.round(val * 60);
                                if (totalM < 60) {
                                    return ' Total: ' + totalM + ' Menit';
                                }
                                var h = Math.floor(totalM / 60);
                                var m = totalM % 60;
                                return ' Total: ' + (m > 0 ? (h + ' Jam ' + m + ' Menit') : (h + ' Jam'));
                            }
                        }
                    }
                },
                scales: {
                    x: { beginAtZero: true },
                    y: { grid: { display: false } }
                }
            }
        });
    }

    function initFilters() {
        [document.getElementById('f_cari'), document.getElementById('f_tanggal_mulai'), document.getElementById('f_tanggal_sampai')].forEach(function(input) {
            if (!input) return;
            input.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    applyFilter();
                }
            });
        });
    }

    function applyFilter() {
        var start = document.getElementById('f_tanggal_mulai').value;
        var end = document.getElementById('f_tanggal_sampai').value;
        var cari = document.getElementById('f_cari').value.toLowerCase();
        
        var filteredData = dummyData;
        
        if (start !== '') {
            filteredData = filteredData.filter(row => row.tanggal >= start);
        }
        if (end !== '') {
            filteredData = filteredData.filter(row => row.tanggal <= end);
        }
        if (cari !== '') {
            filteredData = filteredData.filter(function(row) {
                var nama = (row.nama || '').toLowerCase();
                var instansi = (row.instansi || '').toLowerCase();
                return nama.includes(cari) || instansi.includes(cari);
            });
        }
        
        // Sort data by Date and Time Descending (Newest first)
        filteredData.sort(function(a, b) {
            var dateA = a.tanggal + ' ' + (a.jam_masuk || '00:00');
            var dateB = b.tanggal + ' ' + (b.jam_masuk || '00:00');
            if (dateA > dateB) return -1;
            if (dateA < dateB) return 1;
            return 0;
        });

        // Reset pagination when filter changes
        // Since dashboard.js manages it, we just need to render the table and refresh pagPermit
        
        renderTable(filteredData);
        renderStats(filteredData);
        renderCharts(filteredData);
    }

    // Initialize
    document.addEventListener("DOMContentLoaded", function() {
        initFilters();
        applyFilter(); // renders everything initially
    });
</script>
</div>
@endsection
