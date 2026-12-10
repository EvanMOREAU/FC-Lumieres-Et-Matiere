/* Administration : menu mobile, messages, confirmations, recherche, photos, assistants (wizards). */
(function () {
  "use strict";

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  /* ---------- Menu mobile ---------- */
  const bouton = $("[data-menu]");
  if (bouton) {
    bouton.addEventListener("click", () => {
      const ouvert = document.body.classList.toggle("menu-ouvert");
      bouton.setAttribute("aria-expanded", String(ouvert));
    });
    document.addEventListener("click", (e) => {
      if (document.body.classList.contains("menu-ouvert") && !e.target.closest(".side") && !e.target.closest("[data-menu]")) {
        document.body.classList.remove("menu-ouvert");
      }
    });
  }

  /* ---------- Messages ---------- */
  $$(".toast").forEach((t, i) => {
    setTimeout(() => { t.classList.add("sortie"); setTimeout(() => t.remove(), 400); }, 5500 + i * 600);
    t.addEventListener("click", () => t.remove());
  });

  /* ---------- Fenêtre de confirmation (suppressions) ---------- */
  const dlg = $("#confirmation");
  document.addEventListener("submit", (e) => {
    const f = e.target.closest("form[data-confirmer]");
    if (!f || f.dataset.ok === "1" || !dlg || !dlg.showModal) return;
    e.preventDefault();
    $("[data-titre]", dlg).textContent = f.dataset.titre || "Êtes-vous sûre ?";
    $("[data-texte]", dlg).textContent = f.dataset.confirmer;
    $("[data-ok]", dlg).textContent = f.dataset.bouton || "Oui, supprimer";
    dlg.showModal();
    $("[data-annuler]", dlg).onclick = () => dlg.close();
    $("[data-ok]", dlg).onclick = () => { f.dataset.ok = "1"; dlg.close(); f.requestSubmit(); };
  });

  /* ---------- Mot de passe visible ---------- */
  $$("[data-voir-mdp]").forEach((b) => b.addEventListener("click", () => {
    const champ = document.getElementById(b.getAttribute("aria-controls"));
    const montrer = champ.type === "password";
    champ.type = montrer ? "text" : "password";
    b.textContent = montrer ? "Masquer" : "Afficher";
  }));

  /* ---------- Liste des œuvres : recherche et filtres ---------- */
  const liste = $("[data-liste-oeuvres]");
  if (liste) {
    const cartes = $$("[data-oeuvre]", liste);
    const champ = $("[data-recherche]");
    const cat = $("[data-filtre-categorie]");
    const vide = $("[data-aucun]");
    let statut = "tout";
    const norm = (s) => s.toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "");
    const filtrer = () => {
      const q = norm(champ.value.trim());
      let n = 0;
      cartes.forEach((c) => {
        const ok = (statut === "tout" || c.dataset.statut === statut) &&
          (!cat.value || c.dataset.categories.split(" ").includes(cat.value)) &&
          (!q || norm(c.dataset.titre).includes(q));
        c.hidden = !ok;
        if (ok) n++;
      });
      vide.hidden = n > 0;
    };
    champ.addEventListener("input", filtrer);
    cat.addEventListener("change", filtrer);
    $$("[data-statut-filtre]").forEach((b) => b.addEventListener("click", () => {
      statut = b.dataset.statutFiltre;
      $$("[data-statut-filtre]").forEach((x) => x.setAttribute("aria-pressed", String(x === b)));
      filtrer();
    }));
  }

  /* ---------- Menus déroulants : un seul ouvert, fermés au clic ailleurs ---------- */
  document.addEventListener("click", (e) => {
    $$("details.menu[open]").forEach((d) => { if (!d.contains(e.target)) d.removeAttribute("open"); });
  });

  /* ---------- Zones de dépôt de photo ---------- */
  $$("[data-dropzone]").forEach((zone) => {
    const input = $("input[type=file]", zone);
    let img = $("img", zone);
    if (img) zone.classList.add("a-photo");
    const montrer = (fichier) => {
      if (!fichier || !fichier.type.startsWith("image/")) return;
      if (!img) { img = document.createElement("img"); img.alt = ""; zone.prepend(img); }
      img.src = URL.createObjectURL(fichier);
      zone.classList.add("a-photo");
      zone.dispatchEvent(new CustomEvent("photo", { bubbles: true, detail: img.src }));
    };
    input.addEventListener("change", () => montrer(input.files[0]));
    ["dragenter", "dragover"].forEach((ev) => zone.addEventListener(ev, () => zone.classList.add("survol")));
    ["dragleave", "drop"].forEach((ev) => zone.addEventListener(ev, () => zone.classList.remove("survol")));
  });

  /* ---------- Catégorie : choisir dans la liste ou en créer une ---------- */
  $$("[data-cat]").forEach((zone) => {
    const sel = $("select", zone);
    const nom = $('input[type="text"]', zone);
    const regler = (mode) => {
      zone.dataset.mode = mode;
      nom.required = mode === "nouvelle";
      if (mode === "nouvelle") {
        sel.value = "";
        sel.dispatchEvent(new Event("change", { bubbles: true }));
        $(".erreur-js", zone)?.remove();
        setTimeout(() => nom.focus(), 60);
      } else {
        nom.value = "";
      }
    };
    zone.addEventListener("click", (e) => { const b = e.target.closest("[data-cat-vers]"); if (b) regler(b.dataset.catVers); });
    nom.required = zone.dataset.mode === "nouvelle";
  });

  /* ---------- Glisser-déposer : classer les catégories ---------- */
  $$("[data-tri]").forEach((arbre) => {
    const { jeton, url } = arbre.dataset;
    const tous = () => $$("[data-id]", arbre);
    const directs = (zone) => [...zone.children].filter((c) => c.dataset.id);
    const parentDe = (el) => el.parentElement.closest("[data-id]");
    const zoneDe = (groupe) => $(":scope > .arbre-enfants", groupe);
    const etat = () => tous().map((el) => ({ id: Number(el.dataset.id), parent: parentDe(el) ? Number(parentDe(el).dataset.id) : null }));
    const rangement = (lignes) => lignes.map((l) => `${l.id}:${l.parent}`).sort().join();
    // une catégorie qui a des sous-catégories reste principale (un seul niveau)
    const imbricable = (el) => !directs(zoneDe(el)).length;

    const message = (txt, erreur) => {
      let t = $(".toast-tri");
      if (!t) { t = document.createElement("div"); t.className = "toast-tri"; t.setAttribute("role", "status"); document.body.append(t); }
      t.textContent = txt;
      t.classList.toggle("erreur", !!erreur);
      t.classList.add("visible");
      clearTimeout(t._m);
      t._m = setTimeout(() => t.classList.remove("visible"), 2400);
    };

    const enregistrer = async (avant) => {
      const lignes = etat();
      try {
        const r = await fetch(url, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ arbre: lignes, token: jeton }) });
        const d = await r.json();
        if (!d.ok) throw new Error(d.message);
        // changement de catégorie principale : on recharge pour rafraîchir compteurs et menus
        if (rangement(lignes) !== rangement(avant)) location.reload();
        else message("✓ Ordre enregistré");
      } catch (e) { message(e.message || "Impossible d'enregistrer l'ordre.", true); }
    };

    const positions = () => new Map(tous().map((el) => [el, el.getBoundingClientRect().top]));
    // glisse les voisins en douceur quand l'ordre change (technique « FLIP »)
    const animer = (avant, courant) => {
      const ecart = (el) => avant.get(el) - el.getBoundingClientRect().top;
      const ecarts = tous().filter((el) => el !== courant && !courant.contains(el))
        .map((el) => [el, ecart(el) - (parentDe(el) && parentDe(el) !== courant ? ecart(parentDe(el)) : 0)]);
      ecarts.forEach(([el, d]) => {
        if (d) el.animate([{ transform: `translateY(${d}px)` }, { transform: "none" }], { duration: 260, easing: "cubic-bezier(.2,.8,.2,1)" });
      });
    };

    // position dans la page sans les animations en cours (qui fausseraient le calcul de la place)
    const cadre = (el) => {
      let haut = -scrollY;
      for (let n = el; n; n = n.offsetParent) haut += n.offsetTop;
      return { haut, milieu: haut + el.offsetHeight / 2, bas: haut + el.offsetHeight };
    };

    arbre.addEventListener("pointerdown", (e) => {
      const p = e.target.closest(".poignee");
      if (!p || e.button > 0) return;
      const el = p.closest("[data-id]");
      e.preventDefault();
      const depart = etat();
      const peutEntrer = imbricable(el);
      // une copie flotte sous le curseur ; l'original reste dans la liste et montre la place d'arrivée
      const rect = el.getBoundingClientRect();
      const fantome = el.cloneNode(true);
      fantome.removeAttribute("data-id");
      fantome.classList.add("fantome");
      fantome.classList.toggle("sous", !!parentDe(el));
      fantome.setAttribute("aria-hidden", "true");
      Object.assign(fantome.style, { left: `${rect.left}px`, top: `${rect.top}px`, width: `${rect.width}px` });
      document.body.append(fantome);
      el.classList.add("en-deplacement");
      arbre.classList.toggle("imbriquer", peutEntrer);
      document.body.classList.add("tri-actif");

      let y = e.clientY;
      let dernierChoix = y;
      let image = 0;

      const placer = () => {
        // au-dessus de la liste des sous-catégories d'un groupe : on y entre ; sinon, premier niveau
        const zone = (peutEntrer && directs(arbre).filter((g) => g !== el).map(zoneDe).find((z) => {
          const r = cadre(z);
          return z.offsetHeight && y >= r.haut && y <= r.bas;
        })) || arbre;
        const avant = directs(zone).filter((x) => x !== el).find((x) => y < cadre(x).milieu) ?? null;
        if (el.parentElement === zone && el.nextElementSibling === avant) return;
        const pos = positions();
        zone.insertBefore(el, avant);
        animer(pos, el);
        dernierChoix = y;
      };

      // défilement continu près des bords de la fenêtre, même sans bouger la souris
      const dessiner = () => {
        const pas = y < 90 ? -10 : y > innerHeight - 90 ? 10 : 0;
        const avantDefilement = scrollY;
        // « instant » : le défilement doux de la page serait saccadé ici
        if (pas) scrollBy({ top: pas, behavior: "instant" });
        if (scrollY !== avantDefilement) placer();
        image = requestAnimationFrame(dessiner);
      };
      image = requestAnimationFrame(dessiner);

      const bouger = (ev) => {
        y = ev.clientY;
        // la copie suit tout de suite, au pixel entier (pas de texte flou)
        fantome.style.transform = `translate3d(0, ${Math.round(y - e.clientY)}px, 0)`;
        // quelques pixels de marge : évite que l'élément hésite entre deux places à une frontière
        if (Math.abs(y - dernierChoix) >= 6) placer();
      };
      const fin = () => {
        window.removeEventListener("pointermove", bouger);
        window.removeEventListener("pointerup", fin);
        window.removeEventListener("pointercancel", fin);
        cancelAnimationFrame(image);
        arbre.classList.remove("imbriquer");
        document.body.classList.remove("tri-actif");
        // la copie rejoint sa place, puis laisse réapparaître l'original
        const arrivee = el.getBoundingClientRect();
        fantome.style.transition = "transform .2s cubic-bezier(.2,.8,.2,1), width .2s";
        fantome.style.width = `${arrivee.width}px`;
        fantome.style.transform = `translate3d(${arrivee.left - rect.left}px, ${arrivee.top - rect.top}px, 0)`;
        setTimeout(() => { fantome.remove(); el.classList.remove("en-deplacement"); }, 210);
        if (JSON.stringify(etat()) !== JSON.stringify(depart)) enregistrer(depart);
      };
      // écoute sur la fenêtre : déplacer l'élément dans la page ferait perdre le curseur à la poignée
      window.addEventListener("pointermove", bouger);
      window.addEventListener("pointerup", fin);
      window.addEventListener("pointercancel", fin);
    });

    // au clavier, sur la poignée : haut / bas pour l'ordre, droite / gauche pour ranger ou sortir
    arbre.addEventListener("keydown", (e) => {
      const p = e.target.closest(".poignee");
      if (!p || !e.key.startsWith("Arrow")) return;
      e.preventDefault();
      const el = p.closest("[data-id]");
      const parent = parentDe(el);
      const precedent = el.previousElementSibling;
      const suivant = el.nextElementSibling;
      const depart = etat();
      const pos = positions();
      if (e.key === "ArrowUp" && precedent) precedent.before(el);
      else if (e.key === "ArrowDown" && suivant) suivant.after(el);
      else if (e.key === "ArrowLeft" && parent) parent.after(el);
      else if (e.key === "ArrowRight" && !parent && precedent && imbricable(el)) zoneDe(precedent).append(el);
      else return;
      animer(pos, el);
      el.animate([{ transform: `translateY(${pos.get(el) - el.getBoundingClientRect().top}px)` }, { transform: "none" }], { duration: 260, easing: "cubic-bezier(.2,.8,.2,1)" });
      p.focus();
      enregistrer(depart);
    });
  });

  /* ---------- Assistant (wizard) ---------- */
  $$("[data-wizard]").forEach((wz) => {
    const etapes = $$(".wz-etape", wz);
    const form = wz.closest("form") || wz;
    const barre = $(".wz-progress", wz);
    const prec = $("[data-wz-prec]", wz);
    const suiv = $("[data-wz-suiv]", wz);
    const fin = $("[data-wz-fin]", wz);
    const libre = wz.dataset.libre === "1";
    let courant = 0;

    barre.innerHTML = etapes.map((e, i) => `<li><button type="button" data-aller="${i}"><span class="t">${i + 1}. ${e.dataset.titre}</span></button></li>`).join("");
    if (libre) wz.classList.add("libre");

    const valider = (i) => {
      const cat = $("[data-cat]", etapes[i]);
      if (cat && cat.dataset.mode === "existante") {
        const sel = $("select", cat);
        const ligne = sel.closest(".field");
        $(".erreur-js", ligne)?.remove();
        if (!sel.value) {
          const p = document.createElement("ul");
          p.className = "field-errors erreur-js";
          p.innerHTML = "<li>Choisissez une catégorie, ou créez-en une nouvelle.</li>";
          ligne.append(p);
          $(".sel-bouton", ligne).focus();
          return false;
        }
      }
      for (const champ of $$("input, select, textarea", etapes[i])) {
        if (champ.closest(".cache") || champ.disabled) continue;
        if (!champ.checkValidity()) { champ.reportValidity(); return false; }
      }
      return true;
    };

    const nomChamp = (nom) => form.querySelector(`[name$="[${nom}]"]`);
    const valeur = (nom) => {
      if (nom === "salle") { const n = nomChamp("nouvelle_categorie"); if (n && n.value.trim()) return n.value.trim() + " (nouvelle)"; }
      const c = nomChamp(nom);
      if (!c) { const r = form.querySelector(`[name$="[${nom}]"]:checked`); return r ? (r.closest("label")?.querySelector("strong, span")?.textContent.trim() || r.value) : ""; }
      if (c.tagName === "SELECT") return c.value ? c.options[c.selectedIndex].text.replace(/^—\s*/, "") : "";
      return c.value.trim();
    };
    const choisi = (nom) => {
      const r = form.querySelector(`input[type=radio][name$="[${nom}]"]:checked`);
      return r ? r.value : (nomChamp(nom)?.value ?? "");
    };

    const majConditions = () => {
      const statut = choisi("statut");
      $$("[data-si-statut]", wz).forEach((el) => el.classList.toggle("cache", !el.dataset.siStatut.split(" ").includes(statut)));
    };
    form.addEventListener("change", majConditions);

    const recap = () => {
      $$("[data-recap]", wz).forEach((dd) => {
        const v = dd.dataset.recap === "statut" ? valeur("statut") : valeur(dd.dataset.recap);
        const ligne = dd.closest("div");
        if (dd.dataset.recapSi && !dd.dataset.recapSi.split(" ").includes(choisi("statut"))) { ligne.classList.add("cache"); return; }
        ligne.classList.remove("cache");
        dd.textContent = v || "—";
        if (dd.dataset.suffixe && v) dd.textContent = v + dd.dataset.suffixe;
      });
      const photo = $("[data-recap-photo]", wz);
      if (photo) {
        const src = $("[data-dropzone] img", etapes[0]);
        photo.src = src ? src.src : "";
        photo.hidden = !src;
        const nonPhoto = $("[data-recap-pas-photo]", wz);
        if (nonPhoto) nonPhoto.hidden = !!src;
      }
    };

    const montrer = (i) => {
      courant = Math.max(0, Math.min(etapes.length - 1, i));
      etapes.forEach((e, k) => e.classList.toggle("actif", k === courant));
      $$("li", barre).forEach((li, k) => { li.classList.toggle("courant", k === courant); li.classList.toggle("fait", k < courant); });
      const derniere = courant === etapes.length - 1;
      prec.hidden = courant === 0;
      suiv.hidden = derniere;
      fin.hidden = !derniere && !libre;
      if (derniere) recap();
      majConditions();
      wz.scrollIntoView({ behavior: "smooth", block: "start" });
    };

    suiv.addEventListener("click", () => { if (valider(courant)) montrer(courant + 1); });
    prec.addEventListener("click", () => montrer(courant - 1));
    barre.addEventListener("click", (e) => {
      const b = e.target.closest("[data-aller]");
      if (!b) return;
      const cible = Number(b.dataset.aller);
      if (cible < courant || libre) montrer(cible);
      else if (valider(courant)) montrer(courant + 1);
    });
    // Entrée dans un champ simple : on passe à l'étape suivante au lieu d'envoyer tout
    form.addEventListener("keydown", (e) => {
      if (e.key === "Enter" && e.target.matches("input:not([type=submit]):not([type=checkbox])") && courant < etapes.length - 1) {
        e.preventDefault();
        suiv.click();
      }
    });
    form.addEventListener("submit", (e) => {
      for (let i = 0; i < etapes.length; i++) {
        if (!valider(i)) { e.preventDefault(); montrer(i); return; }
      }
    });

    // Retour du serveur avec des erreurs : on rouvre la première étape concernée
    const enErreur = etapes.findIndex((e) => e.querySelector(".has-error"));
    montrer(enErreur >= 0 ? enErreur : 0);
    if (enErreur < 0) window.scrollTo(0, 0);
  });
})();
