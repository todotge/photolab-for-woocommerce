/**
 * Photolab Multidomain admin — vanilla JS, no framework.
 *
 * Config passed via window.photolabMultidomainConfig (wp_localize_script).
 *
 * Three sections on the page:
 *   1. Satellites table (CRUD + test connection)
 *   2. Command panel (satellite selector → album list + actions)
 *   3. Upload form (new album on selected satellite)
 */

( function () {
	'use strict';

	const cfg     = window.photolabMultidomainConfig || {};
	const restUrl = cfg.restUrl || '';
	const nonce   = cfg.nonce   || '';

	// ── REST helper ───────────────────────────────────────────────────────────

	async function apiFetch( endpoint, options ) {
		options = options || {};
		const url     = restUrl + endpoint;
		const headers = Object.assign( { 'X-WP-Nonce': nonce }, options.headers || {} );

		// Multipart doesn't set Content-Type — browser does it with boundary.
		if ( ! ( options.body instanceof FormData ) ) {
			headers['Content-Type'] = 'application/json';
		}

		const response = await fetch( url, Object.assign( {}, options, { headers: headers } ) );

		if ( ! response.ok ) {
			const err = await response.json().catch( function () {
				return { message: response.statusText };
			} );
			const error  = new Error( err.message || 'HTTP ' + response.status );
			error.status = response.status;
			throw error;
		}

		return response.json();
	}

	// ── Elements ──────────────────────────────────────────────────────────────

	const elTbody           = document.getElementById( 'pmdSatellitesTbody' );
	const elForm            = document.getElementById( 'pmdAddSatelliteForm' );
	const elAlert           = document.getElementById( 'pmdAlert' );
	const elTargetSelect    = document.getElementById( 'pmdTargetSatellite' );
	const elRefreshBtn      = document.getElementById( 'pmdRefreshAlbums' );
	const elRefreshStatus   = document.getElementById( 'pmdRefreshStatus' );
	const elCommandPanel    = document.getElementById( 'pmdCommandPanel' );
	const elAlbumsTbody     = document.getElementById( 'pmdAlbumsTbody' );
	const elUploadForm      = document.getElementById( 'pmdUploadForm' );
	const elUploadStatus    = document.getElementById( 'pmdUploadStatus' );

	// ── Alert ─────────────────────────────────────────────────────────────────

	function showAlert( message, isSuccess ) {
		if ( ! elAlert ) return;
		elAlert.hidden       = false;
		elAlert.textContent  = message;
		elAlert.className    = isSuccess ? 'notice notice-success' : 'notice notice-error';
		elAlert.style.padding = '10px 12px';
	}

	function clearAlert() {
		if ( elAlert ) elAlert.hidden = true;
	}

	// ── Utils ─────────────────────────────────────────────────────────────────

	function escHtml( str ) {
		return String( str )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

	// ── Satellites table ──────────────────────────────────────────────────────

	function renderSatellites( satellites ) {
		if ( ! elTbody ) return;

		// Keep target select in sync
		if ( elTargetSelect ) {
			const cur = elTargetSelect.value;
			elTargetSelect.innerHTML = '<option value="">— Seleziona —</option>' +
				satellites.map( function ( s ) {
					return '<option value="' + escHtml( s.id ) + '">' + escHtml( s.label ) + ' (' + escHtml( s.url ) + ')</option>';
				} ).join( '' );
			if ( cur ) elTargetSelect.value = cur;
		}

		if ( ! satellites.length ) {
			elTbody.innerHTML = '<tr><td colspan="5">Nessun satellite configurato.</td></tr>';
			resetCommandPanel();
			return;
		}

		elTbody.innerHTML = satellites.map( function ( sat ) {
			return (
				'<tr data-satellite-id="' + escHtml( sat.id ) + '">' +
				'<td>' + escHtml( sat.label ) + '</td>' +
				'<td>' + escHtml( sat.url ) + '</td>' +
				'<td>' + escHtml( sat.username ) + '</td>' +
				'<td class="pmd-ping-status">—</td>' +
				'<td>' +
				'<button type="button" class="button button-small pmd-ping-btn" data-id="' + escHtml( sat.id ) + '">' +
				'Test connessione</button> ' +
				'<button type="button" class="button button-small button-link-delete pmd-delete-btn" data-id="' + escHtml( sat.id ) + '">' +
				'Elimina</button>' +
				'</td>' +
				'</tr>'
			);
		} ).join( '' );

		elTbody.querySelectorAll( '.pmd-ping-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () { pingSatellite( btn.dataset.id, btn ); } );
		} );
		elTbody.querySelectorAll( '.pmd-delete-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				if ( confirm( 'Eliminare questo satellite?' ) ) deleteSatellite( btn.dataset.id );
			} );
		} );
	}

	async function loadSatellites() {
		try {
			const satellites = await apiFetch( '/satellites', { method: 'GET' } );
			renderSatellites( satellites );
		} catch ( err ) {
			showAlert( 'Errore caricamento satelliti: ' + err.message, false );
		}
	}

	async function pingSatellite( id, btn ) {
		const row        = btn.closest( 'tr' );
		const statusCell = row ? row.querySelector( '.pmd-ping-status' ) : null;

		btn.disabled = true;
		if ( statusCell ) statusCell.textContent = 'Test in corso...';

		try {
			await apiFetch( '/satellites/' + encodeURIComponent( id ) + '/ping', { method: 'POST' } );
			if ( statusCell ) statusCell.innerHTML = '<span style="color:green;">&#9679; OK</span>';
		} catch ( err ) {
			if ( statusCell ) statusCell.innerHTML = '<span style="color:red;">&#9679; ' + escHtml( err.message ) + '</span>';
		} finally {
			btn.disabled = false;
		}
	}

	async function deleteSatellite( id ) {
		try {
			await apiFetch( '/satellites/' + encodeURIComponent( id ), { method: 'DELETE' } );
			await loadSatellites();
		} catch ( err ) {
			showAlert( 'Errore eliminazione satellite: ' + err.message, false );
		}
	}

	// ── Add satellite form ────────────────────────────────────────────────────

	if ( elForm ) {
		elForm.addEventListener( 'submit', async function ( e ) {
			e.preventDefault();
			clearAlert();

			const payload = {
				label:        document.getElementById( 'pmdLabel' ).value,
				url:          document.getElementById( 'pmdUrl' ).value,
				username:     document.getElementById( 'pmdUsername' ).value,
				app_password: document.getElementById( 'pmdAppPassword' ).value,
			};

			try {
				await apiFetch( '/satellites', { method: 'POST', body: JSON.stringify( payload ) } );
				elForm.reset();
				showAlert( 'Satellite aggiunto.', true );
				await loadSatellites();
			} catch ( err ) {
				showAlert( 'Errore aggiunta satellite: ' + err.message, false );
			}
		} );
	}

	// ── Command panel ─────────────────────────────────────────────────────────

	function resetCommandPanel() {
		if ( elCommandPanel ) elCommandPanel.style.display = 'none';
		if ( elRefreshBtn ) elRefreshBtn.disabled = true;
		if ( elRefreshStatus ) elRefreshStatus.style.display = 'none';
		if ( elAlbumsTbody ) elAlbumsTbody.innerHTML = '';
	}

	if ( elTargetSelect ) {
		elTargetSelect.addEventListener( 'change', function () {
			resetCommandPanel();
			if ( elTargetSelect.value ) {
				if ( elRefreshBtn ) elRefreshBtn.disabled = false;
			} else {
				if ( elRefreshBtn ) elRefreshBtn.disabled = true;
			}
		} );
	}

	if ( elRefreshBtn ) {
		elRefreshBtn.addEventListener( 'click', loadAlbums );
	}

	async function loadAlbums() {
		const sid = elTargetSelect ? elTargetSelect.value : '';
		if ( ! sid ) return;

		clearAlert();
		if ( elRefreshStatus ) elRefreshStatus.style.display = 'inline';
		if ( elRefreshBtn ) elRefreshBtn.disabled = true;

		try {
			const albums = await apiFetch( '/command/albums?satellite_id=' + encodeURIComponent( sid ), { method: 'GET' } );
			renderAlbums( albums );
			if ( elCommandPanel ) elCommandPanel.style.display = 'block';
		} catch ( err ) {
			showAlert( 'Errore caricamento album: ' + err.message, false );
			resetCommandPanel();
		} finally {
			if ( elRefreshStatus ) elRefreshStatus.style.display = 'none';
			if ( elRefreshBtn ) elRefreshBtn.disabled = false;
		}
	}

	function renderAlbums( albums ) {
		if ( ! elAlbumsTbody ) return;

		if ( ! albums || ! albums.length ) {
			elAlbumsTbody.innerHTML = '<tr><td colspan="5">Nessun album sul satellite.</td></tr>';
			return;
		}

		elAlbumsTbody.innerHTML = albums.map( function ( a ) {
			const expiration = a.expiration_date ? a.expiration_date.substring( 0, 10 ) : '—';
			const isDeletable = a.status === 'idle' || a.status === 'aborted';
			const isResettable = a.status === 'aborted';

			return (
				'<tr data-album-id="' + escHtml( String( a.id ) ) + '">' +
				'<td>' + escHtml( a.album_name ) + '</td>' +
				'<td>' + escHtml( String( a.photo_count ) ) + '</td>' +
				'<td>' + escHtml( a.status ) + '</td>' +
				'<td>' + escHtml( expiration ) + '</td>' +
				'<td>' +
				( isDeletable ? '<button type="button" class="button button-small pmd-delete-album-btn">Elimina</button> ' : '' ) +
				( isResettable ? '<button type="button" class="button button-small pmd-reset-album-btn">Reset</button>' : '' ) +
				'</td>' +
				'</tr>'
			);
		} ).join( '' );

		elAlbumsTbody.querySelectorAll( '.pmd-delete-album-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				const row = btn.closest( 'tr' );
				const id  = row ? row.dataset.albumId : '';
				if ( id && confirm( 'Eliminare questo album sul satellite?' ) ) {
					deleteAlbum( id );
				}
			} );
		} );

		elAlbumsTbody.querySelectorAll( '.pmd-reset-album-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				const row = btn.closest( 'tr' );
				const id  = row ? row.dataset.albumId : '';
				if ( id && confirm( 'Resettare questo album sul satellite?' ) ) {
					resetAlbum( id );
				}
			} );
		} );
	}

	async function deleteAlbum( albumId ) {
		const sid = elTargetSelect ? elTargetSelect.value : '';
		if ( ! sid ) return;
		clearAlert();

		try {
			const result = await apiFetch(
				'/command/album/' + encodeURIComponent( albumId ) + '/delete',
				{ method: 'POST', body: JSON.stringify( { satellite_id: sid } ) }
			);
			showAlert( 'Album eliminato.', true );
			await loadAlbums();
		} catch ( err ) {
			showAlert( 'Errore eliminazione album: ' + err.message, false );
		}
	}

	async function resetAlbum( albumId ) {
		const sid = elTargetSelect ? elTargetSelect.value : '';
		if ( ! sid ) return;
		clearAlert();

		try {
			await apiFetch(
				'/command/album/' + encodeURIComponent( albumId ) + '/reset',
				{ method: 'POST', body: JSON.stringify( { satellite_id: sid } ) }
			);
			showAlert( 'Album resettato.', true );
			await loadAlbums();
		} catch ( err ) {
			showAlert( 'Errore reset album: ' + err.message, false );
		}
	}

	// ── Upload form (chunked) ──────────────────────────────────────────────────

	const UPLOAD_CHUNK_SIZE = 10; // Files per chunk sent to the satellite.

	// Unique Idempotency-Key prefix for this session — reused across chunks
	// within the same upload to let the satellite deduplicate safely.
	function uploadIdempotencyKey() {
		return 'pmd-' + Date.now().toString( 36 ) + '-' + Math.random().toString( 36 ).slice( 2, 10 );
	}

	if ( elUploadForm ) {
		elUploadForm.addEventListener( 'submit', async function ( e ) {
			e.preventDefault();
			clearAlert();

			const sid = elTargetSelect ? elTargetSelect.value : '';
			if ( ! sid ) {
				showAlert( 'Seleziona un satellite target prima di caricare.', false );
				return;
			}

			const filesEl = document.getElementById( 'pmdFiles' );
			const allFiles = filesEl ? Array.from( filesEl.files ) : [];
			if ( ! allFiles.length ) {
				showAlert( 'Seleziona almeno un file.', false );
				return;
			}

			const albumName  = document.getElementById( 'pmdAlbumName' ).value;
			const price      = parseFloat( document.getElementById( 'pmdPrice' ).value ) || 0;
			const expiration = document.getElementById( 'pmdExpiration' ).value || '';
			const total      = allFiles.length;

			if ( elUploadStatus ) {
				elUploadStatus.style.display = 'inline';
			}

			function updateProgress( processed ) {
				if ( elUploadStatus ) {
					elUploadStatus.textContent = processed + ' / ' + total;
				}
			}

			let jobId, termId;
			try {
				const startBody = new FormData();
				startBody.append( 'satellite_id', sid );
				startBody.append( 'album_name', albumName );
				startBody.append( 'price', price );
				if ( expiration ) startBody.append( 'expiration_date', expiration );

				const startData = await apiFetch( '/command/upload/start', { method: 'POST', body: startBody } );
				jobId  = startData.job_id;
				termId = startData.term_id;
			} catch ( startErr ) {
				showAlert( 'Errore avvio upload: ' + startErr.message, false );
				if ( elUploadStatus ) elUploadStatus.style.display = 'none';
				return;
			}

			let processed = 0;
			const errors  = [];
			const chunkIdempotencyKey = uploadIdempotencyKey();

			for ( let i = 0; i < allFiles.length; i += UPLOAD_CHUNK_SIZE ) {
				const chunk = allFiles.slice( i, i + UPLOAD_CHUNK_SIZE );

				const chunkBody = new FormData();
				chunkBody.append( 'satellite_id', sid );
				chunkBody.append( 'job_id', jobId );
				chunkBody.append( 'term_id', termId );
				chunkBody.append( 'album_name', albumName );
				chunk.forEach( function ( file, j ) {
					chunkBody.append( 'files[' + j + ']', file );
				} );

				try {
					const chunkData = await apiFetch( '/command/upload/chunk', {
						method: 'POST',
						body: chunkBody,
						headers: { 'Idempotency-Key': chunkIdempotencyKey + '-chunk' + Math.floor( i / UPLOAD_CHUNK_SIZE ) },
					} );
					processed += chunkData.processed;
					updateProgress( processed );
					if ( chunkData.errors && chunkData.errors.length ) {
						errors.push.apply( errors, chunkData.errors );
					}
				} catch ( chunkErr ) {
					errors.push( 'Chunk ' + ( Math.floor( i / UPLOAD_CHUNK_SIZE ) + 1 ) + ' errore: ' + chunkErr.message );
				}
			}

			try {
				const completeBody = new FormData();
				completeBody.append( 'satellite_id', sid );
				completeBody.append( 'job_id', jobId );
				await apiFetch( '/command/upload/complete', { method: 'POST', body: completeBody } );
			} catch ( completeErr ) {
				console.error( 'Multidomain /command/upload/complete error:', completeErr.message );
				showAlert( 'Foto caricate, ma la finalizzazione non è confermata. Il satellite recupererà tra qualche minuto.', true );
			}

			if ( elUploadStatus ) elUploadStatus.style.display = 'none';
			elUploadForm.reset();

			if ( errors.length === 0 ) {
				showAlert( 'Caricato: ' + processed + '/' + total + ' foto su ' + escHtml( albumName ) + '.', true );
			} else {
				showAlert(
					'Caricato ' + processed + '/' + total + ' con ' + errors.length + ' errore/i. ' +
					errors.slice( 0, 3 ).join( ' | ' ),
					false
				);
			}
			await loadAlbums();
		} );
	}

	// ── Init ──────────────────────────────────────────────────────────────────

	loadSatellites();
} )();
