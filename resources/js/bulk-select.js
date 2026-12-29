/**
 * Sélection multiple et actions groupées des listes (doc/actions-groupees.md).
 *
 * Usage : x-data="bulkSelect({ list, actions, filters, total, pageIds, csrf, urls })"
 * La sélection est mémorisée par liste et par filtre (sessionStorage) pour
 * survivre au changement de page ; elle est vidée après une action.
 */
export default (cfg) => ({
    list: cfg.list,
    actions: cfg.actions || [],
    filters: cfg.filters || {},
    total: cfg.total || 0,
    pageIds: (cfg.pageIds || []).map(String),
    selected: [],
    allFilter: false,
    lastIndex: null,
    dialog: { open: false, loading: false, action: null, preview: null, error: '', options: {} },
    busy: false,

    get storageKey() {
        return 'bulk:' + this.list + ':' + JSON.stringify(this.filters);
    },

    init() {
        try {
            const saved = JSON.parse(sessionStorage.getItem(this.storageKey) || 'null');
            if (saved) {
                this.selected = (saved.selected || []).map(String);
                this.allFilter = !!saved.allFilter;
            }
        } catch (e) {
            sessionStorage.removeItem(this.storageKey);
        }
        if (document.querySelector('[data-bulk-done]')) {
            this.clear();
        }
        this.$watch('selected', () => this.save());
        this.$watch('allFilter', () => this.save());
    },

    save() {
        sessionStorage.setItem(this.storageKey, JSON.stringify({ selected: this.selected, allFilter: this.allFilter }));
    },

    get count() {
        return this.allFilter ? this.total : this.selected.length;
    },

    get pageAll() {
        return this.pageIds.length > 0 && this.pageIds.every((id) => this.allFilter || this.selected.includes(id));
    },

    get pageSome() {
        return !this.pageAll && this.pageIds.some((id) => this.selected.includes(id));
    },

    get canSelectFilter() {
        return !this.allFilter && this.pageAll && this.total > this.pageIds.length;
    },

    isSelected(id) {
        return this.allFilter || this.selected.includes(String(id));
    },

    toggle(id, event) {
        id = String(id);
        const index = this.pageIds.indexOf(id);
        if (this.allFilter) {
            // Décocher une ligne quitte le mode « tout le filtre » pour la page.
            this.allFilter = false;
            this.selected = this.pageIds.filter((p) => p !== id);
            this.lastIndex = index;
            return;
        }
        const willSelect = !this.selected.includes(id);
        let ids = [id];
        if (event && event.shiftKey && this.lastIndex !== null && index !== -1) {
            const [a, b] = [Math.min(this.lastIndex, index), Math.max(this.lastIndex, index)];
            ids = this.pageIds.slice(a, b + 1);
        }
        const set = new Set(this.selected);
        ids.forEach((i) => (willSelect ? set.add(i) : set.delete(i)));
        this.selected = [...set];
        this.lastIndex = index;
    },

    togglePage() {
        if (this.pageAll) {
            this.allFilter = false;
            this.selected = this.selected.filter((id) => !this.pageIds.includes(id));
        } else {
            this.selected = [...new Set([...this.selected, ...this.pageIds])];
        }
    },

    groupAll(ids) {
        ids = ids.map(String);
        return ids.length > 0 && ids.every((id) => this.isSelected(id));
    },

    groupSome(ids) {
        ids = ids.map(String);
        return !this.groupAll(ids) && ids.some((id) => this.isSelected(id));
    },

    toggleGroup(ids) {
        ids = ids.map(String);
        if (this.allFilter) {
            this.allFilter = false;
            this.selected = [...this.pageIds];
        }
        this.selected = this.groupAll(ids)
            ? this.selected.filter((id) => !ids.includes(id))
            : [...new Set([...this.selected, ...ids])];
    },

    selectFilter() {
        this.allFilter = true;
    },

    clear() {
        this.selected = [];
        this.allFilter = false;
        sessionStorage.removeItem(this.storageKey);
    },

    payload(action) {
        const data = new FormData();
        data.append('_token', cfg.csrf);
        data.append('action', action.key);
        data.append('mode', this.allFilter ? 'filter' : 'ids');
        if (this.allFilter) {
            Object.entries(this.filters).forEach(([k, v]) => data.append('filters[' + k + ']', v));
        } else {
            this.selected.forEach((id) => data.append('ids[]', id));
        }
        return data;
    },

    async start(action) {
        if (this.count === 0) return;
        if (action.direct) {
            if (this.count > action.max) {
                this.dialog = { open: true, loading: false, action, preview: null, options: {},
                    error: 'Sélection trop grande : ' + action.max + ' éléments au maximum pour « ' + action.label + ' ».' };
                return;
            }
            this.submit(action.url, this.payload(action), action.target);
            return;
        }
        this.dialog = { open: true, loading: true, action, preview: null, error: '', options: {} };
        action.options.forEach((o) => (this.dialog.options[o.name] = o.default));
        try {
            const response = await fetch(cfg.urls.preview, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: this.payload(action),
            });
            const json = await response.json().catch(() => ({}));
            if (!response.ok) {
                this.dialog.error = json.error || json.message || 'Impossible de préparer cette action.';
            } else {
                this.dialog.preview = json;
            }
        } catch (e) {
            this.dialog.error = 'Connexion impossible. Réessayez.';
        }
        this.dialog.loading = false;
    },

    confirm() {
        if (!this.dialog.preview || this.dialog.preview.ok === 0 || this.busy) return;
        this.busy = true;
        const data = this.payload(this.dialog.action);
        Object.entries(this.dialog.options).forEach(([k, v]) => data.append('options[' + k + ']', v ? '1' : '0'));
        this.submit(cfg.urls.run, data);
    },

    summary() {
        const p = this.dialog.preview;
        if (!p) return '';
        const agree = (n, base) => base + (p.feminine ? 'e' : '') + (n > 1 ? 's' : '');
        let text = p.ok + ' ' + p.noun + ' ' + (p.ok > 1 ? 'seront ' : 'sera ') + agree(p.ok, 'traité');
        const n = p.ignored.length;
        if (n) text += ', ' + n + ' ' + (n > 1 ? 'seront ' : 'sera ') + agree(n, 'ignoré') + ' :';
        return text + (n ? '' : '.');
    },

    close() {
        if (!this.busy) this.dialog.open = false;
    },

    submit(url, data, target) {
        const form = document.createElement('form');
        if (target) form.target = target;
        form.method = 'POST';
        form.action = url;
        form.style.display = 'none';
        for (const [k, v] of data.entries()) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = k;
            input.value = v;
            form.appendChild(input);
        }
        document.body.appendChild(form);
        form.submit();
    },
});
