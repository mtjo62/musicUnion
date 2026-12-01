# Step 8c: one click instead of tick-box + button

Your suggestion: for the project manager, approving and locking (or withdrawing and unlocking) should be one click, not a tick-box and a button.

## What changed
The approve and withdraw forms now have **two buttons** instead of a tick-box:
- Not approved yet: **Approve** and **Approve and lock uploads** (on a lyric revision: **Approve and lock the lyrics**). The second button only appears while that area is still open.
- Approved: **Withdraw approval** and **Withdraw and unlock uploads** (or **the lyrics**). The second button only appears while that area is locked.
Nothing else changes: same notes, same History entries, same "Locks" section for locking and unlocking on its own.

No database change, no settings.

## Install (1 file, overlay on step 8b)
- `collab_private/src/layout.php`
- Also in the zip: `ARCHITECTURE.md`, this file.

## Check these
1. [ ] On a version that is not approved, with uploads open: you see **Approve** and **Approve and lock uploads**. The second one approves AND locks uploads (the banner appears at the top).
2. [ ] On that same (now approved) version: **Withdraw approval** and **Withdraw and unlock uploads**. The second withdraws AND unlocks. The first only withdraws and the lock stays.
3. [ ] With uploads already locked, a version that is not approved shows only **Approve** (no lock button).
4. [ ] With nothing locked, an approved version shows only **Withdraw approval**.
5. [ ] Same on the lyrics page for a revision: **Approve and lock the lyrics** / **Withdraw and unlock the lyrics**.
