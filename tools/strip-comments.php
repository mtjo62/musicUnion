<?php declare(strict_types=1);
/**
 * FILE: tools/strip-comments.php  --  MAKE A COMMENT-FREE COPY OF musicUnion (optional; the source tree keeps all its comments)
 *
 * PURPOSE
 *   The source files are full of explanatory comments on purpose. If you want a smaller, comment-free copy to put on a server,
 *   this script writes one to a NEW folder. It never changes the source tree.
 *
 * USAGE (command line, PHP 8.1+ with the tokenizer extension, which is normal)
 *   php tools/strip-comments.php /path/to/new-empty-folder
 *   php tools/strip-comments.php /path/to/new-empty-folder --check     (also verify the copy; see below)
 *
 * WHAT IT DOES
 *   - Copies the whole project except .git, tests, tools, any data/ folder, config.php and zip files.
 *   - In every .php file under public_html/ and collab_private/ (and config.example.php is left alone, see below) it removes comments
 *     using PHP's own tokenizer, so a "//" inside a string or a URL is never mistaken for a comment. Layout whitespace is tidied.
 *   - In the two .js files it removes comments with a small scanner that understands quotes.
 *   - Each stripped file keeps ONE short line: the copyright and licence notice (the AGPL asks you to keep it).
 *   - NOT touched: config.example.php (its comments are the settings documentation), .htaccess files, style.css, README and the other
 *     documents, LICENSE.txt, terms.example.html.
 *
 * HOW IT CHECKS ITSELF (--check)
 *   For every PHP file it tokenizes the original and the copy, throws away comments and whitespace from both, and requires the two lists
 *   of tokens to be identical (so only comments and spacing differ). It also runs "php -l" on each copy. For a full check, run the
 *   test suite against the copy: REPO=/path/to/new-folder bash tests/run_all.sh
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

if (PHP_SAPI !== "cli") {
    exit("Run this from the command line.\n");
}

if (!function_exists("token_get_all")) {
    exit("PHP's tokenizer extension is missing; cannot strip comments safely.\n");
}

// Windows uses backslashes in paths; everything below compares paths with forward slashes, so normalise them first.
$root = str_replace("\\", "/", dirname(__DIR__));
$out = rtrim(str_replace("\\", "/", $argv[1] ?? ""), "/");
$check = in_array("--check", $argv, true);

if ($out === "" || str_starts_with($out, "--")) {
    exit("Usage: php tools/strip-comments.php /path/to/new-empty-folder [--check]\n");
}

if (is_dir($out) && count(array_diff(scandir($out) ?: [], [".", ".."])) > 0) {
    exit("The output folder must be new or empty: $out\n");
}

if (!is_dir($out) && !mkdir($out, 0755, true)) {
    exit("Could not create $out\n");
}

$notice = "/* musicUnion, Copyright (C) 2026 Mike Jordan. GNU Affero General Public License v3 or later. No warranty. See LICENSE. */";

// Remove comments from one PHP source text. Keeps the opening <?php declare line and adds the short licence notice.
// Whitespace is tidied ONLY between code tokens (never inside HTML or string literals), so Windows or Unix line endings and
// multi-line strings are safe: dropped comments leave blank runs, which are cut back to at most one blank line.
function strip_php(string $src, string $notice): string
{
    $tokens = token_get_all($src);
    $n = count($tokens);
    $out = "";
    $pending = "";   // whitespace waiting to be written (it may be followed by more whitespace once a comment is dropped)
    $first_doc_done = false;

    $flush = static function () use (&$out, &$pending): void {
        if ($pending !== "") {
            $w = preg_replace('/[ \t]+(\r?\n)/', '$1', $pending) ?? $pending;      // no trailing spaces left behind
            $w = preg_replace('/(\r?\n){3,}/', "\n\n", $w) ?? $w;                  // at most one blank line in a row
            $out .= $w;
            $pending = "";
        }
    };

    for ($i = 0; $i < $n; $i++) {
        $t = $tokens[$i];
        $id = is_array($t) ? $t[0] : null;
        $text = is_array($t) ? $t[1] : $t;

        // A PHP block that holds only comments and whitespace (the page templates use these for notes): drop it, including the newline PHP swallows after the closing tag.
        if ($id === T_OPEN_TAG) {
            $j = $i + 1;

            while ($j < $n && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $j++;
            }

            if ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_CLOSE_TAG && $j > $i + 1) {
                $i = $j;

                continue;
            }
        }

        if ($id === T_WHITESPACE) {
            $pending .= $text;

            continue;
        }

        if ($id === T_COMMENT || $id === T_DOC_COMMENT) {
            // The file header block comment becomes the one-line notice.
            if (!$first_doc_done && str_starts_with($text, "/*")) {
                $first_doc_done = true;
                $flush();
                $out .= $notice;
            }

            continue;
        }

        $flush();
        $out .= $text;
    }

    $flush();

    return $out;
}

// Remove // and /* */ comments from the small JavaScript files, understanding '...', "..." and `...` strings.
function strip_js(string $src, string $notice): string
{
    $out = "";
    $len = strlen($src);
    $i = 0;
    $first = true;

    while ($i < $len) {
        $c = $src[$i];
        $d = $i + 1 < $len ? $src[$i + 1] : "";

        if ($c === "'" || $c === "\"" || $c === "`") {
            $q = $c;
            $out .= $c;
            $i++;

            while ($i < $len && $src[$i] !== $q) {
                if ($src[$i] === "\\" && $i + 1 < $len) {
                    $out .= $src[$i] . $src[$i + 1];
                    $i += 2;

                    continue;
                }

                $out .= $src[$i];
                $i++;
            }

            if ($i < $len) {
                $out .= $src[$i];
                $i++;
            }
        } elseif ($c === "/" && $d === "/") {
            while ($i < $len && $src[$i] !== "\n") {
                $i++;
            }
        } elseif ($c === "/" && $d === "*") {
            $end = strpos($src, "*/", $i + 2);
            $i = $end === false ? $len : $end + 2;

            if ($first) {
                $out .= $notice;
                $first = false;
            }
        } else {
            $out .= $c;
            $i++;
        }
    }

    $lines = array_map("rtrim", explode("\n", $out));
    $clean = [];
    $blank = 0;

    foreach ($lines as $line) {
        $blank = $line === "" ? $blank + 1 : 0;

        if ($blank <= 1) {
            $clean[] = $line;
        }
    }

    return implode("\n", $clean);
}

// Token list without comments, whitespace and open/close tags, for the self-check. Runs of plain HTML are joined first, because dropping a
// comment-only PHP block makes the HTML on both sides of it one piece (the browser output is the same).
function token_signature(string $src): array
{
    $sig = [];
    $html = "";

    foreach (token_get_all($src) as $t) {
        if (is_array($t)) {
            if ($t[0] === T_INLINE_HTML) {
                $html .= $t[1];

                continue;
            }

            if (in_array($t[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE, T_OPEN_TAG, T_CLOSE_TAG], true)) {
                continue;
            }

            if ($html !== "") {
                $sig[] = "HTML:" . $html;
                $html = "";
            }

            $sig[] = $t[0] . ":" . $t[1];
        } else {
            if ($html !== "") {
                $sig[] = "HTML:" . $html;
                $html = "";
            }

            $sig[] = $t;
        }
    }

    if ($html !== "") {
        $sig[] = "HTML:" . $html;
    }

    return $sig;
}

$skip_dirs = [".git", "tests", "tools", "data", "__pycache__"];
$files = 0;
$stripped = 0;
$problems = [];
$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    static function (SplFileInfo $f) use ($skip_dirs): bool {
        return !($f->isDir() && in_array($f->getFilename(), $skip_dirs, true));
    }
));

foreach ($it as $file) {
    if (!$file->isFile()) {
        continue;
    }

    $path = str_replace("\\", "/", $file->getPathname());
    $rel = ltrim(substr($path, strlen($root)), "/");
    $name = $file->getFilename();

    if ($name === "config.php" || str_ends_with($name, ".zip") || str_ends_with($name, ".log") || $name === "PROJECT_LOG.md" || $name === "handoff_new.md") {
        continue;
    }

    $dest = $out . "/" . $rel;

    if (!is_dir(dirname($dest))) {
        mkdir(dirname($dest), 0755, true);
    }

    $src = (string)file_get_contents($path);
    $is_app = str_starts_with($rel, "public_html/") || str_starts_with($rel, "collab_private/");
    $files++;

    if ($is_app && str_ends_with($name, ".php")) {
        $new = strip_php($src, $notice);
        file_put_contents($dest, $new);
        $stripped++;

        if ($check) {
            if (token_signature($src) !== token_signature($new)) {
                $problems[] = "TOKENS DIFFER: $rel";
            }

            exec(escapeshellarg(PHP_BINARY) . " -l " . escapeshellarg($dest) . " 2>&1", $lint, $code);
            $lint = [];

            if ($code !== 0) {
                $problems[] = "SYNTAX ERROR: $rel";
            }
        }
    } elseif ($is_app && str_ends_with($name, ".js")) {
        file_put_contents($dest, strip_js($src, $notice));
        $stripped++;
    } else {
        file_put_contents($dest, $src);
    }

    @chmod($dest, $file->getPerms() & 0777);
}

if ($stripped === 0) {
    exit("Nothing was stripped: no PHP or JS files were found under public_html/ and collab_private/. Run this from a complete project folder.\n");
}

echo "Copied $files files; removed comments from $stripped PHP/JS files.\n";
echo "Output: $out\n";

if ($check) {
    if ($problems === []) {
        echo "CHECK OK: every PHP file has the same code tokens as the original and passes php -l.\n";
    } else {
        echo "CHECK FAILED:\n  " . implode("\n  ", $problems) . "\n";
        exit(1);
    }
}
