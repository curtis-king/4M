{{--
    Feuilletage du guide : chaque <section class="guide-card"> est une feuille.
    La page suivante est à droite, comme dans un livre. Sans JavaScript et à
    l'impression, toutes les feuilles s'affichent à la suite.
--}}
<nav class="guide-pager" id="guide-pager" aria-label="Feuilleter le guide" hidden>
    <button type="button" class="btn btn-secondary" data-turn="-1"><span aria-hidden="true">←</span> <span class="guide-pager-label">Précédent</span></button>
    <p aria-live="polite"><strong data-page-title></strong><span data-page-count></span></p>
    <button type="button" class="btn btn-primary" data-turn="1"><span class="guide-pager-label">Suivant</span> <span aria-hidden="true">→</span></button>
</nav>

<script>
    (() => {
        const book = document.getElementById('guide-book');
        const pager = document.getElementById('guide-pager');
        const scroller = document.getElementById('contenu');
        const sheets = [...book.querySelectorAll(':scope > .guide-card')];
        const links = [...document.querySelectorAll('.guide-toc a')];
        const calm = matchMedia('(prefers-reduced-motion: reduce)');
        // « until-found » laisse la recherche du navigateur (Ctrl+F) ouvrir la bonne feuille.
        const hiddenValue = 'onbeforematch' in document.body ? 'until-found' : '';
        let current = -1;
        let endTurn = null;

        const indexOf = (hash) => sheets.findIndex((sheet) => '#' + sheet.id === hash);

        const show = (index) => {
            current = index;
            sheets.forEach((sheet, i) => i === index ? sheet.removeAttribute('hidden') : sheet.setAttribute('hidden', hiddenValue));
            links.forEach((link) => link.toggleAttribute('aria-current', link.hash === '#' + sheets[index].id));
            links.filter((link) => link.hasAttribute('aria-current')).forEach((link) => link.setAttribute('aria-current', 'page'));
            pager.querySelector('[data-page-title]').textContent = sheets[index].querySelector('h3').lastChild.textContent.trim();
            pager.querySelector('[data-page-count]').textContent = `Feuille ${index + 1} sur ${sheets.length}`;
            pager.querySelector('[data-turn="-1"]').disabled = index === 0;
            pager.querySelector('[data-turn="1"]').disabled = index === sheets.length - 1;
        };

        const toTop = () => {
            scroller.scrollTop += book.getBoundingClientRect().top - scroller.getBoundingClientRect().top - 16;
        };

        // Copie visuelle d'une feuille, limitée à la partie visible à l'écran.
        const makeLeaf = (sheet, offset) => {
            const leaf = document.createElement('div');
            const copy = sheet.cloneNode(true);
            leaf.className = 'guide-leaf';
            leaf.setAttribute('aria-hidden', 'true');
            leaf.inert = true;
            copy.removeAttribute('hidden');
            copy.removeAttribute('id');
            copy.querySelectorAll('[id]').forEach((element) => element.removeAttribute('id'));
            copy.style.marginTop = `-${offset}px`;
            leaf.style.height = `${scroller.clientHeight}px`;
            leaf.append(copy);
            book.append(leaf);

            return leaf;
        };

        const turnTo = (index, { focus = true, remember = true } = {}) => {
            if (index < 0 || index >= sheets.length || index === current) return;
            endTurn?.();

            const forward = index > current;
            const from = sheets[current];
            const offset = Math.max(0, scroller.getBoundingClientRect().top - book.getBoundingClientRect().top + 16);
            const finish = () => {
                if (focus) sheets[index].querySelector('h3').focus({ preventScroll: true });
            };

            if (remember) history.pushState(null, '', '#' + sheets[index].id);

            if (calm.matches || !book.animate) {
                show(index);
                toTop();
                finish();
                return;
            }

            // En avant : la feuille lue se tourne et découvre la suivante.
            // En arrière : la feuille précédente revient se poser par-dessus.
            const leaf = forward ? makeLeaf(from, offset) : makeLeaf(sheets[index], 0);
            show(forward ? index : current);
            toTop();

            const frames = [
                { transform: 'rotateY(0deg)', filter: 'brightness(1)' },
                { transform: 'rotateY(-95deg)', filter: 'brightness(.82)' },
            ];
            const animation = leaf.animate(forward ? frames : frames.reverse(), {
                duration: 550, easing: 'cubic-bezier(.45,.05,.35,1)', fill: 'both',
            });

            endTurn = () => {
                endTurn = null;
                animation.cancel();
                leaf.remove();
                show(index);
                finish();
            };
            animation.onfinish = () => endTurn?.();
        };

        pager.hidden = false;
        book.classList.add('guide-book-ready');
        sheets.forEach((sheet, i) => {
            sheet.querySelector('h3').tabIndex = -1;
            sheet.addEventListener('beforematch', () => { endTurn?.(); show(i); });
        });
        show(Math.max(0, indexOf(location.hash)));
        if (indexOf(location.hash) >= 0) requestAnimationFrame(toTop);

        pager.addEventListener('click', (event) => {
            const button = event.target.closest('[data-turn]');
            if (button) { endTurn?.(); turnTo(current + Number(button.dataset.turn)); }
        });

        document.querySelector('.guide-page').addEventListener('click', (event) => {
            const link = event.target.closest('a[href^="#"]');
            const index = link ? indexOf(link.hash) : -1;
            if (index < 0) return;
            event.preventDefault();
            endTurn?.();
            index === current ? toTop() : turnTo(index);
        });

        window.addEventListener('popstate', () => {
            endTurn?.();
            turnTo(Math.max(0, indexOf(location.hash)), { remember: false });
        });

        document.addEventListener('keydown', (event) => {
            if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || event.defaultPrevented) return;
            if (event.target.closest('input, textarea, select, [contenteditable], [role="dialog"], .guide-table-wrap')) return;
            const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
            if (step) { event.preventDefault(); endTurn?.(); turnTo(current + step); }
        });

        // Balayage au doigt : vers la gauche pour avancer, sauf dans un tableau défilant.
        let start = null;
        book.addEventListener('touchstart', (event) => {
            start = event.touches.length === 1 && !event.target.closest('.guide-table-wrap')
                ? { x: event.touches[0].clientX, y: event.touches[0].clientY } : null;
        }, { passive: true });
        book.addEventListener('touchend', (event) => {
            if (!start) return;
            const dx = event.changedTouches[0].clientX - start.x;
            const dy = event.changedTouches[0].clientY - start.y;
            start = null;
            if (Math.abs(dx) > 70 && Math.abs(dx) > 2 * Math.abs(dy)) { endTurn?.(); turnTo(current + (dx < 0 ? 1 : -1)); }
        }, { passive: true });
    })();
</script>
