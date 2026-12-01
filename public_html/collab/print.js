/*
 * FILE: print.js  --  ONE OF THE APP'S TWO TINY JAVASCRIPT FILES (the other is upload_check.js)
 *
 * PURPOSE
 *   Makes any element marked data-print open the browser's Print dialog. A button cannot print
 *   without JavaScript. Everything else in the app works without any script.
 *
 * HOW IT IS LOADED
 *   lyrics.php adds <script src="print.js"></script>. The site's Content-Security-Policy
 *   (src/app.php) allows scripts only from this site's own files (script-src 'self'), so inline
 *   scripts stay forbidden; this file is allowed because it is served from here.
 *
 * WHAT IT DOES NOT DO
 *   It sends nothing anywhere, reads nothing, and changes nothing on the page.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */
document.addEventListener("click", function (event) {
    var target = event.target;

    // Find the nearest element (the button itself, or something inside it) that is marked data-print.
    while (target && target !== document) {
        if (target.hasAttribute && target.hasAttribute("data-print")) {
            window.print();

            return;
        }

        target = target.parentNode;
    }
});
