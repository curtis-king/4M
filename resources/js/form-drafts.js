/*
 * Brouillons de formulaires (« saisie en cours »).
 *
 * Double sauvegarde : copie locale immédiate (localStorage, 7 jours) et copie
 * serveur (debounce 3 s + flush pagehide). La reprise est toujours explicite :
 * le bandeau propose « Reprendre ma saisie », rien n'est restauré tout seul.
 */
(function () {
    const DEFAULT_PREFIX = '4m.form-draft';
    const TTL_MS = 7 * 24 * 60 * 60 * 1000;
    const LOCAL_DEBOUNCE_MS = 300;
    const SERVER_DEBOUNCE_MS = 3000;
    const KEEPALIVE_MAX_BYTES = 60000;
    const RETRY_BASE_MS = 5000;
    const RETRY_MAX_MS = 60000;

    function storagePrefix() {
        return document.querySelector('meta[name="form-draft-prefix"]')?.content || DEFAULT_PREFIX;
    }

    function safeParse(raw) {
        try {
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    }

    function isPlainObject(value) {
        return value !== null && typeof value === 'object' && !Array.isArray(value);
    }

    function dateMs(iso) {
        const ms = Date.parse(iso || '');
        return Number.isFinite(ms) ? ms : 0;
    }

    function isFresh(iso) {
        const ms = dateMs(iso);
        return ms > 0 && (Date.now() - ms) <= TTL_MS && ms <= Date.now() + 60000;
    }

    function pad(n) {
        return String(n).padStart(2, '0');
    }

    function formatDate(iso) {
        const d = new Date(iso);
        if (Number.isNaN(d.getTime())) return '';
        return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} à ${pad(d.getHours())}:${pad(d.getMinutes())}`;
    }

    function formatTime(iso) {
        const d = new Date(iso);
        if (Number.isNaN(d.getTime())) return '';
        return `${pad(d.getHours())}:${pad(d.getMinutes())}`;
    }

    function byteLength(value) {
        try {
            return new TextEncoder().encode(value).length;
        } catch (e) {
            return value.length;
        }
    }

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.content || '';
    }

    function draftUrl(formKey) {
        const base = document.querySelector('meta[name="form-draft-url"]')?.content
            || (window.location.origin + '/form-drafts');
        return base.replace(/\/$/, '') + '/' + encodeURIComponent(formKey);
    }

    /*
     * Helpers de lecture/écriture des champs simples non liés à un x-model.
     * Les champs listés explicitement par chaque adaptateur restent la source
     * de vérité : aucune sérialisation DOM générique.
     */
    const fields = {
        named(root, name) {
            if (!root?.elements) return [];
            return Array.from(root.querySelectorAll('[name="' + name.replace(/"/g, '\\"') + '"]'));
        },

        read(root, name) {
            const els = fields.named(root, name);
            if (!els.length) return undefined;

            if (els.length > 1) {
                const radios = els.filter(el => el.type === 'radio');
                if (radios.length === els.length) {
                    const checked = radios.find(el => el.checked);
                    return checked ? checked.value : '';
                }

                const select = els.find(el => el.tagName === 'SELECT' && el.multiple);
                if (select) {
                    return Array.from(select.selectedOptions).map(o => o.value);
                }

                const checkboxes = els.filter(el => el.type === 'checkbox');
                if (checkboxes.length) {
                    const checked = checkboxes.find(el => el.checked);
                    if (checked) return checked.value || '1';
                    const hidden = els.find(el => el.type === 'hidden');
                    return hidden ? hidden.value : '';
                }

                return els[0].value;
            }

            const el = els[0];
            if (el.type === 'checkbox') {
                return el.checked ? (el.value || '1') : '';
            }
            if (el.tagName === 'SELECT' && el.multiple) {
                return Array.from(el.selectedOptions).map(o => o.value);
            }
            return el.value;
        },

        readAll(root, names) {
            const out = {};
            names.forEach(name => {
                const value = fields.read(root, name);
                if (value !== undefined) out[name] = value;
            });
            return out;
        },

        write(root, name, value) {
            const els = fields.named(root, name);
            if (!els.length) return;

            if (els.length > 1) {
                const radios = els.filter(el => el.type === 'radio');
                if (radios.length === els.length) {
                    radios.forEach(el => { el.checked = String(el.value) === String(value); });
                    return;
                }

                const select = els.find(el => el.tagName === 'SELECT' && el.multiple);
                if (select) {
                    const wanted = Array.isArray(value) ? value.map(String) : [];
                    Array.from(select.options).forEach(o => { o.selected = wanted.includes(String(o.value)); });
                    return;
                }

                const checkboxes = els.filter(el => el.type === 'checkbox');
                if (checkboxes.length) {
                    const isChecked = value === true || value === '1' || value === checkboxes[0].value
                        || (Array.isArray(value) && value.map(String).includes(String(checkboxes[0].value)));
                    checkboxes.forEach(el => { el.checked = isChecked; });
                    const hidden = els.find(el => el.type === 'hidden');
                    if (hidden && !isChecked) hidden.value = value === '' || value === null || value === undefined ? '0' : String(value);
                    return;
                }

                els[0].value = value ?? '';
                return;
            }

            const el = els[0];
            if (el.type === 'checkbox') {
                el.checked = value === true || value === '1' || value === el.value;
                return;
            }
            el.value = value ?? '';
        },

        writeAll(root, values, names) {
            names.forEach(name => {
                if (Object.prototype.hasOwnProperty.call(values, name)) {
                    fields.write(root, name, values[name]);
                }
            });
        },

        clone(value) {
            return JSON.parse(JSON.stringify(value ?? null));
        },
    };

    function str(value) {
        return value === null || value === undefined ? '' : String(value);
    }

    function num(value, fallback) {
        const n = Number(value);
        return Number.isFinite(n) ? n : (Number.isFinite(fallback) ? fallback : 0);
    }

    function normalizeItems(raw, defaults) {
        if (!Array.isArray(raw)) return [];
        return raw.filter(v => isPlainObject(v)).map(item => {
            const out = {};
            const template = typeof defaults === 'function' ? defaults(item) : defaults;
            Object.keys(template).forEach(key => {
                const fallback = template[key];
                if (fallback === undefined) {
                    if (item[key] !== undefined && item[key] !== null && item[key] !== '') {
                        out[key] = item[key];
                    }
                    return;
                }
                const kind = typeof fallback;
                if (kind === 'number') out[key] = num(item[key], fallback);
                else if (kind === 'boolean') out[key] = Boolean(item[key]);
                else out[key] = str(item[key] ?? fallback);
            });
            return out;
        });
    }

    fields.str = str;
    fields.num = num;
    fields.normalizeItems = normalizeItems;
    fields.isPlainObject = isPlainObject;
    fields.hasOption = function (root, name, value) {
        const els = fields.named(root, name);
        if (!els.length) return false;
        const el = els.find(e => e.tagName === 'SELECT');
        if (!el) return true;
        return Array.from(el.options).some(o => String(o.value) === String(value));
    };

    window.formDraftFields = fields;

    window.autoDraft = function (config) {
        const formKey = String(config.formKey || '');
        const adapter = {
            collect: config.collect || (() => ({})),
            apply: config.apply || (() => {}),
            afterApply: config.afterApply || null,
        };

        let userId = '';
        let ready = false;
        let applying = false;
        let lastSeenSignature = null;
        let dirtySinceServer = false;
        let serverSavedAt = null;
        let serverInFlight = false;
        let serverQueued = false;
        let serverBlockedSignature = null;
        let retryDelay = RETRY_BASE_MS;
        let retryTimer = null;
        let localTimer = null;
        let debounceTimer = null;
        let inputListener = null;
        let submitListener = null;
        let pageHideListener = null;
        let visibilityListener = null;
        let pageshowListener = null;
        let interactionListener = null;
        let userInteracted = false;
        let formSubmitting = false;

        function storageKey() {
            return `${storagePrefix()}.${userId}.${formKey}`;
        }

        function readLocal() {
            if (!userId || !formKey) return null;
            try {
                const raw = localStorage.getItem(storageKey());
                if (!raw) return null;
                const parsed = safeParse(raw);
                if (!isPlainObject(parsed) || !parsed.savedAt || !isPlainObject(parsed.payload)) {
                    localStorage.removeItem(storageKey());
                    return null;
                }
                if (!isFresh(parsed.savedAt)) {
                    localStorage.removeItem(storageKey());
                    return null;
                }
                return parsed;
            } catch (e) {
                return null;
            }
        }

        function writeLocal(savedAt, payload) {
            if (!userId || !formKey) return false;
            try {
                localStorage.setItem(storageKey(), JSON.stringify({ savedAt, payload }));
                return true;
            } catch (e) {
                return false;
            }
        }

        function removeLocal() {
            if (!userId || !formKey) return;
            try {
                localStorage.removeItem(storageKey());
            } catch (e) {
                // Stockage local indisponible : rien à supprimer.
            }
        }

        function requestHeaders(extra) {
            return Object.assign({
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            }, extra || {});
        }

        return {
            draftAvailable: false,
            draftBannerOpen: false,
            draftSavedAt: '',
            draftSource: '',
            draftStatus: 'idle',
            draftStatusTime: '',
            draftRestoring: false,
            draftNotice: '',
            draftNoticeIsError: false,

            draftWatchSignature() {
                try {
                    return JSON.stringify(adapter.collect(this));
                } catch (e) {
                    return '';
                }
            },

            draftBannerDetail() {
                if (!this.draftSavedAt) return '';
                const when = formatDate(this.draftSavedAt);
                if (this.draftSource === 'local') {
                    return `Enregistrée sur cet appareil le ${when}.`;
                }
                return `Enregistrée le ${when}.`;
            },

            draftStatusLabel() {
                if (this.draftStatus === 'saving') return 'Enregistrement du brouillon…';
                if (this.draftStatus === 'saved') {
                    const time = formatTime(this.draftStatusTime);
                    return time ? `Brouillon enregistré à ${time}` : 'Brouillon enregistré';
                }
                if (this.draftStatus === 'local') {
                    return 'Enregistré sur cet appareil uniquement';
                }
                if (this.draftStatus === 'error') {
                    return 'Brouillon non enregistré — nouvelle tentative…';
                }
                return '';
            },

            initAutoDraft() {
                if (ready) return;
                const el = this.$el;
                if (!el || !formKey) return;
                ready = true;

                userId = el.dataset.draftUser || '';
                lastSeenSignature = this.draftWatchSignature();

                const suppressed = el.dataset.draftSuppress === '1';
                if (el.dataset.draftServer === '1' && el.dataset.draftSavedAt) {
                    serverSavedAt = el.dataset.draftSavedAt;
                }

                interactionListener = () => { userInteracted = true; };
                document.addEventListener('pointerdown', interactionListener, true);
                document.addEventListener('keydown', interactionListener, true);
                document.addEventListener('input', interactionListener, true);
                document.addEventListener('change', interactionListener, true);

                inputListener = () => this.handleDraftInput();
                el.addEventListener('input', inputListener);
                el.addEventListener('change', inputListener);

                submitListener = (event) => {
                    if (!event.defaultPrevented) {
                        formSubmitting = true;
                        clearTimeout(localTimer);
                        clearTimeout(debounceTimer);
                        clearTimeout(retryTimer);
                    }
                };
                el.addEventListener('submit', submitListener, true);

                pageHideListener = () => this.flushDraft(true);
                window.addEventListener('pagehide', pageHideListener);
                pageshowListener = (event) => { if (event.persisted) formSubmitting = false; };
                window.addEventListener('pageshow', pageshowListener);

                visibilityListener = () => {
                    if (document.visibilityState === 'hidden') this.flushDraft(true);
                };
                document.addEventListener('visibilitychange', visibilityListener);

                this.$watch('draftWatchSignature()', (value) => {
                    if (!value || applying) return;
                    if (value === lastSeenSignature) return;
                    if (!userInteracted) {
                        lastSeenSignature = value;
                        return;
                    }
                    this.handleDraftInput();
                });

                const local = readLocal();
                const winner = this.pickNewest(serverSavedAt, local);
                if (winner && !suppressed) {
                    this.draftAvailable = true;
                    this.draftSavedAt = winner.savedAt;
                    this.draftSource = winner.source;
                    this.draftBannerOpen = true;
                }

                // Copie locale plus récente que le serveur : la renvoyer en fond
                // pour qu'elle soit disponible depuis un autre poste.
                if (local && (!serverSavedAt || dateMs(local.savedAt) > dateMs(serverSavedAt))) {
                    this.syncLocalToServer(local);
                }
            },

            pickNewest(serverAt, local) {
                const serverValid = serverAt && dateMs(serverAt) > 0;
                const localValid = local && isFresh(local.savedAt);
                if (serverValid && localValid) {
                    return dateMs(local.savedAt) > dateMs(serverAt)
                        ? { source: 'local', savedAt: local.savedAt }
                        : { source: 'server', savedAt: serverAt };
                }
                if (serverValid) return { source: 'server', savedAt: serverAt };
                if (localValid) return { source: 'local', savedAt: local.savedAt };
                return null;
            },

            handleDraftInput() {
                if (!ready || applying || formSubmitting) return;
                const signature = this.draftWatchSignature();
                if (!signature) return;
                if (signature === lastSeenSignature) return;

                lastSeenSignature = signature;
                dirtySinceServer = true;
                if (this.draftBannerOpen) this.draftBannerOpen = false;
                this.scheduleDraftSave();
            },

            scheduleDraftSave() {
                if (!ready || applying || formSubmitting) return;
                this.draftNotice = '';
                this.draftStatus = 'saving';

                clearTimeout(localTimer);
                localTimer = setTimeout(() => this.persistLocal(), LOCAL_DEBOUNCE_MS);

                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => this.persistServer(), SERVER_DEBOUNCE_MS);
            },

            persistLocal() {
                const payload = this.collectSafe();
                if (!payload) return;
                const savedAt = new Date().toISOString();
                writeLocal(savedAt, payload);
                if (this.draftStatus === 'idle') this.draftStatus = 'saving';
            },

            collectSafe() {
                try {
                    const payload = adapter.collect(this);
                    return isPlainObject(payload) ? payload : null;
                } catch (e) {
                    return null;
                }
            },

            async persistServer() {
                if (!ready || applying) return;
                if (serverInFlight) {
                    serverQueued = true;
                    return;
                }

                const payload = this.collectSafe();
                if (!payload) return;
                const signature = JSON.stringify(payload);
                const body = JSON.stringify({ payload });
                if (signature === serverBlockedSignature) return;

                serverInFlight = true;
                serverQueued = false;
                this.draftStatus = 'saving';

                let retry = false;
                try {
                    const response = await fetch(draftUrl(formKey), {
                        method: 'PUT',
                        headers: requestHeaders(),
                        credentials: 'same-origin',
                        body,
                    });

                    if (response.status === 401 || response.status === 419) {
                        this.draftStatus = 'local';
                        this.draftStatusTime = new Date().toISOString();
                        this.draftNotice = 'Votre session a expiré : le brouillon reste enregistré sur cet appareil.';
                        this.draftNoticeIsError = true;
                        return;
                    }

                    if (response.status === 422) {
                        serverBlockedSignature = signature;
                        this.draftStatus = 'error';
                        this.draftNotice = 'Le brouillon dépasse la taille autorisée pour le serveur (copie locale conservée).';
                        this.draftNoticeIsError = true;
                        return;
                    }

                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status);
                    }

                    const data = await response.json().catch(() => ({}));
                    const savedAt = data.saved_at || new Date().toISOString();
                    serverSavedAt = savedAt;
                    retryDelay = RETRY_BASE_MS;
                    serverBlockedSignature = null;

                    if (this.draftWatchSignature() === signature) {
                        dirtySinceServer = false;
                        this.draftStatus = 'saved';
                        this.draftStatusTime = savedAt;
                        writeLocal(savedAt, payload);
                    }
                } catch (e) {
                    retry = true;
                    this.draftStatus = 'error';
                } finally {
                    serverInFlight = false;
                }

                if (retry && dirtySinceServer) {
                    this.scheduleRetry();
                }

                if (serverQueued) {
                    serverQueued = false;
                    if (!retry) this.persistServer();
                }
            },

            scheduleRetry() {
                clearTimeout(retryTimer);
                retryTimer = setTimeout(() => {
                    retryTimer = null;
                    if (!ready || applying || !dirtySinceServer) return;
                    this.persistServer();
                }, retryDelay);
                retryDelay = Math.min(retryDelay * 2, RETRY_MAX_MS);
            },

            flushDraft(useKeepalive) {
                if (!ready || applying || formSubmitting) return;
                clearTimeout(localTimer);
                clearTimeout(debounceTimer);
                if (!dirtySinceServer) return;

                const payload = this.collectSafe();
                if (!payload) return;
                const signature = JSON.stringify(payload);
                const body = JSON.stringify({ payload });
                if (signature === serverBlockedSignature) return;

                writeLocal(new Date().toISOString(), payload);

                if (byteLength(body) > KEEPALIVE_MAX_BYTES) {
                    return;
                }

                const keepalive = Boolean(useKeepalive);
                fetch(draftUrl(formKey), {
                    method: 'PUT',
                    headers: requestHeaders(),
                    credentials: 'same-origin',
                    keepalive,
                    body,
                }).then(async (response) => {
                    if (!response.ok) return;
                    const data = await response.json().catch(() => ({}));
                    const savedAt = data.saved_at || new Date().toISOString();
                    serverSavedAt = savedAt;
                    if (this.draftWatchSignature() === signature) {
                        dirtySinceServer = false;
                        this.draftStatus = 'saved';
                        this.draftStatusTime = savedAt;
                        writeLocal(savedAt, payload);
                    }
                }).catch(() => {
                    // La copie locale reste disponible ; elle sera resynchronisée.
                });
            },

            syncLocalToServer(local) {
                if (!local || !isFresh(local.savedAt)) return;
                const body = JSON.stringify({ payload: local.payload });
                fetch(draftUrl(formKey), {
                    method: 'PUT',
                    headers: requestHeaders(),
                    credentials: 'same-origin',
                    body,
                }).then(async (response) => {
                    if (!response.ok) return;
                    const data = await response.json().catch(() => ({}));
                    const savedAt = data.saved_at || new Date().toISOString();
                    serverSavedAt = savedAt;
                    if (this.draftSource === 'local' && this.draftSavedAt === local.savedAt) {
                        writeLocal(savedAt, local.payload);
                        this.draftSavedAt = savedAt;
                        this.draftSource = 'server';
                    }
                }).catch(() => {
                    // Ignoré : la copie locale reste la source pour ce poste.
                });
            },

            async restoreDraft() {
                if (!ready || this.draftRestoring) return;
                this.draftRestoring = true;
                this.draftNotice = '';
                this.draftNoticeIsError = false;

                try {
                    const local = readLocal();
                    const winner = this.pickNewest(serverSavedAt, local);
                    if (!winner) {
                        this.draftAvailable = false;
                        this.draftBannerOpen = false;
                        this.draftNotice = "Ce brouillon n'est plus disponible.";
                        this.draftNoticeIsError = true;
                        return;
                    }

                    let payload = null;
                    let savedAt = winner.savedAt;
                    let source = winner.source;

                    if (source === 'server') {
                        const response = await fetch(draftUrl(formKey), {
                            method: 'GET',
                            headers: requestHeaders({ 'Content-Type': 'application/json' }),
                            credentials: 'same-origin',
                        });

                        if (response.status === 404 || response.status === 409) {
                            serverSavedAt = null;
                            removeLocal();
                            this.draftAvailable = false;
                            this.draftBannerOpen = false;
                            this.draftNotice = response.status === 409
                                ? "Ce formulaire n'est plus modifiable."
                                : "Ce brouillon n'est plus disponible.";
                            this.draftNoticeIsError = true;
                            return;
                        }
                        if (response.status === 401 || response.status === 419) {
                            this.draftNotice = 'Votre session a expiré. Reconnectez-vous puis rouvrez cette page pour reprendre la saisie.';
                            this.draftNoticeIsError = true;
                            return;
                        }
                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }

                        const data = await response.json();
                        payload = data.payload;
                        savedAt = data.saved_at || savedAt;
                        if (!isPlainObject(payload)) {
                            throw new Error('Payload invalide');
                        }
                    } else {
                        payload = local?.payload;
                        if (!isPlainObject(payload)) {
                            removeLocal();
                            throw new Error('Payload local invalide');
                        }
                    }

                    applying = true;
                    await adapter.apply(this, payload);
                    if (adapter.afterApply) {
                        await adapter.afterApply(this, payload);
                    }

                    lastSeenSignature = this.draftWatchSignature();
                    writeLocal(savedAt, payload);
                    this.draftAvailable = false;
                    this.draftBannerOpen = false;
                    this.draftSavedAt = savedAt;
                    this.draftSource = source;
                    this.draftNotice = `Saisie restaurée depuis votre brouillon du ${formatDate(savedAt)}.`;
                    this.draftNoticeIsError = false;
                    setTimeout(() => { applying = false; }, 0);
                } catch (e) {
                    this.draftNotice = 'Impossible de charger le brouillon. Réessayez.';
                    this.draftNoticeIsError = true;
                    setTimeout(() => { applying = false; }, 0);
                } finally {
                    this.draftRestoring = false;
                }
            },

            dismissDraft() {
                this.draftBannerOpen = false;
            },

            async clearDraft() {
                clearTimeout(localTimer);
                clearTimeout(debounceTimer);
                clearTimeout(retryTimer);
                removeLocal();
                dirtySinceServer = false;
                serverSavedAt = null;
                this.draftAvailable = false;
                this.draftBannerOpen = false;
                try {
                    await fetch(draftUrl(formKey), {
                        method: 'DELETE',
                        headers: requestHeaders({ 'Content-Type': 'application/json' }),
                        credentials: 'same-origin',
                    });
                } catch (e) {
                    // Silencieux : la purge serveur à 7 jours prend le relais.
                }
            },

            destroy() {
                if (inputListener && this.$el) {
                    this.$el.removeEventListener('input', inputListener);
                    this.$el.removeEventListener('change', inputListener);
                }
                if (submitListener && this.$el) {
                    this.$el.removeEventListener('submit', submitListener, true);
                }
                if (interactionListener) {
                    document.removeEventListener('pointerdown', interactionListener, true);
                    document.removeEventListener('keydown', interactionListener, true);
                    document.removeEventListener('input', interactionListener, true);
                    document.removeEventListener('change', interactionListener, true);
                }
                if (pageHideListener) window.removeEventListener('pagehide', pageHideListener);
                if (pageshowListener) window.removeEventListener('pageshow', pageshowListener);
                if (visibilityListener) document.removeEventListener('visibilitychange', visibilityListener);
                clearTimeout(localTimer);
                clearTimeout(debounceTimer);
                clearTimeout(retryTimer);
            },
        };
    };
})();
