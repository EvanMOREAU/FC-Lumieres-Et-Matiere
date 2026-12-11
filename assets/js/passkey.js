/* Clés d'accès (WebAuthn) : ajout depuis la page Sécurité, connexion depuis la page de connexion. */
(() => {
  const b64u = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
  const buf = (txt) => Uint8Array.from(atob(txt.replace(/-/g, "+").replace(/_/g, "/") + "=".repeat((4 - (txt.length % 4)) % 4)), (c) => c.charCodeAt(0)).buffer;

  const post = async (url, corps) => {
    const r = await fetch(url, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(corps || {}), credentials: "same-origin" });
    const d = await r.json().catch(() => ({}));
    if (!r.ok || d.ok === false) throw new Error(d.message || "Une erreur est survenue.");
    return d;
  };
  const erreurWebAuthn = (e) => (e && e.name === "NotAllowedError" ? "Opération annulée ou expirée." : e && e.name === "InvalidStateError" ? "Cet appareil a déjà une clé pour ce compte." : e.message || "Une erreur est survenue.");
  const dire = (zone, texte) => {
    const p = zone.querySelector("[data-passkey-erreur]");
    if (!p) return;
    p.textContent = texte || "";
    p.hidden = !texte;
  };
  const dispo = !!(window.PublicKeyCredential && navigator.credentials);

  /* ---- Connexion ---- */
  const connexion = document.querySelector("[data-passkey-connexion]");
  if (connexion && dispo) {
    connexion.hidden = false;
    const bouton = connexion.querySelector("[data-passkey-bouton]");
    bouton.addEventListener("click", async () => {
      dire(connexion, "");
      bouton.disabled = true;
      try {
        const { publicKey } = await post(connexion.dataset.options);
        publicKey.challenge = buf(publicKey.challenge);
        const c = await navigator.credentials.get({ publicKey });
        const r = c.response;
        const res = await post(connexion.dataset.verifier, {
          id: c.id,
          clientDataJSON: b64u(r.clientDataJSON),
          authenticatorData: b64u(r.authenticatorData),
          signature: b64u(r.signature),
          userHandle: r.userHandle ? b64u(r.userHandle) : "",
        });
        location.href = res.url;
      } catch (e) {
        dire(connexion, erreurWebAuthn(e));
        bouton.disabled = false;
      }
    });
  }

  /* ---- Ajout d'une clé ---- */
  const ajout = document.querySelector("[data-passkey-ajout]");
  if (ajout) {
    const bouton = ajout.querySelector("[data-passkey-bouton]");
    if (!dispo) {
      bouton.disabled = true;
      dire(ajout, "Ce navigateur ne gère pas les clés d'accès (il faut une connexion sécurisée en https).");
      return;
    }
    bouton.addEventListener("click", async () => {
      dire(ajout, "");
      const mdp = ajout.querySelector("[data-passkey-mdp]").value;
      if (!mdp) return dire(ajout, "Saisissez votre mot de passe.");
      bouton.disabled = true;
      try {
        const jeton = ajout.dataset.jeton;
        const { publicKey } = await post(ajout.dataset.options, { _token: jeton, motdepasse: mdp });
        publicKey.challenge = buf(publicKey.challenge);
        publicKey.user.id = buf(publicKey.user.id);
        publicKey.excludeCredentials = (publicKey.excludeCredentials || []).map((x) => ({ ...x, id: buf(x.id) }));
        const c = await navigator.credentials.create({ publicKey });
        await post(ajout.dataset.enregistrer, {
          _token: jeton,
          nom: ajout.querySelector("[data-passkey-nom]").value,
          clientDataJSON: b64u(c.response.clientDataJSON),
          attestationObject: b64u(c.response.attestationObject),
        });
        location.reload();
      } catch (e) {
        dire(ajout, erreurWebAuthn(e));
        bouton.disabled = false;
      }
    });
  }
})();
