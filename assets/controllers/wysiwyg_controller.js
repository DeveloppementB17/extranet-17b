import { Controller } from '@hotwired/stimulus';

let tinymceLoader = null;

const loadTinyMce = () => {
    if (window.tinymce) {
        return Promise.resolve(window.tinymce);
    }

    if (tinymceLoader) {
        return tinymceLoader;
    }

    tinymceLoader = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://cdn.jsdelivr.net/npm/tinymce@7.6.0/tinymce.min.js';
        script.referrerPolicy = 'origin';
        script.onload = () => resolve(window.tinymce);
        script.onerror = () => reject(new Error('Impossible de charger TinyMCE.'));
        document.head.appendChild(script);
    });

    return tinymceLoader;
};

export default class extends Controller {
    static values = {
        height: { type: Number, default: 280 },
    };

    connect() {
        this.editorId = this.element.id || `wysiwyg-${Math.random().toString(36).slice(2, 10)}`;
        if (!this.element.id) {
            this.element.id = this.editorId;
        }

        loadTinyMce()
            .then((tinymce) => {
                tinymce.remove(`#${this.editorId}`);
                tinymce.init({
                    selector: `#${this.editorId}`,
                    license_key: 'gpl',
                    menubar: false,
                    branding: false,
                    statusbar: false,
                    height: this.heightValue,
                    plugins: 'lists link autolink',
                    toolbar: 'bold italic underline | bullist numlist | link | removeformat',
                    content_style: 'body { font-family: Inter, Proxima Nova, sans-serif; font-size: 15px; }',
                    setup: (editor) => {
                        this.editor = editor;
                        editor.on('change keyup', () => editor.save());
                    },
                });
            })
            .catch(() => {
                // Fallback : le textarea natif reste utilisable.
            });

        this.boundBeforeSubmit = () => {
            if (this.editor) {
                this.editor.save();
            }
        };
        this.element.form?.addEventListener('submit', this.boundBeforeSubmit);
    }

    disconnect() {
        this.element.form?.removeEventListener('submit', this.boundBeforeSubmit);
        if (window.tinymce && this.editorId) {
            window.tinymce.remove(`#${this.editorId}`);
        }
        this.editor = null;
    }
}
