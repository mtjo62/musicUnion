# Security policy

musicUnion is a small, volunteer-run project. Security reports are welcome and are taken seriously.

## Supported versions

Only the latest release gets fixes. If you run an older one, update first (see the "Updating" section of `INSTALL.md`) and check whether the problem is still there.

## Reporting a problem

Please do not open a public issue for a security problem.

Use GitHub's private reporting instead: open the **Security** tab of this repository and choose **Report a vulnerability**. That sends the report to the maintainer only.

A useful report says:
- what you found and where (file or page),
- the steps to reproduce it,
- the musicUnion version and the PHP version,
- what you think an attacker could do with it.

Do not include real passwords, real user data or the contents of anyone's `config.php`.

You can expect a reply as soon as the maintainer can manage, usually within a few days. This is a spare-time project, so there is no guaranteed response time. Fixes ship as a new release with a note in its upgrade file. Reporters are credited if they wish.

## What is in scope

- The application code in `collab_private/` and `public_html/collab/`.
- Documentation that would lead someone to an insecure setup.

## What is out of scope

- Settings and software on your own web host (the web server, PHP configuration, the host's firewall).
- Any demonstration site, which holds sample content only.
- Findings that need someone to already have hosting access to the files or the database. Whoever holds the hosting login can read everything in `collab_private/data/` by design, and the history is a record kept by the app, not a tamper-proof ledger.

## Hardening checklist for people running musicUnion

The security checklist in `INSTALL.md` (step 10) covers the essentials: keep `collab_private` outside the public folder, delete `setup.php` and any `recover.php`, use HTTPS, keep `setup_code` long and private, and consider a second owner. How the app protects itself is described in `DESIGN-DECISIONS.md` under "Security decisions".

Thank you for helping keep musicUnion safe for the people who use it.
