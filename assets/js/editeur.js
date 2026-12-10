/* Page de l'éditeur visuel : change de page, d'appareil, affiche l'état d'enregistrement envoyé par le cadre. */
(function () {
  "use strict";
  const cfg = JSON.parse(document.getElementById("ed-config").textContent);
  const cadre = document.getElementById("ed-cadre");
  const select = document.getElementById("ed-select");
  const scene = document.getElementById("ed-scene");
  const etat = document.getElementById("ed-etat");
  const guide = document.getElementById("ed-guide");
  let enAttente = false;

  const aller = (url) => { cadre.src = url + (url.includes("?") ? "&" : "?") + "fc_edit=1"; };
  select.addEventListener("change", () => {
    if (enAttente && !confirm("Vous avez une modification non enregistrée. Changer de page quand même ?")) { select.value = cfg.page; select.dispatchEvent(new Event("fc:maj")); return; }
    aller(select.value);
  });

  document.querySelectorAll("[data-appareil]").forEach((b) => b.addEventListener("click", () => {
    scene.className = "ed-scene " + (b.dataset.appareil === "bureau" ? "" : b.dataset.appareil);
    document.querySelectorAll("[data-appareil]").forEach((x) => x.setAttribute("aria-pressed", String(x === b)));
  }));

  let minuterie;
  const dire = (texte, erreur) => {
    etat.textContent = texte;
    etat.classList.toggle("erreur", !!erreur);
    clearTimeout(minuterie);
    if (texte) minuterie = setTimeout(() => (etat.textContent = ""), 4500);
  };

  window.addEventListener("message", (e) => {
    if (e.origin !== location.origin || !e.data || e.data.source !== "fc-edition") return;
    const d = e.data;
    if (d.type === "page") {
      cfg.page = d.chemin;
      const option = [...select.options].find((o) => o.value === d.chemin);
      if (option) { select.value = d.chemin; select.dispatchEvent(new Event("fc:maj")); }
      else { /* page hors liste (ex. galerie filtrée) : on garde l'affichage tel quel */ }
      history.replaceState(null, "", "?page=" + encodeURIComponent(d.chemin));
    } else if (d.type === "etat") dire(d.texte, d.erreur);
    else if (d.type === "attente") enAttente = !!d.valeur;
    else if (d.type === "admin") location.href = d.url;
  });

  const vu = "fc-guide-vu";
  const fermerGuide = () => { guide.close(); try { localStorage.setItem(vu, "1"); } catch (e) {} };
  document.getElementById("ed-guide-ok").addEventListener("click", fermerGuide);
  document.getElementById("ed-aide").addEventListener("click", () => guide.showModal());
  try { if (!localStorage.getItem(vu)) guide.showModal(); } catch (e) {}
})();
