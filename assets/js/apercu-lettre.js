/* Aperçu en direct de la lettre : le serveur rend l'e-mail exactement comme il partira. */
(() => {
  const zone = document.querySelector("[data-apercu]");
  if (!zone) return;
  const cadre = zone.querySelector("[data-iframe]");
  const sujet = document.querySelector('[name$="[sujet]"]');
  const texte = document.querySelector('[name$="[texte]"]');
  let minuteur = 0;
  let courant = 0;

  async function rafraichir() {
    const numero = ++courant;
    const corps = new URLSearchParams({ _token: zone.dataset.jeton, sujet: sujet ? sujet.value : "", texte: texte ? texte.value : "" });
    try {
      const r = await fetch(zone.dataset.url, { method: "POST", body: corps, credentials: "same-origin" });
      const html = await r.text();
      if (numero === courant) cadre.srcdoc = html;
    } catch (e) { /* hors ligne : on garde le dernier aperçu */ }
  }
  const differer = () => { clearTimeout(minuteur); minuteur = setTimeout(rafraichir, 350); };

  [sujet, texte].forEach((c) => c && c.addEventListener("input", differer));
  zone.querySelectorAll("[data-mode]").forEach((b) => b.addEventListener("click", () => {
    zone.querySelectorAll("[data-mode]").forEach((x) => x.setAttribute("aria-pressed", String(x === b)));
    zone.classList.toggle("est-mobile", b.dataset.mode === "mobile");
  }));
  rafraichir();
})();
