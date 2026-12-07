/* =========================================================================
   FC Lumière & Matière — comportements communs et visuels d'œuvres
   En-tête et pied de page sont rendus par Twig (templates/partials).
   window.FC.oeuvres est fourni par base.html.twig (fonction fc_oeuvres_json).
   ========================================================================= */
(function () {
  "use strict";

  const FC = (window.FC = window.FC || {});
  FC.oeuvres = FC.oeuvres || {};
  FC.oeuvre = (id) => FC.oeuvres[id];

  /* ---------- Visuels génératifs (remplaçants des photos) ----------
     Palettes resserrées autour du logo : bleu nuit, turquoise, blanc, or. */

  const PALETTES = {
    ocean: {
      fond: "#0d2b3e",
      bandes: ["#0b2236", "#0f3f5a", "#13697f", "#1e98a8", "#4cc6cc", "#a8e6e4", "#f3f0e8", "#e5cfa6", "#cfaa74", "#b88d58"],
      or: "#d4ad5e", angle: [-14, 10], freq: "0.006 0.018", echelle: 70, ecume: true,
    },
    mineral: {
      fond: "#122047",
      bandes: ["#101c40", "#1a3266", "#22508a", "#2a7aa0", "#46a9bb", "#9fd8da", "#16295a", "#2c4c7c", "#e9e4d6"],
      or: "#d3ad55", angle: [-40, 40], freq: "0.009 0.012", echelle: 120, paillettes: true,
    },
    ciels: {
      fond: "#22384a",
      bandes: ["#22384a", "#3f5f74", "#7f9fae", "#c9b2a6", "#e6c6ad", "#f3e3cf", "#a9c0c4", "#4d7480", "#24434f"],
      or: "#e2c189", angle: [-4, 4], freq: "0.003 0.012", echelle: 55, flou: 14,
    },
    baleines: {
      fond: "#0a1a2b",
      bandes: ["#0a1a2b", "#0f2840", "#163a58", "#1f5472", "#2f7290", "#5e98ad", "#a8c9d2", "#14304a", "#0c2034"],
      or: "#c9b37a", angle: [-6, 6], freq: "0.004 0.01", echelle: 60, ombre: true,
    },
    celtes: {
      fond: "#1d2b2e",
      bandes: ["#1d2b2e", "#2c4545", "#3f615c", "#5f8378", "#93ab9d", "#d2d3c2", "#eee6d4", "#4b5f58", "#26393a"],
      or: "#c8a35a", angle: [-25, 25], freq: "0.008 0.014", echelle: 80, entrelacs: true,
    },
    huile: {
      fond: "#18284a",
      bandes: ["#142347", "#27477f", "#4570b4", "#6f9bd3", "#a9c3e3", "#3b8a78", "#8cc58a", "#e5e0a8", "#2a5a7a", "#1b3459"],
      or: "#f5d98e", angle: [-22, 8], freq: "0.02 0.035", echelle: 46, soleil: true, touches: true,
    },
  };

  function alea(seed) {
    let s = seed % 2147483647;
    if (s <= 0) s += 2147483646;
    return () => (s = (s * 16807) % 2147483647) / 2147483647;
  }

  let compteur = 0;

  function artSVG(o, opt = {}) {
    const P = PALETTES[o.collection] || PALETTES.ocean;
    const r = alea(o.seed * 9301 + 49297);
    const W = 1000;
    const H = Math.round((W * o.dimensions.h) / o.dimensions.l);
    const id = "fc" + ++compteur;
    const angle = P.angle[0] + r() * (P.angle[1] - P.angle[0]);
    const N = 13 + Math.floor(r() * 5);
    const x0 = -W * 0.4, x1 = W * 1.4, y0 = -H * 0.35, y1 = H * 1.35;
    const seg = 5 + Math.floor(r() * 3);
    const pas = (x1 - x0) / seg;
    const amp = H * (0.04 + r() * 0.07);
    const decal = Math.floor(r() * 3);

    let bandes = "", filets = "";
    for (let i = 0; i < N; i++) {
      const yb = y0 + ((i + 0.5) / N) * (y1 - y0);
      let d = `M${x0},${yb.toFixed(1)}`;
      let px = x0, py = yb;
      for (let k = 1; k <= seg; k++) {
        const x = x0 + k * pas;
        const y = yb + (r() - 0.5) * 2 * amp;
        d += ` C${(px + pas / 2).toFixed(1)},${py.toFixed(1)} ${(x - pas / 2).toFixed(1)},${y.toFixed(1)} ${x.toFixed(1)},${y.toFixed(1)}`;
        px = x; py = y;
      }
      const ligne = d;
      d += ` L${x1},${y1} L${x0},${y1} Z`;
      const idx = Math.min(P.bandes.length - 1, Math.floor(((i + decal * r()) / N) * P.bandes.length));
      bandes += `<path d="${d}" fill="${P.bandes[idx]}"/>`;
      bandes += `<path d="${ligne}" fill="none" stroke="${P.bandes[(idx + 2) % P.bandes.length]}" stroke-width="${(8 + r() * 26).toFixed(0)}" opacity="${(0.25 + r() * 0.3).toFixed(2)}" transform="translate(0 ${(10 + r() * 20).toFixed(0)})"/>`;
      if (r() < 0.5) {
        filets += `<path d="${ligne}" fill="none" stroke="${P.or}" stroke-width="${(1.5 + r() * 5).toFixed(1)}" stroke-linecap="round" opacity="${(0.75 + r() * 0.25).toFixed(2)}"/>`;
      }
      if (P.ecume && i > 0 && r() < 0.55) {
        filets += `<path d="${ligne}" fill="none" stroke="#fbfaf5" stroke-width="${(6 + r() * 10).toFixed(1)}" stroke-dasharray="1 ${(6 + r() * 8).toFixed(1)}" stroke-linecap="round" opacity=".9" transform="translate(0 ${(6 + r() * 12).toFixed(1)})"/>`;
        filets += `<path d="${ligne}" fill="none" stroke="#ffffff" stroke-width="${(3 + r() * 6).toFixed(1)}" opacity=".85"/>`;
      }
    }

    let extra = "";
    if (P.paillettes) {
      for (let i = 0; i < 260; i++) {
        extra += `<circle cx="${(r() * W).toFixed(0)}" cy="${(r() * H).toFixed(0)}" r="${(0.6 + r() * 2.2).toFixed(1)}" fill="${r() < 0.6 ? P.or : "#dff7f5"}" opacity="${(0.4 + r() * 0.6).toFixed(2)}"/>`;
      }
    }
    if (P.ombre) {
      // une ombre lente, à peine visible, dans les profondeurs
      const cx = W * (0.3 + r() * 0.4), cy = H * (0.55 + r() * 0.15);
      extra += `<ellipse cx="${cx}" cy="${cy}" rx="${W * 0.28}" ry="${H * 0.07}" fill="#06121e" opacity=".45" filter="url(#${id}b)" transform="rotate(${(-6 + r() * 12).toFixed(1)} ${cx} ${cy})"/>`;
    }
    if (P.entrelacs) {
      const cx = W / 2, cy = H / 2, R = Math.min(W, H) * 0.2;
      let anneaux = "";
      for (let k = 0; k < 3; k++) {
        const a = (k * 2 * Math.PI) / 3 - Math.PI / 2;
        anneaux += `<circle cx="${(cx + Math.cos(a) * R * 0.62).toFixed(1)}" cy="${(cy + Math.sin(a) * R * 0.62).toFixed(1)}" r="${R.toFixed(1)}" fill="none" stroke="${P.or}" stroke-width="7" opacity=".9"/>`;
      }
      extra += `<g filter="url(#${id}r)">${anneaux}<circle cx="${cx}" cy="${cy}" r="${(R * 1.75).toFixed(1)}" fill="none" stroke="${P.or}" stroke-width="3" opacity=".7"/></g>`;
    }
    if (P.touches) {
      let t = "";
      for (let i = 0; i < 420; i++) {
        const x = r() * W, y = r() * H, l = 18 + r() * 60, a = angle + (r() - 0.5) * 50;
        const col = P.bandes[Math.max(0, Math.min(P.bandes.length - 1, Math.floor((y / H) * P.bandes.length + (r() - 0.5) * 3)))];
        t += `<line x1="${x.toFixed(0)}" y1="${y.toFixed(0)}" x2="${(x + l * Math.cos((a * Math.PI) / 180)).toFixed(0)}" y2="${(y + l * Math.sin((a * Math.PI) / 180)).toFixed(0)}" stroke="${col}" stroke-width="${(5 + r() * 12).toFixed(0)}" stroke-linecap="round" opacity="${(0.55 + r() * 0.45).toFixed(2)}"/>`;
      }
      extra += `<g filter="url(#${id}r)">${t}</g>`;
    }
    if (P.soleil) {
      const sx = W * (0.25 + r() * 0.5), sy = H * (0.2 + r() * 0.2);
      extra += `<circle cx="${sx}" cy="${sy}" r="${H * 0.22}" fill="url(#${id}h)"/><circle cx="${sx}" cy="${sy}" r="${H * 0.065}" fill="#fbe6a6"/>`;
    }

    let vb = `0 0 ${W} ${H}`;
    if (opt.detail) vb = `${(W * 0.34).toFixed(0)} ${(H * 0.3).toFixed(0)} ${(W * 0.32).toFixed(0)} ${(H * 0.32).toFixed(0)}`;

    const flou = P.flou ? `<feGaussianBlur in="SourceGraphic" stdDeviation="${P.flou}" result="b"/>` : "";
    return `<svg viewBox="${vb}" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
<defs>
  <filter id="${id}d" x="-30%" y="-30%" width="160%" height="160%" color-interpolation-filters="sRGB">
    ${flou}
    <feTurbulence type="fractalNoise" baseFrequency="${P.freq}" numOctaves="4" seed="${o.seed}" result="n"/>
    <feDisplacementMap in="${P.flou ? "b" : "SourceGraphic"}" in2="n" scale="${P.echelle}" xChannelSelector="R" yChannelSelector="G"/>
  </filter>
  <filter id="${id}r"><feTurbulence type="fractalNoise" baseFrequency=".04" numOctaves="3" seed="${o.seed + 3}"/><feDisplacementMap in="SourceGraphic" scale="40"/></filter>
  <filter id="${id}b"><feGaussianBlur stdDeviation="30"/></filter>
  <filter id="${id}g"><feTurbulence type="fractalNoise" baseFrequency=".9" numOctaves="2" stitchTiles="stitch"/><feColorMatrix values="0 0 0 0 1  0 0 0 0 1  0 0 0 0 1  0 0 0 .35 0"/></filter>
  <linearGradient id="${id}s" x1="0" y1="0" x2="1" y2="1">
    <stop offset="0" stop-color="#fff" stop-opacity=".22"/><stop offset=".35" stop-color="#fff" stop-opacity="0"/>
    <stop offset=".7" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#fff" stop-opacity=".1"/>
  </linearGradient>
  <radialGradient id="${id}h"><stop offset="0" stop-color="#fff2c4" stop-opacity=".85"/><stop offset="1" stop-color="#fff2c4" stop-opacity="0"/></radialGradient>
</defs>
<rect width="${W}" height="${H}" fill="${P.fond}"/>
<g filter="url(#${id}d)"><g transform="rotate(${angle.toFixed(1)} ${W / 2} ${H / 2})">${bandes}${filets}</g></g>
${extra}
<rect width="${W}" height="${H}" filter="url(#${id}g)" opacity=".18" style="mix-blend-mode:overlay"/>
<rect width="${W}" height="${H}" fill="url(#${id}s)"/>
</svg>`;
  }

  /** Remplit tous les [data-art] : vraie photo si elle existe, sinon visuel génératif. */
  function hydrater(root = document) {
    root.querySelectorAll("[data-art]:not([data-pret])").forEach((el) => {
      const o = FC.oeuvre(el.dataset.art);
      if (!o) return;
      el.dataset.pret = "1";
      const vue = el.dataset.vue || "ensemble";
      const photo = o.photos && (o.photos[vue] || (vue !== "detail" && o.photos.ensemble));
      el.innerHTML = photo
        ? `<img src="${photo}" alt="" loading="lazy">`
        : artSVG(o, { detail: vue === "detail" });
      if (!el.style.aspectRatio && !el.hasAttribute("data-libre")) {
        el.style.aspectRatio = `${o.dimensions.l} / ${o.dimensions.h}`;
      }
      if (o.forme === "rond" && !el.hasAttribute("data-libre")) el.classList.add("is-rond");
    });
  }

  function initHeader() {
    const h = document.querySelector(".site-header");
    const prog = document.querySelector(".fil-progression span");
    const onScroll = () => {
      h.classList.toggle("is-scrolled", window.scrollY > 10);
      const max = document.documentElement.scrollHeight - innerHeight;
      prog.style.transform = `scaleY(${max > 0 ? Math.min(1, scrollY / max) : 0})`;
    };
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });

    const btn = document.querySelector(".menu-toggle");
    const rideau = document.getElementById("rideau");
    const basculer = (ouvrir) => {
      btn.setAttribute("aria-expanded", String(ouvrir));
      btn.querySelector(".libelle").textContent = ouvrir ? "Fermer" : "Menu";
      rideau.classList.toggle("is-open", ouvrir);
      rideau.setAttribute("aria-hidden", String(!ouvrir));
      document.body.classList.toggle("menu-ouvert", ouvrir);
      if (ouvrir) h.classList.add("is-scrolled");
    };
    btn.addEventListener("click", () => basculer(btn.getAttribute("aria-expanded") !== "true"));
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && rideau.classList.contains("is-open")) {
        basculer(false);
        btn.focus();
      }
    });
  }

  let observateur;
  const CIBLES = ".reveal:not(.is-in), .fil:not(.is-in), .fil-v:not(.is-in)";
  function observer(root = document) {
    if (!("IntersectionObserver" in window)) {
      root.querySelectorAll(CIBLES).forEach((el) => el.classList.add("is-in"));
      return;
    }
    observateur =
      observateur ||
      new IntersectionObserver(
        (entries) =>
          entries.forEach((e) => {
            if (e.isIntersecting) {
              e.target.classList.add("is-in");
              observateur.unobserve(e.target);
            }
          }),
        { rootMargin: "0px 0px -8% 0px", threshold: 0.08 }
      );
    root.querySelectorAll(CIBLES).forEach((el) => observateur.observe(el));
  }

  /** Après l'envoi d'un formulaire, place le focus sur le message de confirmation. */
  function initConfirmations() {
    const c = document.querySelector("[data-focus]");
    if (c) c.focus({ preventScroll: false });
  }

  document.addEventListener("DOMContentLoaded", () => {
    initHeader();
    hydrater();
    observer();
    initConfirmations();
  });

  Object.assign(FC, { artSVG, hydrater, observer });
})();
