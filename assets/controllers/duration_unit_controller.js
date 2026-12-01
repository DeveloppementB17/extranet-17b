import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['value', 'unit', 'minutes', 'button'];

    connect() {
        this.boundKeydown = (event) => this.normalizeComma(event);
        this.valueTarget.addEventListener('keydown', this.boundKeydown);
        this.setActive(this.unitTarget.value || 'minutes');
        this.applyInputConstraints();
        this.sync();
    }

    disconnect() {
        this.valueTarget.removeEventListener('keydown', this.boundKeydown);
    }

    choose(event) {
        const nextUnit = event.currentTarget.dataset.unit;
        const previousUnit = this.unitTarget.value || 'minutes';
        this.convertValue(previousUnit, nextUnit);
        this.unitTarget.value = nextUnit;
        this.setActive(nextUnit);
        this.applyInputConstraints();
        this.sync();
    }

    sync() {
        const minutes = this.toMinutes();
        if (this.hasMinutesTarget) {
            this.minutesTarget.value = minutes === null ? '' : String(minutes);
        }
    }

    normalizeComma(event) {
        if (event.key !== ',') {
            return;
        }

        event.preventDefault();
        const field = this.valueTarget;
        const start = field.selectionStart;
        const end = field.selectionEnd;
        if (typeof start === 'number' && typeof end === 'number') {
            field.value = `${field.value.slice(0, start)}.${field.value.slice(end)}`;
            try {
                field.setSelectionRange(start + 1, start + 1);
            } catch {
                // type=number : setSelectionRange peut être indisponible
            }
        } else {
            const current = String(field.value ?? '');
            field.value = current.includes('.') ? current : `${current}.`;
        }
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    toMinutes() {
        const raw = parseFloat(String(this.valueTarget.value).replace(',', '.'));
        if (Number.isNaN(raw) || this.valueTarget.value === '') {
            return null;
        }

        return (this.unitTarget.value || 'minutes') === 'hours'
            ? Math.round(raw * 60)
            : Math.round(raw);
    }

    convertValue(fromUnit, toUnit) {
        const raw = parseFloat(String(this.valueTarget.value).replace(',', '.'));
        if (Number.isNaN(raw) || fromUnit === toUnit) {
            return;
        }

        const converted = fromUnit === 'minutes' ? raw / 60 : raw * 60;
        const precision = toUnit === 'hours' ? 2 : 0;
        this.valueTarget.value = converted.toFixed(precision).replace(/\.00$/, '');
    }

    applyInputConstraints() {
        const inHours = (this.unitTarget.value || 'minutes') === 'hours';
        if (inHours) {
            this.valueTarget.min = '0';
            this.valueTarget.step = '0.25';
            return;
        }

        this.valueTarget.min = '0';
        this.valueTarget.step = '1';
    }

    setActive(unit) {
        this.buttonTargets.forEach((btn) => {
            const active = btn.dataset.unit === unit;
            btn.classList.toggle('bg-black', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('shadow-sm', active);
            btn.classList.toggle('text-black', !active);
            btn.classList.toggle('text-slate-700', !active);
        });
    }
}
