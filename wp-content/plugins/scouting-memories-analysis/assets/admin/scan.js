/**
 * Runs a scan from the page Scouting Memories > Archive Analysis.
 *
 * One job: ask the server for one step after another until the scan is finished, the person
 * presses "Stop for now", or something goes wrong. Each step is small (25 memories or 20
 * seconds), so closing the page only pauses the scan: "Go on with this scan" picks it up.
 */
( function () {
	'use strict';

	var config = window.smaScan || {};
	var panel = document.getElementById( 'sma-scan' );
	if ( ! panel || ! config.mayRun ) {
		return;
	}

	var statusLine = document.getElementById( 'sma-scan-status' );
	var bar = document.getElementById( 'sma-scan-bar' );
	var errorLine = document.getElementById( 'sma-scan-error' );
	var continueButton = panel.querySelector( '[data-sma-continue]' );
	var pauseButton = panel.querySelector( '[data-sma-pause]' );
	var cancelButton = panel.querySelector( '[data-sma-cancel]' );
	var startButtons = panel.querySelectorAll( '[data-sma-start]' );

	var looping = false;
	var stopAsked = false;
	var waiting = 'running' === panel.getAttribute( 'data-status' );

	function call( path, method, body ) {
		return fetch( config.root + path, {
			method: method,
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': config.nonce, 'Content-Type': 'application/json' },
			body: body ? JSON.stringify( body ) : undefined
		} ).then( function ( response ) {
			return response.json().then( function ( answer ) {
				if ( answer && 'boolean' === typeof answer.ok ) {
					return answer;
				}
				// WordPress's own refusal (signed out, or not allowed).
				return { ok: false, errors: [ { code: answer.code || 'invalid', message: answer.message || 'The server did not answer as expected.' } ], run: null };
			} );
		} );
	}

	function describe( run ) {
		if ( ! run ) {
			return 'The archive has not been scanned yet.';
		}
		if ( 'completed' === run.status ) {
			return 'Scan ' + run.run_id + ' finished: ' + run.documents.toLocaleString() + ' memories read, ' + run.public_documents.toLocaleString() + ' of them public. Loading the results...';
		}
		if ( 'cancelled' === run.status ) {
			return 'Scan ' + run.run_id + ' was cancelled.';
		}
		var where = run.stage_total > 0 ? run.stage_label + ': ' + run.stage_done.toLocaleString() + ' of ' + run.stage_total.toLocaleString() : run.stage_label;
		return ( looping ? 'Scan ' + run.run_id + ' is running (' : 'Scan ' + run.run_id + ' is waiting part-way (' ) + run.percent + '%). ' + where + '.';
	}

	function show( run ) {
		if ( run ) {
			waiting = 'running' === run.status;
			bar.value = run.percent;
			bar.textContent = run.percent + '%';
		}
		statusLine.textContent = describe( run );
		bar.hidden = ! waiting;
		continueButton.hidden = looping || ! waiting;
		pauseButton.hidden = ! looping;
		cancelButton.hidden = looping || ! waiting;
		startButtons.forEach( function ( button ) {
			button.disabled = looping;
		} );
	}

	function fail( answer ) {
		var first = answer && answer.errors && answer.errors[ 0 ];
		errorLine.textContent = first ? first.message : 'Something went wrong. Press "Go on with this scan" to try again.';
		errorLine.hidden = false;
	}

	function clearError() {
		errorLine.hidden = true;
		errorLine.textContent = '';
	}

	/**
	 * Says at once what was asked for and greys every button until the server has answered,
	 * so nobody presses twice while nothing seems to happen.
	 */
	function asked( what ) {
		clearError();
		statusLine.textContent = what;
		panel.querySelectorAll( 'button' ).forEach( function ( button ) {
			button.disabled = true;
		} );
	}

	/** The buttons can be pressed again (show() then greys what does not fit). */
	function answered() {
		panel.querySelectorAll( 'button' ).forEach( function ( button ) {
			button.disabled = false;
		} );
	}

	function loop( busyTries ) {
		if ( stopAsked ) {
			looping = false;
			stopAsked = false;
			call( '', 'GET' ).then( function ( answer ) {
				show( answer.run );
			} );
			return;
		}
		call( '/step', 'POST' ).then( function ( answer ) {
			if ( ! answer.ok ) {
				var code = answer.errors[ 0 ] && answer.errors[ 0 ].code;
				if ( 'busy' === code && busyTries < 10 ) {
					// Another step is still being written; wait and try again.
					window.setTimeout( function () {
						loop( busyTries + 1 );
					}, 3000 );
					return;
				}
				looping = false;
				show( answer.run );
				fail( answer );
				return;
			}
			if ( 'running' === answer.run.status ) {
				show( answer.run );
				loop( 0 );
				return;
			}
			looping = false;
			show( answer.run );
			window.location.reload();
		} ).catch( function () {
			looping = false;
			show( null );
			fail( { errors: [ { message: 'The server could not be reached. Nothing is lost: press "Go on with this scan" to carry on.' } ] } );
			call( '', 'GET' ).then( function ( answer ) {
				show( answer.run );
			} ).catch( function () {} );
		} );
	}

	function run() {
		clearError();
		looping = true;
		stopAsked = false;
		loop( 0 );
	}

	startButtons.forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			if ( waiting && ! window.confirm( 'A scan is waiting part-way. Starting a new scan cancels it. Start a new scan?' ) ) {
				return;
			}
			var before = statusLine.textContent;
			asked( 'Starting the scan...' );
			call( '', 'POST', { mode: button.getAttribute( 'data-sma-start' ) } ).then( function ( answer ) {
				answered();
				if ( ! answer.ok ) {
					statusLine.textContent = before;
					fail( answer );
					return;
				}
				looping = true;
				show( answer.run );
				run();
			} ).catch( function () {
				answered();
				statusLine.textContent = before;
				fail( null );
			} );
		} );
	} );

	continueButton.addEventListener( 'click', function () {
		looping = true;
		pauseButton.hidden = false;
		continueButton.hidden = true;
		cancelButton.hidden = true;
		startButtons.forEach( function ( button ) {
			button.disabled = true;
		} );
		statusLine.textContent = 'Going on with the scan...';
		run();
	} );

	pauseButton.addEventListener( 'click', function () {
		stopAsked = true;
		pauseButton.hidden = true;
		statusLine.textContent = 'Stopping after the step that is running now...';
	} );

	cancelButton.addEventListener( 'click', function () {
		if ( ! window.confirm( 'Cancel this scan? What it has counted so far is thrown away. The reports keep showing the scan that finished before it.' ) ) {
			return;
		}
		var before = statusLine.textContent;
		asked( 'Cancelling the scan...' );
		call( '/cancel', 'POST' ).then( function ( answer ) {
			answered();
			if ( ! answer.ok ) {
				statusLine.textContent = before;
				fail( answer );
				return;
			}
			show( answer.run );
		} ).catch( function () {
			answered();
			statusLine.textContent = before;
			fail( null );
		} );
	} );

	// Leaving the page while a scan runs only pauses it, but say so.
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( looping ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );
}() );
