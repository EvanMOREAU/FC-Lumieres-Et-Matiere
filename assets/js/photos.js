/*
 * Photos envoyées depuis l'administration : réduites et converties en WebP dans le navigateur,
 * avant l'envoi (envoi bien plus rapide). Le serveur reconvertit de toute façon : en cas
 * d'échec ici, le fichier d'origine est simplement envoyé tel quel.
 */
(() => {
  const MAX = 2400;

  const encoder = (toile, type) => new Promise((ok) => toile.toBlob(ok, type, 0.9));

  async function preparer(fichier, max = MAX) {
    if (!fichier || !/^image\/(jpeg|png|webp)$/.test(fichier.type)) return fichier;
    try {
      const image = await createImageBitmap(fichier, { imageOrientation: "from-image" });
      const k = Math.min(1, max / Math.max(image.width, image.height));
      const toile = document.createElement("canvas");
      toile.width = Math.round(image.width * k);
      toile.height = Math.round(image.height * k);
      const ctx = toile.getContext("2d");
      ctx.imageSmoothingQuality = "high";
      ctx.drawImage(image, 0, 0, toile.width, toile.height);
      image.close();

      let blob = await encoder(toile, "image/webp");
      // certains navigateurs ne savent pas écrire le WebP : ils rendent un PNG
      if (!blob || blob.type !== "image/webp") {
        if (fichier.type !== "image/jpeg") return fichier;
        blob = await encoder(toile, "image/jpeg");
      }
      if (!blob || (k === 1 && blob.size >= fichier.size)) return fichier;
      const ext = blob.type === "image/webp" ? ".webp" : ".jpg";
      return new File([blob], fichier.name.replace(/\.[^.]*$/, "") + ext, { type: blob.type });
    } catch (e) {
      return fichier;
    }
  }
  window.fcPreparerPhoto = preparer;

  /* Formulaire d'une œuvre : le fichier choisi est remplacé par sa version allégée. */
  const enCours = new Set();
  document.addEventListener("change", (e) => {
    const champ = e.target;
    if (!champ.matches?.("input[type=file][data-photo]") || !champ.files[0]) return;
    const original = champ.files[0];
    const tache = preparer(original).then((leger) => {
      if (leger === original || champ.files[0] !== original) return;
      const liste = new DataTransfer();
      liste.items.add(leger);
      champ.files = liste.files;
    }).catch(() => {}).finally(() => enCours.delete(tache));
    enCours.add(tache);
  });

  /* Pas d'envoi tant qu'une photo est en préparation. */
  document.addEventListener("submit", (e) => {
    if (!enCours.size) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    const { target: formulaire, submitter } = e;
    Promise.all(enCours).then(() => formulaire.requestSubmit(submitter));
  }, true);
})();
