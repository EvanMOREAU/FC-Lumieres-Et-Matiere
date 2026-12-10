/* =========================================================================
   Mode édition du site (administratrice connectée, ?fc_edit=1, dans le cadre de l'éditeur visuel).
   Un clic sur un texte l'ouvre en modification ; un clic sur une photo ouvre le choix d'une nouvelle photo.
   ========================================================================= */
(function () {
  "use strict";

  const cfg = JSON.parse(document.getElementById("fc-edition-config").textContent);
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const parler = (msg) => { try { parent.postMessage({ source: "fc-edition", ...msg }, location.origin); } catch (e) {} };
  const dire = (texte, erreur = false) => parler({ type: "etat", texte, erreur });

  document.documentElement.classList.add("fc-edition");

  /* ---------- Liens : on reste en mode édition, on ne quitte pas le site ---------- */
  $$("a[href]").forEach((a) => {
    const href = a.getAttribute("href");
    if (!href || href.startsWith("#") || /^(mailto|tel|javascript):/i.test(href)) return;
    let url;
    try { url = new URL(a.href, location.href); } catch (e) { return; }
    if (url.origin !== location.origin) { a.dataset.fcExterne = "1"; return; }
    if (url.pathname.startsWith("/admin")) { a.target = "_top"; return; }
    url.searchParams.set("fc_edit", "1");
    a.href = url.pathname + url.search + url.hash;
  });
  $$("form").forEach((f) => f.addEventListener("submit", (e) => {
    e.preventDefault();
    dire("Les formulaires sont désactivés pendant la modification.", true);
  }));
  parler({ type: "page", chemin: location.pathname });

  /* ---------- Barre d'outils flottante ---------- */
  const barre = document.createElement("div");
  barre.className = "fc-barre";
  barre.hidden = true;
  barre.innerHTML = `
    <button type="button" data-cmd="bold" title="Gras" class="fc-b"><b>G</b></button>
    <button type="button" data-cmd="italic" title="Italique" class="fc-b"><i>I</i></button>
    <span class="fc-sep"></span>
    <button type="button" data-act="enregistrer" class="fc-ok">Enregistrer</button>
    <button type="button" data-act="annuler" class="fc-non">Annuler</button>
    <button type="button" data-act="origine" class="fc-lien" hidden>↺ Texte d'origine</button>
    <span class="fc-msg" role="alert"></span>`;
  document.body.append(barre);

  let actif = null; // { el, depart, perso }

  const placer = () => {
    if (!actif) return;
    const r = actif.el.getBoundingClientRect();
    const h = barre.offsetHeight;
    let haut = r.top + scrollY - h - 10;
    if (haut < scrollY + 8) haut = r.bottom + scrollY + 10;
    barre.style.top = haut + "px";
    barre.style.left = Math.max(8, Math.min(r.left + scrollX, document.documentElement.clientWidth - barre.offsetWidth - 8)) + "px";
  };
  addEventListener("scroll", placer, { passive: true });
  addEventListener("resize", placer);

  const cible = (el) => (el.dataset.fcKey ? { cle: el.dataset.fcKey } : { ent: el.dataset.fcEnt });

  async function appel(url, options) {
    const r = await fetch(url, { credentials: "same-origin", ...options, headers: { "X-CSRF-Token": cfg.csrf, ...(options.headers || {}) } });
    let d = {};
    try { d = await r.json(); } catch (e) {}
    if (!r.ok || !d.ok) throw new Error(d.message || "L'enregistrement a échoué. Réessayez dans un instant.");
    return d;
  }

  function fermer(restaurer) {
    if (!actif) return;
    const { el, depart } = actif;
    if (restaurer) el.innerHTML = depart;
    el.removeAttribute("contenteditable");
    el.classList.remove("fc-actif");
    barre.hidden = true;
    $(".fc-msg", barre).textContent = "";
    actif = null;
    parler({ type: "attente", valeur: false });
  }

  const modifie = () => actif && actif.el.innerHTML !== actif.depart;

  async function enregistrer() {
    if (!actif) return true;
    if (!modifie()) { fermer(false); return true; }
    const { el } = actif;
    const msg = $(".fc-msg", barre);
    msg.textContent = "Enregistrement…";
    try {
      const d = await appel(cfg.sauver, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ ...cible(el), valeur: el.innerHTML }) });
      const attr = el.dataset.fcKey ? "data-fc-key" : "data-fc-ent";
      const val = el.dataset.fcKey || el.dataset.fcEnt;
      el.removeAttribute("contenteditable");
      el.classList.remove("fc-actif");
      $$(`[${attr}="${CSS.escape(val)}"]`).forEach((x) => { x.innerHTML = d.valeur; if (x.dataset.fcKey) x.dataset.fcPerso = "1"; });
      barre.hidden = true;
      actif = null;
      parler({ type: "attente", valeur: false });
      dire("✓ Enregistré");
      return true;
    } catch (e) {
      msg.textContent = e.message;
      dire(e.message, true);
      return false;
    }
  }

  async function ouvrir(el, evt) {
    if (actif && actif.el === el) return;
    if (actif && modifie() && !(await enregistrer())) return;
    fermer(false);
    actif = { el, depart: el.innerHTML };
    el.contentEditable = "true";
    el.classList.add("fc-actif");
    el.focus({ preventScroll: true });
    // le curseur se place là où l'on a cliqué
    try {
      let r = null;
      if (document.caretRangeFromPoint) r = document.caretRangeFromPoint(evt.clientX, evt.clientY);
      else if (document.caretPositionFromPoint) { const p = document.caretPositionFromPoint(evt.clientX, evt.clientY); r = document.createRange(); r.setStart(p.offsetNode, p.offset); }
      if (r && el.contains(r.startContainer)) { const s = getSelection(); s.removeAllRanges(); s.addRange(r); }
    } catch (e) {}
    const html = el.dataset.fcMode === "html";
    $$(".fc-b", barre).forEach((b) => (b.hidden = !html));
    $(".fc-lien", barre).hidden = !(el.dataset.fcKey && el.dataset.fcPerso === "1");
    barre.hidden = false;
    placer();
    parler({ type: "attente", valeur: false });
  }

  barre.addEventListener("mousedown", (e) => e.preventDefault()); // garde la sélection dans le texte
  barre.addEventListener("click", async (e) => {
    const b = e.target.closest("button");
    if (!b || !actif) return;
    if (b.dataset.cmd) document.execCommand(b.dataset.cmd);
    else if (b.dataset.act === "enregistrer") await enregistrer();
    else if (b.dataset.act === "annuler") fermer(true);
    else if (b.dataset.act === "origine") {
      if (!confirm("Revenir au texte d'origine ? Votre version sera effacée.")) return;
      try { await appel(cfg.reinit, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ cle: actif.el.dataset.fcKey }) }); location.reload(); }
      catch (err) { $(".fc-msg", barre).textContent = err.message; }
    }
  });

  document.addEventListener("input", () => { if (actif) { placer(); parler({ type: "attente", valeur: modifie() }); } });
  document.addEventListener("keydown", (e) => {
    if (!actif) return;
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "s") { e.preventDefault(); enregistrer(); }
    else if (e.key === "Escape") { e.preventDefault(); fermer(true); }
    else if (e.key === "Enter") { e.preventDefault(); document.execCommand("insertLineBreak"); }
  });
  document.addEventListener("paste", (e) => {
    if (!actif) return;
    e.preventDefault();
    const t = (e.clipboardData || window.clipboardData).getData("text/plain").replace(/\s*\n\s*/g, " ");
    document.execCommand("insertText", false, t);
  });

  /* ---------- Photos ---------- */
  const panneau = document.createElement("dialog");
  panneau.className = "fc-modale";
  panneau.innerHTML = `
    <h2>Changer la photo</h2>
    <p class="fc-aide">Choisissez une image sur votre ordinateur (JPEG, PNG ou WebP).</p>
    <label class="fc-depot"><input type="file" accept="image/jpeg,image/png,image/webp"><img alt="" hidden><span>📷<br><b>Cliquez ou glissez une photo ici</b></span></label>
    <p class="fc-erreur" role="alert"></p>
    <div class="fc-boutons">
      <button type="button" class="fc-lien" data-i="origine" hidden>↺ Photo d'origine</button>
      <button type="button" class="fc-non" data-i="annuler">Annuler</button>
      <button type="button" class="fc-ok" data-i="valider" disabled>Enregistrer la photo</button>
    </div>`;
  document.body.append(panneau);
  let courante = null;
  const entree = $("input[type=file]", panneau);
  const aperçu = $("img", panneau);
  const err = $(".fc-erreur", panneau);

  function ouvrirPhoto(conteneur) {
    courante = conteneur;
    entree.value = "";
    aperçu.hidden = true;
    $(".fc-depot", panneau).classList.remove("a-photo");
    err.textContent = "";
    $("[data-i=valider]", panneau).disabled = true;
    $("[data-i=origine]", panneau).hidden = !conteneur.classList.contains("photo-fournie");
    panneau.showModal();
  }
  entree.addEventListener("change", () => {
    const f = entree.files[0];
    if (!f) return;
    aperçu.src = URL.createObjectURL(f);
    aperçu.hidden = false;
    $(".fc-depot", panneau).classList.add("a-photo");
    $("[data-i=valider]", panneau).disabled = false;
  });
  panneau.addEventListener("click", async (e) => {
    const b = e.target.closest("[data-i]");
    if (e.target === panneau || (b && b.dataset.i === "annuler")) return panneau.close();
    if (!b || !courante) return;
    if (b.dataset.i === "origine") {
      try { await appel(cfg.reinit, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ cle: courante.dataset.fcImg }) }); location.reload(); }
      catch (x) { err.textContent = x.message; }
    }
    if (b.dataset.i === "valider") {
      b.disabled = true;
      b.textContent = "Envoi en cours…";
      const fd = new FormData();
      fd.append("cle", courante.dataset.fcImg);
      fd.append("fichier", window.fcPreparerPhoto ? await window.fcPreparerPhoto(entree.files[0]) : entree.files[0]);
      try {
        const d = await appel(cfg.image, { method: "POST", body: fd });
        $$(`[data-fc-img="${CSS.escape(courante.dataset.fcImg)}"]`).forEach((c) => {
          c.classList.remove("photo-a-fournir");
          c.classList.add("photo-fournie");
          c.innerHTML = `<img src="${d.url}" alt="" loading="lazy">`;
        });
        panneau.close();
        dire("✓ Photo enregistrée");
      } catch (x) { err.textContent = x.message; }
      b.textContent = "Enregistrer la photo";
      b.disabled = false;
    }
  });

  /* ---------- Clics sur le site ---------- */
  document.addEventListener("click", (e) => {
    if (panneau.contains(e.target) || barre.contains(e.target)) return;
    const texte = e.target.closest(".fc-e");
    if (texte) { e.preventDefault(); e.stopPropagation(); ouvrir(texte, e); return; }
    const photo = e.target.closest("[data-fc-img]");
    if (photo) { e.preventDefault(); e.stopPropagation(); if (actif) enregistrer().then(() => ouvrirPhoto(photo)); else ouvrirPhoto(photo); return; }
    const a = e.target.closest("a");
    if (a && a.dataset.fcExterne) { e.preventDefault(); dire("Ce lien mène hors de votre site : il est désactivé ici.", true); return; }
    if (actif && !e.target.closest(".fc-actif")) { if (modifie()) enregistrer(); else fermer(false); }
  }, true);

  /* ---------- Mise en évidence de ce qui est modifiable ---------- */
  const aide = document.createElement("button");
  aide.type = "button";
  aide.className = "fc-montre-bouton";
  aide.textContent = "✎ Où puis-je cliquer ?";
  aide.addEventListener("click", () => {
    document.documentElement.classList.add("fc-montre");
    setTimeout(() => document.documentElement.classList.remove("fc-montre"), 2600);
  });
  document.body.append(aide);
  setTimeout(() => aide.click(), 700);
})();
