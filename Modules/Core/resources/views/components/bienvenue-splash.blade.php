@php
    $prenom = str($utilisateur?->name ?? 'Constant')->before(' ')->trim()->toString() ?: 'Constant';
    $heure = now()->hour;
    $salutation = match (true) {
        $heure < 12 => "Bonjour {$prenom} · Prêt pour votre journée ?",
        $heure < 18 => "Bon après-midi {$prenom} · Prêt pour votre après-midi ?",
        default => "Bonsoir {$prenom} · Prêt pour votre soirée ?",
    };
    $momentAudio = match (true) {
        $heure < 12 => 'matin',
        $heure < 18 => 'apresmidi',
        default => 'soir',
    };
@endphp

<style nonce="{{ Vite::cspNonce() }}">
    @font-face {
        font-family: 'DonaldScript';
        src: url('{{ asset('fonts/donald_script.ttf') }}') format('truetype');
        font-weight: 400;
        font-style: normal;
        font-display: swap;
    }

    #donald-splash-web {
        position: fixed;
        inset: 0;
        z-index: 9999;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: space-between;
        padding: 48px 24px 44px;
        background:
            radial-gradient(circle at 50% 45%, rgba(255, 230, 153, 0.38) 0%, rgba(255, 215, 0, 0.12) 38%, transparent 68%),
            radial-gradient(rgba(184, 134, 11, 0.12) 1.1px, transparent 1.1px),
            linear-gradient(180deg, #FCFBF7 0%, #FAF6EB 55%, #F6EED9 100%);
        background-size: 100% 100%, 22px 22px, 100% 100%;
        opacity: 1;
        transition: opacity 0.6s ease;
        user-select: none;
    }

    #donald-splash-web.cache {
        opacity: 0;
        pointer-events: none;
    }

    .donald-splash-centre {
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        margin: auto 0;
        position: relative;
    }

    .donald-splash-mot {
        font-family: 'DonaldScript', 'Mrs Saint Delafield', cursive;
        font-size: clamp(68px, 11vw, 96px);
        font-weight: 400;
        line-height: 1.05;
        min-height: 1.1em;
        padding: 0 12px;
        background: linear-gradient(90deg, #141414 0%, #1C1810 30%, #9E740C 62%, #D4AF37 82%, #F3CF55 100%);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
        letter-spacing: 0.01em;
        clip-path: inset(0 100% 0 0);
        animation: donald-ecrire 0.95s cubic-bezier(0.22, 1, 0.36, 1) forwards;
    }

    @keyframes donald-ecrire {
        from { clip-path: inset(0 100% 0 0); opacity: 0.35; }
        to { clip-path: inset(0 0% 0 0); opacity: 1; }
    }

    .donald-splash-onde {
        width: min(360px, 84vw);
        height: 56px;
        margin-top: 8px;
    }

    .donald-splash-sous-titre {
        margin-top: 14px;
        font-size: 13px;
        color: #4A4438;
        letter-spacing: 0.025em;
        font-weight: 500;
    }

    .donald-splash-pilule {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        background: #FDFBF4;
        border: 1px solid #E5D7B2;
        border-radius: 9999px;
        padding: 11px 20px;
        box-shadow: 0 6px 20px rgba(184, 134, 11, 0.14);
        font-size: 13px;
        font-weight: 600;
        color: #141414;
    }

    .donald-splash-point {
        width: 12px;
        height: 12px;
        border-radius: 9999px;
        background: rgba(255, 215, 0, 0.28);
        display: grid;
        place-items: center;
        flex: none;
    }

    .donald-splash-point::after {
        content: '';
        width: 7px;
        height: 7px;
        border-radius: 9999px;
        background: #F0BE2A;
    }
</style>

<div id="donald-splash-web" hidden aria-hidden="true">
    <div aria-hidden="true"></div>
    <div class="donald-splash-centre">
        <div id="donald-splash-mot" class="donald-splash-mot">Donalde</div>
        <canvas id="donald-splash-onde" class="donald-splash-onde" width="720" height="112"></canvas>
        <p class="donald-splash-sous-titre">Assistante Générale · Cabinet DC-KNOWING</p>
    </div>
    <div class="donald-splash-pilule">
        <span class="donald-splash-point"></span>
        <span>{{ $salutation }}</span>
    </div>
</div>

<script nonce="{{ Vite::cspNonce() }}">
(() => {
    try {
        @if(session('afficher_bienvenue'))
            sessionStorage.removeItem('donald_bienvenue_vue');
        @endif
        if (sessionStorage.getItem('donald_bienvenue_vue') === '1') return;
        sessionStorage.setItem('donald_bienvenue_vue', '1');
    } catch (_) {
        return;
    }

    const ecran = document.getElementById('donald-splash-web');
    const canvas = document.getElementById('donald-splash-onde');
    if (!ecran || !canvas) return;

    ecran.hidden = false;
    ecran.setAttribute('aria-hidden', 'false');

    // Voix clonée ElevenLabs (Bonjour / Bon après-midi / Bonsoir Constant) dès la fin de l'apparition du mot
    const audio = new Audio('{{ asset("audio/voix-bienvenue-{$momentAudio}.mp3") }}');
    const jouerVoix = () => {
        audio.play().catch(() => {
            const debloquer = () => {
                if (!ecran.classList.contains('cache')) audio.play().catch(() => {});
                window.removeEventListener('pointerdown', debloquer);
            };
            window.addEventListener('pointerdown', debloquer, { once: true });
        });
    };
    setTimeout(jouerVoix, 900);

    // Onde dorée fluide symétrique identique au mobile
    const ctx = canvas.getContext('2d');
    let phase = 0;
    let actif = true;
    const couches = [
        { freq: 1.0, amp: 38, fill: 'rgba(245, 208, 97, 0.20)', stroke: 'rgba(255, 240, 179, 0.72)' },
        { freq: 1.45, amp: 25, fill: 'rgba(212, 175, 55, 0.24)', stroke: 'rgba(229, 184, 59, 0.85)' },
        { freq: 0.75, amp: 15, fill: 'rgba(184, 134, 11, 0.16)', stroke: 'rgba(212, 175, 55, 0.55)' },
    ];

    const dessiner = () => {
        if (!actif || !ctx) return;
        const w = canvas.width;
        const h = canvas.height;
        const cy = h / 2;
        ctx.clearRect(0, 0, w, h);

        couches.forEach((c, idx) => {
            const ptsHaut = [];
            const ptsBas = [];
            for (let x = 0; x <= w; x += 6) {
                const norm = x / w;
                const env = Math.pow(Math.max(0, Math.sin(norm * Math.PI)), 1.65);
                const mod = 0.55 + 0.45 * Math.abs(Math.sin(norm * 7.5 * c.freq + phase + idx * 0.9));
                const dy = env * c.amp * mod;
                ptsHaut.push([x, cy - dy]);
                ptsBas.push([x, cy + dy]);
            }

            ctx.beginPath();
            ptsHaut.forEach(([x, y], i) => (i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y)));
            for (let i = ptsBas.length - 1; i >= 0; i--) ctx.lineTo(ptsBas[i][0], ptsBas[i][1]);
            ctx.closePath();
            ctx.fillStyle = c.fill;
            ctx.fill();

            ctx.beginPath();
            ptsHaut.forEach(([x, y], i) => (i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y)));
            ctx.strokeStyle = c.stroke;
            ctx.lineWidth = 2.4;
            ctx.stroke();

            ctx.beginPath();
            ptsBas.forEach(([x, y], i) => (i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y)));
            ctx.stroke();
        });

        phase += 0.065;
        requestAnimationFrame(dessiner);
    };
    requestAnimationFrame(dessiner);

    const fermer = () => {
        if (ecran.classList.contains('cache')) return;
        try { audio.pause(); audio.currentTime = 0; } catch (_) {}
        ecran.classList.add('cache');
        setTimeout(() => {
            actif = false;
            ecran.remove();
        }, 620);
    };

    ecran.addEventListener('click', fermer);
    setTimeout(fermer, 7200);
})();
</script>
