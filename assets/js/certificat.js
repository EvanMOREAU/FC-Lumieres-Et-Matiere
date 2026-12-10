/* Certificat d'authenticité : choix des détails dans la photo, et impression du document. */
(function () {
  "use strict";

  /* ---------- Document : impression et mise à l'échelle à l'écran ---------- */
  const feuille = document.querySelector("[data-feuille]");
  if (feuille) {
    document.querySelector("[data-imprimer]").addEventListener("click", () => window.print());
    const ajuster = () => { feuille.style.setProperty("--echelle", Math.min(1, (document.documentElement.clientWidth - 24) / feuille.offsetWidth)); };
    addEventListener("resize", ajuster);
    ajuster();
  }

  /* ---------- Assistant : les cadres sur la photo ---------- */
  const zone = document.querySelector("[data-decoupe]");
  if (!zone) return;

  const MAX = 5;
  const FORMAT = 4 / 3; // tous les petits cadres du document ont les mêmes proportions
  const ratio = Number(zone.dataset.ratio);
  const scene = zone.querySelector("[data-scene]");
  const liste = zone.querySelector("[data-liste]");
  const ajouter = zone.querySelector("[data-ajouter]");
  const champ = zone.querySelector("[data-valeur]");
  const photo = scene.querySelector("img").getAttribute("src");

  const borner = (v, min, max) => Math.max(min, Math.min(max, v));
  const lMax = Math.min(1, FORMAT / ratio);
  const hauteur = (l) => (l * ratio) / FORMAT;
  const placer = (d) => {
    d.l = borner(d.l, Math.min(0.06, lMax), lMax);
    d.h = hauteur(d.l);
    d.x = borner(d.x, 0, 1 - d.l);
    d.y = borner(d.y, 0, 1 - d.h);
  };

  let details = [];
  try { details = JSON.parse(champ.value) || []; } catch (e) { details = []; }

  const enregistrer = () => {
    champ.value = JSON.stringify(details.map(({ nom, x, y, l, h }) => ({ nom, x, y, l, h })));
    ajouter.disabled = details.length >= MAX;
  };

  const dessiner = (d) => {
    Object.assign(d.cadre.style, { left: `${d.x * 100}%`, top: `${d.y * 100}%`, width: `${d.l * 100}%`, height: `${d.h * 100}%` });
    Object.assign(d.apercu.style, { width: `${100 / d.l}%`, left: `${(-100 * d.x) / d.l}%`, top: `${(-100 * d.y) / d.h}%` });
  };

  const deplacer = (d, e, redimensionner) => {
    e.preventDefault();
    e.stopPropagation();
    const taille = scene.getBoundingClientRect();
    const depart = { x: d.x, y: d.y, l: d.l, px: e.clientX, py: e.clientY };
    const bouger = (ev) => {
      const dx = (ev.clientX - depart.px) / taille.width;
      const dy = (ev.clientY - depart.py) / taille.height;
      if (redimensionner) {
        // le coin opposé reste en place
        d.l = Math.min(depart.l + dx, 1 - depart.x, ((1 - depart.y) * FORMAT) / ratio);
      } else {
        d.x = depart.x + dx;
        d.y = depart.y + dy;
      }
      placer(d);
      dessiner(d);
    };
    const fin = () => {
      removeEventListener("pointermove", bouger);
      removeEventListener("pointerup", fin);
      removeEventListener("pointercancel", fin);
      enregistrer();
    };
    addEventListener("pointermove", bouger);
    addEventListener("pointerup", fin);
    addEventListener("pointercancel", fin);
  };

  const construire = () => {
    scene.querySelectorAll(".cert-cadre").forEach((c) => c.remove());
    liste.textContent = "";
    details.forEach((d, i) => {
      placer(d);

      d.cadre = document.createElement("div");
      d.cadre.className = "cert-cadre";
      d.cadre.tabIndex = 0;
      d.cadre.setAttribute("role", "button");
      d.cadre.setAttribute("aria-label", `Détail ${i + 1} : flèches pour déplacer, plus et moins pour la taille`);
      d.cadre.innerHTML = `<b>${i + 1}</b><i aria-hidden="true"></i>`;
      d.cadre.addEventListener("pointerdown", (e) => deplacer(d, e, e.target.tagName === "I"));
      d.cadre.addEventListener("keydown", (e) => {
        const pas = { ArrowLeft: [-0.01, 0, 0], ArrowRight: [0.01, 0, 0], ArrowUp: [0, -0.01, 0], ArrowDown: [0, 0.01, 0], "+": [0, 0, 0.02], "-": [0, 0, -0.02] }[e.key];
        if (!pas) return;
        e.preventDefault();
        d.x += pas[0]; d.y += pas[1]; d.l += pas[2];
        placer(d); dessiner(d); enregistrer();
      });
      scene.append(d.cadre);

      const li = document.createElement("li");
      li.innerHTML = `<span class="num">${i + 1}</span><div class="loupe"><img alt=""></div><input type="text" required maxlength="32" placeholder="Nom du détail" aria-label="Nom du détail ${i + 1}"><button type="button" aria-label="Retirer le détail ${i + 1}">×</button>`;
      d.apercu = li.querySelector("img");
      d.apercu.src = photo;
      const nom = li.querySelector("input");
      nom.value = d.nom;
      nom.addEventListener("input", () => { d.nom = nom.value; enregistrer(); });
      const retirer = li.querySelector("button");
      retirer.disabled = details.length === 1;
      retirer.addEventListener("click", () => { details.splice(i, 1); construire(); });
      liste.append(li);
      dessiner(d);
    });
    enregistrer();
  };

  const NOMS = ["Détail de matière", "Reflets dorés", "Transparences", "Jeux de lumière", "Relief"];
  const nouveau = () => {
    const places = [[0.12, 0.18], [0.6, 0.55], [0.38, 0.36], [0.62, 0.14], [0.14, 0.62]];
    const [x, y] = places[details.length];
    const nom = NOMS.find((n) => !details.some((d) => d.nom === n)) || "";
    details.push({ nom, x, y, l: lMax * 0.24, h: 0 });
    construire();
  };

  ajouter.addEventListener("click", () => { if (details.length < MAX) nouveau(); });
  if (details.length) construire(); else nouveau();
})();
