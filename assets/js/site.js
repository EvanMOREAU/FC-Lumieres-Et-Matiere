/* =========================================================================
   FC Lumière & Matière — comportements communs
   En-tête, pied de page et pages sont rendus par Twig ; ce script ne gère que
   le menu, le fil de progression et les apparitions au défilement.
   ========================================================================= */
(function () {
  "use strict";

  const FC = (window.FC = window.FC || {});

  function initHeader() {
    const h = document.querySelector(".site-header");
    const prog = document.querySelector(".fil-progression span");
    const onScroll = () => {
      h.classList.toggle("is-scrolled", window.scrollY > 10);
      const max = document.documentElement.scrollHeight - innerHeight;
      prog.style.transform = `scaleY(${max > 0 ? Math.min(1, scrollY / max) : 0})`;
    };
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });

    const btn = document.querySelector(".menu-toggle");
    const rideau = document.getElementById("rideau");
    const basculer = (ouvrir) => {
      btn.setAttribute("aria-expanded", String(ouvrir));
      btn.querySelector(".libelle").textContent = ouvrir ? "Fermer" : "Menu";
      rideau.classList.toggle("is-open", ouvrir);
      rideau.setAttribute("aria-hidden", String(!ouvrir));
      document.body.classList.toggle("menu-ouvert", ouvrir);
      if (ouvrir) h.classList.add("is-scrolled");
    };
    btn.addEventListener("click", () => basculer(btn.getAttribute("aria-expanded") !== "true"));
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && rideau.classList.contains("is-open")) {
        basculer(false);
        btn.focus();
      }
    });
  }

  let observateur;
  const CIBLES = ".reveal:not(.is-in), .fil:not(.is-in), .fil-v:not(.is-in)";
  function observer(root = document) {
    if (!("IntersectionObserver" in window)) {
      root.querySelectorAll(CIBLES).forEach((el) => el.classList.add("is-in"));
      return;
    }
    observateur =
      observateur ||
      new IntersectionObserver(
        (entries) =>
          entries.forEach((e) => {
            if (e.isIntersecting) {
              e.target.classList.add("is-in");
              observateur.unobserve(e.target);
            }
          }),
        { rootMargin: "0px 0px -8% 0px", threshold: 0.08 }
      );
    root.querySelectorAll(CIBLES).forEach((el) => observateur.observe(el));
  }

  /** Après l'envoi d'un formulaire, place le focus sur le message de confirmation. */
  function initConfirmations() {
    const c = document.querySelector("[data-focus]");
    if (c) c.focus({ preventScroll: false });
  }

  document.addEventListener("DOMContentLoaded", () => {
    initHeader();
    observer();
    initConfirmations();
  });

  Object.assign(FC, { observer });
})();
