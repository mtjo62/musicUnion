<?php
// Test helper: exercises the save routines directly (no web server) to prove the lock checks live INSIDE them.
define("PRIVATE_DIR", $argv[1]);
require PRIVATE_DIR . "/src/app.php";
$pid = (int)$argv[2]; $uid = (int)$argv[3]; $vid = (int)$argv[4];
set_project_lock($pid, $uid, "uploads", true, "race");
set_project_lock($pid, $uid, "lyrics", true, "race");
try { create_version($pid, $uid, ["title"=>"x","stage"=>"Demo","note"=>"","tempo_key"=>"","ai_used"=>false,"ai_note"=>"","original_name"=>"a.mp3","stored_name"=>"zz.mp3","format"=>"mp3","size_bytes"=>10]); echo "create:NOT-BLOCKED\n"; }
catch (ProjectLockedException $e) { echo "create:locked\n"; }
$r = add_lyric_revision($pid, $uid, "race text", "", 0); echo "lyrics:" . $r["status"] . "\n";
try { remove_version_audio($vid, $uid); echo "remove:NOT-BLOCKED\n"; }
catch (ProjectLockedException $e) { echo "remove:locked\n"; }
set_project_lock($pid, $uid, "uploads", false, ""); set_project_lock($pid, $uid, "lyrics", false, "");
$r = add_lyric_revision($pid, $uid, "race text", "", 0); echo "lyrics-after-unlock:" . $r["status"] . "\n";
