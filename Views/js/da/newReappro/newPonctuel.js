import { displayOverlay } from "../../utils/ui/overlay";
import { handleQteInputEvents } from "./event";
import { handleAgenceChange } from "../../dit/fonctionUtils/fonctionListDit.js";
import { initCharCounter } from "../../utils/ui/charCounterUtils.js";

document.addEventListener("DOMContentLoaded", function () {
  // Initialiser le compteur de caractères
  initCharCounter({
    textareaSelector: "#demande_appro_reappro_ponctuel_form_detailDal",
    charCountSelector: "#motif-char-count",
    maxCharacters: 1500,
  });

  /**===========================================================================
   * Configuration des agences et services
   *============================================================================*/

  // Attachement des événements pour les agences
  document
    .getElementById("demande_appro_reappro_ponctuel_form_debiteur_agence")
    .addEventListener("change", () => handleAgenceChange("debiteur"));

  const dateFinSouhaiteeInput = document.getElementById(
    "demande_appro_reappro_ponctuel_form_dateFinSouhaite"
  );
  const dateJour = new Date();
  const tomorrow = new Date(); // Créer une date = aujourd’hui + 1 jour
  tomorrow.setDate(tomorrow.getDate() + 1);

  dateFinSouhaiteeInput.addEventListener("change", function (e) {
    const selectedDate = new Date(e.target.value);

    if (selectedDate < dateJour) {
      Swal.fire({
        icon: "warning",
        title: "Attention !",
        text: `La date fin souhaitée ne peut pas être antérieure à la date du jour.`,
      });
      e.target.value = tomorrow.toISOString().split("T")[0]; // réinitialiser à la valeur précédente
    }
  });

  const myForm = document.getElementById("myForm");
  const config = {
    title: "Confirmer l’enregistrement",
    html: `Souhaitez-vous enregistrer cette demande ?<br><small style="color: #f8bb86;"><strong><u>NB</u>: </strong>Elle sera soumise à validation.</small>`,
    icon: "warning",
    confirmButtonText: "Oui, Enregistrer",
    canceledText: "L’enregistrement a été annulé.",
  };
  const allQteInputs = document.querySelectorAll(`[id*="_qteDem"]`);
  handleQteInputEvents(allQteInputs);

  myForm.addEventListener("submit", function (e) {
    e.preventDefault();
    const qteInvalide = Array.from(allQteInputs).some(
      (input) => !(parseInt(input.value, 10) > 0)
    );

    if (qteInvalide) {
      Swal.fire({
        icon: "warning",
        title: "Attention !",
        text: "Toutes les quantités demandées doivent être strictement supérieures à 0.",
      });
    } else {
      Swal.fire({
        title: config.title,
        html: config.html,
        icon: config.icon,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonColor: "#198754",
        cancelButtonColor: "#6c757d",
        confirmButtonText: config.confirmButtonText,
        cancelButtonText: "Non, Annuler",
      }).then((result) => {
        if (result.isConfirmed) {
          displayOverlay(true);

          myForm.submit(); // n’émule pas le clic sur le bouton d’envoi → donc le name et value du bouton cliqué ne sont pas envoyés.
        } else if (result.dismiss === Swal.DismissReason.cancel) {
          // ❌ Si l'utilisateur annule
          Swal.fire({
            icon: "info",
            title: "Annulé",
            text: config.canceledText,
            timer: 2000,
            showConfirmButton: false,
          });
        }
      });
    }
  });
});
