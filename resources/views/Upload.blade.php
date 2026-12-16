<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Upload CSV · {{ config('app.name', 'Warmtenet') }}</title>
    @vite(['resources/css/app.css', 'resources/css/Upload.css'])
</head>
<body class="energy-dashboard">
    <div class="dashboard-shell">
        <header class="topbar">
            <a class="brand" href="{{ route('dashboard') }}" aria-label="Warmtenet dashboard">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 32 32" fill="none">
                        <path d="M16 3.5c-4.1 5.2-8.5 9.4-8.5 15a8.5 8.5 0 0 0 17 0c0-5.6-4.4-9.8-8.5-15Z" fill="currentColor" opacity=".18"/>
                        <path d="M16 5.5c-3.5 4.5-7 8-7 13a7 7 0 0 0 14 0c0-5-3.5-8.5-7-13Z" stroke="currentColor" stroke-width="2"/>
                        <path d="M12.5 19.5c.4 2 1.6 3.1 3.5 3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </span>
                <span class="brand-copy"><strong>Warmte<span>Net</span></strong><small>ENERGIEBEHEER</small></span>
            </a>

            <div class="topbar-divider"></div>
            <div class="breadcrumb">
                <span>Overzicht</span>
                <span class="breadcrumb-slash">/</span>
                <strong><a href="{{ route('dashboard') }}">Dashboard</a></strong>
                <span class="breadcrumb-slash">/</span>
                <strong><x-nav-link href="/Upload" :active="request()->is('Upload')">Upload</x-nav-link></strong>
            </div>

            <div class="topbar-actions">
                <span class="connection-status"><span>    
                </span>
                <form action="{{ route('database.clean') }}" method="POST" onsubmit="return confirm('Are you sure? This will delete all data in your database!');">
                        @csrf
                        <button type="submit" class="btn btn-danger">
                            Clean Database
                        </button>
                    </form>

                    @if (session('status'))
                        <div class="alert alert-success mt-2">
                            {{ session('status') }}
                        </div>
                    @endif
                </span>
                <div class="topbar-divider topbar-divider-small"></div>
                <div class="user-menu">
                    <span class="user-avatar">{{ mb_substr(Auth::user()->name, 0, 1) }}</span>
                    <span class="user-name">{{ Auth::user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="logout-button" type="submit" aria-label="Uitloggen" title="Uitloggen">
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M8 3H4.8A1.8 1.8 0 0 0 3 4.8v10.4A1.8 1.8 0 0 0 4.8 17H8m4-3 4-4-4-4m4 4H7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                    </form>
                </div>
            </div>
                </header>

        <main class="upload-main">
            <div class="upload-container">
                <h2>Netwerkdata uploaden</h2>
                <p class="upload-intro">Kies de TERMIS/Enertrans CSV-bestanden. Je mag ze allemaal tegelijk selecteren. Na het verwerken staan de leidingen en knooppunten op de kaart.</p>

                <form id="upload-form">
                    <label for="csv_file" class="csv-upload-label">
                        <img src="{{ asset('images/Upload.png') }}" alt="" class="upload-icon" />
                        <span id="file-text">Kies CSV-bestanden</span>
                    </label>
                    <input type="file" name="csv_file" id="csv_file" accept=".csv" multiple required>

                    <button type="submit" class="submit-btn" id="upload-button">Uploaden en verwerken</button>
                </form>

                <form method="POST" action="{{ route('imports.reset') }}" class="reset-form"
                    onsubmit="return confirm('Weet je zeker dat je alle geïmporteerde leidingdata wilt wissen?')">
                    @csrf
                    <button type="submit" class="reset-btn">Reset leidingdata</button>
                </form>

                @if (session('success'))
                    <div class="msg-success reset-success">{{ session('success') }}</div>
                @endif

                <ul class="upload-list" id="upload-list" aria-live="polite"></ul>

                <div class="msg-success" id="upload-done" hidden>
                    Klaar! <a href="{{ route('dashboard') }}">Bekijk het netwerk op de kaart &rarr;</a>
                </div>

                @if ($imports->isNotEmpty())
                    <h3 class="upload-history-title">Eerder geïmporteerd</h3>
                    <ul class="upload-history">
                        @foreach ($imports as $import)
                            <li>
                                <span class="upload-history-name" title="{{ $import->filename }}"><bdi dir="ltr">{{ $import->filename }}</bdi></span>
                                <span class="upload-status upload-status-{{ $import->status }}">{{ $import->status }}</span>
                                <span class="upload-history-rows">{{ number_format($import->rows_imported, 0, ',', '.') }} meetwaarden</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </main>
    </div>

    <script>
    (() => {
        const CHUNK = 4 * 1024 * 1024; // 4 MB per blok, onder de PHP-limiet (post_max_size = 8 MB)
        const csrf = document.querySelector('meta[name="csrf-token"]').content;
        const input = document.getElementById('csv_file');
        const form = document.getElementById('upload-form');
        const button = document.getElementById('upload-button');
        const list = document.getElementById('upload-list');
        const done = document.getElementById('upload-done');
        const base = @json(url('/imports'));

        input.addEventListener('change', () => {
            const n = input.files.length;
            document.getElementById('file-text').innerText =
                n === 0 ? 'Kies CSV-bestanden' : (n === 1 ? input.files[0].name : n + ' bestanden gekozen');
        });

        async function post(url, options = {}) {
            const res = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                ...options,
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', ...(options.headers || {}) },
            });
            const data = await res.json().catch(() => ({}));
            // 409 bij een blok = "ga verder vanaf bytes_received", dat lost de lus zelf op
            if (!res.ok && res.status !== 409) {
                throw new Error(data.message || ('serverfout ' + res.status));
            }
            return data;
        }

        function addRow(file) {
            const li = document.createElement('li');
            li.innerHTML = '<div class="upload-row-head"><span class="upload-row-name"><bdi dir="ltr"></bdi></span><span class="upload-row-status">wachten</span></div>'
                + '<div class="upload-bar"><span></span></div>';
            li.querySelector('.upload-row-name bdi').textContent = file.name;
            li.querySelector('.upload-row-name').title = file.name;
            list.appendChild(li);
            return (status, fraction, cls = '') => {
                li.querySelector('.upload-row-status').textContent = status;
                li.querySelector('.upload-bar span').style.width = Math.round(fraction * 100) + '%';
                li.className = cls;
            };
        }

        const nl = n => n.toLocaleString('nl-NL');

        async function importFile(file, show) {
            show('starten…', 0);
            let state = await post(base, {
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ filename: file.name, size: file.size }),
            });

            // 1. Uploaden in blokken van 4 MB
            while (state.bytes_received < file.size) {
                const offset = state.bytes_received;
                state = await post(`${base}/${state.id}/chunk?offset=${offset}`, {
                    headers: { 'Content-Type': 'application/octet-stream' },
                    body: file.slice(offset, offset + CHUNK),
                });
                show('uploaden ' + Math.round(100 * state.bytes_received / file.size) + '%', 0.5 * state.bytes_received / file.size);
            }

            // 2. Verwerken, telkens ~10 seconden per aanroep
            while (state.status !== 'done') {
                state = await post(`${base}/${state.id}/process`);
                if (state.status === 'failed') {
                    throw new Error(state.error || 'verwerken mislukt');
                }
                show('verwerken ' + Math.round(100 * state.bytes_processed / state.size) + '% · ' + nl(state.rows_imported) + ' meetwaarden',
                    0.5 + 0.5 * state.bytes_processed / state.size);
            }

            show('klaar · ' + nl(state.rows_imported) + ' meetwaarden', 1, 'upload-row-done');
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            // Op naam sorteren: het bestand met de kopregel (zonder _001) gaat eerst
            const files = [...input.files].sort((a, b) => a.name.localeCompare(b.name));
            if (!files.length) return;

            button.disabled = input.disabled = true;
            done.hidden = true;
            list.innerHTML = '';
            const rows = files.map(addRow);
            let ok = 0;

            for (let i = 0; i < files.length; i++) {
                try {
                    await importFile(files[i], rows[i]);
                    ok++;
                } catch (err) {
                    rows[i]('mislukt: ' + err.message, 1, 'upload-row-failed');
                }
            }

            button.disabled = input.disabled = false;
            done.hidden = ok === 0;
        });

        // Waarschuwen als je de pagina sluit tijdens het uploaden
        window.addEventListener('beforeunload', (e) => {
            if (button.disabled) { e.preventDefault(); e.returnValue = ''; }
        });
    })();
    </script>
</body>
</html>
