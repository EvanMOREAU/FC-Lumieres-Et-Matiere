/* La galerie : deux réglages (la salle, le regard), mémorisés dans l'URL et sans rechargement. */
(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", () => {
    const donnees = JSON.parse(document.getElementById("galerie-data").textContent);
    const params = new URLSearchParams(location.search);
    const etat = {
      salle: donnees.salles[params.get("salle")] ? params.get("salle") : "tout",
      regard: params.get("regard") === "disponible" ? "disponible" : "tout",
    };

    const puces = document.getElementById("puces");
    const mur = document.getElementById("mur-galerie");
    const cartes = mur.querySelectorAll(".carte");

    function rendre(pousser) {
      const c = donnees.salles[etat.salle];
      const dispo = etat.regard === "disponible";
      document.getElementById("tete-titre").textContent = c ? c.nom : dispo ? "Œuvres disponibles" : "Toutes les œuvres";
      document.getElementById("tete-texte").textContent = c
        ? c.accroche
        : dispo ? donnees.textes.disponible : donnees.textes.tout;
      document.title = `${c ? c.nom : dispo ? "Œuvres disponibles" : "La galerie"} — ${donnees.marque}`;

      const racine = c ? c.racine : "tout";
      puces.querySelectorAll(".puce").forEach((b) => b.setAttribute("aria-pressed", String(b.dataset.salle === racine)));
      const enfants = c ? donnees.salles[racine].enfants : [];
      const sous = document.getElementById("sous-puces");
      sous.hidden = !enfants.length;
      sous.innerHTML = "";
      if (enfants.length) {
        [{ slug: racine, nom: "Tout : " + donnees.salles[racine].nom }, ...enfants].forEach((x) => {
          const b = document.createElement("button");
          b.type = "button";
          b.className = "puce";
          b.dataset.salle = x.slug;
          b.textContent = x.nom;
          b.setAttribute("aria-pressed", String(x.slug === etat.salle));
          sous.append(b);
        });
      }
      document.querySelectorAll("#regard button").forEach((b) => b.setAttribute("aria-pressed", String(b.dataset.regard === etat.regard)));

      let n = 0;
      cartes.forEach((el) => {
        const visible = (etat.salle === "tout" || el.dataset.salle.split(" ").includes(etat.salle)) &&
                        (!dispo || el.dataset.statut === "disponible");
        el.classList.toggle("est-cache", !visible);
        if (visible) { n++; el.classList.add("is-in"); }
      });

      const compte = `${n} œuvre${n > 1 ? "s" : ""}`;
      const intro = document.getElementById("salle-intro");
      intro.innerHTML = "";
      if (c) {
        const p = document.createElement("p");
        p.className = "doux";
        p.style.margin = "0";
        p.textContent = c.intro;
        intro.append(p);
      }
      const nb = document.createElement("p");
      nb.className = "compte";
      nb.style.margin = "0";
      nb.textContent = compte;
      intro.append(nb);
      document.getElementById("vide").hidden = n > 0;

      if (pousser) {
        const p = new URLSearchParams();
        if (etat.salle !== "tout") p.set("salle", etat.salle);
        if (dispo) p.set("regard", "disponible");
        history.replaceState(null, "", location.pathname + (p.toString() ? "?" + p : ""));
      }
    }

    [puces, document.getElementById("sous-puces")].forEach((zone) => zone.addEventListener("click", (e) => { const b = e.target.closest(".puce"); if (b) { e.preventDefault(); etat.salle = b.dataset.salle; rendre(true); } }));
    document.getElementById("regard").addEventListener("click", (e) => { const b = e.target.closest("button"); if (b) { etat.regard = b.dataset.regard; rendre(true); } });
    rendre(false);
  });
})();
