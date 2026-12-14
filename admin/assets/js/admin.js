/**
 * ReporterDesk admin behaviour.
 */
( function () {
	'use strict';

	var l10n = window.newscmsAdmin || {};

	// Confirmation for destructive / significant actions.
	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest( '[data-newscms-confirm]' );
		if ( el && ! window.confirm( el.getAttribute( 'data-newscms-confirm' ) || l10n.confirm ) ) {
			e.preventDefault();
		}
	} );

	// "More" menus: only one open at a time; close on outside click or Escape.
	var menus = document.querySelectorAll( 'details.newscms-menu' );
	menus.forEach( function ( menu ) {
		menu.addEventListener( 'toggle', function () {
			if ( menu.open ) {
				menus.forEach( function ( other ) {
					if ( other !== menu ) {
						other.open = false;
					}
				} );
			}
		} );
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target.closest( 'details.newscms-menu' ) ) {
			menus.forEach( function ( menu ) {
				menu.open = false;
			} );
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			menus.forEach( function ( menu ) {
				menu.open = false;
			} );
		}
	} );

	// Reject requires feedback.
	document.querySelectorAll( '[data-newscms-reject]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			var note = form.querySelector( 'textarea[name="note"]' );
			if ( note && ! note.value.trim() ) {
				e.preventDefault();
				form.classList.add( 'has-error' );
				window.alert( l10n.feedbackError );
				note.focus();
			}
		} );
	} );

	// Focus the reject form when linked from the list (#newscms-reject).
	if ( '#newscms-reject' === window.location.hash ) {
		var note = document.getElementById( 'newscms-note' );
		if ( note ) {
			note.focus();
		}
	}

	// "All categories" disables the individual category checkboxes.
	document.querySelectorAll( '[data-newscms-all-cats]' ).forEach( function ( toggle ) {
		var list = document.querySelector( '[data-newscms-cat-list]' );
		if ( ! list ) {
			return;
		}
		var sync = function () {
			list.disabled = toggle.checked;
		};
		toggle.addEventListener( 'change', sync );
		sync();
	} );

	// Reporter box settings: live preview.
	document.querySelectorAll( '[data-newscms-rbox-settings]' ).forEach( function ( wrap ) {
		var box = wrap.querySelector( '[data-newscms-rbox-preview] .newscms-rbox' );
		if ( ! box ) {
			return;
		}
		var heading = box.querySelector( '.newscms-rbox__heading' );
		var field = function ( key ) {
			return wrap.querySelector( '[name$="[' + key + ']"]:checked' ) || wrap.querySelector( 'select[name$="[' + key + ']"]' );
		};
		var checked = function ( key ) {
			var input = wrap.querySelector( 'input[type="checkbox"][name$="[' + key + ']"]' );
			return !! ( input && input.checked );
		};
		var sync = function () {
			var layout = field( 'rbox_layout' );
			var shape = field( 'rbox_photo_shape' );
			var size = field( 'rbox_photo_size' );
			var text = wrap.querySelector( '[data-newscms-rbox="heading"]' );
			box.className = [
				'newscms-rbox',
				'newscms-rbox--' + ( layout ? layout.value : 'left' ),
				'newscms-rbox--' + ( shape ? shape.value : 'circle' ),
				'newscms-rbox--' + ( size ? size.value : 'medium' ),
				checked( 'rbox_border' ) ? 'newscms-rbox--border' : '',
				checked( 'rbox_background' ) ? 'newscms-rbox--bg' : '',
				checked( 'rbox_show_label' ) ? '' : 'newscms-rbox--no-label',
			].join( ' ' ).replace( /\s+/g, ' ' ).trim();
			if ( heading && text ) {
				heading.textContent = text.value;
				heading.hidden = '' === text.value.trim();
			}
			wrap.querySelector( '[data-newscms-rbox-preview]' ).classList.toggle( 'is-off', ! checked( 'rbox_enabled' ) );
		};
		wrap.addEventListener( 'input', sync );
		wrap.addEventListener( 'change', sync );
		sync();
	} );

	// Reporter profile photo picker.
	document.querySelectorAll( '[data-newscms-photo]' ).forEach( function ( box ) {
		var input = box.querySelector( '[data-newscms-photo-id]' );
		var img = box.querySelector( '[data-newscms-photo-img]' );
		var choose = box.querySelector( '[data-newscms-photo-choose]' );
		var remove = box.querySelector( '[data-newscms-photo-remove]' );
		var frame = null;
		var size = box.getAttribute( 'data-newscms-photo-size' ) || 'thumbnail';
		var empty = box.querySelector( '[data-newscms-photo-empty]' );

		if ( choose ) {
			// The media library scripts may load after this file, so check for
			// them once the whole page has loaded, not straight away.
			var hideWithoutMedia = function () {
				if ( ! window.wp || ! window.wp.media ) {
					choose.hidden = true;
				}
			};
			if ( 'complete' === document.readyState ) {
				hideWithoutMedia();
			} else {
				window.addEventListener( 'load', hideWithoutMedia );
			}
			choose.addEventListener( 'click', function () {
				if ( ! window.wp || ! window.wp.media ) {
					return;
				}
				if ( ! frame ) {
					frame = window.wp.media( {
						title: box.getAttribute( 'data-newscms-photo-title' ) || l10n.choosePhoto,
						button: { text: l10n.usePhoto },
						library: { type: 'image' },
						multiple: false,
					} );
					frame.on( 'select', function () {
						var att = frame.state().get( 'selection' ).first().toJSON();
						var sizes = att.sizes || {};
						input.value = att.id;
						img.src = ( sizes[ size ] || sizes.full || att ).url;
						img.hidden = false;
						remove.hidden = false;
						if ( empty ) {
							empty.hidden = true;
						}
					} );
				}
				frame.open();
			} );
		}
		if ( remove ) {
			remove.addEventListener( 'click', function () {
				input.value = '';
				img.hidden = true;
				remove.hidden = true;
				if ( empty ) {
					empty.hidden = false;
				}
			} );
		}
	} );
} )();
