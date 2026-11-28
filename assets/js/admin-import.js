/**
 * Locate a Doctor — admin import/geocode progress driver.
 *
 * Runs the CSV import and the geocoder in small AJAX batches with a progress
 * bar, so a large job never exceeds the web server's request timeout.
 */
( function () {
	'use strict';

	var cfg = window.LAD_ADMIN || {};
	var i18n = cfg.i18n || {};

	/** POST an admin-ajax action and return a promise of the JSON response. */
	function post( action ) {
		var body = new window.URLSearchParams();
		body.set( 'action', action );
		body.set( 'nonce', cfg.nonce );
		return window.fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} ).then( function ( r ) {
			return r.json();
		} );
	}

	/** Fill in %1$s / %2$s / %3$s style placeholders. */
	function format( tpl, args ) {
		return String( tpl ).replace( /%(\d+)\$s/g, function ( m, n ) {
			return args[ n - 1 ];
		} );
	}

	/** Run the import loop until the server says it's done. */
	function runImport() {
		var panel = document.getElementById( 'lad-import-progress' );
		if ( ! panel ) {
			return;
		}
		panel.style.display = '';
		var label = panel.querySelector( '.lad-progress-label' );
		var fill = panel.querySelector( '.lad-bar-fill' );

		function step() {
			post( 'lad_import_step' ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					label.textContent = i18n.error;
					return;
				}
				var d = res.data;
				if ( d.no_job ) {
					panel.style.display = 'none';
					if ( typeof d.missing === 'number' ) {
						updateMissing( d.missing );
					}
					return;
				}
				var pct = d.total ? Math.round( ( d.processed / d.total ) * 100 ) : 100;
				fill.style.width = pct + '%';
				if ( d.done ) {
					label.textContent = format( i18n.importDone, [ d.created, d.updated, d.skipped_optout + d.skipped_private ] );
					if ( typeof d.missing === 'number' ) {
						updateMissing( d.missing );
					}
				} else {
					label.textContent = format( i18n.importing, [ d.processed, d.total ] );
					step();
				}
			} ).catch( function () {
				label.textContent = i18n.error;
			} );
		}
		step();
	}

	/** Run the geocode loop until no doctors remain. */
	function runGeocode( total ) {
		var panel = document.getElementById( 'lad-geocode-progress' );
		var btn = document.getElementById( 'lad-geocode-start' );
		if ( ! panel ) {
			return;
		}
		panel.style.display = '';
		if ( btn ) {
			btn.disabled = true;
		}
		var label = panel.querySelector( '.lad-progress-label' );
		var fill = panel.querySelector( '.lad-bar-fill' );

		function step() {
			post( 'lad_geocode_step' ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					label.textContent = i18n.error;
					if ( btn ) {
						btn.disabled = false;
					}
					return;
				}
				var d = res.data;
				updateMissing( d.remaining );
				var done = total - d.remaining;
				var pct = total ? Math.round( ( done / total ) * 100 ) : 100;
				fill.style.width = pct + '%';
				if ( d.done ) {
					label.textContent = i18n.geocodeDone;
					if ( btn ) {
						btn.style.display = 'none';
					}
				} else {
					label.textContent = format( i18n.geocoding, [ d.remaining ] );
					step();
				}
			} ).catch( function () {
				label.textContent = i18n.error;
				if ( btn ) {
					btn.disabled = false;
				}
			} );
		}
		step();
	}

	/** Update the "N doctors still need coordinates" number on the page. */
	function updateMissing( n ) {
		var el = document.getElementById( 'lad-missing-count' );
		if ( el ) {
			el.textContent = n;
		}
		var btn = document.getElementById( 'lad-geocode-start' );
		if ( btn && n > 0 ) {
			btn.disabled = false;
			btn.style.display = '';
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		if ( cfg.hasJob ) {
			runImport();
		}
		var btn = document.getElementById( 'lad-geocode-start' );
		if ( btn ) {
			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var el = document.getElementById( 'lad-missing-count' );
				var total = el ? parseInt( el.textContent, 10 ) : ( cfg.missing || 0 );
				if ( ! total ) {
					return;
				}
				runGeocode( total );
			} );
		}
	} );
} )();
