/* La fiche d'œuvre : vues (ensemble, détail, échelle), lumière (aube · midi · crépuscule),
   plein écran et barre d'acquisition mobile. Le cartel est rendu par Twig. */
(function () {
  "use strict";

  const FC = window.FC;

  document.addEventListener("DOMContentLoaded", () => {
    const o = JSON.parse(document.getElementById("oeuvre-data").textContent);
    const ph = o.photos || {};
    const rond = o.rond;
    const ratio = o.l / o.h;

    /** Un visuel de l'œuvre : la vraie photographie si elle existe, sinon le visuel génératif. */
    const art = (vue, libre = false) => {
      const photo = ph[vue] || (vue !== "detail" ? ph.ensemble : null);
      const attrs = `${libre ? "data-libre" : ""} ${vue === "detail" && !libre ? 'style="aspect-ratio:4/3"' : ""}`;
      if (photo) {
        const style = libre ? "" : `style="aspect-ratio:${vue === "detail" ? "4/3" : `${o.l}/${o.h}`}"`;
        return `<div class="art${rond && vue === "ensemble" && !libre ? " is-rond" : ""}" ${style}><img src="${photo}" alt="" loading="lazy"></div>`;
      }
      return `<div class="art" data-art="${o.slug}" data-collection="${o.collection}" data-seed="${o.seed}" data-l="${o.l}" data-h="${o.h}" ${rond ? "data-rond" : ""} ${vue === "detail" ? 'data-vue="detail"' : ""} ${attrs} role="img" aria-label="${o.titre} — ${vue === "detail" ? "détail de matière" : "vue d'ensemble"}"></div>`;
    };

    const lumieres = `<div class="lumiere lumiere--teinte"></div><div class="lumiere lumiere--reflet"></div>`;

    // Mur de 400 × 250 cm, sol à 240 cm, centre de l'œuvre à 150 cm du sol, canapé de 220 cm.
    const l = o.l, h = rond ? o.l : o.h;
    const echelle = `
      <div class="echelle">
        <svg class="mobilier" viewBox="0 0 400 250" preserveAspectRatio="none" aria-hidden="true">
          <g fill="none" stroke="#a2804c" stroke-width=".55" vector-effect="non-scaling-stroke">
            <path d="M90 240 v-6 M310 240 v-6"/>
            <path d="M92 234 h216 v-28 a6 6 0 0 0 -6 -6 h-204 a6 6 0 0 0 -6 6 z"/>
            <path d="M98 200 v-30 a8 8 0 0 1 8 -8 h188 a8 8 0 0 1 8 8 v30"/>
            <path d="M92 206 h-4 a6 6 0 0 1 -6 -6 v-22 a6 6 0 0 1 12 0 v28 M308 206 h4 a6 6 0 0 0 6 -6 v-22 a6 6 0 0 0 -12 0 v28"/>
            <path d="M200 162 v38"/>
          </g>
        </svg>
        <div class="cadre${rond ? " is-rond" : ""}" style="left:${(200 - l / 2) / 4}%;top:${(90 - h / 2) / 2.5}%;width:${l / 4}%">${art("ensemble")}</div>
        <span class="echelle-note">Échelle indicative · canapé de 2,20 m</span>
      </div>`;

    const VUES = {
      ensemble: {
        html: () => `<div class="vue"><div class="cadre${rond ? " is-rond" : ""}" style="${rond ? "" : `max-width:calc(min(70vh,640px) * ${ratio})`}">${art("ensemble")}${lumieres}</div></div>`,
        legende: () => ph.ensemble ? "Vue d'ensemble" : "Vue d'ensemble — visuel d'exemple, remplacé par la photographie de l'œuvre",
      },
      detail: {
        html: () => `<div class="vue"><div class="cadre" style="width:100%">${art("detail")}${lumieres}</div></div>`,
        legende: () => ph.detail ? "Détail de la matière" : "Détail — à remplacer par un gros plan photographique (reliefs, feuille d'or)",
      },
      echelle: {
        html: () => echelle,
        legende: () => `L'œuvre (${o.dims}) sur un mur de 4 m, à côté d'un canapé de 2,20 m`,
      },
    };

    const sceneCadre = document.getElementById("scene-cadre");
    const vignettes = document.getElementById("vignettes");
    let vueCourante = "ensemble";

    function montrer(k) {
      vueCourante = k;
      sceneCadre.innerHTML = VUES[k].html();
      vignettes.querySelectorAll(".vignette").forEach((b) => b.setAttribute("aria-pressed", String(b.dataset.vue === k)));
      FC.hydrater(sceneCadre);
      appliquerHeure();
      sceneCadre.firstElementChild.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 700, easing: "ease-out" });
    }
    vignettes.addEventListener("click", (e) => { const b = e.target.closest(".vignette"); if (b) montrer(b.dataset.vue); });

    /* ---- Lumière : avec les trois photos réelles on échange l'image, sinon une simulation douce, annoncée comme telle ---- */
    const scene = document.getElementById("scene");
    const heures = document.getElementById("heures");
    const vraiesLumieres = ph.aube && ph.midi && ph.crepuscule;
    let heure = "midi";
    function appliquerHeure() {
      scene.dataset.heure = vraiesLumieres ? "midi" : heure;
      heures.querySelectorAll("button").forEach((b) => b.setAttribute("aria-pressed", String(b.dataset.heure === heure)));
      if (vraiesLumieres && vueCourante === "ensemble") {
        const img = sceneCadre.querySelector(".art img");
        if (img) img.src = ph[heure];
      }
      document.getElementById("legende").textContent = VUES[vueCourante].legende() +
        (!vraiesLumieres && heure !== "midi" && vueCourante !== "echelle" ? " · Lumière simulée : trois photographies réelles la remplaceront." : "");
    }
    heures.addEventListener("click", (e) => { const b = e.target.closest("button"); if (b) { heure = b.dataset.heure; appliquerHeure(); } });
    sceneCadre.addEventListener("pointermove", (e) => {
      const cadre = sceneCadre.querySelector(".cadre"); if (!cadre) return;
      const r = cadre.getBoundingClientRect();
      cadre.style.setProperty("--rx", ((e.clientX - r.left) / r.width * 100).toFixed(1) + "%");
      cadre.style.setProperty("--ry", ((e.clientY - r.top) / r.height * 100).toFixed(1) + "%");
    });
    FC.hydrater(vignettes);
    montrer("ensemble");

    /* ---- Plein écran ---- */
    const dlg = document.getElementById("visionneuse");
    const ouvrir = () => {
      if (!dlg.showModal || vueCourante === "echelle") return;
      const inner = document.getElementById("visionneuse-inner");
      const detail = vueCourante === "detail";
      inner.style.setProperty("--ratio", detail ? 4 / 3 : ratio);
      inner.innerHTML = art(detail ? "detail" : "ensemble", true).replace('class="art', `class="art${rond && !detail ? " is-rond" : ""}`);
      FC.hydrater(inner);
      const el = inner.firstElementChild;
      if (el && !el.style.aspectRatio) el.style.aspectRatio = detail ? "4/3" : `${o.l}/${o.h}`;
      dlg.showModal();
    };
    sceneCadre.addEventListener("click", ouvrir);
    sceneCadre.addEventListener("keydown", (e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); ouvrir(); } });
    document.getElementById("fermer").addEventListener("click", () => dlg.close());
    dlg.addEventListener("click", (e) => { if (e.target === dlg || e.target.id === "visionneuse-inner") dlg.close(); });

    /* ---- Barre mobile : seulement une fois le cartel lu et dépassé ---- */
    const barre = document.getElementById("barre");
    const acq = document.getElementById("acquisition");
    const majBarre = () => barre.classList.toggle("is-visible", acq.getBoundingClientRect().bottom < 0);
    window.addEventListener("scroll", majBarre, { passive: true });
    majBarre();
  });
})();
