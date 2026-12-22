/* Album d'un événement : la photo en grand, avec précédente / suivante. Sans script, le lien ouvre l'image. */
(() => {
  const dialogue = document.getElementById("album-visionneuse");
  const liens = [...document.querySelectorAll("[data-album-photo]")];
  if (!dialogue || !liens.length) return;
  const image = dialogue.querySelector("img");
  let courante = 0;

  const montrer = (i) => {
    courante = (i + liens.length) % liens.length;
    image.src = liens[courante].href;
    image.alt = liens[courante].querySelector("img").alt;
  };

  liens.forEach((lien, i) => lien.addEventListener("click", (e) => {
    if (e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    montrer(i);
    dialogue.showModal();
  }));
  dialogue.addEventListener("click", (e) => {
    const pas = e.target.closest("[data-pas]");
    if (pas) montrer(courante + Number(pas.dataset.pas));
    else if (e.target !== image) dialogue.close();
  });
  dialogue.addEventListener("keydown", (e) => {
    if (e.key === "ArrowLeft") montrer(courante - 1);
    if (e.key === "ArrowRight") montrer(courante + 1);
  });
})();
