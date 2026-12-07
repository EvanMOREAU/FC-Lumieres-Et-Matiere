/* Galerie : filtrage instantané par salle et par disponibilité.
   La page fonctionne sans JavaScript (liens ?salle=…&regard=…) ;
   ce script évite simplement le rechargement et garde l'URL partageable. */
document.addEventListener("DOMContentLoaded", () => {
  const conf = document.getElementById("galerie").dataset;
  const salles = JSON.parse(conf.salles);
  const salleDe = (id) => salles.find((s) => s.id === id);
  const params = new URLSearchParams(location.search);
  const etat = {
    salle: salleDe(params.get("salle")) ? params.get("salle") : "tout",
    regard: params.get("regard") === "disponible" ? "disponible" : "tout",
  };

  const puces = document.getElementById("puces");
  const regard = document.getElementById("regard");
  const mur = document.getElementById("mur-galerie");

  function rendre() {
    const c = salleDe(etat.salle);
    const dispo = etat.regard === "disponible";
    document.getElementById("tete-titre").textContent = c ? c.nom : dispo ? "Œuvres disponibles" : "Toutes les œuvres";
    document.getElementById("tete-texte").textContent = c ? c.accroche : dispo ? conf.texteDispo : conf.texteTout;
    document.title = `${c ? c.nom : dispo ? "Œuvres disponibles" : "La galerie"} — FC Lumière & Matière`;

    const p = new URLSearchParams();
    if (etat.salle !== "tout") p.set("salle", etat.salle);
    if (dispo) p.set("regard", "disponible");
    history.replaceState(null, "", conf.url + (p.toString() ? "?" + p : ""));

    // Liens à jour (ouverture dans un nouvel onglet, partage)
    puces.querySelectorAll(".puce").forEach((a) => {
      a.toggleAttribute("aria-current", a.dataset.salle === etat.salle);
      const q = new URLSearchParams();
      if (a.dataset.salle !== "tout") q.set("salle", a.dataset.salle);
      if (dispo) q.set("regard", "disponible");
      a.href = conf.url + (q.toString() ? "?" + q : "");
    });
    regard.querySelectorAll(".regard-choix").forEach((a) => {
      a.toggleAttribute("aria-current", a.dataset.regard === etat.regard);
      const q = new URLSearchParams();
      if (etat.salle !== "tout") q.set("salle", etat.salle);
      if (a.dataset.regard === "disponible") q.set("regard", "disponible");
      a.href = conf.url + (q.toString() ? "?" + q : "");
    });

    let n = 0;
    mur.querySelectorAll(".carte").forEach((el) => {
      const visible = (etat.salle === "tout" || el.dataset.salle === etat.salle) && (!dispo || el.dataset.statut === "disponible");
      el.classList.toggle("est-cache", !visible);
      if (visible) { n++; el.classList.add("is-in"); }
    });

    const intro = document.getElementById("salle-intro");
    intro.replaceChildren();
    if (c) {
      const t = document.createElement("p");
      t.className = "doux"; t.style.margin = "0"; t.textContent = c.intro;
      intro.append(t);
    }
    const compte = document.createElement("p");
    compte.className = "compte"; compte.style.margin = "0";
    compte.textContent = `${n} œuvre${n > 1 ? "s" : ""}`;
    intro.append(compte);
    document.getElementById("vide").hidden = n > 0;
  }

  const clic = (e, cle, sel) => {
    const a = e.target.closest(sel);
    if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) return;
    e.preventDefault();
    etat[cle] = a.dataset[cle];
    rendre();
  };
  puces.addEventListener("click", (e) => clic(e, "salle", ".puce"));
  regard.addEventListener("click", (e) => clic(e, "regard", ".regard-choix"));
});
