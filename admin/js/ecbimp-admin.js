/**
 * The Blog Importer screen.
 *
 * Two loops: read the feed a page per request, then import the ticked posts a
 * post (or part of one) per request. Both survive a slow server, because the
 * state lives on the server and the screen only asks for the next step.
 */
( function ( $ ) {
	'use strict';

	var settings = window.ecbimpAdmin || {};
	var i18n = settings.i18n || {};

	/**
	 * One request to the plugin's own endpoints.
	 *
	 * @param {string} action Action name without the prefix.
	 * @param {Object} data   Extra fields.
	 * @return {Promise} jQuery promise.
	 */
	function request( action, data ) {
		return $.post(
			settings.ajaxUrl,
			$.extend( { action: 'ecbimp_' + action, nonce: settings.nonce }, data || {} )
		);
	}

	/**
	 * Fill in the numbers in a translated string.
	 *
	 * @param {string} template String with %s, or %1$s and %2$s.
	 * @param {*}      one      First value.
	 * @param {*}      two      Second value.
	 * @return {string} Finished string.
	 */
	function fill( template, one, two ) {
		return String( template ).replace( '%1$s', one ).replace( '%2$s', two ).replace( '%s', one );
	}

	/**
	 * A styled question with Yes and Cancel, in place of confirm().
	 *
	 * @param {jQuery}   slot    Where to show it.
	 * @param {string}   text    Question.
	 * @param {string}   note    Small print, or empty.
	 * @param {Function} onYes   Called when confirmed.
	 */
	function ask( slot, text, note, onYes ) {
		var box = $( '<div class="ecbimp-confirm" role="alertdialog" />' );
		box.append( $( '<p />' ).text( text ) );
		if ( note ) {
			box.append( $( '<p class="ecbimp-confirm-note" />' ).text( note ) );
		}
		var yes = $( '<button type="button" class="button button-primary" />' ).text( i18n.confirm );
		var no = $( '<button type="button" class="button" />' ).text( i18n.cancel );
		box.append( yes, no );
		slot.empty().append( box );
		yes.trigger( 'focus' );
		yes.on( 'click', function () {
			slot.empty();
			onYes();
		} );
		no.on( 'click', function () {
			slot.empty();
		} );
	}

	/**
	 * Show an error in a status line.
	 *
	 * @param {jQuery} status Status element.
	 * @param {string} text   Message.
	 */
	function fail( status, text ) {
		status.removeClass( 'is-done' ).addClass( 'is-error' ).text( text || i18n.error );
	}

	/**
	 * Step one: read the feed until it ends.
	 */
	function readFeed() {
		var panel = $( '#ecbimp-reading' );

		if ( ! panel.length ) {
			return;
		}

		var status = $( '#ecbimp-read-status' );
		var retries = 0;

		function next() {
			request( 'read' )
				.done( function ( response ) {
					if ( ! response || ! response.success ) {
						panel.find( '.spinner' ).removeClass( 'is-active' );
						fail( status, response && response.data ? response.data.message : '' );
						// The server has cleared the import: swap Cancel for a way back.
						panel.find( 'form' ).remove();
						panel.append( $( '<p />' ).append( $( '<a class="button button-primary" />' ).attr( 'href', settings.pageUrl ).text( i18n.tryAgain ) ) );
						return;
					}
					retries = 0;
					var found = response.data.found || 0;
					status.text( fill( 1 === found ? i18n.readingOne : i18n.readingMany, found ) );
					if ( response.data.done ) {
						status.text( i18n.readDone );
						window.location.href = settings.pageUrl;
						return;
					}
					next();
				} )
				.fail( function () {
					// A slow feed page can time out once; try it again.
					if ( retries < 2 ) {
						retries++;
						window.setTimeout( next, 1500 );
						return;
					}
					panel.find( '.spinner' ).removeClass( 'is-active' );
					fail( status );
				} );
		}

		next();
	}

	/**
	 * Show the number of ticked posts on the import button.
	 *
	 * @param {jQuery} button Button.
	 * @param {number} count  Ticked posts.
	 */
	function setCount( button, count ) {
		button.data( 'selected', count ).attr( 'data-selected', count );
		button.prop( 'disabled', 0 === count );
		button.text( 0 === count ? i18n.buttonNone : fill( 1 === count ? i18n.buttonOne : i18n.buttonMany, count ) );
	}

	/**
	 * Ticking posts on and off.
	 */
	function picking() {
		var button = $( '#ecbimp-import' );

		$( document ).on( 'change', '.ecbimp-pick', function () {
			var box = $( this );
			request( 'select', { ids: [ box.val() ], on: box.is( ':checked' ) ? '1' : '0' } ).done( function ( response ) {
				if ( response && response.success ) {
					setCount( button, response.data.selected );
				}
			} );
		} );

		$( '#ecbimp-pick-all' ).on( 'change', function () {
			var on = $( this ).is( ':checked' );
			$( '.ecbimp-pick' ).prop( 'checked', on );
			request( 'select', { all: '1', on: on ? '1' : '0' } ).done( function ( response ) {
				if ( response && response.success ) {
					setCount( button, response.data.selected );
				}
			} );
		} );
	}

	/**
	 * Step two: import the ticked posts.
	 */
	function importing() {
		var button = $( '#ecbimp-import' );

		if ( ! button.length ) {
			return;
		}

		var bar = $( '#ecbimp-progress' );
		var status = $( '#ecbimp-status' );

		button.on( 'click', function () {
			var count = parseInt( button.data( 'selected' ), 10 ) || 0;

			if ( ! count ) {
				fail( status, i18n.noneTicked );
				return;
			}

			status.removeClass( 'is-error' ).text( '' );

			ask( $( '#ecbimp-import-confirm' ), fill( 1 === count ? i18n.importAskOne : i18n.importAsk, count ), i18n.importNote, start );
		} );

		function start() {
			button.prop( 'disabled', true );
			$( '#ecbimp-options :input, .ecbimp-pick, #ecbimp-pick-all' ).prop( 'disabled', true );

			request( 'begin', {
				status: $( 'input[name="ecbimp_status"]:checked' ).val() || 'original',
				category: $( '#ecbimp-category' ).val() || 0,
				terms: $( '#ecbimp-terms' ).is( ':checkbox' ) ? ( $( '#ecbimp-terms' ).is( ':checked' ) ? '1' : '0' ) : '0',
				featured: $( '#ecbimp-featured' ).is( ':checked' ) ? '1' : '0',
				pictures: $( '#ecbimp-pictures' ).is( ':checked' ) ? '1' : '0',
			} )
				.done( function ( response ) {
					if ( ! response || ! response.success ) {
						fail( status, response && response.data ? response.data.message : '' );
						button.prop( 'disabled', false );
						return;
					}
					run( response.data.ids || [] );
				} )
				.fail( function () {
					fail( status );
					button.prop( 'disabled', false );
				} );
		}

		function run( ids ) {
			var total = ids.length;
			var index = 0;
			var retries = 0;

			bar.prop( 'hidden', false ).removeClass( 'is-done is-error' );

			function show( picturesWaiting ) {
				var shown = Math.min( index + 1, total );
				status.text( fill( picturesWaiting ? i18n.pictures : i18n.progress, shown, total ) );
				bar.children( 'span' ).css( 'width', Math.round( ( index / Math.max( total, 1 ) ) * 100 ) + '%' );
			}

			function replaceRow( html ) {
				if ( ! html ) {
					return;
				}
				var row = $( html );
				var old = $( '#ecbimp-rows tr[data-id="' + row.data( 'id' ) + '"]' );
				if ( old.length ) {
					old.replaceWith( row );
				}
			}

			function next() {
				if ( index >= total ) {
					finish();
					return;
				}

				show( false );

				request( 'import', { item: ids[ index ] } )
					.done( function ( response ) {
						retries = 0;
						if ( response && response.success && ! response.data.done ) {
							// More pictures to copy for this post.
							show( true );
							next();
							return;
						}
						if ( response && response.data ) {
							replaceRow( response.data.row );
						}
						index++;
						next();
					} )
					.fail( function () {
						// A timed out request loses nothing: the pictures
						// copied so far are kept, so the same post is asked
						// for again.
						if ( retries < 3 ) {
							retries++;
							window.setTimeout( next, 2000 );
							return;
						}
						retries = 0;
						index++;
						next();
					} );
			}

			function finish() {
				bar.addClass( 'is-done' ).children( 'span' ).css( 'width', '100%' );
				status.addClass( 'is-done' ).text( i18n.finishing );
				request( 'finish' ).always( function () {
					window.location.href = settings.pageUrl;
				} );
			}

			next();
		}
	}

	/**
	 * Undo and start again both ask first.
	 */
	function guarded() {
		$( '#ecbimp-undo-form' ).on( 'submit', function ( event ) {
			var form = this;
			if ( $( form ).data( 'confirmed' ) ) {
				return;
			}
			event.preventDefault();
			ask( $( '#ecbimp-undo-confirm' ), i18n.undoAsk, '', function () {
				$( form ).data( 'confirmed', true ).trigger( 'submit' );
			} );
		} );

		$( '#ecbimp-clear-form' ).on( 'submit', function ( event ) {
			var form = this;
			if ( $( form ).data( 'confirmed' ) ) {
				return;
			}
			event.preventDefault();
			ask( $( '#ecbimp-clear-confirm' ), i18n.clearAsk, '', function () {
				$( form ).data( 'confirmed', true ).trigger( 'submit' );
			} );
		} );
	}

	$( function () {
		readFeed();
		picking();
		importing();
		guarded();
	} );
}( jQuery ) );
