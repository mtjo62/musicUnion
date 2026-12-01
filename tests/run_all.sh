#!/bin/bash
# FILE: tests/run_all.sh  --  run every musicUnion test suite, each against a fresh copy of the app
# USAGE:   bash tests/run_all.sh            (from the repo root; or from anywhere)
# NEEDS:   php (8.1+ with pdo_sqlite), python3 with the "requests" package, openssl, unzip.
#          test_print.py, test_step11b.py, test_step11f.py and test_step11g.py also need Playwright for Python with Chromium;
#          they are skipped automatically when it is not installed.
# To run only some suites: SUITES="step14 step15" bash tests/run_all.sh
# Each suite prints PASS/FAIL lines; this script prints one summary line per suite and exits non-zero if anything failed.
HERE="$(cd "$(dirname "$0")" && pwd)"
export REPO="${REPO:-$(cd "$HERE/.." && pwd)}"
export TMPD="${TMPD:-$(mktemp -d)}"
export SITE="$TMPD/site"
cd "$TMPD" || exit 1   # run from the scratch folder so screenshots and PDFs the browser tests write do not land in the repository
fail=0
have_pw=0; python3 -c "import playwright" 2>/dev/null && have_pw=1
for t in ${SUITES:-app formats mail print recover robots step7 step7d step7e step8 step9 step10 step10b step11 step11b step11d step11f step11g step12 step13 step13e step14 step15 step19 step22 strip}; do
    if [ "$have_pw" = 0 ] && grep -q "playwright" "$HERE/test_$t.py"; then echo "$t: skipped (Playwright not installed)"; continue; fi
    bash "$HERE/run_site.sh" "$SITE" >/dev/null 2>&1
    out=$(timeout 600 python3 "$HERE/test_$t.py" 2>&1); code=$?
    p=$(echo "$out" | grep -c '^PASS'); f=$(echo "$out" | grep -c '^FAIL')
    echo "$t: $p pass, $f fail"
    if [ "$f" != 0 ] || [ "$code" != 0 ]; then fail=1; echo "$out" | grep '^FAIL' | head -5; fi
done
out=$(php "$HERE/test_diff.php" 2>&1 | tail -1); echo "diff: $out"
pkill -f "php -S 127.0.0.1:8099" 2>/dev/null
echo; [ "$fail" = 0 ] && echo "ALL SUITES PASSED" || echo "SOME SUITES FAILED"
exit $fail
