/* Menus déroulants personnalisés : remplace chaque <select> par une liste au style du site.
   Le <select> d'origine reste dans la page (caché) : formulaires, filtres et scripts continuent de fonctionner. */
(function () {
  "use strict";

  const FLECHE = '<svg class="sel-fleche" viewBox="0 0 14 9" aria-hidden="true"><path d="M1 1.5 7 7.5l6-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  let compteur = 0;
  let ouvert = null;

  function fermer(sel) {
    if (!sel) return;
    sel.classList.remove("ouvert");
    sel.querySelector(".sel-bouton").setAttribute("aria-expanded", "false");
    if (ouvert === sel) ouvert = null;
  }

  function creer(select) {
    if (select.dataset.natif !== undefined || select.multiple || select.closest(".sel") || select.size > 1) return;
    const id = "sel" + ++compteur;
    const enveloppe = document.createElement("div");
    enveloppe.className = "sel" + (select.classList.contains("petit") ? " petit" : "");
    select.parentNode.insertBefore(enveloppe, select);
    enveloppe.append(select);
    select.tabIndex = -1;
    select.setAttribute("aria-hidden", "true");

    const bouton = document.createElement("button");
    bouton.type = "button";
    bouton.className = "sel-bouton";
    bouton.setAttribute("aria-haspopup", "listbox");
    bouton.setAttribute("aria-expanded", "false");
    bouton.setAttribute("aria-controls", id);
    const aria = select.getAttribute("aria-label");
    if (aria) bouton.setAttribute("aria-label", aria);
    else if (select.id) { const lab = document.querySelector(`label[for="${CSS.escape(select.id)}"]`); if (lab) { lab.addEventListener("click", (e) => { e.preventDefault(); bouton.focus(); }); } }
    bouton.innerHTML = '<span class="sel-texte"></span>' + FLECHE;
    const liste = document.createElement("ul");
    liste.className = "sel-liste";
    liste.id = id;
    liste.setAttribute("role", "listbox");
    liste.tabIndex = -1;
    enveloppe.append(bouton, liste);

    let items = [];
    let actif = -1;

    const construire = () => {
      liste.innerHTML = "";
      items = [];
      const ajouter = (opt, parent) => {
        const li = document.createElement("li");
        li.className = "sel-option" + (/^\s*[—–-]\s/.test(opt.text) ? " sous" : "");
        li.setAttribute("role", "option");
        li.dataset.valeur = opt.value;
        li.textContent = opt.text.replace(/^\s*[—–-]\s/, "");
        if (opt.disabled) li.setAttribute("aria-disabled", "true");
        parent.append(li);
        items.push({ li, opt });
      };
      [...select.children].forEach((n) => {
        if (n.tagName === "OPTGROUP") {
          const g = document.createElement("li");
          g.className = "sel-groupe";
          g.setAttribute("role", "presentation");
          g.textContent = n.label;
          liste.append(g);
          [...n.children].forEach((o) => ajouter(o, liste));
        } else ajouter(n, liste);
      });
      majTexte();
    };

    const majTexte = () => {
      const o = select.options[select.selectedIndex];
      const t = bouton.querySelector(".sel-texte");
      t.textContent = o ? o.text.replace(/^\s*[—–-]\s/, "") : "";
      t.classList.toggle("sans-valeur", !o || o.value === "");
      items.forEach((it) => it.li.setAttribute("aria-selected", String(it.opt === o)));
      enveloppe.classList.toggle("desactive", select.disabled);
      bouton.disabled = select.disabled;
    };

    const survol = (i, defiler = true) => {
      actif = i;
      items.forEach((it, k) => it.li.classList.toggle("actif", k === i));
      if (defiler && items[i]) items[i].li.scrollIntoView({ block: "nearest" });
    };

    const ouvrir = () => {
      if (select.disabled) return;
      if (ouvert && ouvert !== enveloppe) fermer(ouvert);
      enveloppe.classList.remove("vers-haut");
      const r = enveloppe.getBoundingClientRect();
      if (innerHeight - r.bottom < 280 && r.top > 300) enveloppe.classList.add("vers-haut");
      enveloppe.classList.add("ouvert");
      bouton.setAttribute("aria-expanded", "true");
      ouvert = enveloppe;
      survol(Math.max(0, items.findIndex((it) => it.opt === select.options[select.selectedIndex])));
    };

    const choisir = (i) => {
      const it = items[i];
      if (!it || it.opt.disabled) return;
      if (select.selectedIndex !== it.opt.index) {
        select.selectedIndex = it.opt.index;
        select.dispatchEvent(new Event("input", { bubbles: true }));
        select.dispatchEvent(new Event("change", { bubbles: true }));
      }
      majTexte();
      fermer(enveloppe);
      bouton.focus();
    };

    const bouger = (pas) => {
      let i = actif;
      do { i += pas; } while (items[i] && items[i].opt.disabled);
      if (items[i]) survol(i);
    };

    bouton.addEventListener("click", () => (enveloppe.classList.contains("ouvert") ? fermer(enveloppe) : ouvrir()));
    liste.addEventListener("mousedown", (e) => e.preventDefault());
    liste.addEventListener("click", (e) => { const li = e.target.closest(".sel-option"); if (li) choisir(items.findIndex((it) => it.li === li)); });
    liste.addEventListener("mousemove", (e) => { const li = e.target.closest(".sel-option"); if (li) survol(items.findIndex((it) => it.li === li), false); });
    bouton.addEventListener("keydown", (e) => {
      const est = enveloppe.classList.contains("ouvert");
      if (["ArrowDown", "ArrowUp"].includes(e.key)) { e.preventDefault(); if (!est) ouvrir(); else bouger(e.key === "ArrowDown" ? 1 : -1); }
      else if (e.key === "Home" && est) { e.preventDefault(); survol(0); }
      else if (e.key === "End" && est) { e.preventDefault(); survol(items.length - 1); }
      else if ((e.key === "Enter" || e.key === " ") && est) { e.preventDefault(); choisir(actif); }
      else if (e.key === "Escape" && est) { e.preventDefault(); fermer(enveloppe); }
      else if (e.key === "Tab" && est) fermer(enveloppe);
      else if (e.key.length === 1 && /\S/.test(e.key)) {
        if (!est) ouvrir();
        const k = e.key.toLowerCase();
        const n = items.length;
        for (let d = 1; d <= n; d++) { const i = (actif + d) % n; if (items[i].li.textContent.trim().toLowerCase().startsWith(k)) { survol(i); break; } }
      }
    });

    select.addEventListener("change", majTexte);
    select.addEventListener("fc:maj", () => { construire(); majTexte(); });
    if (select.form) select.form.addEventListener("reset", () => setTimeout(majTexte));
    new MutationObserver(() => construire()).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ["disabled"] });
    construire();
  }

  const init = (racine = document) => racine.querySelectorAll("select").forEach(creer);
  document.addEventListener("click", (e) => { if (ouvert && !ouvert.contains(e.target)) fermer(ouvert); });
  window.addEventListener("scroll", (e) => { if (ouvert && !ouvert.contains(e.target)) fermer(ouvert); }, true);
  window.addEventListener("resize", () => { if (ouvert) fermer(ouvert); });
  window.fcControles = { init };
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", () => init());
  else init();
})();
