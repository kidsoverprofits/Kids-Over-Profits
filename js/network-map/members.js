/**
 * Network map: the membership lines button.
 *
 * On, NATSAP is on the board with a dashed line to every member showing, blue
 * for a current member and grey-blue for a former one. Off, none is drawn.
 * focus.js draws them (setMembers); this is the button, and what it says.
 * Kept in the link as natsap=1.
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

    function sentence(counts) {
        if (!counts.total) return 'Membership lines on. No NATSAP members on the board now.';
        var parts = [];
        if (counts.current) parts.push(counts.current + ' current');
        if (counts.former) parts.push(counts.former + ' former');
        if (counts.undated) parts.push(counts.undated + ' with no dates on record');
        return 'Membership lines on: ' + counts.total + (counts.total === 1 ? ' NATSAP member' : ' NATSAP members') +
            ' on the board, ' + parts.join(', ') + '.';
    }

    /** options: focus, announce(text), onChange(), button (the toggle, optional). */
    function create(options) {
        var focus = options.focus;
        var button = options.button || null;
        var announce = options.announce || function () {};
        var onChange = options.onChange || function () {};

        function sync() {
            if (!button) return;
            var on = focus.membersOn();
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
            button.classList.toggle('is-on', on);
        }

        function setOn(next) {
            next = !!next;
            if (next === focus.membersOn()) return;
            focus.setMembers(next);
            sync();
            announce(next ? sentence(countsOf(focus.scene().nodes)) : 'Membership lines off.');
            onChange();
        }

        if (button) button.addEventListener('click', function () { setOn(!focus.membersOn()); });

        return { isOn: function () { return focus.membersOn(); }, setOn: setOn, sync: sync };
    }

    root.KOPNetworkMembers = { create: create, countsOf: countsOf, sentence: sentence };
})(typeof self !== 'undefined' ? self : this);
