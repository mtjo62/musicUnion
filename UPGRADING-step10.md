# Step 10: tasks

## What changed
- Under each member's name on the project page: **Assign task**. It opens a small box (title, optional note, optional due date) and **Give task**. Any member can give a task to any member, themselves included.
- A **Tasks** section on the project page lists open tasks first, then done ones, with who it is for, who gave it, and an **Overdue** marker when the due date has passed.
- **Your open tasks** boxes on the project page and on the start page (soonest due first), each with a **Done** button.
- **Who can mark a task done or reopen it:** the person it's for, the person who gave it, and the project creator.
- Tasks count as news, like uploads: the "N new" badge, "Since your last visit", the "Others haven't been told yet" banner and the update email (sent when someone presses "Email an update now"). Your own tasks never count as news for you.
- Tasks appear in the Project history and as `tasks.txt` in the archive zip. Locks don't affect tasks. Nothing is edited or deleted: done/reopen are new records.

**Database change:** migration 12 adds two tables (runs by itself on first page load). **Back up `collab_private/data/` first.**

## Install (overlay on step 9 + 9b)
- `collab_private/src/tasks.php` (new), `app.php`, `db.php`, `history.php`, `projects.php`, `layout.php`, `archive.php`
- `public_html/collab/task.php` (new), `project.php`, `index.php`, `history.php`, `style.css`
- Also in the zip: `README.md`, `ARCHITECTURE.md`, `PROJECT_LOG.md`, this file.
All files in the zip must be uploaded together (they depend on each other).

## Check these
1. [ ] Project page: under a member's name, click **Assign task**, enter a title (and try a note and a due date), press **Give task**. It appears under Tasks.
2. [ ] Give yourself a task: the message says it was added to your list, and it shows in **Your open tasks**.
3. [ ] Log in as the other member: the start page shows "N new" for the project, and the project page shows the task in "Since your last visit" and in their **Your open tasks** box.
4. [ ] A task with a past due date shows **Overdue**.
5. [ ] Press **Done** as the assignee: it moves to Done (struck through, "done by ... on ..."). Press **Reopen**: it's open again.
6. [ ] The start page's **Your open tasks** box lists tasks from all your projects; **Done** there returns you to the start page.
7. [ ] Project history shows "gave Bob a task: ...", "marked a task done", "reopened a task".
8. [ ] Press "Email an update now" (with alerts on for the other person): the email mentions the task.
9. [ ] Download the project archive: `tasks.txt` is in the zip and lists open and done tasks.
10. [ ] Pages still work on a project with no tasks (the Tasks section says "No tasks yet").
