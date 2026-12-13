# QA Tasks

Security and performance follow-up tasks from the general review.

- [x] Remove sensitive WhatsApp webhook payload/header logging.
- [x] Authorize the Livewire message composer action before queueing outbound messages.
- [x] Restrict conversation broadcast channels to users who should see operational conversation data.
- [x] Harden Reverb defaults with explicit allowed origins and rate limiting.
- [x] Schedule Horizon metrics snapshots.
- [x] Add database indexes for conversation inbox queries and webhook cleanup.
- [x] Update vulnerable HTTP dependencies reported by `composer audit`.
- [x] Update tests for signed WhatsApp webhooks and the new authorization/index behavior.
- [x] Run formatter and targeted automated tests.
