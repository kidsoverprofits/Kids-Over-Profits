/**
 * Network map: bootstrap.
 *
 * Finds the shell the template printed, loads the data, and wires the store,
 * the renderer, the viewport and the focus chain together. The shell renders
 * before any of this runs, so if the data never arrives the page still has
 * something to say: the loading line becomes a link to the facility
 * directory rather than an empty stage.
 *
 * Everything that touches the page's own HTML lives here. focus.js owns the
 * chain but never reads the document, which keeps it testable; this module
 * renders the breadcrumb from the chain it reports.
 *
 * Filters, search, the drawer and URL state arrive in the steps after this
 * one and will hang off the same objects.
 */
(function () {
    'use strict';

    var CONFIG = window.KOP_NETWORK_CONFIG || null;

    /* One notch of the zoom buttons: the same step the + and - keys take, so
     * the two ways of asking agree. */
    var ZOOM_STEP = 1.25;
    /* How long the zoom hint stays up before it takes itself away. */
    var HINT_MS = 9000;

    function byId(id) {
        return document.getElementById(id);
    }

    function boot() {
        var shell = byId('kop-network-app');
        if (!shell) return;

        var canvas = byId('kop-network-canvas');
        var loading = byId('kop-network-loading');
        var status = byId('kop-network-status');
        var stage = byId('kop-network-stage');

        if (!canvas || !window.KOPNetworkStore || !window.KOPNetworkCanvas ||
            !window.KOPNetworkViewport || !window.KOPNetworkFocus) {
            fail(shell, loading, 'The map could not start.');
            return;
        }

        var announce = function (text) {
            if (status) status.textContent = text;
        };

        var store = window.KOPNetworkStore.create();
        var renderer = window.KOPNetworkCanvas.create(canvas);

        /* focus is created after the viewport but referenced by its
         * callbacks, which only fire once the pointer moves. */
        var focus = null;
        /* The popup that says what a line records; built once focus exists. */
        var popup = null;
        /* The card that says what a name is, on hover; likewise. */
        var card = null;
        var viewport = window.KOPNetworkViewport.create({
            canvas: canvas,
            renderer: renderer,
            onHover: function (node) {
                if (focus) focus.hover(node);
            },
            onHoverEdge: function (edge, point, marker) {
                if (popup) popup.hover(edge, point, marker);
            },
            onSelectEdge: function (edge, point, event, marker) {
                if (popup) popup.pin(edge, point, marker);
            },
            /* A pan or a zoom moves the line out from under its popup,
             * and the name out from beside its card. */
            onChange: function () {
                if (popup) popup.hide();
                if (card) card.hide();
            },
            /* A zoom the reader drove themselves. If it has taken part of
             * the board off the stage, offer the way back - once. */
            onZoomGesture: function () {
                maybeZoomHint();
            },
            onSelect: function (node, event) {
                /* Ctrl- or Cmd-click opens the name's profile in a new tab
                 * instead of the map's own view of it, the way a link would. */
                if (event && (event.ctrlKey || event.metaKey) && window.KOPNetworkDrawer) {
                    var profile = window.KOPNetworkDrawer.profileFor(node, CONFIG);
                    if (profile) {
                        window.open(profile.url, '_blank', 'noopener');
                        return;
                    }
                }
                if (focus) focus.select(node);
            },
        });

        var filters = null;

        focus = window.KOPNetworkFocus.create({
            store: store,
            renderer: renderer,
            viewport: viewport,
            announce: announce,
            onHover: function (node) {
                if (card) card.hover(node);
            },
            onChange: function () {
                /* The line the popup describes may not be in the new view. */
                if (popup) popup.hide();
                if (card) card.hide();
                /* The trail is what the timeline keeps; its note follows. */
                if (app.timeline) app.timeline.sync();
                if (app.members) app.members.sync();
                renderChain(app);
                syncMode(app);
                syncBoardControls(app);
                /* The list shows the board, so it follows every change. */
                if (app.list && app.list.isOpen()) app.list.render();
                if (app.drawer) app.drawer.update();
                if (app.urlState) app.urlState.write();
                /* A trail narrows what is on screen, and the legend lists
                 * only what is on screen. */
                if (filters) filters.renderLegend();
            }
        });

        var app = {
            store: store,
            renderer: renderer,
            viewport: viewport,
            focus: focus,
            elements: {
                shell: shell, canvas: canvas, stage: stage, status: status,
                chain: byId('kop-network-chain'),
                chainList: byId('kop-network-chain-list'),
                chainEmpty: byId('kop-network-chain-empty'),
                chainHome: byId('kop-network-whole-map')
            },
            config: CONFIG,
            announce: announce,
            /**
             * Recompute what is on screen and hand it to both consumers.
             * The filters end up here. What is on screen is the opening
             * organisations plus whatever has been opened, so a filter
             * change can move the ground under an opened node; the chain
             * gets first refusal and re-settles itself when it does.
             */
            refresh: function () {
                if (focus.isFocused() && focus.refresh()) return;
                /* The opening view is laid out too, not just redrawn: a
                 * filter that hides one of its organisations would otherwise
                 * leave that organisation's cell standing empty in the
                 * block. reframe() re-packs what is left for the stage. */
                if (store.ready) {
                    focus.reframe();
                    return;
                }
                var scene = focus.scene();
                renderer.setScene(scene);
                viewport.setScene(scene);
                viewport.scheduleDraw();
            }
        };
        window.KOPNetworkMap = app;

        /* --------------------------------------------------- zoom hint -- */

        /*
         * The way back from a zoom, said once.
         *
         * 0, + and - have always done it, and Fit to screen does it now, but
         * a reader who has wheeled into a corner of a large board has no
         * reason to know any of that, and a stage full of one cluster does
         * not look like a stage with more off the edge of it. So the first
         * time the reader's own zoom takes a name off the stage, the map
         * says where the way back is - and then never again this visit.
         */
        var hintShown = false;
        var hintTimer = 0;

        function hideZoomHint() {
            var hint = byId('kop-network-zoom-hint');
            if (hintTimer) { window.clearTimeout(hintTimer); hintTimer = 0; }
            if (hint) hint.hidden = true;
        }

        function maybeZoomHint() {
            if (hintShown) return;
            var hint = byId('kop-network-zoom-hint');
            if (!hint || !viewport.everythingInView || viewport.everythingInView()) return;
            hintShown = true;
            hint.hidden = false;
            announce('Part of the map is off screen. Press 0 or Fit to screen to see everything.');
            hintTimer = window.setTimeout(function () {
                hintTimer = 0;
                hint.hidden = true;
            }, HINT_MS);
        }

        app.hideZoomHint = hideZoomHint;

        /* 0 does what Reset view does, so it puts the hint away with it. */
        canvas.addEventListener('keydown', function (event) {
            if (event.key === '0') hideZoomHint();
        });

        if (window.KOPNetworkConnection && stage) {
            popup = window.KOPNetworkConnection.create({
                stage: stage,
                focus: focus,
                renderer: renderer,
                announce: announce
            });
            app.popup = popup;
        }

        if (window.KOPNetworkFilters) {
            filters = window.KOPNetworkFilters.create({
                store: store,
                renderer: renderer,
                announce: announce,
                onChange: app.refresh,
                scene: function () { return focus.scene(); },
                redraw: viewport.scheduleDraw
            });
            app.filters = filters;
        }

        if (window.KOPNetworkDrawer) {
            app.drawer = window.KOPNetworkDrawer.create({
                store: store,
                focus: focus,
                config: CONFIG,
                drawer: byId('kop-network-drawer'),
                body: byId('kop-network-drawer-body'),
                close: byId('kop-network-drawer-close'),
                /* A route is read in the drawer; path.js writes it. Looked
                 * up when called, since that module is created below. */
                renderPath: function (body) {
                    return app.path ? app.path.renderInto(body) : false;
                },
                routeFrom: function (node) {
                    if (app.path) app.path.startFrom(node);
                }
            });
        }

        if (window.KOPNetworkList) {
            app.list = window.KOPNetworkList.create({
                store: store,
                focus: focus,
                config: CONFIG,
                panel: byId('kop-network-list'),
                toggle: byId('kop-network-list-toggle'),
                announce: announce
            });
            wireList(app);
        }

        /* The timeline (Phase 4.3): a year slider at the foot of the stage.
         * It changes what the store lets through and what the renderer
         * fades, then asks for the same refresh a filter does. */
        if (window.KOPNetworkTimeline) {
            app.timeline = window.KOPNetworkTimeline.create({
                store: store,
                renderer: renderer,
                focus: focus,
                announce: announce,
                window: window,
                refresh: function () { app.refresh(); },
                redraw: function () { viewport.scheduleDraw(); },
                onChange: function () {
                    if (app.list && app.list.isOpen()) app.list.render();
                    if (filters) filters.renderLegend();
                    if (app.urlState) app.urlState.write();
                },
                elements: {
                    toggle: byId('kop-network-timeline-toggle'),
                    panel: byId('kop-network-timeline'),
                    range: byId('kop-network-year'),
                    output: byId('kop-network-year-out'),
                    note: byId('kop-network-timeline-note')
                }
            });
        }

        /* NATSAP members picked out of the board (members.js). */
        if (window.KOPNetworkMembers) {
            app.members = window.KOPNetworkMembers.create({
                store: store,
                renderer: renderer,
                focus: focus,
                announce: announce,
                redraw: function () { viewport.scheduleDraw(); },
                onChange: function () { if (app.urlState) app.urlState.write(); },
                button: byId('kop-network-natsap')
            });
        }

        if (window.KOPNetworkPath) {
            app.path = window.KOPNetworkPath.create({
                store: store,
                focus: focus,
                announce: announce,
                elements: {
                    toggle: byId('kop-network-path-toggle'),
                    panel: byId('kop-network-path'),
                    form: byId('kop-network-path-form'),
                    from: byId('kop-network-path-from'),
                    fromList: byId('kop-network-path-from-results'),
                    to: byId('kop-network-path-to'),
                    toList: byId('kop-network-path-to-results'),
                    swap: byId('kop-network-path-swap'),
                    close: byId('kop-network-path-close'),
                    message: byId('kop-network-path-message')
                }
            });
        }

        if (window.KOPNetworkSearch) {
            app.search = window.KOPNetworkSearch.create({
                store: store,
                focus: focus,
                input: byId('kop-network-search'),
                list: byId('kop-network-search-results'),
                announce: announce,
                onPick: function () { canvas.focus(); }
            });
        }

        /* Arrow keys, Enter and zoom on the stage; Escape is bound below. */
        if (window.KOPNetworkKeys) {
            /* For a browser console or a Playwright script: the live
             * objects, so a layout or a route can be read off the page. */
            window.KOPNetworkDebug = { store: store, renderer: renderer, viewport: viewport, focus: focus };
            app.keys = window.KOPNetworkKeys.create({
                canvas: canvas, focus: focus, viewport: viewport, renderer: renderer, announce: announce
            });
        }

        if (window.KOPNetworkCard && stage) {
            card = window.KOPNetworkCard.create({
                stage: stage,
                store: store,
                focus: focus,
                renderer: renderer,
                keyboardCursor: function () { return app.keys ? app.keys.cursor() : null; }
            });
            app.card = card;
        }

        store.load(CONFIG).then(function () {
            renderer.useChainIndex(store.chainIndex);
            renderer.useBoardColours(store.meta);
            renderer.resize();
            focus.start();

            /* A shared link or a reload: open the trail the address names.
             * Created only now, so the first write cannot wipe the hash
             * before it has been read. */
            if (window.KOPNetworkUrlState) {
                app.urlState = window.KOPNetworkUrlState.create({
                    focus: focus, window: window,
                    view: function () { return store.view; },
                    /* The List switch, in and out of the link. */
                    listOpen: function () { return app.list ? app.list.isOpen() : false; },
                    onList: function (open) { setListOpen(app, open); },
                    /* The timeline's year, in and out of the link. */
                    year: function () { return app.timeline ? app.timeline.year() : null; },
                    onYear: function (year) {
                        if (!app.timeline) return;
                        if (year) app.timeline.setYear(year);
                        else if (app.timeline.isOpen()) app.timeline.setOpen(false);
                    },
                    /* NATSAP members picked out, in and out of the link. */
                    members: function () { return app.members ? app.members.isOn() : false; },
                    onMembers: function (on) { if (app.members) app.members.setOn(on); },
                    /* A link naming a starter view opens on it. */
                    onView: function (key) {
                        if (key === store.view) return false;
                        store.setView(key);
                        if (filters) filters.syncFromStore();
                        var select = byId('kop-network-view');
                        if (select) select.value = store.view;
                        return true;
                    }
                });
                if (app.urlState) app.urlState.read();
            }

            if (filters) filters.start();

            if (loading) loading.hidden = true;
            shell.setAttribute('data-state', 'ready');

            var shown = focus.scene();
            var all = store.visible();
            announce('Map loaded. Showing ' + shown.nodes.length +
                ' organisations out of ' + all.nodes.length +
                ' names. Click one to see who it connects to, or search for a name.');

            if (store.unplaced.length) {
                /* Only reachable when graph.json and layout.json came from
                 * different board exports, which the build test rejects. */
                window.console && console.warn(
                    'Network map: ' + store.unplaced.length + ' nodes have no layout position and were left out.');
            }
        }).catch(function (error) {
            window.console && console.error('Network map failed to load.', error);
            fail(shell, loading, 'The map data could not be loaded.');
        });

        wireControls(app);
        wireKeyboard(app);
        wireResize(app);
        renderChain(app);
    }

    /* The map is the only thing that fails here; the intro above it stands on
     * its own, so this replaces the loading line rather than the page. */
    function fail(shell, loading, message) {
        shell.setAttribute('data-state', 'error');
        if (!loading) return;
        loading.hidden = false;
        loading.textContent = message + ' ';
        var url = (CONFIG && CONFIG.directoryUrl) || '/tti-program-index/?view=location';
        var link = document.createElement('a');
        link.href = url;
        link.textContent = 'Browse the facility directory instead.';
        loading.appendChild(link);
    }

    /**
     * The trail, oldest first. Every crumb but the last truncates back to
     * itself; the last is where you are, so it is not a button anywhere.
     *
     * The strip itself never hides: it is one row that keeps its height
     * whether or not there is a trail, so the first click does not shrink
     * the stage. With no trail it carries a line saying what a click does.
     */
    function renderChain(app) {
        var nav = app.elements.chain;
        var list = app.elements.chainList;
        if (!nav || !list) return;

        var chain = app.focus.chain();
        list.textContent = '';
        list.hidden = chain.length === 0;
        if (app.elements.chainEmpty) app.elements.chainEmpty.hidden = chain.length > 0;
        if (app.elements.chainHome) app.elements.chainHome.hidden = chain.length === 0;
        if (!chain.length) return;

        chain.forEach(function (id, index) {
            var node = app.store.node(id);
            var name = node ? node.name : id;
            var item = document.createElement('li');

            if (index === chain.length - 1) {
                /* Where you already are: text, not a control. A disabled
                 * button would drop out of the tab order and be skipped by
                 * most screen readers, which is the opposite of what the
                 * last crumb is for. */
                var current = document.createElement('span');
                current.className = 'kop-network__chain-current';
                current.setAttribute('aria-current', 'step');
                current.textContent = name;
                item.appendChild(current);
            } else {
                var button = document.createElement('button');
                button.type = 'button';
                button.textContent = name;
                button.setAttribute('aria-label', 'Go back to ' + name);
                button.addEventListener('click', function () {
                    app.focus.truncateTo(index);
                });
                item.appendChild(button);
            }

            list.appendChild(item);
        });

        /* A long trail scrolls sideways rather than wrapping onto a second
         * row. Keep the newest step, the one you are on, in view. */
        list.scrollLeft = list.scrollWidth;
    }

    /* The mode radios follow the chain: search can switch to expand when it
     * opens several names at once, and the toggle has to say so. With a route
     * on the board neither is checked: a click there leaves the route, in
     * Focus, whatever was set before. */
    function syncMode(app) {
        var current = app.focus.mode();
        var modes = document.querySelectorAll('input[name="kop-network-mode"]');
        Array.prototype.forEach.call(modes, function (input) {
            input.checked = input.value === current;
        });
    }

    /* Show all is offered only when a name on the board has a "+N" it
     * could open, the board has room for it, and never on a route;
     * Simplify says whether it is on. */
    function syncBoardControls(app) {
        var showAll = byId('kop-network-show-all');
        if (showAll) {
            var scene = app.focus.scene();
            var chain = app.focus.chain();
            var head = chain[chain.length - 1];
            /* A board already at the limit has nothing Show all could add. */
            var room = scene.nodes.length < (app.focus.showAllLimit || 120);
            var more = room && !app.focus.isPath() && scene.nodes.some(function (node) {
                return scene.hidden[node.id] && node.id !== head;
            });
            showAll.hidden = !more;
        }
        var simplify = byId('kop-network-simplify');
        if (simplify) {
            var on = app.focus.isSimple();
            simplify.setAttribute('aria-pressed', on ? 'true' : 'false');
            simplify.classList.toggle('is-on', on);
        }
    }

    /**
     * The Map / List switch (list.js). Open, the list panel stands in for
     * the canvas: the canvas and the controls that only make sense on one
     * (zoom, Fit to screen, Reset view, Full screen, the Key) are hidden by
     * a class on the stage, while Show all and Simplify, which change what
     * is on the board, stay. The trail, the drawer and the toolbar keep
     * working, and the switch rides in the link as list=1.
     */
    function setListOpen(app, open) {
        if (!app.list) return;
        /* Asked for the state it is in - a read of a plain link on load -
         * there is nothing to do, and no focus to move. */
        if (app.list.isOpen() === !!open) return;
        app.list.setOpen(open);
        open = app.list.isOpen();
        var stage = app.elements.stage;
        if (stage) stage.classList.toggle('kop-network__stage--list', open);
        var panel = byId('kop-network-list');
        var toggle = byId('kop-network-list-toggle');
        if (open) {
            var heading = panel ? panel.querySelector('h2') : null;
            if (heading && heading.focus) heading.focus();
        } else if (toggle && toggle.focus) {
            toggle.focus();
        }
        if (app.urlState) app.urlState.write();
    }

    function wireList(app) {
        var toggle = byId('kop-network-list-toggle');
        var panel = byId('kop-network-list');
        if (toggle) {
            toggle.addEventListener('click', function () {
                setListOpen(app, !app.list.isOpen());
            });
        }
        if (panel) {
            /* Escape inside the list closes the list, not the trail. */
            panel.addEventListener('keydown', function (event) {
                if (event.key !== 'Escape' && event.key !== 'Esc') return;
                event.preventDefault();
                event.stopPropagation();
                setListOpen(app, false);
            });
        }
        app.setListOpen = function (open) { setListOpen(app, open); };
    }

    /**
     * The map over the whole screen: toolbar, trail, stage and drawer, with
     * the page around them gone. The browser's own full screen where it has
     * one; where it does not (an iPhone), the app is pinned over the window
     * instead, which is the same thing less the address bar. Either way the
     * stage changes size, and the resize observer re-lays the view out.
     */
    function wireFullscreen(app) {
        var button = byId('kop-network-fullscreen');
        var shell = app.elements.shell || byId('kop-network-app');
        if (!button || !shell) return;

        var PINNED = 'kop-network__app--full';
        var request = shell.requestFullscreen || shell.webkitRequestFullscreen;
        var exit = document.exitFullscreen || document.webkitExitFullscreen;
        var native = function () {
            return (document.fullscreenElement || document.webkitFullscreenElement) === shell;
        };
        var isFull = function () {
            return native() || shell.classList.contains(PINNED);
        };
        var sync = function () {
            var full = isFull();
            button.setAttribute('aria-pressed', full ? 'true' : 'false');
            button.textContent = full ? 'Exit full screen' : 'Full screen';
        };
        var pin = function (on) {
            shell.classList.toggle(PINNED, on);
            /* The page behind a pinned map must not scroll under it. */
            document.documentElement.classList.toggle('kop-network-pinned', on);
            sync();
        };

        button.addEventListener('click', function () {
            if (native()) {
                exit.call(document);
            } else if (shell.classList.contains(PINNED)) {
                pin(false);
            } else if (request) {
                var asked;
                try { asked = request.call(shell); } catch (e) { asked = null; }
                /* Refused (an embedded frame, a browser policy): pin instead. */
                if (asked && asked.catch) asked.catch(function () { pin(true); });
                /* An app's web view can accept the request and then do nothing
                 * (the mobile app's Map tab): if the map is not full screen a
                 * moment later, pin it over the window. */
                window.setTimeout(function () {
                    if (!native() && !shell.classList.contains(PINNED)) pin(true);
                }, 600);
            } else {
                pin(true);
            }
            if (app.elements.canvas) app.elements.canvas.focus();
        });
        document.addEventListener('fullscreenchange', sync);
        document.addEventListener('webkitfullscreenchange', sync);
        /* The browser gives Escape to its own full screen; the pinned map
         * has to take it itself, ahead of the handler that starts over. */
        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' || !shell.classList.contains(PINNED)) return;
            pin(false);
            event.stopImmediatePropagation();
        }, true);
    }

    /**
     * Copy link: the address bar already carries the trail, the mode and the
     * starter view (url-state.js), so the link to this view is the page's own
     * address. The button says it worked, because a copy shows nothing.
     */
    function wireShare(app) {
        var button = byId('kop-network-share');
        if (!button) return;
        var label = button.textContent;
        var timer = 0;

        var done = function (ok) {
            button.textContent = ok ? 'Link copied' : 'Copy failed';
            button.setAttribute('data-copied', ok ? 'true' : 'false');
            app.announce(ok ? 'A link to this view was copied.' : 'The link could not be copied. Copy it from the address bar.');
            if (timer) window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                button.textContent = label;
                button.removeAttribute('data-copied');
            }, 2000);
        };

        /* For a page not served over https, or a browser without the
         * clipboard API: select the address in a field and copy that. */
        var legacy = function (text) {
            var field = document.createElement('textarea');
            field.value = text;
            field.setAttribute('readonly', '');
            field.style.position = 'fixed';
            field.style.opacity = '0';
            document.body.appendChild(field);
            field.select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            document.body.removeChild(field);
            return ok;
        };

        button.addEventListener('click', function () {
            if (app.urlState) app.urlState.write();
            var text = window.location.href;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function () { done(true); }, function () { done(legacy(text)); });
            } else {
                done(legacy(text));
            }
        });
    }

    function wireControls(app) {
        /* Show all (2d.8) and Simplify (2d.7). What they did is said in
         * the live region by focus.js; syncBoardControls keeps the buttons
         * true to the board after every change. */
        var showAll = byId('kop-network-show-all');
        if (showAll) {
            showAll.addEventListener('click', function () {
                app.focus.showAll();
            });
        }
        var simplify = byId('kop-network-simplify');
        if (simplify) {
            simplify.addEventListener('click', function () {
                app.focus.setSimple(!app.focus.isSimple());
                if (app.urlState) app.urlState.write();
                syncBoardControls(app);
            });
        }

        var reset = byId('kop-network-reset-view');
        if (reset) {
            /* Re-lay out what is on screen and frame it, the same path a
             * click takes. fit() alone framed the nodes where they had been
             * dragged to and left the layout as it was. */
            reset.addEventListener('click', function () {
                app.focus.reframe();
                if (app.hideZoomHint) app.hideZoomHint();
            });
        }

        /* The zoom, for the reader who never finds the keys. Plus and minus
         * take the same notch the + and - keys do; Fit to screen frames the
         * board where it stands, which is the answer to "I have zoomed in
         * too far", as against Reset view, which lays the trail out again. */
        var zoomIn = byId('kop-network-zoom-in');
        if (zoomIn) {
            zoomIn.addEventListener('click', function () {
                app.viewport.zoomBy(ZOOM_STEP);
            });
        }

        var zoomOut = byId('kop-network-zoom-out');
        if (zoomOut) {
            zoomOut.addEventListener('click', function () {
                app.viewport.zoomBy(1 / ZOOM_STEP);
            });
        }

        var fitButton = byId('kop-network-zoom-fit');
        if (fitButton) {
            fitButton.addEventListener('click', function () {
                app.focus.fitAll();
                if (app.hideZoomHint) app.hideZoomHint();
                app.announce('The whole map is in view.');
            });
        }

        wireFullscreen(app);
        wireShare(app);

        /* The colour-mode select is bound in filters.js, which owns the
         * legend that has to change with it. */

        /* Focus or expand: what a click does. Switching re-lays the current
         * trail out under the new rule rather than waiting for the next
         * click, so the change is visible at once. */
        var modes = document.querySelectorAll('input[name="kop-network-mode"]');
        Array.prototype.forEach.call(modes, function (input) {
            input.addEventListener('change', function () {
                if (!input.checked) return;
                app.focus.setMode(input.value);
                app.announce(input.value === 'expand'
                    ? 'Expand: each click adds to the board.'
                    : 'Focus: each click shows only that name\'s connections.');
            });
        });

        /* Where the map opens: swap the opening organisations and start
         * over on them. */
        var viewSelect = byId('kop-network-view');
        if (viewSelect) {
            viewSelect.addEventListener('change', function () {
                app.store.setView(viewSelect.value);
                if (app.filters) app.filters.syncFromStore();
                app.focus.restore([], app.focus.mode());
                app.announce('Starting from: ' + viewSelect.options[viewSelect.selectedIndex].text + '.');
            });
        }

        var whole = byId('kop-network-whole-map');
        if (whole) {
            whole.addEventListener('click', function () {
                app.focus.clear();
                app.elements.canvas.focus();
            });
        }
    }

    /**
     * The arrow keys, Enter and the zoom keys are keys.js. This is Escape.
     *
     * Escape returns to the whole map from any depth, the same as the Start
     * over button. Stepping back one crumb at a time is what the breadcrumb is
     * for. It is bound to the canvas rather than the document so it cannot
     * steal Escape from the search box or a dialog elsewhere on the page.
     */
    function wireKeyboard(app) {
        /* A pinned popup holds buttons, so Escape has to work from inside it
         * too, and hands the keyboard back to the map. */
        if (app.popup) {
            app.popup.element.addEventListener('keydown', function (event) {
                if (event.key !== 'Escape' && event.key !== 'Esc') return;
                event.preventDefault();
                app.popup.hide();
                app.elements.canvas.focus();
            });
        }
        app.elements.canvas.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' && event.key !== 'Esc') return;
            /* The popup first: Escape closes the nearest thing. Then a lit
             * route, then the trail itself. */
            if (app.popup && app.popup.pinned()) {
                event.preventDefault();
                app.popup.hide();
                return;
            }
            if (app.focus.litRoute && app.focus.litRoute()) {
                event.preventDefault();
                app.focus.clearRoute();
                return;
            }
            if (!app.focus.chain().length) return;
            event.preventDefault();
            app.focus.clear();
        });
    }

    /**
     * The stage is sized in viewport units, so a phone's address bar sliding
     * away resizes it without the window firing anything useful. Observe the
     * element where we can and fall back to the window event.
     */
    function wireResize(app) {
        var pending = 0;
        var onResize = function () {
            app.viewport.resize();
            /* What is on screen is laid out for the stage it was laid out
             * for, so a new stage needs a new arrangement. Debounced, because
             * dragging a window edge fires this continuously and re-settling
             * on every pixel would boil the map. */
            if (pending) window.clearTimeout(pending);
            pending = window.setTimeout(function () {
                pending = 0;
                app.focus.reframe();
            }, 180);
        };
        if (window.ResizeObserver && app.elements.stage) {
            new ResizeObserver(onResize).observe(app.elements.stage);
        } else {
            window.addEventListener('resize', onResize);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
