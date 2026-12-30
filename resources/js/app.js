import '@fontsource/inter/latin-400.css';
import '@fontsource/inter/latin-500.css';
import '@fontsource/inter/latin-600.css';
import '@fontsource/inter/latin-700.css';
import 'flatpickr/dist/flatpickr.min.css';

import './form-drafts';
import './visit-agent-picker';
import './row-menu';
import bulkSelect from './bulk-select';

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

/*
 * Confirmation commune (Design.md § 5.7) : remplace window.confirm().
 * <form data-confirm="…"> ou <button type="submit" data-confirm="…">.
 */
Alpine.data('confirmHost', () => ({
    open: false,
    title: '',
    message: '',
    action: 'Confirmer',
    tone: 'danger',
    resolve: null,
    ask(detail) {
        this.title = detail.title || 'Confirmer l’action';
        this.message = detail.message || '';
        this.action = detail.action || 'Confirmer';
        this.tone = detail.tone || 'danger';
        this.resolve = detail.resolve;
        this.open = true;
        this.$nextTick(() => this.$refs.confirmButton.focus());
    },
    accept() {
        this.open = false;
        this.resolve?.(true);
        this.resolve = null;
    },
    cancel() {
        this.open = false;
        this.resolve?.(false);
        this.resolve = null;
    },
}));

window.askConfirm = (options) => new Promise((resolve) => {
    window.dispatchEvent(new CustomEvent('confirm-request', { detail: { ...options, resolve } }));
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    const submitter = event.submitter;
    const source = submitter?.dataset.confirm !== undefined ? submitter : form;

    if (source.dataset.confirm === undefined || form.dataset.confirmed === '1') {
        delete form.dataset.confirmed;
        return;
    }

    event.preventDefault();
    window.askConfirm({
        title: source.dataset.confirmTitle,
        message: source.dataset.confirm,
        action: source.dataset.confirmAction,
        tone: source.dataset.confirmTone,
    }).then((ok) => {
        if (!ok) {
            return;
        }
        form.dataset.confirmed = '1';
        form.requestSubmit(submitter || undefined);
    });
}, true);

Alpine.data('bulkSelect', bulkSelect);

Alpine.start();
