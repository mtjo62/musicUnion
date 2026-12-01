# Upgrading from step 1 to step 2

Upload these, replacing the old copies. Your data is kept: the new tables are added
automatically the first time any page loads (migration 2).

collab_private/src/: app.php, db.php, helpers.php, projects.php (new)
public_html/collab/: index.php, project.php (new), project_new.php (new), style.css

NOT included on purpose: config.php (it holds your setup code and cookie settings) and
setup.php (should already be deleted). In your existing collab_private/config.php, change
one line to show the new name in the interface:

    "app_name" => "musicUnion",

What's new
- Any member can create a project; the creator is its first member.
- The creator adds people (existing accounts only) and can remove members.
- Projects are visible only to their members; anyone else gets a 404.
- Start page lists your projects, newest activity first, with a "New" badge when someone
  else has done something since you last opened it.
- Pause: the creator can pause with an optional return date and note. It shows a banner
  and blocks nothing.

Status: not run. The schema and queries were tested in SQLite; the PHP got a bracket check only.
Back up collab_private/data/app.sqlite before upgrading.
