import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['select', 'panel', 'content', 'guide'];

    connect() {
        this.refresh();
    }

    refresh() {
        const typeId = this.selectTarget.value;
        const guide = typeId
            ? this.guideTargets.find((node) => node.dataset.typeId === String(typeId))
            : null;

        if (!guide) {
            this.panelTarget.classList.add('hidden');
            this.contentTarget.replaceChildren();
            return;
        }

        this.panelTarget.classList.remove('hidden');
        this.contentTarget.replaceChildren(guide.content.cloneNode(true));
    }
}
