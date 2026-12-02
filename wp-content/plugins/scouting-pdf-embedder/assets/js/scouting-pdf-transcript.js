/* "Text of this document": out of sight until the reader presses Read text in the viewer,
   then one page of text at a time. htmx (open source) fetches a page and swaps it in; this
   file is the glue: the Read text button, the text turning with the page being read in the
   viewer, links from the site search (#page=7&find=word) that open that page's text with the
   word marked, and Read aloud (the browser's own voice reads the page of text shown). */
(function () {
    'use strict';

    var htmx = window.htmx;
    if (!htmx) {
        return;
    }
    // Only the page pieces from this site are swapped in; nothing in them is run as script
    htmx.config.allowEval = false;
    htmx.config.allowScriptTags = false;
    htmx.config.includeIndicatorStyles = false;
    htmx.config.historyEnabled = false;

    function sectionFor(key, value) {
        return document.querySelector('[data-pdf-text][' + key + '="' + String(value).replace(/[^a-z0-9]/gi, '') + '"]');
    }

    function buttonFor(section) {
        return document.querySelector('[data-pdf-control="read-text"][data-pdf-text-doc="' + section.getAttribute('data-pdf-text-doc') + '"]');
    }

    function shownPage(section) {
        var piece = section.querySelector('[data-pdf-text-page]');
        return piece ? parseInt(piece.getAttribute('data-pdf-text-page'), 10) : 0;
    }

    function setOpen(section, open) {
        if (!open) {
            stopSpeaking(section);
        }
        section.hidden = !open;
        var button = buttonFor(section);
        if (button) {
            button.setAttribute('aria-pressed', open ? 'true' : 'false');
            button.classList.toggle('active', open);
        }
    }

    // Fetch one page of text into the section; answers when it is in place
    function load(section, page) {
        if (!page || shownPage(section) === page) {
            return Promise.resolve();
        }
        return htmx.ajax('GET', section.getAttribute('data-pdf-text-url') + '&page=' + page, {
            target: section.querySelector('[data-pdf-text-area]'),
            swap: 'innerHTML'
        });
    }

    function mark(section, word) {
        var body = section.querySelector('[data-pdf-text-body]');
        var needle = String(word || '').toLowerCase();
        if (!body || !needle) {
            return;
        }
        var walker = document.createTreeWalker(body, NodeFilter.SHOW_TEXT, null);
        var nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        nodes.forEach(function (node) {
            var text = node.nodeValue;
            var lower = text.toLowerCase();
            var at = lower.indexOf(needle);
            if (at < 0) return;
            var pieces = document.createDocumentFragment();
            var from = 0;
            while (at >= 0) {
                pieces.appendChild(document.createTextNode(text.slice(from, at)));
                var found = document.createElement('mark');
                found.textContent = text.slice(at, at + needle.length);
                pieces.appendChild(found);
                from = at + needle.length;
                at = lower.indexOf(needle, from);
            }
            pieces.appendChild(document.createTextNode(text.slice(from)));
            node.parentNode.replaceChild(pieces, node);
        });
    }

    // The Read text button in a viewer: show the text of the page the reader is on, or put
    // the section away again
    document.addEventListener('click', function (event) {
        var button = event.target.closest && event.target.closest('[data-pdf-control="read-text"]');
        if (!button) {
            return;
        }
        var section = sectionFor('data-pdf-text-doc', button.getAttribute('data-pdf-text-doc'));
        if (!section) {
            return;
        }
        if (!section.hidden) {
            setOpen(section, false);
            return;
        }
        var viewer = button.closest('[data-pdf-viewer]');
        var page = viewer && viewer.scoutingPdf && viewer.scoutingPdf.ready ? viewer.scoutingPdf.currentPage() : 0;
        setOpen(section, true);
        // The text is under the viewer: bring it to the top of the window at once, and again
        // when its page has arrived (a page of another length moves it)
        bringIntoView(section);
        load(section, page).then(function () {
            bringIntoView(section);
        });
    });

    // Put the text front and centre: its top at the top of the window. A jump, not a glide:
    // a glide is cut short when the text under it changes length, and some browsers skip it
    function bringIntoView(section) {
        section.scrollIntoView({ block: 'start', behavior: 'instant' });
    }

    // The viewer a section's text belongs to (the post's first, second, ... viewer)
    function viewerFor(section) {
        var number = String(section.getAttribute('data-pdf-text-viewer') || '').replace(/[^0-9]/g, '');
        return number ? document.querySelector('[data-pdf-viewer][data-pdf-index="' + number + '"]') : null;
    }

    // Previous page / Next page under the text turn the page in the viewer too, so the scan
    // and its text stay together whichever one is turned. The link is noted when it is
    // pressed; the viewer is turned once the new page of text is in place.
    document.addEventListener('click', function (event) {
        var link = event.target.closest && event.target.closest('[data-pdf-text-turn]');
        var section = link ? link.closest('[data-pdf-text]') : null;
        if (section) {
            section.pdfTextTurnsViewer = true;
        }
    });

    function turnViewerTo(section) {
        var viewer = viewerFor(section);
        var page = shownPage(section);
        if (!viewer || !viewer.scoutingPdf || !viewer.scoutingPdf.ready || !page) {
            return;
        }
        // The viewer will say which page it is on now; that page of text is already here
        section.pdfTextWanted = page;
        section.pdfTextAsked = page;
        if (viewer.scoutingPdf.currentPage() !== page) {
            viewer.scoutingPdf.goToPage(page);
        }
    }

    // While the text is open it turns with the page being read in the viewer (the viewer
    // sends 'scouting-pdf:page'). Leafing quickly through a document asks for the last page
    // only, and never for two pages at once.
    function follow(section, page) {
        section.pdfTextWanted = page;
        window.clearTimeout(section.pdfTextTimer);
        section.pdfTextTimer = window.setTimeout(function turn() {
            var wanted = section.pdfTextWanted;
            if (section.hidden || section.pdfTextTurning || wanted === section.pdfTextAsked) {
                return;
            }
            section.pdfTextAsked = wanted;
            section.pdfTextTurning = true;
            var done = function () {
                section.pdfTextTurning = false;
                if (section.pdfTextWanted !== wanted) {
                    turn();
                }
            };
            load(section, wanted).then(done, done);
        }, 250);
    }

    document.addEventListener('scouting-pdf:page', function (event) {
        var detail = event.detail || {};
        var page = parseInt(detail.page, 10);
        var section = sectionFor('data-pdf-text-viewer', detail.index);
        if (section && page && !section.hidden) {
            follow(section, page);
        }
    });

    // ---- Read aloud -----------------------------------------------------------------
    // The browser's own voice (the Web Speech API) reads the page of text shown. Nothing
    // is sent anywhere. Browsers without a voice never show the button.
    var voice = window.speechSynthesis && window.SpeechSynthesisUtterance ? window.speechSynthesis : null;
    var speakingButton = null;

    function showSpeakButtons(root) {
        Array.prototype.forEach.call(root.querySelectorAll('[data-pdf-text-speak]'), function (button) {
            button.hidden = !voice;
        });
    }

    function setSpeaking(button, on) {
        button.setAttribute('aria-pressed', on ? 'true' : 'false');
        button.classList.toggle('active', on);
        var label = button.querySelector('[data-pdf-text-speak-label]');
        if (label) {
            label.textContent = on ? 'Stop reading' : 'Read aloud';
        }
    }

    // Stop reading; given a section, only when it is that section's text being read
    function stopSpeaking(section) {
        if (!voice || !speakingButton || (section && !section.contains(speakingButton))) {
            return;
        }
        var button = speakingButton;
        speakingButton = null;
        setSpeaking(button, false);
        voice.cancel();
    }

    // The text as the pieces the voice is given: sentences, kept short, because some browsers
    // go quiet in the middle of a long piece. A line that ends in a hyphen is joined to the next.
    function spokenPieces(text) {
        var plain = String(text || '').replace(/-\n(?=[a-z])/g, '').replace(/\s*\n\s*/g, ' ').replace(/\s+/g, ' ').trim();
        var sentences = plain.match(/[^.!?]+[.!?]+["')\]]*|[^.!?]+$/g) || [];
        var pieces = [];
        var current = '';
        sentences.forEach(function (sentence) {
            sentence = sentence.trim();
            while (sentence.length > 220) {
                var cut = sentence.lastIndexOf(' ', 220);
                cut = cut > 60 ? cut : 220;
                if (current) {
                    pieces.push(current);
                    current = '';
                }
                pieces.push(sentence.slice(0, cut));
                sentence = sentence.slice(cut).trim();
            }
            if (current && (current + ' ' + sentence).length > 220) {
                pieces.push(current);
                current = '';
            }
            current = current ? current + ' ' + sentence : sentence;
        });
        if (current) {
            pieces.push(current);
        }
        return pieces;
    }

    function readAloud(button) {
        var section = button.closest('[data-pdf-text]');
        var body = section ? section.querySelector('[data-pdf-text-body]') : null;
        var pieces = body ? spokenPieces(body.innerText || body.textContent) : [];
        stopSpeaking();
        if (!pieces.length) {
            return;
        }
        speakingButton = button;
        setSpeaking(button, true);
        pieces.forEach(function (piece, at) {
            var saying = new window.SpeechSynthesisUtterance(piece);
            saying.lang = document.documentElement.lang || 'en-US';
            if (at === pieces.length - 1) {
                // The last piece is said (or the voice gave up): the button is Read aloud again
                saying.onend = saying.onerror = function () {
                    if (speakingButton === button) {
                        speakingButton = null;
                        setSpeaking(button, false);
                    }
                };
            }
            voice.speak(saying);
        });
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest && event.target.closest('[data-pdf-text-speak]');
        if (!button || !voice) {
            return;
        }
        if (speakingButton === button) {
            stopSpeaking();
        } else {
            readAloud(button);
        }
    });
    // Another page of text is coming in: stop reading the one that leaves, and show the
    // button of the one that arrives
    document.addEventListener('htmx:beforeSwap', function (event) {
        var section = event.target && event.target.closest ? event.target.closest('[data-pdf-text]') : null;
        if (section) {
            stopSpeaking(section);
        }
    });
    document.addEventListener('htmx:afterSwap', function (event) {
        if (event.target && event.target.querySelectorAll) {
            showSpeakButtons(event.target);
        }
        // The page of text asked for with Previous page / Next page is here: the viewer follows
        var section = event.target && event.target.closest ? event.target.closest('[data-pdf-text]') : null;
        if (section && section.pdfTextTurnsViewer) {
            section.pdfTextTurnsViewer = false;
            turnViewerTo(section);
        }
    });
    window.addEventListener('pagehide', function () {
        stopSpeaking();
    });
    showSpeakButtons(document);

    // #page=7&find=word (a search result) or #pdf2-page=7&find=word
    function followLink() {
        var params = {};
        String(window.location.hash || '').replace(/^#/, '').split('&').forEach(function (part) {
            var kv = part.split('=');
            if (kv[0]) {
                try {
                    params[decodeURIComponent(kv[0])] = decodeURIComponent(kv[1] || '');
                } catch (e) { /* a broken link opens nothing */ }
            }
        });
        if (!params.find) {
            return;
        }
        Object.keys(params).some(function (key) {
            var found = /^(?:pdf(\d+)-)?page$/i.exec(key);
            var page = found ? parseInt(params[key], 10) : 0;
            var section = page ? sectionFor('data-pdf-text-viewer', found[1] || 1) : null;
            if (!section) {
                return false;
            }
            setOpen(section, true);
            load(section, page).then(function () {
                mark(section, params.find);
            });
            return true;
        });
    }

    // A section the post arrived with open (a link to a page of text): its button shows it
    Array.prototype.forEach.call(document.querySelectorAll('[data-pdf-text]:not([hidden])'), function (section) {
        setOpen(section, true);
    });
    window.addEventListener('hashchange', followLink);
    followLink();
})();
