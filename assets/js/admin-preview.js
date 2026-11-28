/**
 * Locate a Doctor — refresh the edit-screen profile preview after a save.
 *
 * The block editor persists classic meta boxes on save but does not re-render
 * their HTML, so the server-rendered preview would otherwise stay stale until a
 * full page reload. This watches for a save to finish, then re-fetches the card
 * and swaps it in. The classic editor reloads the whole page on save, so when
 * the block-editor data stores are absent this script simply does nothing.
 */
( function () {
	'use strict';

	var cfg = window.LAD_PREVIEW || {};
	if ( ! window.wp || ! window.wp.data || ! window.fetch ) {
		return;
	}

	/** Re-fetch the preview card for the current doctor and swap it into place. */
	function refresh() {
		var editor = window.wp.data.select( 'core/editor' );
		var id = ( editor && editor.getCurrentPostId() ) || cfg.postId;
		if ( ! id ) {
			return;
		}

		var body = new window.URLSearchParams();
		body.set( 'action', 'lad_preview_card' );
		body.set( 'nonce', cfg.nonce );
		body.set( 'post', id );

		window.fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} ).then( function ( r ) {
			return r.json();
		} ).then( function ( res ) {
			var box = document.getElementById( 'lad-admin-preview' );
			// The HTML is rendered and escaped server-side (the shared profile
			// template), so it is safe to insert as markup here.
			if ( box && res && res.success && res.data && typeof res.data.html === 'string' ) {
				box.innerHTML = res.data.html;
			}
		} ).catch( function () {} );
	}

	// A save submits the meta-box form to the server; once that finishes the saved
	// values are in the database and the preview can be re-rendered. Watch the
	// meta-box saving flag (falling back to the post-save flag) for a true->false
	// edge.
	var wasSaving = false;
	window.wp.data.subscribe( function () {
		var editPost = window.wp.data.select( 'core/edit-post' );
		var saving;
		if ( editPost && typeof editPost.isSavingMetaBoxes === 'function' ) {
			saving = editPost.isSavingMetaBoxes();
		} else {
			var editor = window.wp.data.select( 'core/editor' );
			saving = !! ( editor && editor.isSavingPost() && ! editor.isAutosavingPost() );
		}

		if ( wasSaving && ! saving ) {
			refresh();
		}
		wasSaving = saving;
	} );
} )();
