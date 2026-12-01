# Step 8b: two fixes after the first test of step 8

> Note: the "Also unlock" tick-box described below was replaced by plain buttons in **step 8c** (see UPGRADING-step8c.md). Everything else here still applies.

## What changed
1. **Withdrawing an approval can now unlock too.** If a lock is on (for example the "Also lock uploads" you ticked when approving), the **Withdraw approval** form shows an **Also unlock uploads** (or **the lyrics**) tick-box. It starts ticked when the lock was made together with that same approval, and unticked when the lock was set separately. Also: the lock banner now has a **Go to the Locks section to unlock it** link for the creator (project page and lyrics page).
2. **"Nothing to send" now explains itself.** The usual cause is that the other member has email alerts switched off on their Account page: people with alerts off are never counted as waiting, so there is no "Others haven't been told yet" banner and nothing to email. Now:
   - **Email page > Check for news and email people now** says why and names who is not counted, for example: *Nothing to send. Everyone who has email alerts on has already seen the latest changes or been emailed about them. Not counted because their email alerts are off (or the account is switched off): Bob. Each person can turn alerts on under Account.*
   - **Email an update now** (project page) says: *Nothing was sent: nobody else in this project has email alerts turned on.*
   - After you approve something, the message only mentions the "Email an update now" button when that button can actually appear.

No database change, no new settings.

## Install (5 files, overlay on step 8)
- `collab_private/src/`: `notify.php`, `layout.php`
- `public_html/collab/`: `approve.php`, `lyrics.php`, `project.php`
- Also in the zip: `ARCHITECTURE.md`, this file.

## Check these
1. [ ] Approve a version with **Also lock uploads** ticked. Open the project page: the version's form now says **Also unlock uploads**, already ticked. Press **Withdraw approval**: uploads are unlocked and the message says so. The History shows "unlocked uploads".
2. [ ] Do it again but **untick** the box before withdrawing: the approval is withdrawn and uploads stay locked.
3. [ ] Lock uploads from the **Locks** section, approve a version without ticking anything, and open its withdraw form: **Also unlock uploads** is NOT ticked.
4. [ ] While something is locked, the banner at the top of the project page (creator only) has a **Go to the Locks section to unlock it** link that jumps to the Locks section.
5. [ ] Your own check: look at **People / Account** and see whether the other member has **email alerts** ticked. If they are off, "Nothing to send" is now explained by name; tick them on and the **Others haven't been told yet** banner and **Email an update now** button appear after the next change.
