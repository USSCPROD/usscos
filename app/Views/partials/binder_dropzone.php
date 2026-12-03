<?php /* The drag-and-drop behaviour for every file input on a binder. Shared, so the
         quote's forms behave exactly like the order's. */ ?>
<script>
/*
 * Drag a file onto the box instead of hunting through a file dialog. Used by the
 * artwork forms and by the binder's document upload, which takes several at once.
 *
 * Progressive enhancement, deliberately: the real <input type="file"> stays in the form
 * and is only hidden once this runs, so the page still works without it. The drop zone
 * does not upload anything by itself — it puts the file INTO that input, so the upload
 * is the same POST, with the same validation and the same size limit behind it.
 */
(function () {
    var inputs = document.querySelectorAll('input[type="file"][data-drop]');

    if (!inputs.length || typeof DataTransfer === 'undefined') {
        return;     // no DataTransfer, no way to hand a dropped file to the form
    }

    Array.prototype.forEach.call(inputs, function (input) {
        var idle  = 'border:2px dashed #cbd5e1;background:#fff;color:#6b7280';
        var over  = 'border:2px dashed #0A3D91;background:#eff6ff;color:#0A3D91';
        var ready = 'border:2px solid #bbf7d0;background:#f0fdf4;color:#166534';

        var zone = document.createElement('div');
        zone.className = 'js-dropzone';
        zone.setAttribute('role', 'button');
        zone.setAttribute('tabindex', '0');

        var many   = input.multiple;
        var prompt = input.getAttribute('data-drop') || 'Drop a file here';
        var hint   = '<span style="font-size:.78rem;opacity:.75;display:block;margin-top:.15rem">'
                   + (many ? 'or click to choose them — several at once is fine' : 'or click to choose one')
                   + '</span>';

        function paint(css, html) {
            zone.setAttribute('style', css + ';border-radius:8px;padding:.85rem 1rem;text-align:center;'
                + 'font-size:.85rem;cursor:pointer;transition:background .12s,border-color .12s');
            zone.innerHTML = html;
        }

        function showIdle() {
            paint(idle, '<strong>' + prompt + '</strong>' + hint);
        }

        function showFiles(files) {
            // Said in whole KB or MB: nobody needs three decimal places of a proof.
            var bytes = 0, names = [], i;

            for (i = 0; i < files.length; i++) {
                bytes += files[i].size;
                names.push(files[i].name.replace(/[<>&]/g, ''));
            }

            var size = bytes > 1048576
                ? (bytes / 1048576).toFixed(1) + ' MB'
                : Math.max(1, Math.round(bytes / 1024)) + ' KB';

            // Every name, not "3 files" — the whole reason to look is to catch the
            // screenshot that got dragged in alongside the PO.
            paint(ready, '<strong>' + names.join('<br>') + '</strong>'
                + '<span style="font-size:.78rem;opacity:.8;display:block;margin-top:.15rem">'
                + (names.length > 1 ? names.length + ' files, ' : '') + size
                + ' — click to choose ' + (many ? 'different ones' : 'a different file') + '</span>');
        }

        showIdle();
        input.parentNode.insertBefore(zone, input);
        input.style.display = 'none';

        zone.addEventListener('click', function () { input.click(); });
        zone.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); }
        });

        ['dragenter', 'dragover'].forEach(function (name) {
            zone.addEventListener(name, function (e) {
                e.preventDefault();
                e.stopPropagation();
                paint(over, '<strong>Let go to attach it</strong>');
            });
        });

        ['dragleave', 'dragend'].forEach(function (name) {
            zone.addEventListener(name, function (e) {
                e.preventDefault();
                if (input.files && input.files.length) { showFiles(input.files); } else { showIdle(); }
            });
        });

        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            e.stopPropagation();

            var dropped = e.dataTransfer && e.dataTransfer.files;

            if (!dropped || !dropped.length) { showIdle(); return; }

            // Artwork takes one file, because one upload is one artwork; the binder
            // takes the lot, because a job's paperwork arrives in a handful. Either way
            // it goes in explicitly, so nothing is silently dropped on the floor.
            var dt = new DataTransfer(), i;

            for (i = 0; i < (many ? dropped.length : 1); i++) { dt.items.add(dropped[i]); }

            input.files = dt.files;

            showFiles(input.files);

            // A name is required on the new-artwork form and is usually the file's own,
            // so fill it in rather than making somebody retype it. Only when it is empty:
            // what they typed always wins.
            var form = many ? null : input.form;
            var title = form ? form.querySelector('input[name="title"]') : null;

            if (title && title.value.trim() === '') {
                title.value = dropped[0].name.replace(/\.[^.]+$/, '');
            }
        });

        input.addEventListener('change', function () {
            if (input.files && input.files.length) { showFiles(input.files); } else { showIdle(); }
        });
    });

    /*
     * A file dropped anywhere else on the page would otherwise be opened by the browser,
     * replacing the order with a picture of a stencil and losing anything typed into the
     * form. Cheap to refuse.
     */
    ['dragover', 'drop'].forEach(function (name) {
        window.addEventListener(name, function (e) {
            if (!e.target.closest || !e.target.closest('.js-dropzone')) {
                e.preventDefault();
            }
        });
    });
}());
</script>
