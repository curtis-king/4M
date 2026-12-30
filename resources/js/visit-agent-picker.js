/**
 * Choix d'un seul employé dans une visite individuelle
 * (doc/corrections-30-12-2026.md, D1).
 *
 * À fusionner dans l'objet Alpine du formulaire de visite :
 *   return { ...window.visitAgentPicker(), clientId, agents, selectedAgentIds, ... }
 *
 * Le formulaire fournit `agents` (employés de la société), `selectedAgentIds`
 * (tableau d'au plus un identifiant, sous forme de chaînes) et `clientType`.
 * Le champ affiche le nom choisi ; taper rouvre la recherche pour le remplacer.
 */
const MAX_MATCHES = 20;

window.visitAgentPicker = () => ({
    agentSearch: '',
    agentOpen: false,
    clientType: '',

    agentLabel(agent) {
        if (!agent) return '';
        return agent.name + (agent.matricule ? ' — ' + agent.matricule : '');
    },

    selectedAgent() {
        const id = String((this.selectedAgentIds || [])[0] || '');
        return id ? (this.agents || []).find((a) => String(a.id) === id) || null : null;
    },

    agentQuery() {
        const q = (this.agentSearch || '').toLowerCase().trim();
        // Champ qui affiche l'employé déjà choisi : on propose toute la liste.
        return q === this.agentLabel(this.selectedAgent()).toLowerCase() ? '' : q;
    },

    agentMatchesAll() {
        const q = this.agentQuery();
        const agents = this.agents || [];
        if (!q) return agents;
        return agents.filter((a) =>
            (a.name || '').toLowerCase().includes(q) || (a.matricule || '').toLowerCase().includes(q));
    },

    agentMatches() {
        return this.agentMatchesAll().slice(0, MAX_MATCHES);
    },

    agentHasMore() {
        return this.agentMatchesAll().length > MAX_MATCHES;
    },

    pickAgent(agent) {
        this.selectedAgentIds = [String(agent.id)];
        this.agentSearch = this.agentLabel(agent);
        this.agentOpen = false;
    },

    pickFirstAgent() {
        const first = this.agentMatches()[0];
        if (this.agentOpen && first) this.pickAgent(first);
    },

    clearAgent() {
        this.selectedAgentIds = [];
        this.agentSearch = '';
        this.agentOpen = false;
    },

    closeAgentList() {
        this.agentOpen = false;
        this.syncAgentLabel();
    },

    /** Remet dans le champ le nom de l'employé choisi (ou le vide). */
    syncAgentLabel() {
        this.agentSearch = this.agentLabel(this.selectedAgent());
    },

    onAgentCreated(detail) {
        const agent = detail && detail.agent;
        if (!agent || String(detail.clientId) !== String(this.clientId)) return;
        if (!(this.agents || []).some((a) => String(a.id) === String(agent.id))) {
            this.agents = [...(this.agents || []), agent];
        }
        this.pickAgent(agent);
    },
});
