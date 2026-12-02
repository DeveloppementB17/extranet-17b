import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['managedBlock', 'accessibleBlock', 'accessibleSelect', 'seoAccessBlock', 'roleSelect', 'entrepriseSelect'];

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
            if (this.hasAccessibleSelectTarget) {
                this.syncAccessibleSelect(isCustomer);
            }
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

    syncAccessibleSelect(isCustomer) {
        const select = this.accessibleSelectTarget;
        const $select = window.jQuery?.(select);

        if (!isCustomer) {
            Array.from(select.options).forEach((option) => {
                option.selected = false;
            });
            if ($select?.data('select2')) {
                $select.val(null).trigger('change');
                $select.select2('destroy');
                delete select.dataset.select2Initialized;
            }
            select.disabled = true;

            return;
        }

        select.disabled = false;
        if (!window.jQuery?.fn?.select2) {
            return;
        }

        if (select.dataset.select2Initialized === '1' && window.jQuery(select).data('select2')) {
            return;
        }

        window.jQuery(select).select2({
            width: '100%',
            placeholder: select.getAttribute('data-placeholder') || 'Rechercher et sélectionner des entreprises',
            allowClear: true,
            closeOnSelect: false,
        });
        select.dataset.select2Initialized = '1';
    }
}
