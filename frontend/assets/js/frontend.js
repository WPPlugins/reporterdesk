/**
 * ReporterDesk reporter frontend behaviour. Vanilla JS, no build step.
 */
( function () {
	'use strict';

	var data = window.newscmsData || { i18n: {} };
	var i18n = data.i18n || {};

	function $all( selector, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( selector ) );
	}

	/* Headline: one line of text that grows with its content */
	function initSingleLine() {
		$all( 'textarea[data-newscms-single-line]' ).forEach( function ( field ) {
			function grow() {
				field.style.height = 'auto';
				field.style.height = field.scrollHeight + 'px';
			}
			field.addEventListener( 'keydown', function ( e ) {
				if ( 'Enter' === e.key ) {
					e.preventDefault();
				}
			} );
			field.addEventListener( 'input', function () {
				if ( /[\r\n]/.test( field.value ) ) {
					field.value = field.value.replace( /[\r\n]+/g, ' ' );
				}
				grow();
			} );
			grow();
		} );
	}

	/* Show / hide password */
	function initPasswordToggles() {
		$all( '[data-newscms-toggle-password]' ).forEach( function ( btn ) {
			var input = document.getElementById( btn.getAttribute( 'data-newscms-toggle-password' ) );
			if ( ! input ) {
				return;
			}
			btn.addEventListener( 'click', function () {
				var show = 'password' === input.type;
				input.type = show ? 'text' : 'password';
				btn.classList.toggle( 'is-visible', show );
				btn.setAttribute( 'aria-label', show ? i18n.hide : i18n.show );
				btn.setAttribute( 'aria-pressed', show ? 'true' : 'false' );
			} );
		} );
	}

	/* Prevent double submission */
	function initSubmitOnce() {
		$all( 'form[data-newscms-submit-once]' ).forEach( function ( form ) {
			form.addEventListener( 'submit', function ( e ) {
				if ( form.getAttribute( 'data-submitting' ) ) {
					e.preventDefault();
					return;
				}
				form.setAttribute( 'data-submitting', '1' );
				$all( 'button[type="submit"]', form ).forEach( function ( b ) {
					b.classList.add( 'is-busy' );
					b.setAttribute( 'aria-disabled', 'true' );
				} );
				var clicked = e.submitter;
				if ( clicked && i18n.saving ) {
					clicked.setAttribute( 'data-label', clicked.textContent );
					clicked.textContent = i18n.saving;
				}
			} );
		} );
	}

	/* Article form: intent, unsaved changes, counters, image picker */
	function initArticleForm() {
		var form = document.querySelector( '[data-newscms-article-form]' );
		if ( ! form ) {
			return;
		}
		var dirty = false;
		var submitting = false;
		var intent = form.querySelector( '[data-newscms-intent]' );

		form.addEventListener( 'input', function () {
			dirty = true;
		} );
		form.addEventListener( 'change', function () {
			dirty = true;
		} );

		$all( '[data-newscms-intent-value]', form ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				if ( intent ) {
					intent.value = btn.getAttribute( 'data-newscms-intent-value' );
				}
			} );
		} );

		form.addEventListener( 'submit', function () {
			submitting = true;
			if ( window.tinymce && window.tinymce.triggerSave ) {
				window.tinymce.triggerSave();
			}
		} );

		function editorDirty() {
			if ( ! window.tinymce ) {
				return false;
			}
			var ed = window.tinymce.get( 'newscms_content' );
			return !! ( ed && ed.isDirty() );
		}

		window.addEventListener( 'beforeunload', function ( e ) {
			if ( submitting || ! ( dirty || editorDirty() ) ) {
				return;
			}
			e.preventDefault();
			e.returnValue = i18n.unsaved;
			return i18n.unsaved;
		} );

		var discard = form.querySelector( '[data-newscms-discard]' );
		if ( discard ) {
			discard.addEventListener( 'click', function ( e ) {
				if ( ( dirty || editorDirty() ) && ! window.confirm( i18n.unsaved ) ) {
					e.preventDefault();
					return;
				}
				submitting = true;
			} );
		}

		$all( '[data-newscms-counter]', form ).forEach( function ( input ) {
			var out = document.getElementById( input.getAttribute( 'data-newscms-counter' ) );
			if ( out ) {
				input.addEventListener( 'input', function () {
					out.textContent = input.value.length;
				} );
			}
		} );

		var focus = document.querySelector( '[data-newscms-focus]' );
		if ( focus ) {
			focus.focus();
		}

		$all( '[data-newscms-image]', form ).forEach( initImagePicker );
	}

	function initImagePicker( box ) {
		var idInput = box.querySelector( '[data-newscms-image-id]' );
		var fileInput = box.querySelector( '[data-newscms-image-file]' );
		var preview = box.querySelector( '[data-newscms-image-preview]' );
		var img = preview ? preview.querySelector( 'img' ) : null;
		var placeholder = preview ? preview.querySelector( '.newscms-image__placeholder' ) : null;
		var removeBtn = box.querySelector( '[data-newscms-image-remove]' );
		var libraryBtn = box.querySelector( '[data-newscms-image-library]' );
		var error = box.querySelector( '[data-newscms-image-error]' );
		var objectUrl = null;
		var frame = null;

		function showError( msg ) {
			if ( error ) {
				error.textContent = msg || '';
				error.hidden = ! msg;
			}
		}

		function setPreview( src ) {
			if ( ! img ) {
				return;
			}
			if ( src ) {
				img.src = src;
				img.hidden = false;
				placeholder.hidden = true;
				preview.classList.add( 'has-image' );
				removeBtn.hidden = false;
			} else {
				img.removeAttribute( 'src' );
				img.hidden = true;
				placeholder.hidden = false;
				preview.classList.remove( 'has-image' );
				removeBtn.hidden = true;
			}
		}

		if ( fileInput ) {
			fileInput.addEventListener( 'change', function () {
				showError( '' );
				var file = fileInput.files && fileInput.files[ 0 ];
				if ( ! file ) {
					return;
				}
				if ( data.allowedTypes && data.allowedTypes.indexOf( file.type ) === -1 ) {
					showError( i18n.badType );
					fileInput.value = '';
					return;
				}
				if ( data.maxUpload && file.size > data.maxUpload ) {
					showError( i18n.tooLarge );
					fileInput.value = '';
					return;
				}
				if ( objectUrl ) {
					URL.revokeObjectURL( objectUrl );
				}
				objectUrl = URL.createObjectURL( file );
				idInput.value = '';
				setPreview( objectUrl );
			} );
		}

		if ( removeBtn ) {
			removeBtn.addEventListener( 'click', function () {
				idInput.value = '';
				if ( fileInput ) {
					fileInput.value = '';
				}
				showError( '' );
				setPreview( '' );
				idInput.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
		}

		if ( libraryBtn ) {
			if ( ! window.wp || ! window.wp.media ) {
				libraryBtn.hidden = true;
				return;
			}
			libraryBtn.addEventListener( 'click', function () {
				if ( ! frame ) {
					frame = window.wp.media( {
						title: i18n.chooseImage,
						button: { text: i18n.useImage },
						library: { type: 'image' },
						multiple: false,
					} );
					frame.on( 'select', function () {
						var att = frame.state().get( 'selection' ).first().toJSON();
						if ( ! att || ! att.id ) {
							return;
						}
						var sizes = att.sizes || {};
						var src = ( sizes.medium_large || sizes.large || sizes.medium || sizes.full || att ).url;
						idInput.value = att.id;
						if ( fileInput ) {
							fileInput.value = '';
						}
						showError( '' );
						setPreview( src );
						idInput.dispatchEvent( new Event( 'change', { bubbles: true } ) );
					} );
				}
				frame.open();
			} );
		}
	}

	/* Generic confirmation for destructive links/buttons */
	function initConfirm() {
		document.addEventListener( 'click', function ( e ) {
			var el = e.target.closest( '[data-newscms-confirm]' );
			if ( el && ! window.confirm( el.getAttribute( 'data-newscms-confirm' ) || i18n.confirm ) ) {
				e.preventDefault();
			}
		} );
	}

	function init() {
		initSingleLine();
		initPasswordToggles();
		initSubmitOnce();
		initArticleForm();
		initConfirm();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
