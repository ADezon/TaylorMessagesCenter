document.addEventListener('alpine:init', () => {
    window.Alpine.data('conversationTimeline', () => ({
        observer: null,
        readTimer: null,
        followLatest: false,
        saving: false,

        init() {
            this.$nextTick(() => {
                const firstUnread = this.$el.querySelector('[data-unread-message]');

                if (firstUnread) {
                    const inset = firstUnread.getBoundingClientRect().top - this.$el.getBoundingClientRect().top;
                    this.$el.scrollTop += inset - 16;
                    this.onScroll();
                } else {
                    this.scrollToBottom();
                }

                this.observer = new MutationObserver(records => {
                    const addedMessage = records.some(record => Array.from(record.addedNodes)
                        .some(node => node instanceof Element && node.hasAttribute('data-message')));
                    if (addedMessage && this.followLatest) {
                        this.scrollToBottom();
                    } else {
                        this.scheduleRead();
                    }
                });
                this.observer.observe(this.$el, { childList: true, subtree: true });
                this.$watch('contactOpen', () => this.scheduleRead());
            });
        },

        destroy() {
            this.observer?.disconnect();
            clearTimeout(this.readTimer);
        },

        onScroll() {
            const { scrollHeight, scrollTop, clientHeight } = this.$el;
            this.followLatest = scrollHeight - scrollTop - clientHeight < 48;
            this.scheduleRead();
        },

        scrollToBottom() {
            this.$el.scrollTop = this.$el.scrollHeight;
            this.followLatest = true;
            this.scheduleRead();
        },

        scheduleRead() {
            clearTimeout(this.readTimer);
            this.readTimer = setTimeout(() => this.markVisibleMessages(), 500);
        },

        async markVisibleMessages() {
            if (document.hidden || this.saving || (this.contactOpen && !matchMedia('(min-width: 80rem)').matches)) {
                return;
            }

            const viewport = this.$el.getBoundingClientRect();
            const visibleIds = Array.from(this.$el.querySelectorAll('[data-unread-message]'))
                .filter(message => {
                    const bounds = message.getBoundingClientRect();
                    const visibleHeight = Math.min(bounds.bottom, viewport.bottom) - Math.max(bounds.top, viewport.top);
                    return visibleHeight > 0 && visibleHeight >= Math.min(bounds.height, viewport.height) / 2;
                })
                .slice(0, 100)
                .map(message => Number(message.dataset.unreadMessage));

            if (visibleIds.length === 0) {
                return;
            }

            this.saving = true;
            try {
                await this.$wire.markMessagesRead(visibleIds);
            } finally {
                this.saving = false;
            }
        },
    }));
});
