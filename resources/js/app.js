const registerTemplateIdentifierSync = () => {
    if (!window.Alpine || window.__templateIdentifierSyncRegistered) {
        return;
    }

    window.__templateIdentifierSyncRegistered = true;

    window.Alpine.data('templateIdentifierSync', (initial = {}) => ({
        isEditing: Boolean(initial.isEditing),
        slugEdited: Boolean(initial.slugEdited),
        keyEdited: Boolean(initial.keyEdited),

        slugify(value) {
            return (value || '')
                .toString()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLowerCase()
                .trim()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '');
        },

        applyIdentifier(field, refName, value) {
            this.$wire.set(field, value, false);
            if (this.$refs[refName]) {
                this.$refs[refName].value = value;
            }
        },

        syncFromName(value) {
            if (this.isEditing) {
                return;
            }

            const generated = this.slugify(value);

            if (!this.slugEdited) {
                this.applyIdentifier('slug', 'slugInput', generated);
            }

            if (!this.keyEdited) {
                this.applyIdentifier('template_key', 'keyInput', generated);
            }
        },

        handleIdentifierInput(type, value) {
            const target = {
                slug: {
                    field: 'slug',
                    flag: 'slugEdited',
                    wireFlag: 'slugManuallyEdited',
                    ref: 'slugInput',
                },
                key: {
                    field: 'template_key',
                    flag: 'keyEdited',
                    wireFlag: 'templateKeyManuallyEdited',
                    ref: 'keyInput',
                },
            }[type];

            if (!target) {
                return;
            }

            if ((value || '').trim() === '' && !this.isEditing) {
                const generated = this.slugify(this.$refs.nameInput?.value || '');
                this[target.flag] = false;
                this.$wire.set(target.wireFlag, false, false);
                this.applyIdentifier(target.field, target.ref, generated);

                return;
            }

            this[target.flag] = true;
            this.$wire.set(target.wireFlag, true, false);
        },

        resetFromName() {
            const generated = this.slugify(this.$refs.nameInput?.value || '');
            this.slugEdited = false;
            this.keyEdited = false;
            this.$wire.set('slugManuallyEdited', false, false);
            this.$wire.set('templateKeyManuallyEdited', false, false);
            this.applyIdentifier('slug', 'slugInput', generated);
            this.applyIdentifier('template_key', 'keyInput', generated);
        },
    }));
};

document.addEventListener('alpine:init', registerTemplateIdentifierSync);
registerTemplateIdentifierSync();
