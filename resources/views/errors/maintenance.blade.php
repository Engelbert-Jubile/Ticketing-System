<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Maintenance Mode') }} · {{ \App\Support\Branding::name() }}</title>
    @include('partials.browser-icons')
    <style nonce="{{ $cspNonce ?? '' }}">
        :root { color-scheme:dark; font-family:system-ui,sans-serif; background:#101b2a; color:#eff8fc }
        * { box-sizing:border-box }
        body { margin:0; min-height:100vh; background:radial-gradient(ellipse at 12% 0%,#17564b,transparent 56%),#101b2a }
        main { width:min(65rem,calc(100% - 2rem)); margin:auto; padding:clamp(2rem,7vw,5rem) 0 }
        .brand { width:10rem; padding:.55rem .75rem; background:#fff; border-radius:.9rem; margin-bottom:1.5rem }
        .grid { display:grid; grid-template-columns:1.2fr 1fr; gap:1rem; align-items:start }
        .solo { grid-template-columns:1fr; max-width:42rem }
        .panel { padding:clamp(1.1rem,3vw,2rem); border:1px solid #41616d; border-radius:1.4rem; background:#182b3b; box-shadow:0 24px 64px #0004 }
        h1 { font-size:clamp(2rem,5vw,3.5rem); line-height:1.05; margin:1rem 0; letter-spacing:-.04em }
        h2 { margin:0 0 .6rem }
        p { line-height:1.55; color:#c5d9e4 }
        .message { white-space:pre-line; overflow-wrap:anywhere }
        .state { display:inline-flex; gap:.5rem; align-items:center; color:#a4f2d8; font-weight:700 }
        .state::before { content:''; width:.6rem; height:.6rem; background:#63dfb3; border-radius:50%; box-shadow:0 0 0 .22rem #63dfb329 }
        .eta { display:flex; flex-wrap:wrap; gap:.55rem 1rem; justify-content:space-between; border:1px solid #41616d; border-radius:.7rem; padding:.65rem .8rem }
        .actions,.scores,.directions { display:flex; flex-wrap:wrap; gap:.55rem; margin-top:1rem }
        .scores { justify-content:space-between; color:#c5d9e4; font-variant-numeric:tabular-nums; font-size:.9rem }
        button,.actions a { font:inherit; background:#243c50; color:#f3fbff; border:1px solid #567284; border-radius:.7rem; padding:.6rem .85rem; cursor:pointer; text-decoration:none }
        button:hover,.actions a:hover { background:#32536d }
        button:focus-visible,a:focus-visible,canvas:focus-visible { outline:3px solid #8ee9cd; outline-offset:3px }
        button:disabled { opacity:.6; cursor:default }
        .actions .primary { background:#a4f2d8; color:#102d28; border-color:#a4f2d8; font-weight:700 }
        canvas { display:block; width:min(100%,19rem); aspect-ratio:1; margin:.75rem auto 0; border:1px solid #41616d; border-radius:.65rem; background:#0b2330 }
        .directions { justify-content:center }
        #game-result { min-height:1.5em; margin:.8rem 0 0; font-size:.9rem }
        @media(max-width:760px) { .grid { grid-template-columns:1fr } }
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
                <p class="message">{{ $maintenance['message'] ?? $message ?? __('Please check again in a few minutes.') }}</p>
                @if($estimate)
                    <p class="eta"><strong>{{ __('Estimated return') }}</strong><time datetime="{{ $estimate }}">{{ \Carbon\Carbon::parse($estimate)->locale($locale)->translatedFormat('d M Y, H:i P') }}</time></p>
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
                <section class="panel" id="snake-game" aria-labelledby="game-title">
                    <h2 id="game-title">{{ __('Maintenance Snake') }}</h2>
                    <p id="game-help">{{ __('Collect the fruit and avoid the edges and your tail. Use the arrow keys or the buttons below.') }}</p>
                    <div class="scores"><span>{{ __('Score') }} <strong id="game-score">0</strong></span><span>{{ __('Personal best') }} <strong id="game-best">0</strong></span></div>
                    <canvas id="game-board" width="288" height="288" tabindex="0" aria-labelledby="game-title" aria-describedby="game-help">{{ __('The game needs a browser with canvas support.') }}</canvas>
                    <div class="directions" aria-label="{{ __('Direction controls') }}">
                        <button type="button" data-direction="ArrowLeft" aria-label="{{ __('Left') }}">←</button>
                        <button type="button" data-direction="ArrowUp" aria-label="{{ __('Up') }}">↑</button>
                        <button type="button" data-direction="ArrowDown" aria-label="{{ __('Down') }}">↓</button>
                        <button type="button" data-direction="ArrowRight" aria-label="{{ __('Right') }}">→</button>
                    </div>
                    <div class="actions">
                        <button type="button" class="primary" id="game-start">{{ __('Start / Replay') }}</button>
                        <button type="button" id="game-pause" disabled>{{ __('Pause') }}</button>
                    </div>
                    <p id="game-result" role="status"></p>
                </section>
            @endif
        </div>
    </main>
    @if($games)
    <script nonce="{{ $cspNonce ?? '' }}">
        (() => {
            const canvas = document.getElementById('game-board');
            const ctx = canvas.getContext('2d');
            if (!ctx) return;

            const panel = document.getElementById('snake-game');
            const startButton = document.getElementById('game-start');
            const pauseButton = document.getElementById('game-pause');
            const status = document.getElementById('game-result');
            const scoreLabel = document.getElementById('game-score');
            const bestLabel = document.getElementById('game-best');
            const text = @js([
                'pause' => __('Pause'), 'resume' => __('Resume'), 'paused' => __('Game paused. Select Resume to keep playing.'),
                'lost' => __('Round complete. Select Start / Replay for another try.'), 'won' => __('Board complete! Select Start / Replay to play again.'),
            ]);
            const size = 12;
            const tile = canvas.width / size;
            const controls = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
            const key = 'tickme-maintenance-snake-best';
            let snake = [], fruit, direction, nextDirection, timer = null, active = false, score = 0, best = 0;
            try { best = Number(localStorage.getItem(key)) || 0; } catch {}
            bestLabel.textContent = best;
            const same = (a, b) => a.x === b.x && a.y === b.y;

            function fruitPosition() {
                const choices = Array.from({ length: size * size }, (_, i) => ({ x: i % size, y: Math.floor(i / size) }))
                    .filter(cell => !snake.some(body => same(body, cell)));
                return choices[Math.floor(Math.random() * choices.length)];
            }
            function draw() {
                for (let y = 0; y < size; y++) for (let x = 0; x < size; x++) {
                    ctx.fillStyle = (x + y) % 2 ? '#102c39' : '#0d2534';
                    ctx.fillRect(x * tile, y * tile, tile, tile);
                }
                snake.forEach(({ x, y }, index) => {
                    ctx.fillStyle = index === 0 ? '#a4f2d8' : '#48bda3';
                    ctx.fillRect(x * tile + 2, y * tile + 2, tile - 4, tile - 4);
                });
                if (fruit) {
                    ctx.fillStyle = '#ffbb70';
                    ctx.beginPath();
                    ctx.arc((fruit.x + 0.5) * tile, (fruit.y + 0.5) * tile, tile * 0.3, 0, Math.PI * 2);
                    ctx.fill();
                }
            }
            function stop() {
                clearInterval(timer);
                timer = null;
            }
            function finish(message) {
                stop();
                active = false;
                pauseButton.disabled = true;
                status.textContent = message;
            }
            function tick() {
                direction = nextDirection;
                const head = { x: snake[0].x + direction[0], y: snake[0].y + direction[1] };
                const eating = same(head, fruit);
                if (head.x < 0 || head.x >= size || head.y < 0 || head.y >= size ||
                    (eating ? snake : snake.slice(0, -1)).some(body => same(head, body))) {
                    finish(text.lost);
                    return;
                }
                snake.unshift(head);
                if (eating) {
                    scoreLabel.textContent = ++score;
                    if (score > best) {
                        best = score;
                        bestLabel.textContent = best;
                        try { localStorage.setItem(key, best); } catch {}
                    }
                    fruit = fruitPosition();
                    if (!fruit) finish(text.won);
                } else {
                    snake.pop();
                }
                draw();
            }
            function pause() {
                stop();
                pauseButton.textContent = text.resume;
                status.textContent = text.paused;
            }
            function resume() {
                timer = setInterval(tick, 170);
                pauseButton.textContent = text.pause;
                status.textContent = '';
            }
            function start() {
                stop();
                active = true;
                snake = [{ x: 5, y: 6 }, { x: 4, y: 6 }, { x: 3, y: 6 }];
                fruit = fruitPosition();
                direction = nextDirection = controls.ArrowRight;
                scoreLabel.textContent = score = 0;
                pauseButton.disabled = false;
                draw();
                resume();
                canvas.focus();
            }
            function turn(key) {
                const choice = controls[key];
                if (timer && (choice[0] !== -direction[0] || choice[1] !== -direction[1])) {
                    nextDirection = choice;
                }
            }

            startButton.addEventListener('click', start);
            pauseButton.addEventListener('click', () => { if (active) timer ? pause() : resume(); });
            panel.addEventListener('keydown', event => {
                if (controls[event.key] && active) {
                    event.preventDefault();
                    turn(event.key);
                }
            });
            panel.querySelectorAll('[data-direction]').forEach(button => button.addEventListener('click', () => turn(button.dataset.direction)));
            document.addEventListener('visibilitychange', () => { if (document.hidden && timer) pause(); });
            draw();
        })();
    </script>
    @endif
</body>
</html>
