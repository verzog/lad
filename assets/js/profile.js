/**
 * Locate a Doctor — doctor profile "Share profile" button.
 *
 * Uses the native share sheet when available, otherwise copies the profile link
 * to the clipboard (falling back to a prompt). Plain JS, shipped as-is.
 */
( function () {
	'use strict';

	var cfg = window.LAD_PROFILE || {};
	var i18n = cfg.i18n || {};

	/** Share or copy the profile link for a given button. */
	function share( btn ) {
		var url = btn.getAttribute( 'data-lad-share-url' ) || window.location.href;
		var title = btn.getAttribute( 'data-lad-share-title' ) || document.title;

		if ( navigator.share ) {
			navigator.share( { title: title, url: url } ).catch( function () {} );
			return;
		}

		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( url ).then( function () {
				var original = btn.textContent;
				btn.textContent = i18n.copied || 'Link copied';
				window.setTimeout( function () {
					btn.textContent = original;
				}, 2000 );
			} ).catch( function () {
				window.prompt( i18n.copyPrompt || 'Copy this link:', url );
			} );
			return;
		}

		window.prompt( i18n.copyPrompt || 'Copy this link:', url );
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.lad-profile__share' ) : null;
		if ( btn ) {
			e.preventDefault();
			share( btn );
		}
	} );
}() );
