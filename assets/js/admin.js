/**
 * SafeUpdate AI — Admin JavaScript
 *
 * Vanilla JS for the WordPress-native admin interface.
 * No external dependencies. Progressive enhancement only.
 *
 * @package SafeUpdateAI
 */

/* global safeupdateAI */

( function () {
	'use strict';

	/**
	 * Core SafeUpdateAI namespace.
	 *
	 * Provides: api(), toast(), confirm(), init hooks.
	 */
	const SafeUpdateAI = {

		// -----------------------------------------------------------------------
		// CONFIG
		// -----------------------------------------------------------------------

		config: window.safeupdateAI || {},

		// -----------------------------------------------------------------------
		// INIT
		// -----------------------------------------------------------------------

		init() {
			this.createToastContainer();
			this.initScoreRings();
			this.initTabs();
			this.initForms();
			this.initTableActions();
			this.initPasswordToggles();
			this.initProviderCards();
			this.initAutoRefresh();
			this.initDismissNotices();
		},

		// -----------------------------------------------------------------------
		// API WRAPPER
		// -----------------------------------------------------------------------

		/**
		 * Perform an authenticated REST API call.
		 *
		 * @param {string}      endpoint   API endpoint (relative to apiUrl).
		 * @param {string}      method     HTTP method: GET|POST|DELETE.
		 * @param {Object|null} data       Request body data (for POST).
		 * @returns {Promise<Object>}
		 */
		async api( endpoint, method = 'GET', data = null ) {
			const url   = this.config.apiUrl + '/' + endpoint.replace( /^\//, '' );
			const nonce = this.config.nonce;

			const opts = {
				method,
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce':   nonce,
				},
				credentials: 'same-origin',
			};

			if ( data && method !== 'GET' ) {
				opts.body = JSON.stringify( data );
			}

			const response = await fetch( url, opts );

			if ( ! response.ok && response.status !== 422 ) {
				const err = await response.json().catch( () => ( { message: response.statusText } ) );
				throw new Error( err.message || 'API request failed' );
			}

			return response.json();
		},

		// -----------------------------------------------------------------------
		// TOAST NOTIFICATIONS
		// -----------------------------------------------------------------------

		createToastContainer() {
			if ( document.getElementById( 'su-toast-container' ) ) {
				return;
			}
			const el = document.createElement( 'div' );
			el.id = 'su-toast-container';
			document.body.appendChild( el );
		},

		/**
		 * Show a toast notification.
		 *
		 * @param {string} message  Notification text.
		 * @param {string} type     'success'|'error'|'warning'|'info'
		 * @param {number} duration Milliseconds before auto-dismiss (0 = manual).
		 */
		toast( message, type = 'info', duration = 4000 ) {
			const container = document.getElementById( 'su-toast-container' );
			if ( ! container ) {
				return;
			}

			const icons = {
				success: '✓',
				error:   '✕',
				warning: '⚠',
				info:    'ℹ',
			};

			const el = document.createElement( 'div' );
			el.className = `su-toast su-toast-${ type }`;
			el.innerHTML = `<span>${ icons[ type ] || 'ℹ' }</span><span>${ this.escapeHtml( message ) }</span>`;

			container.appendChild( el );

			if ( duration > 0 ) {
				setTimeout( () => this.dismissToast( el ), duration );
			}

			return el;
		},

		dismissToast( el ) {
			el.classList.add( 'su-toast-out' );
			el.addEventListener( 'animationend', () => el.remove(), { once: true } );
		},

		// -----------------------------------------------------------------------
		// CONFIRM DIALOG
		// -----------------------------------------------------------------------

		/**
		 * Show a confirmation modal.
		 *
		 * @param {string}   message     Confirmation message.
		 * @param {Function} onConfirm   Callback when confirmed.
		 * @param {Object}   opts        Options: { title, confirmLabel, isDangerous }
		 */
		confirm( message, onConfirm, opts = {} ) {
			const title         = opts.title         || 'Confirm Action';
			const confirmLabel  = opts.confirmLabel  || 'Confirm';
			const isDangerous   = opts.isDangerous   || false;
			const btnClass      = isDangerous ? 'su-btn su-btn-danger' : 'su-btn su-btn-primary';

			const overlay = document.createElement( 'div' );
			overlay.className = 'su-modal-overlay';
			overlay.innerHTML = `
				<div class="su-modal" role="dialog" aria-modal="true" aria-labelledby="su-modal-title">
					<div class="su-modal-header">
						<h3 id="su-modal-title">${ this.escapeHtml( title ) }</h3>
						<button class="su-modal-close" aria-label="Close">&times;</button>
					</div>
					<div class="su-modal-body">
						<p>${ this.escapeHtml( message ) }</p>
					</div>
					<div class="su-modal-footer">
						<button class="su-btn su-btn-secondary su-modal-cancel">Cancel</button>
						<button class="${ btnClass } su-modal-confirm">${ this.escapeHtml( confirmLabel ) }</button>
					</div>
				</div>
			`;

			document.body.appendChild( overlay );
			overlay.querySelector( '.su-modal-confirm' ).focus();

			const close = () => {
				overlay.style.opacity = '0';
				setTimeout( () => overlay.remove(), 150 );
			};

			overlay.querySelector( '.su-modal-close' ).addEventListener( 'click', close );
			overlay.querySelector( '.su-modal-cancel' ).addEventListener( 'click', close );
			overlay.addEventListener( 'click', ( e ) => {
				if ( e.target === overlay ) {
					close();
				}
			} );

			overlay.querySelector( '.su-modal-confirm' ).addEventListener( 'click', () => {
				close();
				onConfirm();
			} );

			document.addEventListener( 'keydown', function handler( e ) {
				if ( e.key === 'Escape' ) {
					close();
					document.removeEventListener( 'keydown', handler );
				}
			} );
		},

		// -----------------------------------------------------------------------
		// SCORE RINGS
		// -----------------------------------------------------------------------

		initScoreRings() {
			document.querySelectorAll( '[data-score-ring]' ).forEach( ( el ) => {
				const score  = parseInt( el.dataset.scoreRing, 10 ) || 0;
				const radius = 32;
				const circ   = 2 * Math.PI * radius;
				const offset = circ - ( score / 100 ) * circ;

				const level =
					score >= 80 ? 'success' :
					score >= 60 ? 'warning' :
					score >= 40 ? 'error' : 'critical';

				el.innerHTML = `
					<svg width="80" height="80" viewBox="0 0 80 80">
						<circle class="su-ring-track" cx="40" cy="40" r="${ radius }"/>
						<circle class="su-ring-fill su-ring-fill-${ level }" cx="40" cy="40" r="${ radius }"
							stroke-dasharray="${ circ }"
							stroke-dashoffset="${ offset }"/>
					</svg>
					<div class="su-ring-label">
						${ score }
						<small>/ 100</small>
					</div>
				`;
			} );
		},

		// -----------------------------------------------------------------------
		// TABS
		// -----------------------------------------------------------------------

		initTabs() {
			document.querySelectorAll( '[data-tab-nav]' ).forEach( ( nav ) => {
				const container = nav.closest( '[data-tabs]' );
				if ( ! container ) {
					return;
				}

				nav.querySelectorAll( '[data-tab]' ).forEach( ( btn ) => {
					btn.addEventListener( 'click', () => {
						const target = btn.dataset.tab;

						nav.querySelectorAll( '[data-tab]' ).forEach( ( b ) => {
							b.classList.toggle( 'is-active', b === btn );
							b.setAttribute( 'aria-selected', b === btn ? 'true' : 'false' );
						} );

						container.querySelectorAll( '[data-tab-content]' ).forEach( ( panel ) => {
							panel.hidden = panel.dataset.tabContent !== target;
						} );
					} );
				} );
			} );
		},

		// -----------------------------------------------------------------------
		// FORMS (Settings save via REST)
		// -----------------------------------------------------------------------

		initForms() {
			document.querySelectorAll( '[data-settings-form]' ).forEach( ( form ) => {
				form.addEventListener( 'submit', async ( e ) => {
					e.preventDefault();
					await this.submitSettingsForm( form );
				} );
			} );
		},

		async submitSettingsForm( form ) {
			const btn      = form.querySelector( '[type="submit"]' );
			const endpoint = form.dataset.settingsForm;
			const savedMsg = form.querySelector( '.su-saved-notice' );
			const isAI     = endpoint === 'ai/settings';

			// Show a testing notice when an AI key might be validated.
			if ( isAI ) {
				const hasNewKey = [ ...form.querySelectorAll( 'input[type="password"]' ) ]
					.some( ( el ) => el.value && el.value !== '•••••••••••••••••' && el.value.length > 10 );

				if ( hasNewKey && btn ) {
					btn.textContent = 'Verifying key…';
				}
			}

			btn.setAttribute( 'aria-busy', 'true' );
			btn.disabled = true;

			try {
				const data = this.serializeForm( form );
				const res  = await this.api( endpoint, 'POST', data );

				if ( res.success ) {
					// Show inline "Saved" message.
					if ( savedMsg ) {
						savedMsg.classList.add( 'is-visible' );
						setTimeout( () => savedMsg.classList.remove( 'is-visible' ), 3000 );
					}

					const msg = res.data?.message || 'Settings saved.';
					this.toast( msg, 'success' );

					// If keys were tested and saved, update the provider card indicators.
					if ( isAI && res.data?.key_status ) {
						this.updateProviderKeyStatus( res.data.key_status );
					}

					// Clear the key input fields after a successful save so the
					// masked placeholder is shown instead of the real value.
					if ( isAI ) {
						form.querySelectorAll( 'input[type="password"]' ).forEach( ( el ) => {
							if ( el.value && el.value !== '•••••••••••••••••' ) {
								el.value = '•••••••••••••••••';
							}
						} );
					}
				} else {
					// Surface key-specific validation errors prominently.
					const message = res.message || 'Failed to save settings.';
					this.toast( message, 'error' );

					// Highlight the offending key field if identifiable.
					if ( isAI && res.code === 'api_key_invalid' ) {
						this.highlightFailedKeyField( form, message );
					}
				}
			} catch ( err ) {
				this.toast( 'Error: ' + err.message, 'error' );
			} finally {
				if ( btn ) {
					btn.removeAttribute( 'aria-busy' );
					btn.disabled = false;
					btn.textContent = 'Save Settings';
				}
			}
		},

		/**
		 * Update the configured/unconfigured badge on each provider card.
		 *
		 * @param {Object} keyStatus  Map of provider_id => bool (true = configured).
		 */
		updateProviderKeyStatus( keyStatus ) {
			Object.entries( keyStatus ).forEach( ( [ provider, isConfigured ] ) => {
				const card   = document.querySelector( `[data-provider="${ provider }"]` );
				const badge  = card?.querySelector( '.su-provider-status' );
				if ( ! badge ) {
					return;
				}
				badge.textContent    = isConfigured ? 'Configured' : 'Not configured';
				badge.className      = 'su-provider-status ' + ( isConfigured ? 'su-badge-success' : 'su-badge-neutral' );
			} );
		},

		/**
		 * Add an error indicator below the key input that failed validation.
		 *
		 * @param {HTMLElement} form    The settings form.
		 * @param {string}      message The error message from the server.
		 */
		highlightFailedKeyField( form, message ) {
			// Extract provider from the error message ("API key validation failed for openai: ...")
			const match = message.match( /for (\w+):/ );
			if ( ! match ) {
				return;
			}

			const provider = match[ 1 ];
			const input    = form.querySelector( `input[name="api_key_${ provider }"]` );
			if ( ! input ) {
				return;
			}

			input.classList.add( 'su-input-error' );

			// Remove existing error hint if present.
			input.parentElement?.querySelector( '.su-field-error' )?.remove();

			const hint = document.createElement( 'p' );
			hint.className   = 'su-field-error';
			hint.textContent = message.replace( /^API key validation failed for \w+:\s*/, '' );
			input.after( hint );

			// Remove error state when user starts typing a new key.
			input.addEventListener( 'input', () => {
				input.classList.remove( 'su-input-error' );
				hint.remove();
			}, { once: true } );
		},

		serializeForm( form ) {
			const data = {};
			const els  = form.querySelectorAll( 'input, select, textarea' );

			els.forEach( ( el ) => {
				if ( ! el.name ) {
					return;
				}
				if ( el.type === 'checkbox' ) {
					data[ el.name ] = el.checked;
				} else if ( el.type === 'radio' ) {
					if ( el.checked ) {
						data[ el.name ] = el.value;
					}
				} else {
					data[ el.name ] = el.value;
				}
			} );

			return data;
		},

		// -----------------------------------------------------------------------
		// TABLE ACTIONS (Update, Rollback, Delete, Scan)
		// -----------------------------------------------------------------------

		initTableActions() {
			document.addEventListener( 'click', async ( e ) => {
				const target = e.target.closest( '[data-action]' );
				if ( ! target ) {
					return;
				}

				const action = target.dataset.action;
				const id     = target.dataset.id;

				switch ( action ) {
					case 'safe-update':
						await this.handleSafeUpdate( target, id );
						break;
					case 'rollback':
						this.confirmRollback( id );
						break;
					case 'delete-restore-point':
						this.confirmDeleteRestorePoint( id );
						break;
					case 'create-restore-point':
						await this.handleCreateRestorePoint( target );
						break;
					case 'scan-conflicts':
						await this.handleScanConflicts( target );
						break;
					case 'enter-safe-mode':
						this.confirmEnterSafeMode();
						break;
					case 'exit-safe-mode':
						await this.handleExitSafeMode( target );
						break;
					case 'test-ai':
						await this.handleTestAI( target );
						break;
					case 'dry-run-rollback':
						await this.handleDryRunRollback( id );
						break;
				}
			} );
		},

		async handleSafeUpdate( btn, slug ) {
			this.confirm(
				`Safely update "${ slug }"? A restore point will be created before the update.`,
				async () => {
					btn.setAttribute( 'aria-busy', 'true' );
					btn.disabled = true;

					try {
						const res = await this.api(
							`updates/${ encodeURIComponent( slug ) }/safe-update`,
							'POST'
						);

						if ( res.success ) {
							this.toast( 'Update completed successfully.', 'success' );
							setTimeout( () => location.reload(), 1500 );
						} else {
							this.toast( res.message || 'Update failed.', 'error' );
							btn.removeAttribute( 'aria-busy' );
							btn.disabled = false;
						}
					} catch ( err ) {
						this.toast( 'Update error: ' + err.message, 'error' );
						btn.removeAttribute( 'aria-busy' );
						btn.disabled = false;
					}
				},
				{ title: 'Confirm Safe Update', confirmLabel: 'Update Now' }
			);
		},

		confirmRollback( id ) {
			this.confirm(
				'Roll back to this restore point? Active plugins and theme will be restored to the saved state. This cannot be easily undone.',
				async () => {
					try {
						const res = await this.api( `restore-points/${ id }/rollback`, 'POST' );
						if ( res.success ) {
							this.toast( 'Rollback completed. Page will reload.', 'success' );
							setTimeout( () => location.reload(), 2000 );
						} else {
							this.toast( res.message || 'Rollback failed.', 'error' );
						}
					} catch ( err ) {
						this.toast( 'Rollback error: ' + err.message, 'error' );
					}
				},
				{ title: 'Confirm Rollback', confirmLabel: 'Rollback', isDangerous: true }
			);
		},

		confirmDeleteRestorePoint( id ) {
			this.confirm(
				'Delete this restore point? This cannot be undone.',
				async () => {
					try {
						const res = await this.api( `restore-points/${ id }`, 'DELETE' );
						if ( res.success ) {
							const row = document.querySelector( `[data-restore-point="${ id }"]` );
							if ( row ) {
								row.remove();
							}
							this.toast( 'Restore point deleted.', 'success' );
						} else {
							this.toast( res.message || 'Delete failed.', 'error' );
						}
					} catch ( err ) {
						this.toast( 'Error: ' + err.message, 'error' );
					}
				},
				{ title: 'Delete Restore Point', confirmLabel: 'Delete', isDangerous: true }
			);
		},

		async handleCreateRestorePoint( btn ) {
			const name = prompt( 'Restore point name (optional):', 'Manual checkpoint' );
			if ( name === null ) {
				return;
			}

			btn.setAttribute( 'aria-busy', 'true' );
			btn.disabled = true;

			try {
				const res = await this.api( 'restore-points', 'POST', {
					name:        name || 'Manual checkpoint',
					description: 'Created manually via admin dashboard',
				} );

				if ( res.success ) {
					this.toast( 'Restore point created.', 'success' );
					setTimeout( () => location.reload(), 1200 );
				} else {
					this.toast( res.message || 'Failed to create restore point.', 'error' );
				}
			} catch ( err ) {
				this.toast( 'Error: ' + err.message, 'error' );
			} finally {
				btn.removeAttribute( 'aria-busy' );
				btn.disabled = false;
			}
		},

		async handleScanConflicts( btn ) {
			btn.setAttribute( 'aria-busy', 'true' );
			btn.disabled = true;

			this.toast( 'Scanning for conflicts...', 'info', 0 );

			try {
				const res = await this.api( 'conflicts/scan', 'POST' );
				// Dismiss info toast.
				document.querySelectorAll( '.su-toast' ).forEach( ( t ) => this.dismissToast( t ) );

				if ( res.success ) {
					const count = res.data?.count || 0;
					this.toast( `Scan complete. ${ count } conflict(s) found.`, count > 0 ? 'warning' : 'success' );
					setTimeout( () => location.reload(), 1500 );
				} else {
					this.toast( res.message || 'Scan failed.', 'error' );
				}
			} catch ( err ) {
				document.querySelectorAll( '.su-toast' ).forEach( ( t ) => this.dismissToast( t ) );
				this.toast( 'Scan error: ' + err.message, 'error' );
			} finally {
				btn.removeAttribute( 'aria-busy' );
				btn.disabled = false;
			}
		},

		confirmEnterSafeMode() {
			this.confirm(
				'Enter safe mode? The last updated plugin will be temporarily deactivated to restore admin access.',
				async () => {
					try {
						const url   = this.config.adminUrl || '';
						const base  = url.replace( /admin\.php.*$/, '' );
						const nonce = this.config.nonce;
						window.location.href = base + `admin.php?safeupdate_recovery=1&safeupdate_action=enter_safe_mode&_wpnonce=${ nonce }`;
					} catch ( err ) {
						this.toast( 'Error: ' + err.message, 'error' );
					}
				},
				{ title: 'Enter Safe Mode', confirmLabel: 'Enter Safe Mode', isDangerous: true }
			);
		},

		async handleExitSafeMode( btn ) {
			btn.setAttribute( 'aria-busy', 'true' );
			btn.disabled = true;
			try {
				const url  = ( this.config.adminUrl || '' ).replace( /admin\.php.*$/, '' );
				window.location.href = url + `admin.php?safeupdate_recovery=1&safeupdate_action=exit_safe_mode&_wpnonce=${ this.config.nonce }`;
			} catch ( err ) {
				this.toast( 'Error: ' + err.message, 'error' );
				btn.removeAttribute( 'aria-busy' );
				btn.disabled = false;
			}
		},

		async handleTestAI( btn ) {
			const statusEl = document.getElementById( 'su-ai-connection-status' );

			btn.setAttribute( 'aria-busy', 'true' );
			btn.disabled = true;

			if ( statusEl ) {
				statusEl.className = 'su-connection-status';
				statusEl.textContent = 'Testing...';
			}

			try {
				const res = await this.api( 'ai/test-connection', 'POST' );

				if ( statusEl ) {
					if ( res.success && res.data?.success ) {
						statusEl.className = 'su-connection-status su-connection-success';
						statusEl.textContent = '✓ Connection successful — ' + ( res.data.message || '' );
					} else {
						statusEl.className = 'su-connection-status su-connection-error';
						statusEl.textContent = '✕ Connection failed — ' + ( res.data?.message || res.message || 'Unknown error' );
					}
				}
			} catch ( err ) {
				if ( statusEl ) {
					statusEl.className = 'su-connection-status su-connection-error';
					statusEl.textContent = '✕ Error: ' + err.message;
				}
			} finally {
				btn.removeAttribute( 'aria-busy' );
				btn.disabled = false;
			}
		},

		async handleDryRunRollback( id ) {
			const modal = document.createElement( 'div' );
			modal.className = 'su-modal-overlay';
			modal.innerHTML = `
				<div class="su-modal">
					<div class="su-modal-header">
						<h3>Rollback Preview (Dry Run)</h3>
						<button class="su-modal-close">&times;</button>
					</div>
					<div class="su-modal-body">
						<div class="su-loading"><span class="su-spinner"></span> Loading preview…</div>
					</div>
					<div class="su-modal-footer">
						<button class="su-btn su-btn-secondary su-modal-cancel">Close</button>
					</div>
				</div>
			`;
			document.body.appendChild( modal );

			modal.querySelector( '.su-modal-close' ).addEventListener( 'click', () => modal.remove() );
			modal.querySelector( '.su-modal-cancel' ).addEventListener( 'click', () => modal.remove() );

			try {
				const res  = await this.api( `restore-points/${ id }/rollback`, 'POST', { dry_run: true } );
				const body = modal.querySelector( '.su-modal-body' );

				if ( res.success && res.data ) {
					const ops  = res.data.operations || [];
					const warn = res.data.warnings || [];
					let html   = '<p><strong>These changes would occur:</strong></p><ul>';
					ops.forEach( ( op ) => { html += `<li>${ this.escapeHtml( op ) }</li>`; } );
					html += '</ul>';
					if ( warn.length ) {
						html += '<p><strong>Warnings:</strong></p><ul>';
						warn.forEach( ( w ) => { html += `<li>${ this.escapeHtml( w ) }</li>`; } );
						html += '</ul>';
					}
					body.innerHTML = html;
				} else {
					body.innerHTML = `<p class="su-text-muted">${ this.escapeHtml( res.message || 'Preview unavailable.' ) }</p>`;
				}
			} catch ( err ) {
				modal.querySelector( '.su-modal-body' ).innerHTML =
					`<p class="su-text-muted">Error: ${ this.escapeHtml( err.message ) }</p>`;
			}
		},

		// -----------------------------------------------------------------------
		// PASSWORD VISIBILITY TOGGLES
		// -----------------------------------------------------------------------

		initPasswordToggles() {
			document.querySelectorAll( '.su-toggle-password' ).forEach( ( btn ) => {
				btn.addEventListener( 'click', () => {
					const wrap  = btn.closest( '.su-input-password' );
					const input = wrap?.querySelector( 'input' );
					if ( ! input ) {
						return;
					}

					const isHidden = input.type === 'password';
					input.type     = isHidden ? 'text' : 'password';
					btn.textContent = isHidden ? '🙈' : '👁';
					btn.setAttribute( 'aria-label', isHidden ? 'Hide API key' : 'Show API key' );
				} );
			} );
		},

		// -----------------------------------------------------------------------
		// AI PROVIDER CARDS
		// -----------------------------------------------------------------------

		initProviderCards() {
			document.querySelectorAll( '.su-provider-card' ).forEach( ( card ) => {
				const radio = card.querySelector( 'input[type="radio"]' );
				if ( ! radio ) {
					return;
				}

				const update = () => {
					card.classList.toggle( 'is-selected', radio.checked );
					// Show/hide provider-specific config blocks.
					const provider = radio.value;
					document.querySelectorAll( '[data-provider-config]' ).forEach( ( el ) => {
						el.hidden = el.dataset.providerConfig !== provider;
					} );
				};

				radio.addEventListener( 'change', update );
				card.addEventListener( 'click', () => {
					radio.checked = true;
					radio.dispatchEvent( new Event( 'change' ) );
				} );

				// Init state.
				if ( radio.checked ) {
					update();
				}
			} );
		},

		// -----------------------------------------------------------------------
		// AUTO REFRESH (for update progress pages)
		// -----------------------------------------------------------------------

		initAutoRefresh() {
			const meta = document.querySelector( '[data-auto-refresh]' );
			if ( ! meta ) {
				return;
			}

			const seconds = parseInt( meta.dataset.autoRefresh, 10 ) || 30;
			setTimeout( () => location.reload(), seconds * 1000 );
		},

		// -----------------------------------------------------------------------
		// DISMISS INLINE NOTICES
		// -----------------------------------------------------------------------

		initDismissNotices() {
			document.querySelectorAll( '.su-notice [data-dismiss]' ).forEach( ( btn ) => {
				btn.addEventListener( 'click', () => {
					btn.closest( '.su-notice' )?.remove();
				} );
			} );
		},

		// -----------------------------------------------------------------------
		// LOG FILTER
		// -----------------------------------------------------------------------

		initLogFilter() {
			const form = document.getElementById( 'su-log-filter-form' );
			if ( ! form ) {
				return;
			}

			form.addEventListener( 'submit', ( e ) => {
				e.preventDefault();
				const level   = form.querySelector( '[name="level"]' )?.value || '';
				const context = form.querySelector( '[name="context"]' )?.value || '';
				const url     = new URL( window.location.href );
				if ( level )   { url.searchParams.set( 'log_level', level ); } else { url.searchParams.delete( 'log_level' ); }
				if ( context ) { url.searchParams.set( 'log_context', context ); } else { url.searchParams.delete( 'log_context' ); }
				window.location.href = url.toString();
			} );
		},

		// -----------------------------------------------------------------------
		// UTILITIES
		// -----------------------------------------------------------------------

		escapeHtml( str ) {
			const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
			return String( str ).replace( /[&<>"']/g, ( c ) => map[ c ] );
		},

		/**
		 * Format a UTC timestamp to a human-readable local time.
		 *
		 * @param {string} ts ISO 8601 timestamp.
		 * @returns {string}
		 */
		formatDate( ts ) {
			try {
				return new Intl.DateTimeFormat( 'en-US', {
					year:   'numeric',
					month:  'short',
					day:    'numeric',
					hour:   '2-digit',
					minute: '2-digit',
				} ).format( new Date( ts ) );
			} catch {
				return ts;
			}
		},
	};

	// Boot when DOM is ready.
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', () => SafeUpdateAI.init() );
	} else {
		SafeUpdateAI.init();
	}

	// Expose globally for inline event hooks.
	window.SafeUpdateAI = SafeUpdateAI;

} )();
