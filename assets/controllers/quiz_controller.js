import { Controller } from '@hotwired/stimulus';

/*
 * Session de QCM :
 *  - enchaîne questions et récapitulatif sans rechargement de page, pour que le plein écran soit conservé
 *    (sans JavaScript, les mêmes formulaires fonctionnent en pages classiques) ;
 *  - transmet au serveur un journal d'événements : changement d'onglet, perte de focus, sortie du plein écran,
 *    collage dans une réponse, essais de copie de l'énoncé ;
 *  - empêche la copie et le clic droit sur l'énoncé. C'est un simple frein à la copie vers un autre outil en
 *    un geste, pas une protection : rien n'empêche de recopier ou de photographier la question.
 *
 * Les temps de réponse ne viennent pas d'ici : ils sont mesurés par le serveur.
 */
export default class extends Controller {
    static targets = ['frame', 'heading', 'fullscreen', 'fullscreenLabel'];
    static values = { journalUrl: String, token: String };

    connect() {
        this.queue = [];
        this.finishing = false;
        this.fullscreenUsed = false;
        this.hiddenSince = null;
        this.blurredSince = null;
        this.lastBlocked = {};

        this.onVisibility = this.visibility.bind(this);
        this.onBlur = this.blur.bind(this);
        this.onFocus = this.focus.bind(this);
        this.onFullscreen = this.fullscreenChange.bind(this);
        this.onPageHide = () => this.flush(true);
        this.onSubmit = this.submit.bind(this);
        this.onClick = this.click.bind(this);
        this.onPopState = this.popState.bind(this);

        document.addEventListener('visibilitychange', this.onVisibility);
        window.addEventListener('blur', this.onBlur);
        window.addEventListener('focus', this.onFocus);
        document.addEventListener('fullscreenchange', this.onFullscreen);
        window.addEventListener('pagehide', this.onPageHide);
        window.addEventListener('popstate', this.onPopState);
        this.element.addEventListener('submit', this.onSubmit);
        this.element.addEventListener('click', this.onClick);
        this.timer = window.setInterval(() => this.flush(false), 4000);

        if (this.hasFullscreenTarget && document.fullscreenEnabled) {
            this.fullscreenTarget.hidden = false;
            this.renderFullscreen();
        }
        window.history.replaceState({ quiz: true }, '', window.location.href);
    }

    disconnect() {
        this.flush(true);
        window.clearInterval(this.timer);
        document.removeEventListener('visibilitychange', this.onVisibility);
        window.removeEventListener('blur', this.onBlur);
        window.removeEventListener('focus', this.onFocus);
        document.removeEventListener('fullscreenchange', this.onFullscreen);
        window.removeEventListener('pagehide', this.onPageHide);
        window.removeEventListener('popstate', this.onPopState);
        this.element.removeEventListener('submit', this.onSubmit);
        this.element.removeEventListener('click', this.onClick);
    }

    // ------------------------------------------------------------ Journal

    question() {
        const value = this.hasFrameTarget ? this.frameTarget.dataset.question : '';
        return value === '' || value === undefined ? null : Number(value);
    }

    log(type, details = {}) {
        this.queue.push({ type, question: this.question(), at: Date.now(), ...details });
        if (this.queue.length >= 20) { this.flush(false); }
    }

    flush(leaving) {
        if (this.queue.length === 0 || !this.journalUrlValue) { return; }
        const body = JSON.stringify({ token: this.tokenValue, events: this.queue.splice(0, 50) });
        if (leaving && navigator.sendBeacon) {
            navigator.sendBeacon(this.journalUrlValue, new Blob([body], { type: 'application/json' }));
            return;
        }
        fetch(this.journalUrlValue, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch' },
            credentials: 'same-origin',
            keepalive: true,
            body,
        }).catch(() => { /* journal perdu : sans incidence sur la tentative */ });
    }

    visibility() {
        if (document.visibilityState === 'hidden') {
            this.hiddenSince = Date.now();
            this.log('onglet_masque');
            this.flush(true);
        } else if (this.hiddenSince !== null) {
            this.log('onglet_visible', { duree_ms: Date.now() - this.hiddenSince });
            this.hiddenSince = null;
        }
    }

    blur() {
        if (this.finishing || this.blurredSince !== null) { return; }
        this.blurredSince = Date.now();
        this.log('focus_perdu');
    }

    focus() {
        if (this.blurredSince === null) { return; }
        this.log('focus_retrouve', { duree_ms: Date.now() - this.blurredSince });
        this.blurredSince = null;
    }

    pasted(event) {
        const text = event.clipboardData ? event.clipboardData.getData('text') : '';
        this.log('collage', { longueur: text.length });
    }

    blockCopy(event) {
        event.preventDefault();
        this.logBlocked('copie_bloquee');
    }

    blockMenu(event) {
        event.preventDefault();
        this.logBlocked('menu_bloque');
    }

    logBlocked(type) {
        // Un même geste répété ne compte qu'une fois toutes les deux secondes.
        if (Date.now() - (this.lastBlocked[type] || 0) < 2000) { return; }
        this.lastBlocked[type] = Date.now();
        this.log(type);
    }

    // ------------------------------------------------------------ Plein écran

    toggleFullscreen() {
        if (document.fullscreenElement) {
            document.exitFullscreen();
        } else {
            document.documentElement.requestFullscreen().catch(() => { /* refusé par le navigateur */ });
        }
    }

    fullscreenChange() {
        if (document.fullscreenElement) {
            this.fullscreenUsed = true;
            this.log('plein_ecran_entree');
        } else if (this.fullscreenUsed && !this.finishing) {
            this.log('plein_ecran_sortie');
        }
        this.renderFullscreen();
    }

    renderFullscreen() {
        if (!this.hasFullscreenTarget) { return; }
        const active = Boolean(document.fullscreenElement);
        this.fullscreenTarget.setAttribute('aria-pressed', active ? 'true' : 'false');
        if (this.hasFullscreenLabelTarget) { this.fullscreenLabelTarget.textContent = active ? 'Quitter le plein écran' : 'Plein écran'; }
    }

    // ------------------------------------------------------------ Navigation sans rechargement

    submit(event) {
        const form = event.target;
        if (this.bypass || !(form instanceof HTMLFormElement)) { return; }
        if (form.hasAttribute('data-quiz-final')) {
            // Envoi définitif : page de résultat classique, la sortie du plein écran n'est pas un événement.
            this.finishing = true;
            this.flush(true);
            return;
        }
        event.preventDefault();
        const data = new FormData(form);
        const submitter = event.submitter;
        if (submitter && submitter.name && !data.has(submitter.name)) { data.append(submitter.name, submitter.value); }
        this.navigate(form.action, { method: 'POST', body: data }, () => {
            this.bypass = true;
            if (submitter) { form.requestSubmit(submitter); } else { form.requestSubmit(); }
        });
    }

    click(event) {
        const link = event.target.closest('a[data-quiz-link]');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) { return; }
        event.preventDefault();
        this.navigate(link.href, { method: 'GET' }, () => { window.location.assign(link.href); });
    }

    popState(event) {
        if (event.state && event.state.quiz) {
            this.navigate(window.location.href, { method: 'GET' }, () => window.location.reload(), false);
        }
    }

    async navigate(url, options, fallback, push = true) {
        this.flush(false);
        try {
            const response = await fetch(url, { ...options, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } });
            const html = await response.text();
            const page = new DOMParser().parseFromString(html, 'text/html');
            const frame = page.querySelector('[data-quiz-target="frame"]');
            if (!response.ok || !frame) {
                // Page hors tentative (résultat, expiration, erreur) : navigation classique.
                window.location.assign(response.url);
                return;
            }
            this.frameTarget.innerHTML = frame.innerHTML;
            this.frameTarget.dataset.question = frame.dataset.question ?? '';
            document.title = page.title;
            if (push) { window.history.pushState({ quiz: true }, '', response.url); }
            window.scrollTo({ top: 0 });
            if (this.hasHeadingTarget) { this.headingTarget.focus({ preventScroll: true }); }
        } catch (e) {
            fallback();
        }
    }
}
