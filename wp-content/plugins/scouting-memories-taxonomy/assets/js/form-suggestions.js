/**
 * The "Suggested subjects" box in the form that adds a memory.
 *
 * As the title, the text, the Subject field, the years and the places are filled in, this asks
 * the site which approved subjects fit and lists them with a tick box each. The person leaves
 * or removes each tick; the ticked ones are sent with the form.
 *
 * It never stands in the form's way: it listens, and it never stops a key, a click or the
 * sending of the form. While there is nothing to show, the box stays hidden. When the site
 * does not answer, answers late or answers with an error, nothing changes on the page.
 *
 * Plain JavaScript, no library. The form's fields are found the way Scouting Forms marks them:
 * a container with data-sm-field="<the field's number>".
 */
(function () {
    'use strict';

    var WAIT_AFTER_TYPING = 700;  // milliseconds of quiet before asking
    var GIVE_UP_AFTER = 6000;     // milliseconds before an answer counts as too late
    var LEAST_LETTERS = 4;        // nothing is asked about less than this

    function start(box) {
        var form = box.closest('form');
        var list = box.querySelector('[data-smt-list]');
        var config;
        try {
            config = JSON.parse(box.getAttribute('data-smt-config') || '');
        } catch (err) {
            return;
        }
        if (!form || !list || !config || !config.endpoint || !config.fields || !window.fetch) {
            return;
        }

        var decided = {};   // subject => true or false, once the person has ticked or unticked it
        var known = {};     // subject => what the site last said about it
        var timer = null;
        var asking = null;  // the request in flight
        var lastAsked = '';

        (config.chosen || []).forEach(function (key) { decided[key] = true; });

        function container(fieldId) {
            return fieldId ? form.querySelector('[data-sm-field="' + String(fieldId) + '"]') : null;
        }

        /** What one field holds now: the picked options of a list, or what is typed. */
        function valuesOf(fieldId) {
            var holder = container(fieldId);
            if (!holder) {
                return [];
            }
            var select = holder.querySelector('select');
            if (select) {
                return Array.prototype.filter.call(select.options, function (o) { return o.selected && o.value !== ''; })
                    .map(function (o) { return o.value; });
            }
            var input = holder.querySelector('textarea, input[type="text"], input[type="number"], input[type="hidden"], input:not([type])');
            return input && input.value ? [String(input.value)] : [];
        }

        function textOf(fieldId) {
            return valuesOf(fieldId).join(' ');
        }

        function typed() {
            var places = {};
            Object.keys(config.fields.places || {}).forEach(function (kind) {
                var picked = [];
                valuesOf(config.fields.places[kind]).forEach(function (value) {
                    value.split(',').forEach(function (part) {
                        part = part.trim();
                        if (part) {
                            picked.push(part);
                        }
                    });
                });
                if (picked.length) {
                    places[kind] = picked.slice(0, 20);
                }
            });
            return {
                code: config.code,
                title: textOf(config.fields.title).slice(0, 300),
                content: textOf(config.fields.content).slice(0, 20000),
                excerpt: textOf(config.fields.excerpt).slice(0, 2000),
                subject: textOf(config.fields.subject).slice(0, 500),
                year_start: textOf(config.fields.year_start).slice(0, 4),
                year_end: textOf(config.fields.year_end).slice(0, 4),
                places: places
            };
        }

        function row(item, ticked) {
            var label = document.createElement('label');
            label.className = config.classes.row;

            var check = document.createElement('input');
            check.type = 'checkbox';
            check.name = config.name;
            check.value = item.entry_key;
            check.checked = ticked;
            check.className = config.classes.check;
            check.addEventListener('change', function () { decided[item.entry_key] = check.checked; });

            var words = document.createElement('span');
            words.appendChild(document.createTextNode(item.name));
            var where = config.words[item.field];
            if (item.found && where) {
                var why = document.createElement('span');
                why.className = config.classes.why;
                why.textContent = '(' + config.words.found + ' “' + item.found + '” ' + where + ')';
                words.appendChild(why);
            }

            label.appendChild(check);
            label.appendChild(words);
            return label;
        }

        function show(subjects) {
            var shown = {};
            var rows = [];

            subjects.forEach(function (item) {
                if (!item || !item.entry_key || !item.name || shown[item.entry_key]) {
                    return;
                }
                known[item.entry_key] = item;
                shown[item.entry_key] = true;
                var ticked = Object.prototype.hasOwnProperty.call(decided, item.entry_key)
                    ? decided[item.entry_key]
                    : (config.shown ? false : !!item.ticked);
                rows.push(row(item, ticked));
            });

            // A subject the person ticked stays in the list, ticked, even when what they wrote
            // since no longer brings it up: what they chose is kept as they chose it.
            Object.keys(decided).forEach(function (key) {
                if (decided[key] && !shown[key] && known[key]) {
                    rows.push(row({ entry_key: key, name: known[key].name, found: '', field: '' }, true));
                }
            });

            while (list.firstChild) {
                list.removeChild(list.firstChild);
            }
            rows.forEach(function (r) { list.appendChild(r); });
            box.hidden = rows.length === 0;
        }

        function ask() {
            var body = typed();
            if ((body.title + body.content + body.subject).replace(/<[^>]*>/g, '').trim().length < LEAST_LETTERS) {
                return;
            }
            var sent = JSON.stringify(body);
            if (sent === lastAsked) {
                return;
            }
            lastAsked = sent;

            if (asking) {
                asking.abort();
            }
            var control = window.AbortController ? new AbortController() : null;
            asking = control;
            var tooLate = control ? window.setTimeout(function () { control.abort(); }, GIVE_UP_AFTER) : null;

            var headers = { 'Content-Type': 'application/json' };
            if (config.rest) {
                headers['X-WP-Nonce'] = config.rest;
            }
            window.fetch(config.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: headers,
                body: sent,
                signal: control ? control.signal : undefined
            }).then(function (response) {
                return response.ok ? response.json() : null;
            }).then(function (answer) {
                if (answer && answer.ok && Array.isArray(answer.subjects) && (!control || asking === control)) {
                    show(answer.subjects);
                }
            }).catch(function () {
                // No answer, a late answer, or an answer that is not what was expected:
                // the page stays as it is and the form goes on working.
            }).then(function () {
                if (tooLate) {
                    window.clearTimeout(tooLate);
                }
                if (asking === control) {
                    asking = null;
                }
            });
        }

        function soon() {
            window.clearTimeout(timer);
            timer = window.setTimeout(ask, WAIT_AFTER_TYPING);
        }

        // Typing, picking and the editor's own "input" signal all pass through the form.
        form.addEventListener('input', function (event) {
            if (!box.contains(event.target)) {
                soon();
            }
        });
        form.addEventListener('change', function (event) {
            if (!box.contains(event.target)) {
                soon();
            }
        });

        // A form shown again after a mistake already holds what was typed.
        soon();
    }

    function startAll() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-smt-suggestions]'), function (box) {
            try {
                start(box);
            } catch (err) {
                // The form goes on without the box.
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startAll);
    } else {
        startAll();
    }
})();
