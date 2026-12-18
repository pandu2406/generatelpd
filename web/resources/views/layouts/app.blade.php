<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Otomasi LPD & Validasi Visum — BPS Kab. Batang Hari')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', 'Inter', system-ui, -apple-system, sans-serif; }
    </style>
</head>
<body class="bg-[#F8FAFC] text-slate-800 min-h-screen flex flex-col antialiased">
    <header class="sticky top-0 z-40 bg-white/90 backdrop-blur-md border-b border-slate-200/80">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 min-h-16 py-2.5 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('reports.index') }}" class="flex items-center gap-3 group">
                <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 flex items-center justify-center font-bold text-white text-xs tracking-tight shadow-sm group-hover:shadow transition">
                    LPD
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-sm sm:text-base tracking-tight text-slate-900 leading-tight">Otomasi LPD</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/80">BPS 1504</span>
                    </div>
                    <div class="text-[11px] text-slate-500 leading-tight hidden sm:block">Laporan Perjalanan Dinas &amp; Visum</div>
                </div>
            </a>

            <nav class="flex flex-wrap items-center gap-1.5 sm:gap-2 text-sm">
                <a href="{{ route('reports.index') }}"
                   class="px-3 py-1.5 rounded-xl transition {{ request()->routeIs('reports.index') ? 'bg-slate-100 text-slate-900 font-semibold' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-50 font-medium' }}">
                    Dashboard
                </a>
                <a href="{{ route('kegiatan.index') }}"
                   class="px-3 py-1.5 rounded-xl transition {{ request()->routeIs('kegiatan.*') ? 'bg-slate-100 text-slate-900 font-semibold' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-50 font-medium' }}">
                    Kegiatan
                </a>
                <a href="{{ route('allocations.index') }}"
                   class="px-3 py-1.5 rounded-xl transition {{ request()->routeIs('allocations.*') ? 'bg-slate-100 text-slate-900 font-semibold' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-50 font-medium' }}">
                    Alokasi &amp; Visum
                </a>
                <a href="{{ route('master.index') }}"
                   class="px-3 py-1.5 rounded-xl transition {{ request()->routeIs('master.*') ? 'bg-slate-100 text-slate-900 font-semibold' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-50 font-medium' }}">
                    Master Data
                </a>
                <button type="button" onclick="openCreateActivityModal()"
                        class="ml-1 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-semibold transition">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 10.5v6m3-3H9m4.06-7.19-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z" />
                    </svg>
                    <span>Buat Kegiatan</span>
                </button>
                <a href="{{ route('reports.create') }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold shadow-sm transition">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    <span>Buat Laporan</span>
                </a>
            </nav>
        </div>
    </header>

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6">
        @if (session('success'))
            <div id="flashSuccessBanner" class="mb-5 rounded-xl border border-emerald-200/80 bg-emerald-50/90 px-4 py-3 text-emerald-900 text-sm shadow-sm flex items-start justify-between gap-3">
                <div class="flex items-start gap-2.5">
                    <svg class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                    <div>
                        <span>{{ session('success') }}</span>
                        @if (session('created_kegiatan_id'))
                            <a href="{{ route('reports.create', ['surat_tugas_id' => session('created_kegiatan_id')]) }}"
                               class="ml-2 inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition">
                                Buat Laporan untuk Kegiatan Ini &rarr;
                            </a>
                        @endif
                    </div>
                </div>
                <button type="button" onclick="this.closest('#flashSuccessBanner').remove()" class="text-emerald-700/70 hover:text-emerald-900 text-base leading-none px-1" aria-label="Tutup">&times;</button>
            </div>
        @endif

        @if ($errors->any())
            <div id="flashErrorBanner" class="mb-5 rounded-xl border border-rose-200/80 bg-rose-50/90 px-4 py-3 text-rose-900 text-sm shadow-sm flex items-start justify-between gap-3">
                <div class="flex items-start gap-2.5">
                    <svg class="w-5 h-5 text-rose-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                    </svg>
                    <div>
                        <div class="font-semibold mb-1">Perhatian / Validasi Gagal</div>
                        <ul class="list-disc pl-5 space-y-0.5">
                            @foreach ($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                        @if (session('conflict_notes'))
                            <ul class="mt-2 space-y-1 border-t border-rose-200 pt-2">
                                @foreach (session('conflict_notes') as $note)
                                    <li class="font-medium">[{{ $note['code'] }}] {{ $note['message'] }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
                <button type="button" onclick="this.closest('#flashErrorBanner').remove()" class="text-rose-700/70 hover:text-rose-900 text-base leading-none px-1" aria-label="Tutup">&times;</button>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="border-t border-slate-200/70 bg-white/60 py-3.5 text-center text-xs text-slate-400">
        Otomasi Laporan Perjalanan Dinas &amp; Validasi Visum &middot; BPS Kab. Batang Hari
    </footer>

    @include('partials.create-activity-modal')
</body>
</html>
