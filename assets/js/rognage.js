/*
 * Outil de rognage : s'ouvre quand on choisit une photo (formulaire d'une œuvre, ou changement
 * de photo depuis le site). On peut recadrer (libre ou en proportion), pivoter, ou garder la photo telle quelle.
 * Expose window.fcRogner(fichier) → Promise<File|null> (null = annulé).
 */
(() => {
  const css = `
.fc-rogn{width:min(96vw,860px);max-height:94vh;padding:1.2rem 1.3rem;border:0;border-radius:20px;box-shadow:0 30px 80px -20px rgba(0,0,0,.55);font-family:"Jost",system-ui,sans-serif;color:#1d2d33;overflow:auto}
.fc-rogn::backdrop{background:rgba(20,32,37,.65)}
.fc-rogn h2{margin:0 0 .2rem;font:500 1.6rem "Cormorant Garamond",Georgia,serif}
.fc-rogn p.fc-rogn-aide{margin:0 0 .8rem;color:#66767c;font-size:.95rem}
.fc-rogn-outils{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin-bottom:.8rem}
.fc-rogn-outils button,.fc-rogn-pied button{min-height:40px;padding:.4rem .9rem;border:1.5px solid #d5ccbd;border-radius:999px;background:#fff;color:#1d2d33;font:500 .95rem "Jost",system-ui,sans-serif;cursor:pointer}
.fc-rogn-outils button[aria-pressed=true]{background:#233b44;border-color:#233b44;color:#fff}
.fc-rogn-outils .sep{width:1px;height:24px;background:#d5ccbd;margin:0 .3rem}
.fc-rogn-scene{position:relative;display:grid;place-items:center;background:#e9e4d9;border-radius:12px;padding:12px;touch-action:none;user-select:none;-webkit-user-select:none}
.fc-rogn-zone{position:relative;line-height:0}
.fc-rogn-zone canvas{display:block;max-width:100%}
.fc-rogn-voile{position:absolute;background:rgba(15,25,30,.55);pointer-events:none}
.fc-rogn-cadre{position:absolute;border:2px solid #fff;box-shadow:0 0 0 1px rgba(0,0,0,.4);cursor:move;touch-action:none}
.fc-rogn-cadre::before,.fc-rogn-cadre::after{content:"";position:absolute;pointer-events:none;border:0 solid rgba(255,255,255,.45)}
.fc-rogn-cadre::before{inset:33.33% 0;border-width:1px 0}
.fc-rogn-cadre::after{inset:0 33.33%;border-width:0 1px}
.fc-rogn-poignee{position:absolute;width:22px;height:22px;margin:-11px 0 0 -11px;background:#fff;border:2px solid #233b44;border-radius:50%;z-index:2;touch-action:none}
.fc-rogn.ratio .fc-rogn-poignee.bord{display:none}
.fc-rogn-info{margin:.6rem 0 0;color:#66767c;font-size:.88rem;min-height:1.2em}
.fc-rogn-pied{display:flex;gap:.6rem;justify-content:flex-end;flex-wrap:wrap;margin-top:1rem}
.fc-rogn-pied .ok{background:#233b44;border-color:#233b44;color:#fff}
.fc-rogn-pied .lien{margin-right:auto;border-color:transparent;background:none;color:#66767c;text-decoration:underline}`;
  const style = document.createElement("style");
  style.textContent = css;
  document.head.append(style);

  const RATIOS = [["Libre", 0], ["1:1", 1], ["4:5", 4 / 5], ["3:2", 3 / 2], ["16:9", 16 / 9]];
  const MIN = 24;

  function rogner(fichier) {
    return new Promise(async (fini) => {
      let bitmap;
      try { bitmap = await createImageBitmap(fichier, { imageOrientation: "from-image" }); }
      catch (e) { return fini(fichier); }

      let src = document.createElement("canvas");
      src.width = bitmap.width; src.height = bitmap.height;
      src.getContext("2d").drawImage(bitmap, 0, 0);
      bitmap.close();

      const d = document.createElement("dialog");
      d.className = "fc-rogn";
      d.innerHTML = `
        <h2>Recadrer la photo</h2>
        <p class="fc-rogn-aide">Déplacez le cadre ou tirez ses coins pour garder la partie qui vous intéresse. Vous pouvez aussi garder la photo entière.</p>
        <div class="fc-rogn-outils">
          <span class="ratios"></span><span class="sep"></span>
          <button type="button" data-a="gauche" title="Pivoter à gauche">⟲ Pivoter</button>
          <button type="button" data-a="droite" title="Pivoter à droite">⟳ Pivoter</button>
        </div>
        <div class="fc-rogn-scene"><div class="fc-rogn-zone"><canvas></canvas></div></div>
        <p class="fc-rogn-info" aria-live="polite"></p>
        <div class="fc-rogn-pied">
          <button type="button" class="lien" data-a="annuler">Annuler</button>
          <button type="button" data-a="entiere">Garder la photo entière</button>
          <button type="button" class="ok" data-a="valider">Rogner et utiliser</button>
        </div>`;
      document.body.append(d);
      const zone = d.querySelector(".fc-rogn-zone");
      const vue = zone.querySelector("canvas");
      const info = d.querySelector(".fc-rogn-info");

      let ratio = 0;
      let k = 1;                       // pixels affichés / pixels réels
      let c = { x: 0, y: 0, w: 0, h: 0 }; // cadre, en pixels réels
      const voiles = [0, 1, 2, 3].map(() => { const v = document.createElement("div"); v.className = "fc-rogn-voile"; zone.append(v); return v; });
      const cadre = document.createElement("div");
      cadre.className = "fc-rogn-cadre";
      zone.append(cadre);
      const poignees = {};
      ["nw", "n", "ne", "e", "se", "s", "sw", "w"].forEach((h) => {
        const p = document.createElement("div");
        p.className = "fc-rogn-poignee" + (h.length === 1 ? " bord" : "");
        p.dataset.h = h;
        poignees[h] = p;
        zone.append(p);
      });

      const ratiosBox = d.querySelector(".ratios");
      RATIOS.forEach(([nom, r]) => {
        const b = document.createElement("button");
        b.type = "button"; b.textContent = nom; b.dataset.r = r;
        b.setAttribute("aria-pressed", String(r === 0));
        ratiosBox.append(b);
      });

      function dessiner() {
        const maxW = Math.min(window.innerWidth * 0.96, 860) - 90;
        const maxH = window.innerHeight * 0.94 - 300;
        k = Math.min(1, maxW / src.width, Math.max(160, maxH) / src.height);
        vue.width = Math.round(src.width * k);
        vue.height = Math.round(src.height * k);
        vue.getContext("2d").drawImage(src, 0, 0, vue.width, vue.height);
        placer();
      }
      function placer() {
        const W = vue.width, H = vue.height;
        const x = c.x * k, y = c.y * k, w = c.w * k, h = c.h * k;
        Object.assign(cadre.style, { left: x + "px", top: y + "px", width: w + "px", height: h + "px", boxSizing: "border-box" });
        const set = (el, l, t, ww, hh) => Object.assign(el.style, { left: l + "px", top: t + "px", width: Math.max(0, ww) + "px", height: Math.max(0, hh) + "px" });
        set(voiles[0], 0, 0, W, y);
        set(voiles[1], 0, y + h, W, H - y - h);
        set(voiles[2], 0, y, x, h);
        set(voiles[3], x + w, y, W - x - w, h);
        const pos = { nw: [x, y], n: [x + w / 2, y], ne: [x + w, y], e: [x + w, y + h / 2], se: [x + w, y + h], s: [x + w / 2, y + h], sw: [x, y + h], w: [x, y + h / 2] };
        for (const h2 in pos) { poignees[h2].style.left = pos[h2][0] + "px"; poignees[h2].style.top = pos[h2][1] + "px"; }
        info.textContent = `Résultat : ${Math.round(c.w)} × ${Math.round(c.h)} px`;
      }
      function cadreInitial() {
        if (!ratio) { c = { x: 0, y: 0, w: src.width, h: src.height }; return; }
        let w = src.width, h = w / ratio;
        if (h > src.height) { h = src.height; w = h * ratio; }
        c = { x: (src.width - w) / 2, y: (src.height - h) / 2, w, h };
      }

      // --- glisser : déplacer ou redimensionner ---
      let geste = null;
      const pointeur = (e) => { const r = vue.getBoundingClientRect(); return { x: (e.clientX - r.left) / k, y: (e.clientY - r.top) / k }; };
      zone.addEventListener("pointerdown", (e) => {
        const h = e.target.dataset?.h;
        if (!h && e.target !== cadre) return;
        e.preventDefault();
        zone.setPointerCapture(e.pointerId);
        geste = { h: h || "move", depart: pointeur(e), c0: { ...c } };
      });
      zone.addEventListener("pointermove", (e) => {
        if (!geste) return;
        const p = pointeur(e), { c0 } = geste;
        const W = src.width, H = src.height;
        if (geste.h === "move") {
          c.x = Math.min(W - c0.w, Math.max(0, c0.x + p.x - geste.depart.x));
          c.y = Math.min(H - c0.h, Math.max(0, c0.y + p.y - geste.depart.y));
        } else {
          const h = geste.h;
          let l = c0.x, t = c0.y, r = c0.x + c0.w, b = c0.y + c0.h;
          const px = Math.min(W, Math.max(0, p.x)), py = Math.min(H, Math.max(0, p.y));
          if (h.includes("w")) l = Math.min(px, r - MIN);
          if (h.includes("e")) r = Math.max(px, l + MIN);
          if (h.includes("n")) t = Math.min(py, b - MIN);
          if (h.includes("s")) b = Math.max(py, t + MIN);
          if (ratio && h.length === 2) {
            // on suit la largeur ; la hauteur en découle, sans sortir de l'image
            let w = r - l, hh = w / ratio;
            const maxH = h.includes("n") ? b : H - t;
            if (hh > maxH) { hh = maxH; w = hh * ratio; }
            if (h.includes("w")) l = r - w; else r = l + w;
            if (h.includes("n")) t = b - hh; else b = t + hh;
          }
          c = { x: l, y: t, w: r - l, h: b - t };
        }
        placer();
      });
      const fin = () => { geste = null; };
      zone.addEventListener("pointerup", fin);
      zone.addEventListener("pointercancel", fin);

      function pivoter(sens) {
        const n = document.createElement("canvas");
        n.width = src.height; n.height = src.width;
        const g = n.getContext("2d");
        g.translate(n.width / 2, n.height / 2);
        g.rotate(sens * Math.PI / 2);
        g.drawImage(src, -src.width / 2, -src.height / 2);
        src = n;
        d.dataset.pivote = "1";
        cadreInitial();
        dessiner();
      }

      function terminer(res) {
        d.close();
        d.remove();
        fini(res);
      }
      function resultat() {
        const sortie = document.createElement("canvas");
        sortie.width = Math.round(c.w); sortie.height = Math.round(c.h);
        sortie.getContext("2d").drawImage(src, c.x, c.y, c.w, c.h, 0, 0, sortie.width, sortie.height);
        const type = fichier.type === "image/png" ? "image/png" : "image/jpeg";
        return new Promise((ok) => sortie.toBlob((blob) => {
          if (!blob) return ok(fichier);
          ok(new File([blob], fichier.name.replace(/\.[^.]*$/, "") + (type === "image/png" ? ".png" : ".jpg"), { type }));
        }, type, 0.95));
      }

      d.addEventListener("click", async (e) => {
        const r = e.target.closest("[data-r]");
        if (r) {
          ratio = Number(r.dataset.r);
          ratiosBox.querySelectorAll("button").forEach((b) => b.setAttribute("aria-pressed", String(b === r)));
          d.classList.toggle("ratio", ratio > 0);
          cadreInitial();
          return placer();
        }
        const a = e.target.closest("[data-a]")?.dataset.a;
        if (a === "gauche") pivoter(-1);
        else if (a === "droite") pivoter(1);
        else if (a === "annuler") terminer(null);
        else if (a === "entiere") {
          if (!d.dataset.pivote) terminer(fichier);
          else { c = { x: 0, y: 0, w: src.width, h: src.height }; terminer(await resultat()); }
        } else if (a === "valider") {
          const entier = c.w >= src.width - 1 && c.h >= src.height - 1 && !d.dataset.pivote;
          terminer(entier ? fichier : await resultat());
        }
      });
      // échap = annuler
      d.addEventListener("cancel", (e) => { e.preventDefault(); terminer(null); });
      window.addEventListener("resize", () => d.isConnected && dessiner());

      d.showModal();
      cadreInitial();
      dessiner();
    });
  }
  window.fcRogner = rogner;

  /* Dès qu'une photo est choisie dans un champ de fichier d'image : on propose de la rogner. */
  const CHAMPS = "input[type=file][data-photo], .fc-depot input[type=file]";
  const passe = new WeakSet();
  document.addEventListener("change", async (e) => {
    const champ = e.target;
    if (!champ.matches?.(CHAMPS) || !champ.files[0]) return;
    if (passe.has(champ)) { passe.delete(champ); return; }
    e.stopImmediatePropagation();
    const original = champ.files[0];
    if (!/^image\/(jpeg|png|webp)$/.test(original.type)) { passe.add(champ); champ.dispatchEvent(new Event("change", { bubbles: true })); return; }
    const resultat = await rogner(original);
    if (!resultat) { champ.value = ""; return; }
    if (resultat !== original) {
      const liste = new DataTransfer();
      liste.items.add(resultat);
      champ.files = liste.files;
    }
    passe.add(champ);
    champ.dispatchEvent(new Event("change", { bubbles: true }));
  }, true);
})();
