/**
 * The plain dashboard pages of Scouting Memories Taxonomy.
 *
 * One job: a box marked data-smt-tick-all="x" ticks, or unticks, every box marked
 * data-smt-tick="x" on the page. Plain JavaScript, no library.
 */
(function () {
    'use strict';

    document.addEventListener('change', function (event) {
        var all = event.target;
        if (!all || !all.getAttribute || !all.getAttribute('data-smt-tick-all')) {
            return;
        }
        var boxes = document.querySelectorAll('input[data-smt-tick="' + all.getAttribute('data-smt-tick-all') + '"]');
        for (var i = 0; i < boxes.length; i++) {
            boxes[i].checked = all.checked;
        }
    });
})();
