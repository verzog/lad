/**
 * Locate a Doctor — front-end behaviour.
 *
 * Draws an OpenStreetMap/Leaflet map with clustered doctor pins, renders a
 * filterable grid/list of doctor cards, and can sort by distance from the
 * visitor's location.
 *
 * No build step: this is plain browser JavaScript.
 */
( function () {
	'use strict';

	// Strings passed from PHP (translatable). Fall back to English if missing.
	var I18N = window.LAD_I18N || {};
	function t( key, fallback ) {
		return I18N[ key ] || fallback;
	}

	// Point Leaflet at its marker images on the CDN so pins always show.
	function fixLeafletIcons() {
		if ( ! window.L ) {
			return;
		}
		delete L.Icon.Default.prototype._getIconUrl;
		L.Icon.Default.mergeOptions( {
			iconRetinaUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon-2x.png',
			iconUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon.png',
			shadowUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-shadow.png'
		} );
	}

	/**
	 * Distance in kilometres between two lat/lng points (Haversine formula).
	 */
	function distanceKm( lat1, lng1, lat2, lng2 ) {
		var R = 6371; // Earth radius in km.
		var dLat = ( ( lat2 - lat1 ) * Math.PI ) / 180;
		var dLng = ( ( lng2 - lng1 ) * Math.PI ) / 180;
		var a =
			Math.sin( dLat / 2 ) * Math.sin( dLat / 2 ) +
			Math.cos( ( lat1 * Math.PI ) / 180 ) *
				Math.cos( ( lat2 * Math.PI ) / 180 ) *
				Math.sin( dLng / 2 ) *
				Math.sin( dLng / 2 );
		return R * 2 * Math.atan2( Math.sqrt( a ), Math.sqrt( 1 - a ) );
	}

	/** Create an element with optional class and text. */
	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text !== undefined && text !== null && text !== '' ) {
			node.textContent = text;
		}
		return node;
	}

	/**
	 * One instance of the tool, bound to a single .lad-app container.
	 */
	function LadApp( root ) {
		this.root = root;
		this.restUrl = root.getAttribute( 'data-rest' );
		this.region = ( root.getAttribute( 'data-region' ) || '' ).toUpperCase();
		this.defaultLat = parseFloat( root.getAttribute( 'data-lat' ) ) || -25.2744;
		this.defaultLng = parseFloat( root.getAttribute( 'data-lng' ) ) || 133.7751;
		this.defaultZoom = parseInt( root.getAttribute( 'data-zoom' ), 10 ) || 4;

		this.doctors = []; // All doctors from the server.
		this.filtered = []; // Currently visible doctors.
		this.markers = {}; // doctorId -> Leaflet marker.
		this.userLatLng = null; // Visitor location, once known.
		this.view = 'grid';

		this.mapEl = root.querySelector( '.lad-map' );
		this.resultsEl = root.querySelector( '.lad-results' );
		this.statusEl = root.querySelector( '.lad-status' );
		this.searchEl = root.querySelector( '.lad-search' );
		this.accredEl = root.querySelector( '.lad-accreditation' );
		this.nearMeEl = root.querySelector( '.lad-near-me' );
		this.viewBtns = root.querySelectorAll( '.lad-view' );

		this.init();
	}

	LadApp.prototype.init = function () {
		var self = this;

		fixLeafletIcons();

		// Build the map.
		this.map = L.map( this.mapEl ).setView(
			[ this.defaultLat, this.defaultLng ],
			this.defaultZoom
		);
		L.tileLayer( 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
			maxZoom: 19,
			attribution:
				'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
		} ).addTo( this.map );

		this.cluster = L.markerClusterGroup();
		this.map.addLayer( this.cluster );

		// Keep the card list in step with the map: re-render the cards whenever the
		// map is panned or zoomed, so the list shows the doctors currently in view
		// instead of one very long list.
		this.map.on( 'moveend', function () {
			self.renderCards();
		} );

		// Wire up the controls.
		if ( this.searchEl ) {
			this.searchEl.addEventListener( 'input', function () {
				self.applyFilters();
			} );
		}
		if ( this.accredEl ) {
			this.accredEl.addEventListener( 'change', function () {
				self.applyFilters();
			} );
		}
		if ( this.nearMeEl ) {
			this.nearMeEl.addEventListener( 'click', function () {
				self.locateUser();
			} );
		}
		Array.prototype.forEach.call( this.viewBtns, function ( btn ) {
			btn.addEventListener( 'click', function () {
				self.setView( btn.getAttribute( 'data-view' ) );
			} );
		} );

		this.loadDoctors();
	};

	LadApp.prototype.setStatus = function ( message ) {
		if ( this.statusEl ) {
			this.statusEl.textContent = message || '';
		}
	};

	LadApp.prototype.loadDoctors = function () {
		var self = this;
		var url = this.restUrl;
		if ( this.region ) {
			url += ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + 'region=' + encodeURIComponent( this.region );
		}

		this.setStatus( t( 'loading', 'Loading doctors…' ) );

		fetch( url, { headers: { Accept: 'application/json' } } )
			.then( function ( resp ) {
				if ( ! resp.ok ) {
					throw new Error( 'HTTP ' + resp.status );
				}
				return resp.json();
			} )
			.then( function ( data ) {
				self.doctors = Array.isArray( data ) ? data : [];
				self.buildAccreditationOptions();
				self.applyFilters();
			} )
			.catch( function () {
				self.setStatus( t( 'loadError', 'Sorry, the doctor list could not be loaded.' ) );
			} );
	};

	/** Fill the accreditation dropdown from the data. */
	LadApp.prototype.buildAccreditationOptions = function () {
		if ( ! this.accredEl ) {
			return;
		}
		var seen = {};
		var values = [];
		this.doctors.forEach( function ( d ) {
			( d.accreditation || [] ).forEach( function ( a ) {
				if ( a && ! seen[ a ] ) {
					seen[ a ] = true;
					values.push( a );
				}
			} );
		} );
		values.sort();
		var self = this;
		values.forEach( function ( a ) {
			var opt = el( 'option', null, a );
			opt.value = a;
			self.accredEl.appendChild( opt );
		} );
	};

	/** Apply the search text + accreditation filter, then re-render. */
	LadApp.prototype.applyFilters = function () {
		var term = ( this.searchEl && this.searchEl.value ? this.searchEl.value : '' )
			.trim()
			.toLowerCase();
		var accred = this.accredEl ? this.accredEl.value : '';

		this.filtered = this.doctors.filter( function ( d ) {
			// Text match across a few useful fields.
			if ( term ) {
				var haystack = [ d.name, d.clinic, d.address, d.suburb, d.postcode, d.state ]
					.join( ' ' )
					.toLowerCase();
				if ( haystack.indexOf( term ) === -1 ) {
					return false;
				}
			}
			// Accreditation match.
			if ( accred ) {
				if ( ! d.accreditation || d.accreditation.indexOf( accred ) === -1 ) {
					return false;
				}
			}
			return true;
		} );

		// If we know where the visitor is, sort nearest-first and tag distance.
		if ( this.userLatLng ) {
			var u = this.userLatLng;
			this.filtered.forEach( function ( d ) {
				if ( d.lat != null && d.lng != null ) {
					d._distance = distanceKm( u.lat, u.lng, d.lat, d.lng );
				} else {
					d._distance = Infinity;
				}
			} );
			this.filtered.sort( function ( a, b ) {
				return a._distance - b._distance;
			} );
		}

		this.renderMarkers();
		this.renderCards();
	};

	/** Put a marker on the map for each visible doctor. */
	LadApp.prototype.renderMarkers = function () {
		var self = this;
		this.cluster.clearLayers();
		this.markers = {};

		var bounds = [];
		this.filtered.forEach( function ( d ) {
			if ( d.lat == null || d.lng == null ) {
				return;
			}
			var marker = L.marker( [ d.lat, d.lng ] );
			marker.bindPopup( self.popupHtml( d ) );
			self.cluster.addLayer( marker );
			self.markers[ d.id ] = marker;
			bounds.push( [ d.lat, d.lng ] );
		} );

		// Fit the map to the visible pins (unless we've centred on the user).
		if ( ! this.userLatLng && bounds.length ) {
			this.map.fitBounds( bounds, { padding: [ 30, 30 ], maxZoom: 12 } );
		}
	};

	/** Build the popup content for a doctor (as an HTML string). */
	LadApp.prototype.popupHtml = function ( d ) {
		var wrap = el( 'div', 'lad-popup' );
		wrap.appendChild( el( 'strong', null, d.name ) );
		if ( d.clinic ) {
			wrap.appendChild( el( 'div', null, d.clinic ) );
		}
		var addr = [ d.address, d.suburb, d.state, d.postcode ]
			.filter( Boolean )
			.join( ', ' );
		if ( addr ) {
			wrap.appendChild( el( 'div', 'lad-popup-addr', addr ) );
		}
		if ( d.phone ) {
			var pLine = el( 'div' );
			var pLink = el( 'a', null, d.phone );
			pLink.href = 'tel:' + d.phone.replace( /\s+/g, '' );
			pLine.appendChild( pLink );
			wrap.appendChild( pLine );
		}
		if ( d.website ) {
			var wLine = el( 'div' );
			var wLink = el( 'a', null, t( 'viewProfile', 'View profile' ) );
			wLink.href = d.website;
			wLink.target = '_blank';
			wLink.rel = 'noopener';
			wLine.appendChild( wLink );
			wrap.appendChild( wLine );
		}
		return wrap;
	};

	/**
	 * The filtered doctors that should appear in the card list right now: those
	 * whose pin is within the current map view. Doctors without coordinates can't
	 * be placed on the map, so they are always listed rather than hidden.
	 */
	LadApp.prototype.visibleCards = function () {
		var bounds = this.map ? this.map.getBounds() : null;
		if ( ! bounds ) {
			return this.filtered;
		}
		return this.filtered.filter( function ( d ) {
			if ( d.lat == null || d.lng == null ) {
				return true;
			}
			return bounds.contains( [ d.lat, d.lng ] );
		} );
	};

	/** Render the result cards for the doctors currently in view. */
	LadApp.prototype.renderCards = function () {
		var self = this;
		var list = this.visibleCards();

		// Remember which card holds keyboard focus. A re-render triggered by map
		// movement (e.g. activating a card pans the map) must not drop the user's
		// place in the list.
		var activeId = null;
		var active = document.activeElement;
		if ( active && active.classList && active.classList.contains( 'lad-card' ) ) {
			activeId = active.getAttribute( 'data-lad-id' );
		}

		this.resultsEl.innerHTML = '';

		if ( ! list.length ) {
			// Distinguish "nothing matches your search" from "nothing in this part
			// of the map" so the visitor knows to zoom out rather than retype.
			var message = this.filtered.length
				? t( 'noneInView', 'No doctors in this part of the map — zoom out or move the map.' )
				: t( 'noResults', 'No doctors match your search.' );
			this.resultsEl.appendChild( el( 'p', 'lad-no-results', message ) );
			this.setStatus( message );
			return;
		}

		this.setStatus(
			t( 'resultsCount', '%d doctors found' ).replace( '%d', list.length )
		);

		var focusCard = null;
		list.forEach( function ( d ) {
			var card = self.cardEl( d );
			if ( activeId !== null && String( d.id ) === activeId ) {
				focusCard = card;
			}
			self.resultsEl.appendChild( card );
		} );

		// Restore focus to the same doctor's card if it's still shown.
		if ( focusCard ) {
			focusCard.focus();
		}
	};

	/** Build one result card as a DOM element. */
	LadApp.prototype.cardEl = function ( d ) {
		var self = this;
		var card = el( 'div', 'lad-card' );
		card.setAttribute( 'tabindex', '0' );
		card.setAttribute( 'role', 'button' );
		card.setAttribute( 'data-lad-id', d.id );

		// Photo / logo.
		if ( d.photo ) {
			var img = el( 'img', 'lad-card-photo' );
			img.src = d.photo;
			img.alt = d.name;
			img.loading = 'lazy';
			card.appendChild( img );
		}

		var body = el( 'div', 'lad-card-body' );
		body.appendChild( el( 'h3', 'lad-card-name', d.name ) );

		if ( d.clinic ) {
			body.appendChild( el( 'div', 'lad-card-clinic', d.clinic ) );
		}

		// Accreditation badges.
		if ( d.accreditation && d.accreditation.length ) {
			var badges = el( 'div', 'lad-badges' );
			d.accreditation.forEach( function ( a ) {
				badges.appendChild( el( 'span', 'lad-badge', a ) );
			} );
			body.appendChild( badges );
		}

		// Address.
		var addr = [ d.address, d.suburb, d.state, d.postcode ]
			.filter( Boolean )
			.join( ', ' );
		if ( addr ) {
			body.appendChild( el( 'div', 'lad-card-addr', addr ) );
		}

		// Distance (only after "Use my location").
		if ( typeof d._distance === 'number' && isFinite( d._distance ) ) {
			body.appendChild(
				el(
					'div',
					'lad-card-distance',
					d._distance.toFixed( 1 ) + ' ' + t( 'kmAway', 'km away' )
				)
			);
		}

		// Contact + profile links.
		var meta = el( 'div', 'lad-card-meta' );
		if ( d.phone ) {
			var ph = el( 'a', 'lad-card-phone', d.phone );
			ph.href = 'tel:' + d.phone.replace( /\s+/g, '' );
			ph.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
			} );
			meta.appendChild( ph );
		}
		if ( d.email ) {
			var em = el( 'a', 'lad-card-email', t( 'emailLabel', 'Email' ) );
			em.href = 'mailto:' + d.email;
			em.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
			} );
			meta.appendChild( em );
		}
		if ( d.website ) {
			var link = el( 'a', 'lad-card-link', t( 'viewProfile', 'View profile' ) );
			link.href = d.website;
			link.target = '_blank';
			link.rel = 'noopener';
			link.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
			} );
			meta.appendChild( link );
		}
		body.appendChild( meta );
		card.appendChild( body );

		// Clicking the card focuses the pin on the map.
		function focusMarker() {
			var marker = self.markers[ d.id ];
			if ( marker ) {
				self.map.setView( [ d.lat, d.lng ], Math.max( self.map.getZoom(), 12 ) );
				self.cluster.zoomToShowLayer( marker, function () {
					marker.openPopup();
				} );
			}
		}
		card.addEventListener( 'click', focusMarker );
		card.addEventListener( 'keydown', function ( e ) {
			// Only handle Enter/Space on the card itself — not when the key was
			// pressed on a nested phone/email/profile link, which must stay
			// keyboard-activatable.
			if ( e.target !== card ) {
				return;
			}
			if ( e.key === 'Enter' || e.key === ' ' ) {
				e.preventDefault();
				focusMarker();
			}
		} );

		return card;
	};

	/** Ask the browser for the visitor's location, then sort by distance. */
	LadApp.prototype.locateUser = function () {
		var self = this;
		if ( ! navigator.geolocation ) {
			this.setStatus( t( 'geoError', 'We could not get your location.' ) );
			return;
		}
		this.setStatus( t( 'locating', 'Finding your location…' ) );

		navigator.geolocation.getCurrentPosition(
			function ( pos ) {
				self.userLatLng = {
					lat: pos.coords.latitude,
					lng: pos.coords.longitude
				};

				// Drop/replace a marker for the visitor.
				if ( self.userMarker ) {
					self.map.removeLayer( self.userMarker );
				}
				self.userMarker = L.circleMarker(
					[ self.userLatLng.lat, self.userLatLng.lng ],
					{ radius: 8, color: '#1e73be', fillColor: '#1e73be', fillOpacity: 0.7 }
				).addTo( self.map );

				self.map.setView( [ self.userLatLng.lat, self.userLatLng.lng ], 9 );
				self.applyFilters();
			},
			function () {
				self.setStatus( t( 'geoError', 'We could not get your location.' ) );
			},
			{ enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 }
		);
	};

	/** Switch between grid and list layouts. */
	LadApp.prototype.setView = function ( view ) {
		this.view = view === 'list' ? 'list' : 'grid';
		this.resultsEl.classList.toggle( 'lad-view-list', this.view === 'list' );
		this.resultsEl.classList.toggle( 'lad-view-grid', this.view === 'grid' );
		Array.prototype.forEach.call( this.viewBtns, function ( btn ) {
			var isActive = btn.getAttribute( 'data-view' ) === view;
			btn.setAttribute( 'aria-pressed', isActive ? 'true' : 'false' );
		} );
		// Leaflet needs a nudge if its container size changed.
		if ( this.map ) {
			this.map.invalidateSize();
		}
	};

	// Start every instance on the page once the DOM is ready.
	function boot() {
		var apps = document.querySelectorAll( '.lad-app' );
		Array.prototype.forEach.call( apps, function ( root ) {
			if ( ! root.getAttribute( 'data-lad-ready' ) ) {
				root.setAttribute( 'data-lad-ready', '1' );
				new LadApp( root );
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
