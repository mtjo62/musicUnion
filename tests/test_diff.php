<?php declare(strict_types=1);
$repo = getenv("REPO") ?: dirname(__DIR__);
require $repo . "/collab_private/src/helpers.php";
require $repo . "/collab_private/src/lyrics.php";
mt_srand(42);
$fail = 0; $n = 0;
$pool = ["a","b","c","d","","e","a","b"];   // repeats and blanks on purpose
for ($t = 0; $t < 3000; $t++) {
    $mk = function() use ($pool) { $len = mt_rand(0, 12); $o = []; for ($i=0;$i<$len;$i++) $o[] = $pool[mt_rand(0,count($pool)-1)]; return implode("\n", $o); };
    $old = $mk(); $new = $mk();
    $d = diff_lines($old, $new);
    $rebuiltOld = []; $rebuiltNew = [];
    foreach ($d as [$k, $line]) { if ($k !== "add") $rebuiltOld[] = $line; if ($k !== "del") $rebuiltNew[] = $line; }
    $n++;
    $eo = $old === "" ? [] : explode("\n", $old); $en = $new === "" ? [] : explode("\n", $new);
    if ($rebuiltOld !== $eo || $rebuiltNew !== $en) { $fail++; echo "FAIL old=[$old] new=[$new]\n"; }
    // identical -> no changes
    if ($old === $new) { foreach ($d as [$k]) if ($k !== "same") { $fail++; echo "FAIL identical shows change\n"; break; } }
}
// minimality spot check: one inserted line = exactly one add, zero del
$d = diff_lines("a\nb\nc", "a\nb\nX\nc");
$adds = count(array_filter($d, fn($r) => $r[0]==="add")); $dels = count(array_filter($d, fn($r) => $r[0]==="del"));
if ($adds !== 1 || $dels !== 0) { $fail++; echo "FAIL minimality insert\n"; }
$d = diff_lines("a\nb\nc", "a\nB\nc");
$adds = count(array_filter($d, fn($r) => $r[0]==="add")); $dels = count(array_filter($d, fn($r) => $r[0]==="del"));
if ($adds !== 1 || $dels !== 1) { $fail++; echo "FAIL minimality replace\n"; }
// max size timing
$big1 = implode("\n", array_map(fn($i) => "line $i", range(1, 500)));
$big2 = implode("\n", array_map(fn($i) => $i % 3 ? "line $i" : "changed $i", range(1, 500)));
$s = microtime(true); diff_lines($big1, $big2); $ms = (microtime(true)-$s)*1000;
echo "500-line worst-ish diff: " . round($ms) . " ms\n";
// normalize
$norm = normalize_lyrics("  \r\nline one   \r\n\tline two\t\n\n\nend \n\n");
if ($norm !== "line one\n line two\n\n\nend") { $fail++; echo "FAIL normalize: " . json_encode($norm) . "\n"; }
echo ($fail === 0 ? "diff/normalize: all $n random cases + spot checks passed\n" : "diff/normalize: $fail FAILURES\n");
