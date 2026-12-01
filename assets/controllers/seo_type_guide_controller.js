import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['select', 'dialog', 'title', 'content', 'guide', 'openButton'];

    connect() {
        if (this.hasSelectTarget) {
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
    }

    disconnect() {
        if (this.hasSelectTarget && this.boundOnSelect) {
            this.selectTarget.removeEventListener('change', this.boundOnSelect);
        }

        if (this.hasSelectTarget && window.jQuery) {
            window.jQuery(this.selectTarget).off('.select2TypeGuide');
        }
    }

    onSelectChange({ open }) {
        if (!this.hasSelectTarget) {
            return;
        }

        const typeId = this.selectTarget.value;
        const selectedOption = this.selectTarget.selectedOptions?.[0];
        this.prepareGuide(typeId, selectedOption?.text?.trim() || 'Guide du sujet');

        if (this.hasOpenButtonTarget) {
            this.openButtonTarget.classList.toggle('hidden', !this.hasPreparedGuide());
        }

        if (!this.hasPreparedGuide()) {
            this.close();
            return;
        }

        if (open) {
            this.openDialog();
        }
    }

    openFromTrigger(event) {
        event.preventDefault();
        event.stopPropagation();

        const trigger = event.currentTarget;
        const typeId = trigger.dataset.typeId;
        const typeName = trigger.dataset.typeName || 'Guide du sujet';

        this.prepareGuide(typeId, typeName);
        if (!this.hasPreparedGuide()) {
            return;
        }

        this.openDialog();
    }

    open() {
        if (this.hasSelectTarget) {
            const selectedOption = this.selectTarget.selectedOptions?.[0];
            this.prepareGuide(
                this.selectTarget.value,
                selectedOption?.text?.trim() || 'Guide du sujet',
            );
        }

        if (!this.hasPreparedGuide()) {
            return;
        }

        this.openDialog();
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

    prepareGuide(typeId, title) {
        this.preparedGuide = false;

        if (!typeId) {
            this.contentTarget.replaceChildren();
            if (this.hasTitleTarget) {
                this.titleTarget.textContent = 'Guide du sujet';
            }
            return;
        }

        const guide = this.guideTargets.find((node) => node.dataset.typeId === String(typeId));
        if (!guide) {
            this.contentTarget.replaceChildren();
            if (this.hasTitleTarget) {
                this.titleTarget.textContent = 'Guide du sujet';
            }
            return;
        }

        if (this.hasTitleTarget) {
            this.titleTarget.textContent = title;
        }
        this.contentTarget.replaceChildren(guide.content.cloneNode(true));
        this.preparedGuide = true;
    }

    hasPreparedGuide() {
        return this.preparedGuide === true;
    }

    openDialog() {
        if (!this.hasDialogTarget) {
            return;
        }
        this.dialogTarget.showModal();
    }
}
