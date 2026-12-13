import { chatAttachments } from './chat-attachments';
import chatEmojis from './chat-emojis';

const normalizeSearch = (text) => text.toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu, '');

const emojiGroups = Object.entries(chatEmojis).map(([label, entries]) => ({
    label,
    emojis: entries.map(([symbol, name, keywords]) => ({
        symbol,
        name,
        searchText: normalizeSearch(`${symbol} ${name} ${keywords}`),
    })),
}));

document.addEventListener('alpine:init', () => {
    window.Alpine.data('chatMessageComposer', () => ({
        ...chatAttachments(),
        emojiPickerOpen: false,
        emojiQuery: '',
        emojiLimitReached: false,

        get matchingEmojiGroups() {
            const terms = normalizeSearch(this.emojiQuery).trim().split(/\s+/);

            return emojiGroups
                .map(({ label, emojis }) => ({
                    label,
                    emojis: emojis.filter(({ searchText }) => terms.every(term => searchText.includes(term))),
                }))
                .filter(({ emojis }) => emojis.length > 0);
        },

        toggleEmojiPicker() {
            if (this.emojiPickerOpen) {
                this.closeEmojiPicker();
                return;
            }

            this.emojiQuery = '';
            this.emojiLimitReached = false;
            this.emojiPickerOpen = true;
            this.$nextTick(() => this.$refs.emojiSearch?.focus({ preventScroll: true }));
        },

        closeEmojiPicker() {
            this.emojiPickerOpen = false;
            this.$refs.message.focus({ preventScroll: true });
        },

        insertEmoji(symbol) {
            if (this.sending) {
                return;
            }

            const message = this.$refs.message;
            const { selectionStart, selectionEnd, maxLength, value } = message;

            if (maxLength >= 0 && value.length - (selectionEnd - selectionStart) + symbol.length > maxLength) {
                this.emojiLimitReached = true;
                return;
            }

            message.setRangeText(symbol, selectionStart, selectionEnd, 'end');
            message.dispatchEvent(new Event('input', { bubbles: true }));
        },
    }));
});
