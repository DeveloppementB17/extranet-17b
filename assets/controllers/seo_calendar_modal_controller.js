import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['dialog', 'title', 'body', 'dayTemplate'];

    connect() {
        this.currentDate = null;
        this.currentLabel = null;
        this.boundKeydown = (event) => {
            if (event.key === 'Escape' && this.dialogTarget.open) {
                this.close();
            }
        };
        document.addEventListener('keydown', this.boundKeydown);
    }

    disconnect() {
        document.removeEventListener('keydown', this.boundKeydown);
    }

    openDay(event) {
        const button = event.currentTarget;
        const date = button.dataset.date;
        const label = button.dataset.dateLabel || date;
        const template = this.dayTemplateTargets.find((node) => node.dataset.date === date);
        if (!template) {
            return;
        }

        this.currentDate = date;
        this.currentLabel = label;
        this.titleTarget.textContent = label;
        this.bodyTarget.replaceChildren(template.content.cloneNode(true));
        this.dialogTarget.showModal();
    }

    async edit(event) {
        event.preventDefault();
        const url = event.currentTarget.href;
        this.titleTarget.textContent = 'Modifier l’intervention';
        this.bodyTarget.innerHTML = '<p class="px-1 py-6 text-center text-sm text-slate-500">Chargement…</p>';

        try {
            const response = await fetch(url, {
                headers: {
                    Accept: 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            this.bodyTarget.innerHTML = await response.text();
            document.dispatchEvent(new CustomEvent('app:searchable-selects:init'));
        } catch {
            this.bodyTarget.innerHTML = '<p class="px-1 py-6 text-center text-sm text-red-700">Impossible de charger le formulaire.</p>';
        }
    }

    async submit(event) {
        event.preventDefault();
        const form = event.target;
        const submitButton = form.querySelector('[type="submit"]');
        if (submitButton) {
            submitButton.disabled = true;
        }

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    Accept: 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (response.redirected) {
                window.location.href = response.url;
                return;
            }

            if (response.ok || response.status === 422) {
                this.titleTarget.textContent = 'Modifier l’intervention';
                this.bodyTarget.innerHTML = await response.text();
                document.dispatchEvent(new CustomEvent('app:searchable-selects:init'));
                return;
            }

            throw new Error(`HTTP ${response.status}`);
        } catch {
            this.bodyTarget.innerHTML = '<p class="px-1 py-6 text-center text-sm text-red-700">Enregistrement impossible. Réessaie.</p>';
        } finally {
            if (submitButton) {
                submitButton.disabled = false;
            }
        }
    }

    backToDay(event) {
        event.preventDefault();
        if (!this.currentDate) {
            this.close();
            return;
        }

        const template = this.dayTemplateTargets.find((node) => node.dataset.date === this.currentDate);
        if (!template) {
            this.close();
            return;
        }

        this.titleTarget.textContent = this.currentLabel || this.currentDate;
        this.bodyTarget.replaceChildren(template.content.cloneNode(true));
    }

    close() {
        this.dialogTarget.close();
    }

    backdropClose(event) {
        if (event.target === this.dialogTarget) {
            this.close();
        }
    }
}
