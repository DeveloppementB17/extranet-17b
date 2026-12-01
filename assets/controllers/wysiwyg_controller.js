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
        mode: { type: String, default: 'simple' },
    };

    connect() {
        this.editorId = this.element.id || `wysiwyg-${Math.random().toString(36).slice(2, 10)}`;
        if (!this.element.id) {
            this.element.id = this.editorId;
        }

        const isFull = this.modeValue === 'full';
        const config = isFull
            ? {
                  menubar: 'edit insert format table tools',
                  statusbar: true,
                  height: this.heightValue || 480,
                  plugins:
                      'lists link autolink table code codesample image media charmap preview searchreplace visualblocks wordcount fullscreen accordion',
                  toolbar:
                      'undo redo | blocks fontsize | bold italic underline strikethrough | forecolor backcolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image media table codesample accordion | removeformat | code preview fullscreen',
                  toolbar_mode: 'sliding',
                  block_formats: 'Paragraphe=p; Titre 2=h2; Titre 3=h3; Titre 4=h4; Citation=blockquote; Preformaté=pre',
                  image_title: true,
                  automatic_uploads: false,
                  file_picker_types: 'image',
              }
            : {
                  menubar: false,
                  statusbar: false,
                  height: this.heightValue,
                  plugins: 'lists link autolink',
                  toolbar: 'bold italic underline | bullist numlist | link | removeformat',
              };

        loadTinyMce()
            .then((tinymce) => {
                tinymce.remove(`#${this.editorId}`);
                tinymce.init({
                    selector: `#${this.editorId}`,
                    license_key: 'gpl',
                    branding: false,
                    promotion: false,
                    content_style: 'body { font-family: Inter, Proxima Nova, sans-serif; font-size: 15px; line-height: 1.5; }',
                    ...config,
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
