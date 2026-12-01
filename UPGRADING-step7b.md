# Step 7b: small email and member-list improvements

Back up collab_private/data/ first (habit). No database change, no config change needed.
Upload these over the old copies:

collab_private/src/: mail.php, notify.php
public_html/collab/: project.php, email.php
config.example.php (reference only, nothing to upload)

## What's new
- **Reply-To (optional):** add `"mail_reply_to" => "you@yourdomain.com",` to config.php to send replies
  somewhere other than the From address. Leave it out and replies go to `mail_from`. An invalid address is ignored.
- **Unsubscribe link in digest emails:** each digest now carries a `List-Unsubscribe` header pointing to
  your Account page (needs `base_url` set). Mail apps such as Gmail then show an "Unsubscribe" link, so people
  don't have to mark the message as spam. The test email doesn't carry it.
- **Member emails are links:** on a project page, a member's email is a `mailto:` link that opens your mail program.
- **Email page:** a new "Replies go to" row.
- Already in place, unchanged: the From name (`mail_from_name`) and the `Auto-Submitted: auto-generated` header.
  I deliberately did not add `Precedence: bulk`, because it labels the message as bulk mail and can hurt delivery.

## Check these
1. Email page shows "Replies go to" (your mail_from unless you set mail_reply_to).
2. Set mail_reply_to to a different address, press "Send a test email", open "Show original" in Gmail:
   the Reply-To line shows that address. Remove the setting and the Reply-To line disappears.
3. Trigger a digest ("Check for news and email people now" with a second account's change). In Gmail's
   "Show original" the headers include List-Unsubscribe with your /account.php link; Gmail may show
   an "Unsubscribe" link beside the sender.
4. Project page: each member's email is a link; clicking opens a new message to them.
5. Everything else still works.

Tested: a real PHP 8.3 server with a fake mail server: 8 new email checks and 1 for the member links, plus
the earlier suites (56 email, 62 for step 7, 203 app). Not tested: your mail host.
