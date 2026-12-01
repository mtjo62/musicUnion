/*
 * FILE: upload_check.js  --  SECOND (and last) JAVASCRIPT FILE: a friendly size check before an upload starts
 *
 * PURPOSE
 *   Some web hosts have a firewall that rejects any upload over a fixed size (often about 12.5 MB) with a
 *   bare "500 Internal Server Error" page BEFORE this app ever sees the request, so the app cannot explain it.
 *   This file compares the chosen file's size with the limit the page was given and, if it is too big,
 *   shows a plain message and stops the upload from starting. Nothing is uploaded, nothing is sent anywhere.
 *
 * HOW IT IS LOADED
 *   version_new.php adds <script src="upload_check.js"></script>. The form carries the limit in
 *   data-max-bytes and data-max-text. The page's CSP allows scripts only from this site's own files.
 *
 * IF JAVASCRIPT IS OFF
 *   Nothing changes: the server still checks the size when the upload arrives (version_new.php).
 *
 * THE LIMIT
 *   The form's limit is max_upload_bytes() (config max_upload_mb and PHP's own limits). If your host's firewall
 *   stops uploads earlier than that, set max_upload_mb in config.php a little below the host's limit.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */
(function () {
    var form = document.querySelector("form[data-max-bytes]");

    if (!form) {
        return;
    }

    var input = form.querySelector("input[type=file]");
    var box = document.getElementById("size-warning");
    var max = parseInt(form.getAttribute("data-max-bytes"), 10);
    var maxText = form.getAttribute("data-max-text") || "the limit";

    if (!input || !box || !(max > 0)) {
        return;
    }

    // Returns true when the chosen file is too big, and shows or hides the message to match.
    function tooBig() {
        var file = input.files && input.files[0];

        if (file && file.size > max) {
            var mb = (file.size / 1048576).toFixed(1);

            box.textContent = "That file is " + mb + " MB, and the limit here is " + maxText +
                " per file. Try FLAC or MP3, or ask the person who runs this site about the limit.";
            box.hidden = false;

            return true;
        }

        box.hidden = true;
        box.textContent = "";

        return false;
    }

    input.addEventListener("change", tooBig);

    form.addEventListener("submit", function (event) {
        if (tooBig()) {
            event.preventDefault();
            box.scrollIntoView({block: "nearest"});
        }
    });
})();
