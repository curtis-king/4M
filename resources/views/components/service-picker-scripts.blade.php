<script>
    /**
     * Pont entre la fiche de modification d'un service et les formulaires
     * qui l'utilisent (facture / devis / prestation).
     *  - postMessage : mise à jour immédiate si l'onglet est toujours ouvert
     *  - localStorage : rattrapage si l'onglet a été fermé / rechargé
     *  - focus : resynchronisation complète depuis le serveur
     */
    window.ServicePickerBridge = (function () {
        const KEY = '4m:service-updated';
        const listeners = new Set();
        const refreshers = new Set();

        function dispatch(payload) {
            if (!payload || payload.type !== 'service-updated' || !payload.service) return;
            listeners.forEach(function (fn) {
                try { fn(payload.service); } catch (e) { console.error(e); }
            });
        }

        window.addEventListener('message', function (event) {
            if (event.origin !== window.location.origin) return;
            dispatch(event.data);
        });

        window.addEventListener('storage', function (event) {
            if (event.key !== KEY || !event.newValue) return;
            try { dispatch(JSON.parse(event.newValue)); } catch (e) {}
        });

        window.addEventListener('focus', function () {
            refreshers.forEach(function (fn) {
                try { fn(); } catch (e) {}
            });
        });

        return {
            register: function (onUpdate, onRefresh) {
                if (onUpdate) listeners.add(onUpdate);
                if (onRefresh) refreshers.add(onRefresh);
                return function () {
                    if (onUpdate) listeners.delete(onUpdate);
                    if (onRefresh) refreshers.delete(onRefresh);
                };
            },
            notify: function (service) {
                const payload = { type: 'service-updated', service: service, at: Date.now() };
                if (window.opener && !window.opener.closed) {
                    try { window.opener.postMessage(payload, window.location.origin); } catch (e) {}
                }
                try { localStorage.setItem(KEY, JSON.stringify(payload)); } catch (e) {}
            },
        };
    })();

    /**
     * À étaler dans l'objet x-data des formulaires :
     * ...servicePickerMixin(options, optionsUrl, quickUpdateUrl, editUrl, csrfToken, { collection: 'items' })
     * keepManualPrice : true pour ne pas remplacer un prix saisi à la main (visite groupée).
     */
    window.servicePickerMixin = function (initialOptions, optionsUrl, quickUpdateUrl, editUrl, csrfToken, config) {
        config = config || {};
        const collectionName = config.collection || 'items';

        return {
            serviceOptions: initialOptions || [],
            serviceEdit: null,
            serviceEditIndex: null,
            serviceSaving: false,
            serviceFeedback: '',
            serviceFeedbackTimer: null,
            serviceDoneId: null,
            serviceDoneTimer: null,

            // Les factures/devis utilisent `items`, les visites utilisent `rows`.
            pickerItems: function () {
                return this[collectionName] || [];
            },

            initServicePicker: function () {
                if (!window.ServicePickerBridge) return;
                window.ServicePickerBridge.register(
                    (service) => this.applyServiceUpdate(service),
                    () => this.refreshServiceOptions()
                );
            },

            get serviceCategories() {
                const map = new Map();
                (this.serviceOptions || []).forEach(function (s) {
                    if (s.category_id) {
                        map.set(String(s.category_id), {
                            id: s.category_id,
                            name: s.category_name || 'Autres prestations',
                        });
                    }
                });
                return Array.from(map.values());
            },

            servicePriceFor: function (s) {
                if (!s) return 0;
                if (typeof this.getServicePrice === 'function') return this.getServicePrice(s);
                return Number(s.price) || 0;
            },

            servicePriceLabel: function (s) {
                const n = Number(this.servicePriceFor(s)) || 0;
                return n.toLocaleString('fr-FR', { maximumFractionDigits: 2 });
            },

            selectedServiceFor: function (item) {
                const id = item ? String(item.service_id || '') : '';
                if (!id) return null;
                return (this.serviceOptions || []).find(function (s) { return String(s.id) === id; }) || null;
            },

            serviceLabelFor: function (item) {
                const s = this.selectedServiceFor(item);
                return s ? ((s.code ? s.code + ' — ' : '') + s.name) : '';
            },

            // Recherche instantanée : résultats plats du combo (catégories comprises).
            serviceSearchResults: function (item) {
                let results;
                if (typeof this.servicesFor === 'function') {
                    results = this.servicesFor(item) || [];
                } else {
                    const q = ((item && item.service_search) || '').toLowerCase().trim();
                    results = (this.serviceOptions || []).filter(function (s) {
                        return !q || (s.name || '').toLowerCase().includes(q) || (s.code || '').toLowerCase().includes(q);
                    });
                }
                // Le service déjà sélectionné est gardé par servicesFor() pour le combo,
                // mais il ne doit pas compter comme résultat de recherche.
                const selectedId = item ? String(item.service_id || '') : '';
                return selectedId
                    ? results.filter(s => String(s.id) !== selectedId)
                    : results;
            },

            // Sélection depuis la liste instantanée (clic ou Entrée).
            chooseService: function (index, service) {
                const item = this.pickerItems()[index];
                if (!item || !service) return;

                item.service_id = service.id;
                item.service_search = '';
                item.service_picker_open = false;
                if (typeof this.onServiceChange === 'function') this.onServiceChange(index);
            },

            clearService: function (index) {
                const item = this.pickerItems()[index];
                if (!item) return;

                item.service_id = '';
                item.service_search = '';
                item.service_picker_open = false;
            },

            // Entrée dans le champ de recherche = sélection du 1er résultat.
            selectServiceFromSearch: function (index) {
                const item = this.pickerItems()[index];
                if (!item) return;
                const results = this.serviceSearchResults(item);
                if (!results.length) return;

                this.chooseService(index, results[0]);
            },

            clearServiceFeedback: function () {
                if (this.serviceFeedbackTimer) clearTimeout(this.serviceFeedbackTimer);
                this.serviceFeedbackTimer = null;
                this.serviceFeedback = '';
            },

            flashServiceFeedback: function (message) {
                const self = this;
                if (this.serviceFeedbackTimer) clearTimeout(this.serviceFeedbackTimer);
                this.serviceFeedback = message;
                this.serviceFeedbackTimer = setTimeout(function () {
                    self.serviceFeedback = '';
                    self.serviceFeedbackTimer = null;
                }, 4000);
            },

            // Le bouton « Modifier » affiche « ✓ Modifié » quelques secondes seulement.
            markServiceEdited: function (id) {
                const self = this;
                if (this.serviceDoneTimer) clearTimeout(this.serviceDoneTimer);
                this.serviceDoneId = id;
                this.serviceDoneTimer = setTimeout(function () {
                    if (String(self.serviceDoneId) === String(id)) self.serviceDoneId = null;
                    self.serviceDoneTimer = null;
                }, 2500);
            },

            resyncServiceLines: function (previousOptions) {
                const self = this;
                (this.pickerItems() || []).forEach(function (item, i) {
                    if (!item.service_id) return;
                    const s = (self.serviceOptions || []).find(x => String(x.id) === String(item.service_id));
                    if (!s) return;
                    const old = (previousOptions || []).find(x => String(x.id) === String(item.service_id));
                    // On ne remplace la description que si elle n'a pas été modifiée à la main.
                    if (old && item.description === old.name) item.description = s.name;
                    const manualPrice = config.keepManualPrice
                        && (!old || Number(item.unit_price) !== Number(self.servicePriceFor(old)));
                    if (!manualPrice) item.unit_price = self.servicePriceFor(s);
                    if (s.is_alimentaire && self.invoiceType !== undefined) {
                        self.invoiceType = 'controle_alimentaire';
                    }
                    if (typeof self.calcLine === 'function') self.calcLine(i);
                });
            },

            applyServiceUpdate: function (service) {
                if (!service || !service.id) return;
                const id = String(service.id);
                const previousOptions = (this.serviceOptions || []).slice();
                const idx = this.serviceOptions.findIndex(s => String(s.id) === id);
                if (idx >= 0) this.serviceOptions[idx] = { ...this.serviceOptions[idx], ...service };
                else this.serviceOptions.push(service);

                this.resyncServiceLines(previousOptions);
                this.flashServiceFeedback('Service « ' + (service.name || '') + ' » mis à jour dans ce document.');
                this.markServiceEdited(id);
                if (this.serviceEdit && String(this.serviceEdit.id) === id) this.closeServiceEditor();
            },

            refreshServiceOptions: function () {
                const self = this;
                return fetch(optionsUrl, { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { if (!r.ok) throw new Error('refresh'); return r.json(); })
                    .then(function (options) {
                        if (!Array.isArray(options)) return;
                        const previous = self.serviceOptions.slice();
                        const selectedIds = new Set((self.pickerItems() || []).map(i => String(i.service_id || '')).filter(Boolean));
                        // On garde les services déjà sélectionnés (ex. désactivés entre-temps)
                        // pour ne pas casser le combo des lignes en cours de saisie.
                        const kept = previous.filter(function (s) {
                            return selectedIds.has(String(s.id))
                                && !options.some(o => String(o.id) === String(s.id));
                        });
                        self.serviceOptions = options.concat(kept);
                        self.resyncServiceLines(previous);
                    })
                    .catch(function () {});
            },

            openServiceEditor: function (index) {
                const item = this.pickerItems()[index];
                if (!item || !item.service_id) return;
                const s = this.serviceOptions.find(x => String(x.id) === String(item.service_id));
                if (!s) return;

                this.serviceEditIndex = index;
                this.serviceEdit = {
                    id: s.id,
                    name: s.name || '',
                    code: s.code || '',
                    category_id: s.category_id || '',
                    price: Number(s.price) || 0,
                    comptant: Number(s.comptant ?? s.price) || 0,
                    credit: Number(s.credit ?? s.price) || 0,
                };
                this.clearServiceFeedback();
            },

            closeServiceEditor: function () {
                this.serviceEdit = null;
                this.serviceEditIndex = null;
            },

            openServiceTab: function (index) {
                const item = this.pickerItems()[index];
                if (!item || !item.service_id) return;
                const url = editUrl.replace('__ID__', encodeURIComponent(item.service_id)) + '?from_picker=1';
                const tab = window.open(url, '_blank');
                if (!tab) this.flashServiceFeedback('Autorisez les fenêtres surgissantes dans votre navigateur.');
            },

            pickerCsrfToken: function () {
                const meta = document.querySelector('meta[name="csrf-token"]');
                return (meta && meta.content) || csrfToken;
            },

            pickerErrorMessage: function (response, text) {
                try {
                    const data = JSON.parse(text);
                    if (data.errors) {
                        return Object.values(data.errors).flat().join(' ');
                    }
                    if (data.message) return data.message;
                } catch (e) {}

                if (response.status === 419) return 'Session expirée : rechargez la page puis réessayez.';
                if (response.status === 403) return 'Permission refusée pour modifier ce service.';
                if (response.status === 404) return 'Service introuvable.';
                if (response.status === 422) return 'Vérifiez les champs du service.';
                if (response.status >= 500) return 'Erreur serveur : consultez storage/logs/laravel.log.';
                return 'Enregistrement refusé (' + response.status + ').';
            },

            saveServiceEditor: function () {
                const self = this;
                if (!this.serviceEdit || this.serviceSaving) return;
                this.serviceSaving = true;
                this.clearServiceFeedback();

                fetch(quickUpdateUrl.replace('__ID__', encodeURIComponent(this.serviceEdit.id)), {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.pickerCsrfToken(),
                    },
                    body: JSON.stringify({
                        category_id: this.serviceEdit.category_id,
                        name: this.serviceEdit.name,
                        code: this.serviceEdit.code,
                        price: this.serviceEdit.price,
                        comptant: this.serviceEdit.comptant,
                        credit: this.serviceEdit.credit,
                    }),
                })
                .then(function (r) {
                    if (!r.ok) {
                        return r.text().then(function (text) {
                            throw new Error(self.pickerErrorMessage(r, text));
                        });
                    }
                    return r.json();
                })
                .then(function (updated) {
                    self.applyServiceUpdate(updated);
                    if (window.ServicePickerBridge) window.ServicePickerBridge.notify(updated);
                })
                .catch(function (e) {
                    self.flashServiceFeedback(e.message || 'Enregistrement impossible.');
                })
                .finally(function () { self.serviceSaving = false; });
            },
        };
    };
</script>
