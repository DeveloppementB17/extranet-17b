import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['select', 'dialog', 'title', 'content', 'guide', 'openButton'];

    connect() {
        this.boundOnSelect = () => this.onSelectChange({ open: true });
        this.selectTarget.addEventListener('change', this.boundOnSelect);

        if (window.jQuery) {
            window.jQuery(this.selectTarget).on(
                'select2:select.select2TypeGuide',
                () => this.onSelectChange({ open: true }),
            );
            window.jQuery(this.selectTarget).on(
                'select2:clear.select2TypeGuide',
                () => this.onSelectChange({ open: false }),
            );
        }

        this.onSelectChange({ open: false });
    }

    disconnect() {
        this.selectTarget.removeEventListener('change', this.boundOnSelect);

        if (window.jQuery) {
            window.jQuery(this.selectTarget).off('.select2TypeGuide');
        }
    }

    onSelectChange({ open }) {
        const typeId = this.selectTarget.value;
        const selectedOption = this.selectTarget.selectedOptions?.[0];
        const guide = typeId
            ? this.guideTargets.find((node) => node.dataset.typeId === String(typeId))
            : null;

        if (this.hasOpenButtonTarget) {
            this.openButtonTarget.classList.toggle('hidden', !guide);
        }

        if (!guide) {
            this.contentTarget.replaceChildren();
            if (this.hasTitleTarget) {
                this.titleTarget.textContent = 'Guide du sujet';
            }
            this.close();
            return;
        }

        if (this.hasTitleTarget) {
            this.titleTarget.textContent = selectedOption?.text?.trim() || 'Guide du sujet';
        }
        this.contentTarget.replaceChildren(guide.content.cloneNode(true));

        if (open) {
            this.open();
        }
    }

    open() {
        if (!this.hasDialogTarget) {
            return;
        }
        if (!this.selectTarget.value) {
            return;
        }
        const guide = this.guideTargets.find(
            (node) => node.dataset.typeId === String(this.selectTarget.value),
        );
        if (!guide) {
            return;
        }
        this.dialogTarget.showModal();
    }

    close() {
        if (this.hasDialogTarget && this.dialogTarget.open) {
            this.dialogTarget.close();
        }
    }

    backdropClose(event) {
        if (event.target === this.dialogTarget) {
            this.close();
        }
    }
}
