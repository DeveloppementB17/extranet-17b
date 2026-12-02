import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['managedBlock', 'accessibleBlock', 'seoAccessBlock', 'roleSelect', 'entrepriseSelect'];

    static values = {
        agencyEntrepriseId: Number,
    };

    connect() {
        this.toggle();
    }

    toggle() {
        const role = this.roleSelectTarget.value;
        const is17bStaff = role === 'ROLE_17B_ADMIN' || role === 'ROLE_17B_USER';
        const isCustomer = role === 'ROLE_CUSTOMER_ADMIN' || role === 'ROLE_CUSTOMER_USER';

        this.managedBlockTarget.classList.toggle('hidden', !is17bStaff);
        this.managedBlockTarget.querySelectorAll('input[type="checkbox"]').forEach((input) => {
            input.disabled = !is17bStaff;
        });

        if (this.hasAccessibleBlockTarget) {
            this.accessibleBlockTarget.classList.toggle('hidden', !isCustomer);
            this.accessibleBlockTarget.querySelectorAll('input[type="checkbox"]').forEach((input) => {
                input.disabled = !isCustomer;
                if (!isCustomer) {
                    input.checked = false;
                }
            });
        }

        if (this.hasSeoAccessBlockTarget) {
            this.seoAccessBlockTarget.classList.toggle('hidden', !is17bStaff);
            this.seoAccessBlockTarget.querySelectorAll('input[type="checkbox"]').forEach((input) => {
                input.disabled = !is17bStaff;
                if (!is17bStaff) {
                    input.checked = false;
                }
            });
        }

        if (is17bStaff && this.hasAgencyEntrepriseIdValue && this.hasEntrepriseSelectTarget) {
            const value = String(this.agencyEntrepriseIdValue);
            const select = this.entrepriseSelectTarget;
            select.value = value;

            if (window.jQuery?.(select).data('select2')) {
                window.jQuery(select).val(value).trigger('change');
            }
        }
    }
}
