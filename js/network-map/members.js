/**
 * Network map: the NATSAP members button.
 *
 * On, the names on the board that belong to NATSAP keep their full strength
 * and everything else fades, so the members stand out without taking away
 * the lines around them. Current members are blue, former ones a greyed
 * blue (canvas.js). The fade is the timeline's own (renderer.setFaded), under
 * a source of its own, so the two work together. Kept in the link as natsap=1.
 *
 * Membership is the program record's (memberships / accreditations), stamped
 * on the node by the build (kop-pipeline, markMemberships); a name only the
 * board marks as a member has no dates and counts as "dates not on record".
 */
(function (root) {
    'use strict';

    /** {current, former, undated, total} among these nodes. */
    function countsOf(nodes) {
        var out = { current: 0, former: 0, undated: 0, total: 0 };
        nodes.forEach(function (node) {
            if (!node.natsap || node.kind === 'association') return;
            out.total++;
            if (node.natsapStatus === 'current') out.current++;
            else if (node.natsapStatus === 'former') out.former++;
            else out.undated++;
        });
        return out;
    }

    /** What a name's membership is called, or ''. */
    function wordsFor(node) {
        if (!node || !node.natsap || node.kind === 'association') return '';
        return node.natsapStatus === 'former' ? 'Former NATSAP member' : 'NATSAP member';
    }

    function sentence(counts) {
        if (!counts.total) return 'No NATSAP members on the board now. Open another name, or start from another view.';
        var parts = [];
        if (counts.current) parts.push(counts.current + ' current');
        if (counts.former) parts.push(counts.former + ' former');
        if (counts.undated) parts.push(counts.undated + ' with no dates on record');
        return counts.total + (counts.total === 1 ? ' NATSAP member' : ' NATSAP members') +
            ' on the board: ' + parts.join(', ') + '.';
    }

    /**
     * options: store, renderer, focus, announce(text), redraw(), onChange(),
     * button (the toggle, optional).
     */
    function create(options) {
        var store = options.store;
        var renderer = options.renderer;
        var focus = options.focus;
        var button = options.button || null;
        var announce = options.announce || function () {};
        var redraw = options.redraw || function () {};
        var onChange = options.onChange || function () {};
        var on = false;

        /* A board with no member on it is left as it is: fading every name
         * would look broken. */
        function sync() {
            var ids = null;
            if (on && countsOf(focus.scene().nodes).total) {
                ids = {};
                store.nodes.forEach(function (node) { if (!node.natsap) ids[node.id] = true; });
            }
            renderer.setFaded(ids, 'natsap');
            if (button) {
                button.setAttribute('aria-pressed', on ? 'true' : 'false');
                button.classList.toggle('is-on', on);
            }
        }

        function setOn(next) {
            next = !!next;
            if (next === on) return;
            on = next;
            sync();
            redraw();
            announce(on ? sentence(countsOf(focus.scene().nodes)) : 'NATSAP members no longer picked out.');
            onChange();
        }

        if (button) button.addEventListener('click', function () { setOn(!on); });

        return { isOn: function () { return on; }, setOn: setOn, sync: sync };
    }

    root.KOPNetworkMembers = { create: create, countsOf: countsOf, wordsFor: wordsFor, sentence: sentence };
})(typeof self !== 'undefined' ? self : this);
