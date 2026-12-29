/**
 * Admin Scoped File Manager & AJAX Folder Picker Script
 *
 * @package    SFLWA_Scoped_File_Manager
 * @subpackage Assets/JS
 * @version    0.1.0
 * @file-ver   0.1.5
 * @since      0.1.0
 * @author     SFLWA
 * @license    GPL-2.0-or-later
 */

document.addEventListener( 'DOMContentLoaded', function () {
	const cfg = window.sflwaSfmAdmin || {};
	const ajaxUrl = cfg.ajaxUrl || '';
	const i18n = cfg.i18n || {};

	if ( ! ajaxUrl ) {
		return;
	}

	function postAjax( payload ) {
		const body = new URLSearchParams();
		Object.keys( payload ).forEach( function ( key ) {
			body.append( key, payload[ key ] );
		} );

		return fetch( ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: body.toString(),
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	/* =========================================================================
	 * 1. ADMIN FILE MANAGER WORKSPACE
	 * ========================================================================= */
	if ( Number( cfg.isManager ) === 1 ) {
		const workspaceEl = document.getElementById( 'sfm-manager-workspace' );
		const noticesEl   = document.getElementById( 'sfm-manager-notices' );
		const fileInputEl = document.getElementById( 'sfm-file-input' );
		const listEl      = document.getElementById( 'sfm-manager-list' );

		let currentRel    = '';
		let parentRel     = null;
		let rootFolders   = [];
		let activeFolders = [];
		let activeFiles   = [];
		let searchQuery   = '';
		let searchAll     = false;
		let draggedRel    = '';

		// Context Menu state
		let contextMenuEl = null;

		// Action Modal state
		let modalBackdrop = null;
		let modalTitleEl  = null;
		let modalBodyEl   = null;
		let modalConfirm  = null;
		let onModalSubmit = null;

		function ensureContextMenu() {
			if ( contextMenuEl ) {
				return contextMenuEl;
			}

			contextMenuEl = document.createElement( 'div' );
			contextMenuEl.className = 'sfm-context-menu';
			contextMenuEl.setAttribute( 'role', 'menu' );
			contextMenuEl.style.display = 'none';
			document.body.appendChild( contextMenuEl );

			document.addEventListener( 'click', function ( e ) {
				if ( contextMenuEl && ! contextMenuEl.contains( e.target ) ) {
					closeContextMenu();
				}
			} );

			document.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' ) {
					closeContextMenu();
				}
			} );

			window.addEventListener( 'scroll', closeContextMenu, true );
			window.addEventListener( 'resize', closeContextMenu );

			return contextMenuEl;
		}

		function closeContextMenu() {
			if ( contextMenuEl ) {
				contextMenuEl.style.display = 'none';
			}
		}

		function triggerFileDownload( relPath ) {
			const nonce = cfg.downloadNonce || '';
			if ( ! relPath || ! nonce ) {
				showNotice( 'Download is not available (missing nonce or path).', 'error' );
				return;
			}

			const url = new URL( ajaxUrl, window.location.origin );
			url.searchParams.set( 'action', 'sflwa_sfm_admin_download' );
			url.searchParams.set( 'nonce', nonce );
			url.searchParams.set( 'rel_path', relPath );

			const link = document.createElement( 'a' );
			link.href = url.toString();
			link.rel = 'noopener';
			link.style.display = 'none';
			document.body.appendChild( link );
			link.click();
			document.body.removeChild( link );
		}

		function openRowContextMenu( e, options ) {
			e.preventDefault();
			e.stopPropagation();

			const menu = ensureContextMenu();
			menu.textContent = '';

			const items = [];

			if ( ! options.isFolder ) {
				items.push( {
					label: 'Download',
					icon: 'dashicons-download',
					danger: false,
					onClick: function () {
						triggerFileDownload( options.relPath );
					},
				} );
			}

			items.push(
				{
					label: 'Rename',
					icon: 'dashicons-edit',
					danger: false,
					onClick: function () {
						handleRename( options.relPath, options.name );
					},
				},
				{
					label: 'Move',
					icon: 'dashicons-move',
					danger: false,
					onClick: function () {
						handleMoveModal( options.relPath, options.name );
					},
				},
				{
					label: 'Delete',
					icon: 'dashicons-trash',
					danger: true,
					onClick: function () {
						handleDelete( options.relPath, options.name );
					},
				}
			);

			items.forEach( function ( item ) {
				const btn = document.createElement( 'button' );
				btn.type = 'button';
				btn.className = 'sfm-context-menu-item' + ( item.danger ? ' is-danger' : '' );
				btn.setAttribute( 'role', 'menuitem' );

				const ic = document.createElement( 'span' );
				ic.className = 'dashicons ' + item.icon;
				ic.setAttribute( 'aria-hidden', 'true' );

				const lbl = document.createElement( 'span' );
				lbl.textContent = item.label;

				btn.appendChild( ic );
				btn.appendChild( lbl );

				btn.addEventListener( 'click', function ( clickEvt ) {
					clickEvt.stopPropagation();
					closeContextMenu();
					item.onClick();
				} );

				menu.appendChild( btn );
			} );

			menu.style.display = 'block';
			menu.style.left = '0px';
			menu.style.top = '0px';

			const rect = menu.getBoundingClientRect();
			const pad  = 8;
			let left   = e.clientX;
			let top    = e.clientY;

			if ( left + rect.width > window.innerWidth - pad ) {
				left = Math.max( pad, window.innerWidth - rect.width - pad );
			}
			if ( top + rect.height > window.innerHeight - pad ) {
				top = Math.max( pad, window.innerHeight - rect.height - pad );
			}

			menu.style.left = left + 'px';
			menu.style.top = top + 'px';
		}

		function ensureActionModal() {
			if ( modalBackdrop ) {
				return;
			}

			modalBackdrop = document.createElement( 'div' );
			modalBackdrop.className = 'sfm-modal-backdrop';
			modalBackdrop.style.display = 'none';
			modalBackdrop.setAttribute( 'role', 'dialog' );
			modalBackdrop.setAttribute( 'aria-modal', 'true' );

			const card = document.createElement( 'div' );
			card.className = 'sfm-modal-card';

			const header = document.createElement( 'div' );
			header.className = 'sfm-modal-header';

			modalTitleEl = document.createElement( 'h2' );

			const closeBtn = document.createElement( 'button' );
			closeBtn.type = 'button';
			closeBtn.className = 'sfm-modal-close';
			closeBtn.setAttribute( 'aria-label', 'Close modal' );
			closeBtn.textContent = '×';
			closeBtn.addEventListener( 'click', closeActionModal );

			header.appendChild( modalTitleEl );
			header.appendChild( closeBtn );

			modalBodyEl = document.createElement( 'div' );
			modalBodyEl.className = 'sfm-picker-list';

			const footer = document.createElement( 'div' );
			footer.className = 'sfm-modal-footer';

			modalConfirm = document.createElement( 'button' );
			modalConfirm.type = 'button';
			modalConfirm.className = 'button button-primary';
			modalConfirm.addEventListener( 'click', function () {
				if ( typeof onModalSubmit === 'function' ) {
					onModalSubmit();
				}
			} );

			const cancelBtn = document.createElement( 'button' );
			cancelBtn.type = 'button';
			cancelBtn.className = 'button';
			cancelBtn.textContent = 'Cancel';
			cancelBtn.addEventListener( 'click', closeActionModal );

			footer.appendChild( modalConfirm );
			footer.appendChild( cancelBtn );

			card.appendChild( header );
			card.appendChild( modalBodyEl );
			card.appendChild( footer );
			modalBackdrop.appendChild( card );

			modalBackdrop.addEventListener( 'click', function ( e ) {
				if ( e.target === modalBackdrop ) {
					closeActionModal();
				}
			} );

			document.body.appendChild( modalBackdrop );
		}

		function openActionModal( titleText, confirmLabel, confirmClass, buildContentFn, submitFn ) {
			closeContextMenu();
			ensureActionModal();
			modalTitleEl.textContent = titleText;
			modalConfirm.textContent = confirmLabel;
			modalConfirm.className = 'button ' + ( confirmClass || 'button-primary' );
			modalBodyEl.textContent = '';
			onModalSubmit = submitFn;

			if ( typeof buildContentFn === 'function' ) {
				buildContentFn( modalBodyEl );
			}

			modalBackdrop.style.display = 'flex';
			const focusTarget = modalBodyEl.querySelector( 'input, select, button' );
			if ( focusTarget ) {
				focusTarget.focus();
			}
		}

		function closeActionModal() {
			if ( modalBackdrop ) {
				modalBackdrop.style.display = 'none';
			}
			onModalSubmit = null;
		}

		function showNotice( message, type ) {
			if ( ! noticesEl ) {
				return;
			}
			noticesEl.textContent = '';
			const div = document.createElement( 'div' );
			div.className = 'notice is-dismissible ' + ( type === 'error' ? 'notice-error' : 'notice-success' );
			const p = document.createElement( 'p' );
			p.textContent = String( message || '' );
			div.appendChild( p );
			noticesEl.appendChild( div );
		}

		function setLoading( text ) {
			if ( ! listEl ) {
				return;
			}
			listEl.textContent = '';
			const p = document.createElement( 'p' );
			p.className = 'sfm-loading-msg';
			p.textContent = text || i18n.loading || 'Loading...';
			listEl.appendChild( p );
		}

		function getFileBadgeMeta( ext ) {
			const cleanExt = String( ext || '' ).toLowerCase();
			if ( cleanExt === 'pdf' ) {
				return { icon: 'dashicons-pdf', badgeClass: 'sfm-adm-icon-pdf' };
			}
			if ( cleanExt === 'doc' || cleanExt === 'docx' ) {
				return { icon: 'dashicons-media-text', badgeClass: 'sfm-adm-icon-doc' };
			}
			if ( cleanExt === 'xls' || cleanExt === 'xlsx' || cleanExt === 'csv' ) {
				return { icon: 'dashicons-media-spreadsheet', badgeClass: 'sfm-adm-icon-sheet' };
			}
			if ( cleanExt === 'png' || cleanExt === 'jpg' || cleanExt === 'jpeg' || cleanExt === 'webp' || cleanExt === 'gif' ) {
				return { icon: 'dashicons-format-image', badgeClass: 'sfm-adm-icon-image' };
			}
			return { icon: 'dashicons-media-default', badgeClass: 'sfm-adm-icon-default' };
		}

		function attachFolderDropHandlers( targetEl, destFolderRel ) {
			targetEl.addEventListener( 'dragover', function ( e ) {
				if ( ! draggedRel ) {
					return;
				}
				if ( draggedRel === destFolderRel ) {
					return;
				}
				e.preventDefault();
				e.stopPropagation();
				targetEl.classList.add( 'is-drop-target' );
			} );

			targetEl.addEventListener( 'dragleave', function ( e ) {
				if ( ! targetEl.contains( e.relatedTarget ) ) {
					targetEl.classList.remove( 'is-drop-target' );
				}
			} );

			targetEl.addEventListener( 'drop', function ( e ) {
				targetEl.classList.remove( 'is-drop-target' );
				if ( ! draggedRel ) {
					return;
				}
				e.preventDefault();
				e.stopPropagation();
				const sourceToMove = draggedRel;
				draggedRel = '';
				if ( sourceToMove && sourceToMove !== destFolderRel ) {
					performMove( sourceToMove, destFolderRel );
				}
			} );
		}

		function fetchSubfoldersForNode( relPath, containerEl ) {
			containerEl.textContent = '';
			const loadingDiv = document.createElement( 'div' );
			loadingDiv.className = 'sfm-adm-tree-loading';
			loadingDiv.textContent = i18n.loading || 'Loading...';
			containerEl.appendChild( loadingDiv );

			postAjax( {
				action: 'sflwa_sfm_list_dir',
				nonce: cfg.manageNonce || '',
				rel_path: relPath,
			} )
				.then( function ( res ) {
					containerEl.textContent = '';
					if ( ! res || ! res.success || ! res.data ) {
						return;
					}
					const subFolders = Array.isArray( res.data.folders ) ? res.data.folders : [];
					if ( ! subFolders.length ) {
						const noneDiv = document.createElement( 'div' );
						noneDiv.className = 'sfm-adm-tree-empty';
						noneDiv.textContent = 'No subfolders';
						containerEl.appendChild( noneDiv );
						return;
					}
					containerEl.appendChild( buildTreeList( subFolders ) );
				} )
				.catch( function () {
					containerEl.textContent = '';
				} );
		}

		function buildTreeList( folders ) {
			const ul = document.createElement( 'ul' );
			ul.className = 'sfm-adm-tree-ul';

			folders.forEach( function ( folder ) {
				const fName = String( folder.name || '' );
				const fRel  = String( folder.rel_path || '' );

				const li = document.createElement( 'li' );
				li.className = 'sfm-adm-tree-li';

				const row = document.createElement( 'div' );
				row.className = 'sfm-adm-tree-row' + ( currentRel === fRel ? ' is-active' : '' );
				attachFolderDropHandlers( row, fRel );

				const toggleBtn = document.createElement( 'button' );
				toggleBtn.type = 'button';
				toggleBtn.className = 'sfm-adm-tree-toggle';
				toggleBtn.setAttribute( 'aria-label', 'Expand folder' );
				toggleBtn.textContent = '▸';

				const subWrap = document.createElement( 'div' );
				subWrap.className = 'sfm-adm-tree-children';
				subWrap.style.display = 'none';

				toggleBtn.addEventListener( 'click', function ( e ) {
					e.stopPropagation();
					const isOpen = subWrap.style.display !== 'none';
					if ( isOpen ) {
						subWrap.style.display = 'none';
						toggleBtn.classList.remove( 'is-open' );
					} else {
						subWrap.style.display = 'block';
						toggleBtn.classList.add( 'is-open' );
						if ( ! subWrap.childNodes.length ) {
							fetchSubfoldersForNode( fRel, subWrap );
						}
					}
				} );

				const nameBtn = document.createElement( 'button' );
				nameBtn.type = 'button';
				nameBtn.className = 'sfm-adm-tree-label';

				const icon = document.createElement( 'span' );
				icon.className = 'dashicons dashicons-category';
				icon.setAttribute( 'aria-hidden', 'true' );

				const txt = document.createElement( 'span' );
				txt.className = 'sfm-adm-tree-text';
				txt.textContent = fName;

				nameBtn.appendChild( icon );
				nameBtn.appendChild( txt );
				nameBtn.addEventListener( 'click', function () {
					refreshDirectory( fRel );
				} );

				row.appendChild( toggleBtn );
				row.appendChild( nameBtn );
				li.appendChild( row );
				li.appendChild( subWrap );
				ul.appendChild( li );
			} );

			return ul;
		}

		function refreshDirectory( relPath ) {
			closeContextMenu();
			const targetRel = typeof relPath === 'string' ? relPath : currentRel;
			setLoading( i18n.loading || 'Loading...' );

			postAjax( {
				action: 'sflwa_sfm_list_dir',
				nonce: cfg.manageNonce || '',
				rel_path: targetRel,
			} )
				.then( function ( res ) {
					if ( ! res || ! res.success || ! res.data ) {
						const msg = ( res && res.data && res.data.message ) ? res.data.message : 'Unable to load directory.';
						showNotice( msg, 'error' );
						setLoading( msg );
						return;
					}

					currentRel    = String( res.data.current_rel || '' );
					parentRel     = res.data.parent_rel !== null && res.data.parent_rel !== undefined
						? String( res.data.parent_rel )
						: null;
					activeFolders = Array.isArray( res.data.folders ) ? res.data.folders : [];
					activeFiles   = Array.isArray( res.data.files ) ? res.data.files : [];

					if ( currentRel === '' ) {
						rootFolders = activeFolders.slice();
					}

					renderSplitWorkspace();
				} )
				.catch( function () {
					showNotice( 'Network error while loading directory.', 'error' );
				} );
		}

		function createIconActionButton( label, dashiconClass, extraClass, onClick ) {
			const btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'button button-small ' + ( extraClass || '' );
			const ic = document.createElement( 'span' );
			ic.className = 'dashicons ' + dashiconClass;
			ic.setAttribute( 'aria-hidden', 'true' );
			const lbl = document.createElement( 'span' );
			lbl.textContent = label;
			btn.appendChild( ic );
			btn.appendChild( lbl );
			btn.addEventListener( 'click', onClick );
			return btn;
		}

		function buildCardRow( options ) {
			const row = document.createElement( 'div' );
			row.className = 'sfm-adm-card-row' + ( options.isFolder ? ' is-folder' : '' );
			row.setAttribute( 'draggable', 'true' );

			row.addEventListener( 'contextmenu', function ( e ) {
				openRowContextMenu( e, options );
			} );

			row.addEventListener( 'dragstart', function ( e ) {
				closeContextMenu();
				draggedRel = options.relPath;
				row.classList.add( 'is-dragging' );
				if ( e.dataTransfer ) {
					e.dataTransfer.effectAllowed = 'move';
					e.dataTransfer.setData( 'text/plain', options.relPath );
				}
			} );

			row.addEventListener( 'dragend', function () {
				draggedRel = '';
				row.classList.remove( 'is-dragging' );
				document.querySelectorAll( '.is-drop-target' ).forEach( function ( el ) {
					el.classList.remove( 'is-drop-target' );
				} );
			} );

			if ( options.isFolder ) {
				attachFolderDropHandlers( row, options.relPath );
			}

			const badge = document.createElement( 'div' );
			badge.className = 'sfm-adm-card-badge ' + options.badgeClass;

			const dash = document.createElement( 'span' );
			dash.className = 'dashicons ' + options.icon;
			dash.setAttribute( 'aria-hidden', 'true' );
			badge.appendChild( dash );

			const titleWrap = document.createElement( 'div' );
			titleWrap.className = 'sfm-adm-card-title-wrap';

			if ( options.isFolder && typeof options.onOpen === 'function' ) {
				const openBtn = document.createElement( 'button' );
				openBtn.type = 'button';
				openBtn.className = 'sfm-adm-folder-link';
				openBtn.textContent = options.name;
				openBtn.setAttribute( 'title', options.name );
				openBtn.addEventListener( 'click', options.onOpen );
				titleWrap.appendChild( openBtn );
			} else {
				const nameSpan = document.createElement( 'span' );
				nameSpan.className = 'sfm-adm-card-title';
				nameSpan.textContent = options.name;
				nameSpan.setAttribute( 'title', options.name );
				titleWrap.appendChild( nameSpan );
			}

			const metaSpan = document.createElement( 'span' );
			metaSpan.className = 'sfm-adm-card-meta';
			metaSpan.textContent = options.metaText;

			const actionsDiv = document.createElement( 'div' );
			actionsDiv.className = 'sfm-adm-card-actions';
			if ( ! options.isFolder ) {
				actionsDiv.appendChild(
					createIconActionButton( 'Download', 'dashicons-download', '', function () {
						triggerFileDownload( options.relPath );
					} )
				);
			}
			actionsDiv.appendChild(
				createIconActionButton( 'Rename', 'dashicons-edit', '', function () {
					handleRename( options.relPath, options.name );
				} )
			);
			actionsDiv.appendChild(
				createIconActionButton( 'Move', 'dashicons-move', '', function () {
					handleMoveModal( options.relPath, options.name );
				} )
			);
			actionsDiv.appendChild(
				createIconActionButton( 'Delete', 'dashicons-trash', 'sfm-btn-delete', function () {
					handleDelete( options.relPath, options.name );
				} )
			);

			row.appendChild( badge );
			row.appendChild( titleWrap );
			row.appendChild( metaSpan );
			row.appendChild( actionsDiv );

			return row;
		}

		function renderSplitWorkspace() {
			if ( ! listEl ) {
				return;
			}
			listEl.textContent = '';

			const shell = document.createElement( 'div' );
			shell.className = 'sfm-adm-split-shell';

			// Explorer Toolbar: Folder label + Up/New Folder/Upload/Refresh + Search
			const topBar = document.createElement( 'div' );
			topBar.className = 'sfm-adm-topbar';

			const leftControls = document.createElement( 'div' );
			leftControls.className = 'sfm-adm-toolbar-left';

			const upBtn = createIconActionButton( 'Up', 'dashicons-arrow-up-alt2', '', function () {
				if ( parentRel !== null ) {
					refreshDirectory( parentRel );
				}
			} );
			upBtn.disabled = ( parentRel === null );

			const newFolderBtn = createIconActionButton( 'New Folder', 'dashicons-plus-alt2', 'button-primary', handleCreateFolder );

			const uploadBtn = createIconActionButton( 'Upload', 'dashicons-upload', '', function () {
				if ( fileInputEl ) {
					fileInputEl.click();
				}
			} );

			const refreshBtn = createIconActionButton( 'Refresh', 'dashicons-update', '', function () {
				refreshDirectory( currentRel );
			} );

			const pathPill = document.createElement( 'span' );
			pathPill.className = 'sfm-path-pill';
			pathPill.textContent = currentRel ? '/' + currentRel : '/';

			leftControls.appendChild( upBtn );
			leftControls.appendChild( newFolderBtn );
			leftControls.appendChild( uploadBtn );
			leftControls.appendChild( refreshBtn );
			leftControls.appendChild( pathPill );

			const searchWrap = document.createElement( 'div' );
			searchWrap.className = 'sfm-adm-search-wrap';

			const searchInput = document.createElement( 'input' );
			searchInput.type = 'search';
			searchInput.className = 'sfm-adm-search-input';
			searchInput.placeholder = 'Search current folder...';
			searchInput.value = searchQuery;

			const scopeBtn = document.createElement( 'button' );
			scopeBtn.type = 'button';
			scopeBtn.className = 'button button-small sfm-adm-scope-btn';
			scopeBtn.textContent = searchAll ? 'Match Any Substring' : 'Filter Folder';
			scopeBtn.addEventListener( 'click', function () {
				searchAll = ! searchAll;
				renderSplitWorkspace();
			} );

			searchInput.addEventListener( 'input', function () {
				searchQuery = searchInput.value;
				renderSplitWorkspace();
			} );

			searchWrap.appendChild( searchInput );
			searchWrap.appendChild( scopeBtn );

			topBar.appendChild( leftControls );
			topBar.appendChild( searchWrap );
			shell.appendChild( topBar );

			// Split body: Left Tree + Right Items
			const bodyGrid = document.createElement( 'div' );
			bodyGrid.className = 'sfm-adm-split-body';

			const sidebar = document.createElement( 'div' );
			sidebar.className = 'sfm-adm-sidebar';

			const sideHead = document.createElement( 'div' );
			sideHead.className = 'sfm-adm-pane-head';
			sideHead.textContent = 'FOLDERS';
			sidebar.appendChild( sideHead );

			const rootRow = document.createElement( 'div' );
			rootRow.className = 'sfm-adm-tree-row sfm-adm-tree-root' + ( currentRel === '' ? ' is-active' : '' );
			attachFolderDropHandlers( rootRow, '' );

			const rootBtn = document.createElement( 'button' );
			rootBtn.type = 'button';
			rootBtn.className = 'sfm-adm-tree-label';
			const rootIcon = document.createElement( 'span' );
			rootIcon.className = 'dashicons dashicons-admin-home';
			rootIcon.setAttribute( 'aria-hidden', 'true' );
			const rootTxt = document.createElement( 'span' );
			rootTxt.className = 'sfm-adm-tree-text';
			rootTxt.textContent = '/ (Root)';
			rootBtn.appendChild( rootIcon );
			rootBtn.appendChild( rootTxt );
			rootBtn.addEventListener( 'click', function () {
				refreshDirectory( '' );
			} );
			rootRow.appendChild( rootBtn );
			sidebar.appendChild( rootRow );

			if ( rootFolders.length ) {
				sidebar.appendChild( buildTreeList( rootFolders ) );
			}

			const contentPane = document.createElement( 'div' );
			contentPane.className = 'sfm-adm-content-pane';

			const q = searchQuery.trim().toLowerCase();
			let displayFolders = activeFolders.slice();
			let displayFiles   = activeFiles.slice();

			if ( q ) {
				displayFolders = displayFolders.filter( function ( f ) {
					return String( f.name || '' ).toLowerCase().includes( q );
				} );
				displayFiles = displayFiles.filter( function ( f ) {
					return String( f.name || '' ).toLowerCase().includes( q );
				} );
			}

			const contentHead = document.createElement( 'div' );
			contentHead.className = 'sfm-adm-pane-head';
			contentHead.textContent =
				'ITEMS (' +
				( displayFolders.length + displayFiles.length ) +
				') • RIGHT-CLICK FOR MENU • DRAG FILES TO UPLOAD OR DRAG ITEMS ONTO A FOLDER TO MOVE';
			contentPane.appendChild( contentHead );

			const listWrap = document.createElement( 'div' );
			listWrap.className = 'sfm-adm-card-list';

			if ( ! displayFolders.length && ! displayFiles.length ) {
				const emptyP = document.createElement( 'p' );
				emptyP.className = 'sfm-empty-msg';
				emptyP.textContent = q ? 'No matching items found.' : ( i18n.emptyFolder || 'This folder is empty.' );
				listWrap.appendChild( emptyP );
			} else {
				displayFolders.forEach( function ( folder ) {
					const folderName = String( folder.name || '' );
					const folderRel  = String( folder.rel_path || '' );
					const folderDate = String( folder.date || '' );
					const metaText   = folderDate ? ( 'FOLDER • ' + folderDate ) : 'FOLDER';

					listWrap.appendChild(
						buildCardRow( {
							isFolder: true,
							name: folderName,
							relPath: folderRel,
							icon: 'dashicons-category',
							badgeClass: 'sfm-adm-icon-folder',
							metaText: metaText,
							onOpen: function () {
								refreshDirectory( folderRel );
							},
						} )
					);
				} );

				displayFiles.forEach( function ( file ) {
					const fileName  = String( file.name || '' );
					const fileRel   = String( file.rel_path || '' );
					const fileExt   = String( file.ext || 'FILE' );
					const fileSize  = String( file.size || '' );
					const fileDate  = String( file.date || '' );
					const badgeMeta = getFileBadgeMeta( fileExt );
					const parts     = [ fileExt ];
					if ( fileSize ) {
						parts.push( fileSize );
					}
					if ( fileDate ) {
						parts.push( fileDate );
					}

					listWrap.appendChild(
						buildCardRow( {
							isFolder: false,
							name: fileName,
							relPath: fileRel,
							icon: badgeMeta.icon,
							badgeClass: badgeMeta.badgeClass,
							metaText: parts.join( ' • ' ),
							onOpen: null,
						} )
					);
				} );
			}

			contentPane.appendChild( listWrap );
			bodyGrid.appendChild( sidebar );
			bodyGrid.appendChild( contentPane );
			shell.appendChild( bodyGrid );
			listEl.appendChild( shell );
		}

		function handleCreateFolder() {
			openActionModal(
				'Create New Folder',
				'Create Folder',
				'button-primary',
				function ( bodyEl ) {
					const label = document.createElement( 'label' );
					label.textContent = i18n.promptFolder || 'Enter new folder name:';
					label.style.display = 'block';
					label.style.marginBottom = '8px';
					label.style.fontWeight = '600';

					const input = document.createElement( 'input' );
					input.type = 'text';
					input.className = 'regular-text';
					input.style.width = '100%';
					input.addEventListener( 'keydown', function ( e ) {
						if ( e.key === 'Enter' ) {
							e.preventDefault();
							modalConfirm.click();
						}
					} );

					bodyEl.appendChild( label );
					bodyEl.appendChild( input );
				},
				function () {
					const input = modalBodyEl.querySelector( 'input[type="text"]' );
					const trimmed = input ? input.value.trim() : '';
					if ( ! trimmed ) {
						return;
					}
					closeActionModal();

					postAjax( {
						action: 'sflwa_sfm_create_folder',
						nonce: cfg.manageNonce || '',
						parent_rel: currentRel,
						folder_name: trimmed,
					} )
						.then( function ( res ) {
							if ( res && res.success ) {
								showNotice( ( res.data && res.data.message ) || 'Folder created.', 'success' );
								refreshDirectory( currentRel );
							} else {
								showNotice( ( res && res.data && res.data.message ) || 'Unable to create folder.', 'error' );
							}
						} )
						.catch( function () {
							showNotice( 'Network error while creating folder.', 'error' );
						} );
				}
			);
		}

		function handleRename( itemRel, currentName ) {
			openActionModal(
				'Rename Item',
				'Save Name',
				'button-primary',
				function ( bodyEl ) {
					const label = document.createElement( 'label' );
					label.textContent = i18n.promptRename || 'Enter new name:';
					label.style.display = 'block';
					label.style.marginBottom = '8px';
					label.style.fontWeight = '600';

					const input = document.createElement( 'input' );
					input.type = 'text';
					input.className = 'regular-text';
					input.style.width = '100%';
					input.value = currentName;
					input.addEventListener( 'keydown', function ( e ) {
						if ( e.key === 'Enter' ) {
							e.preventDefault();
							modalConfirm.click();
						}
					} );

					bodyEl.appendChild( label );
					bodyEl.appendChild( input );
				},
				function () {
					const input = modalBodyEl.querySelector( 'input[type="text"]' );
					const trimmed = input ? input.value.trim() : '';
					if ( ! trimmed || trimmed === currentName ) {
						closeActionModal();
						return;
					}
					closeActionModal();

					postAjax( {
						action: 'sflwa_sfm_rename_item',
						nonce: cfg.manageNonce || '',
						item_rel: itemRel,
						new_name: trimmed,
					} )
						.then( function ( res ) {
							if ( res && res.success ) {
								showNotice( ( res.data && res.data.message ) || 'Item renamed.', 'success' );
								refreshDirectory( currentRel );
							} else {
								showNotice( ( res && res.data && res.data.message ) || 'Unable to rename item.', 'error' );
							}
						} )
						.catch( function () {
							showNotice( 'Network error while renaming item.', 'error' );
						} );
				}
			);
		}

		function performMove( itemRel, destFolderRel ) {
			postAjax( {
				action: 'sflwa_sfm_move_item',
				nonce: cfg.manageNonce || '',
				item_rel: itemRel,
				dest_folder_rel: destFolderRel,
			} )
				.then( function ( res ) {
					if ( res && res.success ) {
						showNotice( ( res.data && res.data.message ) || 'Item moved.', 'success' );
						refreshDirectory( currentRel );
					} else {
						showNotice( ( res && res.data && res.data.message ) || 'Unable to move item.', 'error' );
					}
				} )
				.catch( function () {
					showNotice( 'Network error while moving item.', 'error' );
				} );
		}

		function handleMoveModal( itemRel, itemName ) {
			openActionModal(
				'Move "' + itemName + '"',
				'Move Here',
				'button-primary',
				function ( bodyEl ) {
					let selectedDest = currentRel;
					let browseTarget = currentRel;

					const infoP = document.createElement( 'p' );
					infoP.style.marginTop = '0';
					infoP.textContent = 'Select a destination folder below (or drag the item onto any folder row or tree item):';

					const chosenBar = document.createElement( 'div' );
					chosenBar.style.marginBottom = '10px';
					chosenBar.style.fontWeight = '600';
					chosenBar.textContent = 'Destination: ' + ( selectedDest ? '/' + selectedDest : '/ (Root)' );

					const navBar = document.createElement( 'div' );
					navBar.className = 'sfm-modal-toolbar';
					navBar.style.padding = '8px 0';
					navBar.style.background = 'none';
					navBar.style.border = 'none';

					const upBtn = document.createElement( 'button' );
					upBtn.type = 'button';
					upBtn.className = 'button button-small';
					upBtn.textContent = 'Up';

					const currentPathSpan = document.createElement( 'span' );
					currentPathSpan.className = 'sfm-path-pill';

					navBar.appendChild( upBtn );
					navBar.appendChild( currentPathSpan );

					const folderBox = document.createElement( 'div' );

					function loadPickerLevel( rel ) {
						folderBox.textContent = 'Loading folders...';
						postAjax( {
							action: 'sflwa_sfm_list_dir',
							nonce: cfg.manageNonce || '',
							rel_path: rel,
						} ).then( function ( res ) {
							folderBox.textContent = '';
							if ( ! res || ! res.success || ! res.data ) {
								folderBox.textContent = 'Unable to load folders.';
								return;
							}
							browseTarget = String( res.data.current_rel || '' );
							selectedDest = browseTarget;
							const pRel   = res.data.parent_rel !== null && res.data.parent_rel !== undefined
								? String( res.data.parent_rel )
								: null;

							upBtn.disabled = ( pRel === null );
							upBtn.onclick  = function () {
								if ( pRel !== null ) {
									loadPickerLevel( pRel );
								}
							};

							currentPathSpan.textContent = browseTarget ? '/' + browseTarget : '/ (Root)';
							chosenBar.textContent = 'Destination: ' + ( selectedDest ? '/' + selectedDest : '/ (Root)' );

							const folders = Array.isArray( res.data.folders ) ? res.data.folders : [];
							if ( ! folders.length ) {
								const noneP = document.createElement( 'p' );
								noneP.className = 'sfm-empty-msg';
								noneP.textContent = 'No subfolders here. Click "Move Here" to move into this folder.';
								folderBox.appendChild( noneP );
								return;
							}

							const ul = document.createElement( 'ul' );
							ul.className = 'sfm-picker-ul';

							folders.forEach( function ( f ) {
								const fName = String( f.name || '' );
								const fRel  = String( f.rel_path || '' );

								const li = document.createElement( 'li' );
								li.className = 'sfm-picker-item';

								const sp = document.createElement( 'span' );
								sp.className = 'sfm-picker-name';
								sp.textContent = fName;

								const act = document.createElement( 'div' );
								act.className = 'sfm-picker-actions';

								const pickBtn = document.createElement( 'button' );
								pickBtn.type = 'button';
								pickBtn.className = 'button button-small button-primary';
								pickBtn.textContent = 'Select';
								pickBtn.addEventListener( 'click', function () {
									selectedDest = fRel;
									chosenBar.textContent = 'Destination: /' + selectedDest;
								} );

								const openBtn = document.createElement( 'button' );
								openBtn.type = 'button';
								openBtn.className = 'button button-small';
								openBtn.textContent = 'Open';
								openBtn.addEventListener( 'click', function () {
									loadPickerLevel( fRel );
								} );

								act.appendChild( pickBtn );
								act.appendChild( openBtn );
								li.appendChild( sp );
								li.appendChild( act );
								ul.appendChild( li );
							} );

							folderBox.appendChild( ul );
						} );
					}

					bodyEl.appendChild( infoP );
					bodyEl.appendChild( chosenBar );
					bodyEl.appendChild( navBar );
					bodyEl.appendChild( folderBox );

					modalConfirm.dataset.selectedDest = currentRel;
					loadPickerLevel( currentRel );

					onModalSubmit = function () {
						closeActionModal();
						performMove( itemRel, selectedDest );
					};
				},
				function () {
					closeActionModal();
					performMove( itemRel, currentRel );
				}
			);
		}

		function handleDelete( itemRel, itemName ) {
			openActionModal(
				'Confirm Deletion',
				'Delete',
				'sfm-btn-delete',
				function ( bodyEl ) {
					const p = document.createElement( 'p' );
					p.style.marginTop = '0';
					p.textContent = ( i18n.confirmDelete || 'Are you sure you want to delete this item?' ) + ( itemName ? ' (' + itemName + ')' : '' );
					bodyEl.appendChild( p );
				},
				function () {
					closeActionModal();
					postAjax( {
						action: 'sflwa_sfm_delete_item',
						nonce: cfg.manageNonce || '',
						item_rel: itemRel,
					} )
						.then( function ( res ) {
							if ( res && res.success ) {
								showNotice( ( res.data && res.data.message ) || 'Deleted.', 'success' );
								refreshDirectory( currentRel );
							} else {
								showNotice( ( res && res.data && res.data.message ) || 'Unable to delete item.', 'error' );
							}
						} )
						.catch( function () {
							showNotice( 'Network error while deleting item.', 'error' );
						} );
				}
			);
		}

		function uploadFileList( fileList ) {
			if ( ! fileList || ! fileList.length ) {
				return;
			}

			const formData = new FormData();
			formData.append( 'action', 'sflwa_sfm_upload_files' );
			formData.append( 'nonce', cfg.manageNonce || '' );
			formData.append( 'target_rel', currentRel );

			for ( let i = 0; i < fileList.length; i++ ) {
				formData.append( 'files[]', fileList[ i ], fileList[ i ].name );
			}

			fetch( ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData,
			} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( res ) {
					if ( res && res.success ) {
						const errList = ( res.data && Array.isArray( res.data.errors ) && res.data.errors.length )
							? ' ' + res.data.errors.join( ' ' )
							: '';
						showNotice( ( i18n.uploadComplete || 'Upload complete.' ) + errList, errList ? 'error' : 'success' );
						refreshDirectory( currentRel );
					} else {
						showNotice(
							( res && res.data && res.data.message ) || i18n.uploadError || 'Upload failed.',
							'error'
						);
					}
				} )
				.catch( function () {
					showNotice( i18n.uploadError || 'Upload failed.', 'error' );
				} );
		}

		if ( fileInputEl ) {
			fileInputEl.addEventListener( 'change', function () {
				if ( fileInputEl.files && fileInputEl.files.length ) {
					uploadFileList( fileInputEl.files );
					fileInputEl.value = '';
				}
			} );
		}

		// Direct drag-and-drop upload over the workspace
		if ( workspaceEl ) {
			[ 'dragenter', 'dragover' ].forEach( function ( evtName ) {
				workspaceEl.addEventListener( evtName, function ( e ) {
					if ( draggedRel ) {
						return;
					}
					if ( e.dataTransfer && Array.from( e.dataTransfer.types || [] ).includes( 'Files' ) ) {
						e.preventDefault();
						e.stopPropagation();
						workspaceEl.classList.add( 'is-file-dropover' );
					}
				} );
			} );

			workspaceEl.addEventListener( 'dragleave', function ( e ) {
				if ( ! workspaceEl.contains( e.relatedTarget ) ) {
					workspaceEl.classList.remove( 'is-file-dropover' );
				}
			} );

			workspaceEl.addEventListener( 'drop', function ( e ) {
				workspaceEl.classList.remove( 'is-file-dropover' );
				if ( draggedRel ) {
					return;
				}
				if ( e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length ) {
					e.preventDefault();
					e.stopPropagation();
					uploadFileList( e.dataTransfer.files );
				}
			} );
		}

		refreshDirectory( '' );
	}

	/* =========================================================================
	 * 2. ADMIN SETTINGS AJAX FOLDER PICKER MODAL
	 * ========================================================================= */
	if ( Number( cfg.isSettings ) === 1 ) {
		const rootInput      = document.getElementById( 'sfm-root-rel-path' );
		const rootPreview    = document.getElementById( 'sfm-root-preview' );
		const btnOpenPicker  = document.getElementById( 'sfm-open-folder-picker' );
		const btnResetRoot   = document.getElementById( 'sfm-reset-wp-content' );
		const modalEl        = document.getElementById( 'sfm-folder-picker-modal' );
		const btnCloseModal  = document.getElementById( 'sfm-picker-close' );
		const btnCancelModal = document.getElementById( 'sfm-picker-cancel' );
		const btnPickerUp    = document.getElementById( 'sfm-picker-up' );
		const btnSelectCurr  = document.getElementById( 'sfm-picker-select-current' );
		const pickerPathEl   = document.getElementById( 'sfm-picker-current-path' );
		const pickerListEl   = document.getElementById( 'sfm-picker-list' );

		let browseRel       = '';
		let browseParentRel = null;

		function updateRootPreview( relVal ) {
			const clean = String( relVal || '' );
			if ( rootInput ) {
				rootInput.value = clean;
			}
			if ( rootPreview ) {
				rootPreview.textContent = clean ? 'wp-content/' + clean : 'wp-content';
			}
		}

		function openModal() {
			if ( ! modalEl ) {
				return;
			}
			modalEl.style.display = 'flex';
			const initialRel = rootInput ? String( rootInput.value || '' ) : '';
			browseFolder( initialRel );
		}

		function closeModal() {
			if ( ! modalEl ) {
				return;
			}
			modalEl.style.display = 'none';
		}

		function browseFolder( relPath ) {
			if ( ! pickerListEl ) {
				return;
			}
			pickerListEl.textContent = '';
			const loadingP = document.createElement( 'p' );
			loadingP.className = 'sfm-loading-msg';
			loadingP.textContent = i18n.loading || 'Loading...';
			pickerListEl.appendChild( loadingP );

			postAjax( {
				action: 'sflwa_sfm_browse_wp_content',
				nonce: cfg.pickerNonce || '',
				rel_path: relPath || '',
			} )
				.then( function ( res ) {
					if ( ! res || ! res.success || ! res.data ) {
						pickerListEl.textContent = '';
						const errP = document.createElement( 'p' );
						errP.className = 'sfm-error-msg';
						errP.textContent = ( res && res.data && res.data.message ) || 'Unable to browse folders.';
						pickerListEl.appendChild( errP );
						return;
					}

					browseRel       = String( res.data.current_rel || '' );
					browseParentRel = res.data.parent_rel !== null && res.data.parent_rel !== undefined
						? String( res.data.parent_rel )
						: null;

					if ( pickerPathEl ) {
						pickerPathEl.textContent = browseRel ? 'wp-content/' + browseRel : 'wp-content';
					}
					if ( btnPickerUp ) {
						btnPickerUp.disabled = ( browseParentRel === null );
					}

					const folders = Array.isArray( res.data.folders ) ? res.data.folders : [];
					pickerListEl.textContent = '';

					if ( ! folders.length ) {
						const emptyP = document.createElement( 'p' );
						emptyP.className = 'sfm-empty-msg';
						emptyP.textContent = 'No subfolders inside this directory.';
						pickerListEl.appendChild( emptyP );
						return;
					}

					const ul = document.createElement( 'ul' );
					ul.className = 'sfm-picker-ul';

					folders.forEach( function ( folder ) {
						const li = document.createElement( 'li' );
						li.className = 'sfm-picker-item';

						const nameSpan = document.createElement( 'span' );
						nameSpan.className = 'sfm-picker-name';
						nameSpan.textContent = String( folder.name || '' );

						const actionsDiv = document.createElement( 'div' );
						actionsDiv.className = 'sfm-picker-actions';

						const useBtn = document.createElement( 'button' );
						useBtn.type = 'button';
						useBtn.className = 'button button-small button-primary';
						useBtn.textContent = i18n.selectFolder || 'Select This Folder';
						useBtn.addEventListener( 'click', function () {
							updateRootPreview( String( folder.rel_path || '' ) );
							closeModal();
						} );
						actionsDiv.appendChild( useBtn );

						if ( folder.has_children ) {
							const openSubBtn = document.createElement( 'button' );
							openSubBtn.type = 'button';
							openSubBtn.className = 'button button-small';
							openSubBtn.textContent = i18n.browseSub || 'Open';
							openSubBtn.addEventListener( 'click', function () {
								browseFolder( String( folder.rel_path || '' ) );
							} );
							actionsDiv.appendChild( openSubBtn );
						}

						li.appendChild( nameSpan );
						li.appendChild( actionsDiv );
						ul.appendChild( li );
					} );

					pickerListEl.appendChild( ul );
				} )
				.catch( function () {
					pickerListEl.textContent = '';
					const errP = document.createElement( 'p' );
					errP.className = 'sfm-error-msg';
					errP.textContent = 'Network error while browsing folders.';
					pickerListEl.appendChild( errP );
				} );
		}

		if ( btnOpenPicker ) {
			btnOpenPicker.addEventListener( 'click', openModal );
		}
		if ( btnCloseModal ) {
			btnCloseModal.addEventListener( 'click', closeModal );
		}
		if ( btnCancelModal ) {
			btnCancelModal.addEventListener( 'click', closeModal );
		}
		if ( btnResetRoot ) {
			btnResetRoot.addEventListener( 'click', function () {
				updateRootPreview( '' );
			} );
		}
		if ( btnPickerUp ) {
			btnPickerUp.addEventListener( 'click', function () {
				if ( browseParentRel !== null ) {
					browseFolder( browseParentRel );
				}
			} );
		}
		if ( btnSelectCurr ) {
			btnSelectCurr.addEventListener( 'click', function () {
				updateRootPreview( browseRel );
				closeModal();
			} );
		}
	}
} );
