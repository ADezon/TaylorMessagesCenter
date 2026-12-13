export function chatAttachments() {
    return {
        attachment: null,
        attachmentUploaded: false,
        attachmentError: '',
        sending: false,

        selectAttachment(files) {
            if (this.sending || files.length === 0) {
                return;
            }

            if (files.length > 1) {
                this.attachmentError = 'Adjunta un solo archivo por mensaje.';
                return;
            }

            this.attachment = files[0];
            this.attachmentUploaded = false;
            this.attachmentError = '';
            this.emojiPickerOpen = false;
        },

        clearAttachment() {
            this.attachment = null;
            this.attachmentUploaded = false;
            this.attachmentError = '';
        },

        async submitChatMessage() {
            if (this.sending) {
                return;
            }

            const maxBytes = Number(this.$refs.attachmentInput.dataset.maxBytes);

            if (this.attachment?.size > maxBytes) {
                const maxMegabytes = new Intl.NumberFormat('es-ES', { maximumFractionDigits: 1 })
                    .format(maxBytes / 1024 ** 2);
                this.attachmentError = `El archivo supera el límite de ${maxMegabytes} MB.`;
                return;
            }

            this.attachmentError = '';
            this.sending = true;

            try {
                if (this.attachment && !this.attachmentUploaded) {
                    await new Promise((resolve, reject) => {
                        this.$wire.$upload('attachment', this.attachment, resolve, reject);
                    });
                    this.attachmentUploaded = true;
                } else if (!this.attachment && this.$wire.attachment !== null) {
                    this.$wire.$set('attachment', null, false);
                }

                await this.$wire.sendMessage();
            } catch {
                this.attachmentError = 'No se pudo enviar el mensaje. Inténtalo de nuevo.';
            } finally {
                this.sending = false;
            }
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('chatAttachmentDropZone', () => ({
        fileDragDepth: 0,

        isFileDrag(event) {
            return Array.from(event.dataTransfer?.types ?? []).includes('Files');
        },

        get attachmentButton() {
            return this.$root.querySelector('[data-chat-attach]:enabled');
        },

        enterFileDropZone(event) {
            if (this.isFileDrag(event)) {
                event.preventDefault();
                this.fileDragDepth++;
            }
        },

        leaveFileDropZone() {
            this.fileDragDepth = Math.max(0, this.fileDragDepth - 1);
        },

        allowFileDrop(event) {
            if (this.isFileDrag(event)) {
                event.preventDefault();
                event.dataTransfer.dropEffect = this.attachmentButton ? 'copy' : 'none';
            }
        },

        dropAttachment(event) {
            this.fileDragDepth = 0;

            if (!this.isFileDrag(event) && !event.dataTransfer?.files.length) {
                return;
            }

            event.preventDefault();
            this.attachmentButton?.dispatchEvent(new CustomEvent('chat-file-dropped', {
                detail: event.dataTransfer.files,
            }));
        },
    }));
});
