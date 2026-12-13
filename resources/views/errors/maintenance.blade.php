<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Maintenance Mode') }} · {{ \App\Support\Branding::name() }}</title>
    @include('partials.browser-icons')
    <style nonce="{{ $cspNonce ?? '' }}">
        :root{color-scheme:dark;font-family:system-ui,sans-serif;background:#101b2a;color:#eff8fc}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(ellipse at 20% 0%,#17433f,transparent 52%),#101b2a}
        main{width:min(68rem,calc(100% - 2rem));margin:0 auto;padding:clamp(2rem,8vw,6rem) 0}
        .brand{width:10rem;padding:.55rem .75rem;background:#fff;border-radius:.9rem;margin-bottom:2rem}
        .grid{display:grid;grid-template-columns:1fr 1fr;gap:1.4rem;align-items:start}.solo{grid-template-columns:1fr;max-width:42rem}
        .panel{padding:clamp(1.25rem,4vw,2.4rem);border:1px solid #41616d;border-radius:1.5rem;background:#182b3b;box-shadow:0 24px 64px #0004}
        h1{font-size:clamp(2rem,5vw,3.35rem);line-height:1.06;margin:.85rem 0 1rem;letter-spacing:-.045em}h2{margin:0 0 .75rem}p{line-height:1.55;color:#c5d9e4}
        .state{display:inline-flex;gap:.55rem;align-items:center;font-weight:700;color:#a4f2d8}.state::before{content:'';width:.6rem;height:.6rem;background:#63dfb3;border-radius:50%;box-shadow:0 0 0 .26rem #63dfb329}
        .actions,.tabs,.scores{display:flex;flex-wrap:wrap;gap:.55rem;margin-top:1.2rem}.scores{justify-content:space-between;font-variant-numeric:tabular-nums;color:#c5d9e4}
        button,a{font:inherit}button,.actions a{background:#243c50;color:#f3fbff;border:1px solid #567284;border-radius:.75rem;padding:.65rem .85rem;cursor:pointer;text-decoration:none}
        button:hover,.actions a:hover{background:#32536d}button:focus-visible,a:focus-visible{outline:3px solid #8ee9cd;outline-offset:3px}.primary,button[aria-pressed=true]{background:#a4f2d8!important;color:#102d28!important;border-color:#a4f2d8!important}
        .tiles{display:grid;grid-template-columns:repeat(4,1fr);gap:.5rem;margin:1rem 0}.tiles button{width:100%;aspect-ratio:1;padding:0;font-weight:800;font-size:clamp(1.05rem,4vw,1.75rem)}.tiles button.target{background:#a4f2d8;color:#102d28}.tiles button.matched{background:#28564d;color:#a4f2d8}.tiles button:disabled{cursor:default}
        @media(max-width:780px){.grid{grid-template-columns:1fr}}
    </style>
</head>
@php
    $maintenance = $maintenance ?? \App\Support\PortalNotices::maintenance();
    $locale = app()->getLocale();
    $games = $maintenance['games'] ?? true;
    $estimate = $maintenance['estimate'] ?? null;
@endphp
<body>
    <main>
        <div class="brand"><x-brand-logo :tagline="false" /></div>
        <div @class(['grid', 'solo' => ! $games])>
            <article class="panel">
                <span class="state">{{ __('Maintenance in progress') }}</span>
                <h1>{{ __('The workspace is temporarily unavailable.') }}</h1>
                <p>{{ $maintenance['message'] ?? $message ?? __('Please check again in a few minutes.') }}</p>
                @if($estimate)
                    <p>{{ __('Estimated return') }} <time datetime="{{ $estimate }}">{{ \Carbon\Carbon::parse($estimate)->format('d M Y, H:i P') }}</time></p>
                @endif
                <div class="actions">
                    <a class="primary" href="{{ route('maintenance.status', ['locale' => $locale]) }}">{{ __('Check again') }}</a>
                    @guest
                        <a href="{{ route('login', ['locale' => $locale]) }}">{{ __('Administrator sign-in') }}</a>
                    @else
                        <form method="POST" action="{{ route('logout', ['locale' => $locale]) }}">@csrf<button>{{ __('Logout') }}</button></form>
                    @endguest
                </div>
            </article>
            @if($games)
                <section class="panel" aria-labelledby="game-title">
                    <h2 id="game-title">{{ __('Play while you wait') }}</h2>
                    <div class="tabs" aria-label="{{ __('Choose a game') }}">
                        <button type="button" data-mode="memory" aria-pressed="true">{{ __('Memory Match') }}</button>
                        <button type="button" data-mode="reaction" aria-pressed="false">{{ __('Quick Tap') }}</button>
                    </div>
                    <p id="game-help"></p>
                    <div class="scores"><span id="game-score"></span><span id="game-best"></span></div>
                    <div class="tiles" id="game-board" aria-describedby="game-help"></div>
                    <div class="actions"><button type="button" id="game-start">{{ __('Start / Replay') }}</button></div>
                    <p id="game-result" role="status"></p>
                </section>
            @endif
        </div>
    </main>
    @if($games)
    <script nonce="{{ $cspNonce ?? '' }}">
        (() => {
            const board = document.getElementById('game-board');
            const help = document.getElementById('game-help');
            const scoreLabel = document.getElementById('game-score');
            const bestLabel = document.getElementById('game-best');
            const result = document.getElementById('game-result');
            const modes = [...document.querySelectorAll('[data-mode]')];
            const text = @js([
                'memory' => __('Find all eight matching pairs in the fewest moves.'), 'reaction' => __('Tap the highlighted tile as many times as you can in 20 seconds.'),
                'moves' => __('Moves'), 'score' => __('Score'), 'best' => __('Personal best'), 'hidden' => __('Hidden tile'),
                'finished' => __('Round complete'), 'target' => __('Target'), 'seconds' => __('seconds'), 'tile' => __('Tile'),
            ]);
            const icons = ['◆', '●', '▲', '★', '■', '✿', '☀', '♥'];
            let mode = 'memory', tiles = [], first, target, matched, score, timer, delay, ends, locked;
            const storageKey = () => 'tickme-maintenance-' + mode;
            const best = () => {
                try { return Number(localStorage.getItem(storageKey())) || 0; } catch { return 0; }
            };
            function summary() {
                const remaining = Math.max(0, Math.ceil((ends - Date.now()) / 1000));
                scoreLabel.textContent = mode === 'memory' ? text.moves + ' ' + score : text.score + ' ' + score + ' · ' + remaining + ' ' + text.seconds;
                bestLabel.textContent = text.best + ' ' + (best() || '—');
            }
            function finish() {
                clearInterval(timer);
                ends = 0;
                const previous = best();
                if (score && (!previous || (mode === 'memory' ? score < previous : score > previous))) {
                    try { localStorage.setItem(storageKey(), score); } catch {}
                }
                tiles.forEach(tile => { tile.disabled = true; tile.classList.remove('target'); });
                result.textContent = text.finished;
                summary();
            }
            function nextTarget() {
                if (target >= 0) {
                    tiles[target].classList.remove('target');
                    tiles[target].setAttribute('aria-label', text.tile + ' ' + (target + 1));
                }
                const prior = target;
                do { target = Math.floor(Math.random() * tiles.length); } while (target === prior);
                tiles[target].classList.add('target');
                tiles[target].setAttribute('aria-label', text.target + ' ' + (target + 1));
            }
            function reveal(tile, icon) {
                tile.textContent = icon || '·';
                tile.setAttribute('aria-label', icon || text.hidden);
            }
            function play(index, deck) {
                if (mode === 'reaction') {
                    if (Date.now() >= ends) { finish(); return; }
                    if (index === target) { score++; nextTarget(); summary(); }
                    return;
                }
                if (locked || first === index) return;
                reveal(tiles[index], deck[index]);
                if (first === null) { first = index; return; }
                score++;
                const previous = first;
                first = null;
                if (deck[previous] === deck[index]) {
                    [previous, index].forEach(key => { tiles[key].classList.add('matched'); tiles[key].disabled = true; });
                    if (++matched === 8) finish();
                } else {
                    locked = true;
                    delay = setTimeout(() => { reveal(tiles[previous]); reveal(tiles[index]); locked = false; }, 650);
                }
                summary();
            }
            function start(active = true) {
                clearInterval(timer); clearTimeout(delay);
                first = null; target = -1; matched = 0; score = 0; ends = 0; locked = false;
                result.textContent = ''; help.textContent = text[mode];
                const deck = [...icons, ...icons];
                for (let index = deck.length - 1; index > 0; index--) {
                    const swap = Math.floor(Math.random() * (index + 1));
                    [deck[index], deck[swap]] = [deck[swap], deck[index]];
                }
                tiles = deck.map((_, index) => {
                    const tile = document.createElement('button');
                    tile.type = 'button'; tile.disabled = !active;
                    reveal(tile);
                    if (mode === 'reaction') tile.setAttribute('aria-label', text.tile + ' ' + (index + 1));
                    tile.addEventListener('click', () => play(index, deck));
                    return tile;
                });
                board.replaceChildren(...tiles);
                if (active && mode === 'reaction') {
                    ends = Date.now() + 20000; nextTarget();
                    timer = setInterval(() => Date.now() >= ends ? finish() : summary(), 200);
                }
                summary();
            }
            modes.forEach(button => button.addEventListener('click', () => {
                mode = button.dataset.mode;
                modes.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
                start(mode === 'memory');
            }));
            document.getElementById('game-start').addEventListener('click', () => start());
            start();
        })();
    </script>
    @endif
</body>
</html>
