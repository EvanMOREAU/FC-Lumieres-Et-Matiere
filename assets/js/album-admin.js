/*
 * Photos d'un événement : envoi une par une (aucune limite de nombre), après une première
 * réduction dans le navigateur. Le serveur compresse ensuite pour le stockage.
 */
(() => {
  const formulaire = document.querySelector("form[data-album]");
  if (!formulaire) return;
  const champ = formulaire.querySelector("input[type=file]");
  const etat = formulaire.querySelector("[data-album-etat]");
  const bouton = formulaire.querySelector("button[type=submit]");

  formulaire.addEventListener("submit", async (e) => {
    e.preventDefault();
    const fichiers = [...champ.files];
    const erreurs = [];
    bouton.disabled = champ.disabled = true;

    for (const [i, fichier] of fichiers.entries()) {
      etat.textContent = `Envoi de la photo ${i + 1} sur ${fichiers.length}…`;
      try {
        const leger = window.fcPreparerPhoto ? await window.fcPreparerPhoto(fichier, 1600) : fichier;
        const corps = new FormData();
        corps.append("_token", formulaire.elements._token.value);
        corps.append("photos[]", leger, leger.name);
        const reponse = await fetch(formulaire.action, { method: "POST", body: corps, headers: { Accept: "application/json" } });
        const retour = await reponse.json();
        erreurs.push(...retour.erreurs);
      } catch (err) {
        erreurs.push(`${fichier.name} : l'envoi a échoué.`);
      }
    }

    if (!erreurs.length) { location.reload(); return; }
    etat.textContent = erreurs.join(" ") + " Rechargez la page pour voir les photos ajoutées.";
    bouton.disabled = champ.disabled = false;
    champ.value = "";
  });
})();
