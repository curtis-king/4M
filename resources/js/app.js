import '@fontsource/inter/latin-400.css';
import '@fontsource/inter/latin-500.css';
import '@fontsource/inter/latin-600.css';
import '@fontsource/inter/latin-700.css';
import 'flatpickr/dist/flatpickr.min.css';

import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import flatpickr from 'flatpickr';
import { French } from 'flatpickr/dist/l10n/fr.js';

window.Alpine = Alpine;
window.Chart = Chart;

/*
 * Dates en jj/mm/aaaa (Design.md § 5.4).
 *
 * Le champ natif <input type="date"> s'affiche au format du navigateur
 * (mm/dd/yyyy sur un poste en anglais). Chaque champ date est doublé d'un champ
 * visible au format français ; le champ d'origine garde la valeur ISO
 * (aaaa-mm-jj) envoyée au serveur et lue par Alpine (x-model).
 * Ajouter data-native-date sur un champ pour conserver le sélecteur natif.
 */
const nativeValue = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

function enhanceDateInput(input) {
    if (input._flatpickr || input.hasAttribute('data-native-date')) {
        return;
    }

    const picker = flatpickr(input, {
        locale: French,
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'd/m/Y',
        allowInput: true,
        minDate: input.getAttribute('min') || null,
        maxDate: input.getAttribute('max') || null,
    });

    // Une valeur posée par Alpine ou par un script (x-model, « appliquer à tous »)
    // doit aussi mettre à jour le champ visible.
    let syncing = false;
    Object.defineProperty(input, 'value', {
        configurable: true,
        get() {
            return nativeValue.get.call(this);
        },
        set(value) {
            nativeValue.set.call(this, value);
            if (syncing || !this._flatpickr) {
                return;
            }
            syncing = true;
            picker.setDate(value || null, false);
            syncing = false;
        },
    });

    // Bornes dynamiques (:min="…") suivies.
    new MutationObserver(() => {
        picker.set('minDate', input.getAttribute('min') || null);
        picker.set('maxDate', input.getAttribute('max') || null);
    }).observe(input, { attributes: true, attributeFilter: ['min', 'max'] });
}

function enhanceDates(root = document) {
    root.querySelectorAll?.('input[type="date"]').forEach(enhanceDateInput);
}

document.addEventListener('DOMContentLoaded', () => {
    enhanceDates();

    // Champs ajoutés dynamiquement (lignes, cartes d'employés, modales).
    new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            mutation.addedNodes.forEach((node) => {
                if (node.nodeType !== Node.ELEMENT_NODE) {
                    return;
                }
                if (node.matches('input[type="date"]')) {
                    enhanceDateInput(node);
                } else {
                    enhanceDates(node);
                }
            });
        }
    }).observe(document.body, { childList: true, subtree: true });
});

Alpine.start();
