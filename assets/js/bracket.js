/**
 * assets/js/bracket.js
 * ---------------------------------------------------------
 * Draws the connector lines for the visual bracket rendered by
 * includes/bracket.php's render_bracket_html(). Shared by the admin
 * bracket manager and the public event page.
 *
 * Each match box carries:
 *   data-match-id="123"      the bracket_matches.id of this box
 *   data-links="45,46"       ids of the earlier matches whose winner
 *                             feeds into THIS match's slots (comma-
 *                             separated, can be empty)
 *
 * For every link we draw an orthogonal (elbow) connector from the
 * right edge of the source match to the left edge of the target
 * match. Because this reads the real data relationships (rather than
 * assuming a clean power-of-two layout), it stays correct even with
 * byes, uneven draws, or rounds the admin didn't fill in fully.
 * ---------------------------------------------------------
 */
(function () {
    function drawBracketLines(wrapper) {
        var svg = wrapper.querySelector('.bracket-lines-svg');
        var columnsEl = wrapper.querySelector('.bracket-columns');
        if (!svg || !columnsEl) return;

        var width = columnsEl.scrollWidth;
        var height = columnsEl.scrollHeight;
        if (width === 0 || height === 0) return; // hidden (e.g. inactive tab pane) — skip until shown

        svg.setAttribute('width', width);
        svg.setAttribute('height', height);
        svg.innerHTML = '';

        var origin = columnsEl.getBoundingClientRect();
        var matches = columnsEl.querySelectorAll('.bracket-match[data-match-id]');
        var byId = {};
        matches.forEach(function (el) {
            byId[el.getAttribute('data-match-id')] = el;
        });

        var svgNS = 'http://www.w3.org/2000/svg';

        matches.forEach(function (targetEl) {
            var linksAttr = targetEl.getAttribute('data-links') || '';
            if (!linksAttr) return;

            var targetRect = targetEl.getBoundingClientRect();
            var tx = targetRect.left - origin.left;
            var ty = targetRect.top - origin.top + targetRect.height / 2;

            linksAttr.split(',').forEach(function (sourceId) {
                sourceId = sourceId.trim();
                var sourceEl = sourceId ? byId[sourceId] : null;
                if (!sourceEl) return;

                var sourceRect = sourceEl.getBoundingClientRect();
                var sx = sourceRect.right - origin.left;
                var sy = sourceRect.top - origin.top + sourceRect.height / 2;
                var midX = sx + (tx - sx) / 2;

                var path = document.createElementNS(svgNS, 'path');
                path.setAttribute('d', 'M ' + sx + ' ' + sy + ' H ' + midX + ' V ' + ty + ' H ' + tx);
                var isDone = sourceEl.classList.contains('bracket-match') &&
                    sourceEl.querySelector('.bracket-slot-winner') !== null;
                path.setAttribute('class', isDone ? 'bracket-line bracket-line-done' : 'bracket-line');
                svg.appendChild(path);
            });
        });
    }

    function drawAll() {
        document.querySelectorAll('.bracket-wrapper').forEach(drawBracketLines);
    }

    document.addEventListener('DOMContentLoaded', function () {
        drawAll();
        window.addEventListener('load', drawAll);

        var resizeTimer;
        window.addEventListener('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(drawAll, 150);
        });

        // Redraw when a Bootstrap tab/pill becomes visible — a bracket
        // inside an inactive tab-pane has zero size until then.
        document.querySelectorAll('[data-bs-toggle="tab"], [data-bs-toggle="pill"]').forEach(function (btn) {
            btn.addEventListener('shown.bs.tab', drawAll);
        });
    });

    window.redrawBracketLines = drawAll;
})();
