/**
 * Menu d'actions d'une ligne (doc/corrections-30-12-2026.md, D7).
 *
 * Le menu est en position fixe, calculée à l'ouverture : il n'est jamais
 * coupé par le cadre défilant d'un tableau, et s'ouvre vers le haut quand
 * la place manque en bas de l'écran. Il se ferme au défilement.
 *
 * Usage : x-data="rowMenu()", bouton x-ref="trigger" @click="toggle()",
 * menu :style="pos" x-show="open".
 */
const MENU_HEIGHT = 300;

window.rowMenu = () => ({
    open: false,
    pos: '',

    toggle() {
        if (this.open) {
            this.open = false;
            return;
        }
        const r = this.$refs.trigger.getBoundingClientRect();
        const right = Math.max(8, window.innerWidth - r.right);
        const opensUp = window.innerHeight - r.bottom < MENU_HEIGHT && r.top > MENU_HEIGHT;
        this.pos = opensUp
            ? 'bottom: ' + (window.innerHeight - r.top + 4) + 'px; right: ' + right + 'px;'
            : 'top: ' + (r.bottom + 4) + 'px; right: ' + right + 'px;';
        this.open = true;
    },
});
