/**
 * Frontend Scoped Directory Tree & Document Explorer Script
 *
 * @package    SFLWA_Scoped_File_Manager
 * @subpackage Assets/JS
 * @version    1.0.0
 * @file-ver   0.1.4
 * @since      0.1.0
 * @author     SFLWA
 * @license    GPL-2.0-or-later
 */

( function () {
	'use strict';

	const naturalCollator = ( typeof Intl !== 'undefined' && typeof Intl.Collator === 'function' )
		? new Intl.Collator( undefined, { numeric: true, sensitivity: 'base' } )
		: null;

	function compareNatural( a, b ) {
		const strA = String( a || '' );
		const strB = String( b || '' );
		if ( naturalCollator ) {
			return naturalCollator.compare( strA, strB );
		}
		return strA.localeCompare( strB, undefined, { numeric: true, sensitivity: 'base' } );
	}

	function getFileBadgeMeta( ext ) {
		const cleanExt = String( ext || '' ).toLowerCase();
		if ( cleanExt === 'pdf' ) {
			return { icon: 'dashicons-pdf', badgeClass: 'sfm-icon-pdf' };
		}
		if ( cleanExt === 'doc' || cleanExt === 'docx' ) {
			return { icon: 'dashicons-media-text', badgeClass: 'sfm-icon-doc' };
		}
		if ( cleanExt === 'xls' || cleanExt === 'xlsx' || cleanExt === 'csv' ) {
			return { icon: 'dashicons-media-spreadsheet', badgeClass: 'sfm-icon-sheet' };
		}
		if ( cleanExt === 'png' || cleanExt === 'jpg' || cleanExt === 'jpeg' || cleanExt === 'webp' || cleanExt === 'gif' ) {
			return { icon: 'dashicons-format-image', badgeClass: 'sfm-icon-image' };
		}
		return { icon: 'dashicons-media-default', badgeClass: 'sfm-icon-default' };
	}

	function collectAllFiles( nodes, acc ) {
		if ( ! Array.isArray( nodes ) ) {
			return acc;
		}
		nodes.forEach( function ( node ) {
			if ( ! node || typeof node !== 'object' ) {
				return;
			}
			if ( node.is_file ) {
				acc.push( node );
			}
			if ( Array.isArray( node.files ) ) {
				node.files.forEach( function ( f ) {
					if ( f && typeof f === 'object' && ! acc.some( function ( existing ) {
						return existing.rel_path === f.rel_path;
					} ) ) {
						acc.push( f );
					}
				} );
			}
			if ( Array.isArray( node.children ) ) {
				collectAllFiles( node.children, acc );
			}
		} );
		return acc;
	}

	function getFolderFiles( nodes, targetRel ) {
		if ( targetRel === '' ) {
			if ( ! Array.isArray( nodes ) ) {
				return [];
			}
			return nodes.filter( function ( n ) {
				return n && n.is_file;
			} );
		}

		if ( ! Array.isArray( nodes ) ) {
			return [];
		}

		for ( let i = 0; i < nodes.length; i++ ) {
			const node = nodes[ i ];
			if ( ! node || typeof node !== 'object' ) {
				continue;
			}
			if ( ! node.is_file && String( node.rel_path || '' ) === targetRel ) {
				if ( Array.isArray( node.files ) ) {
					return node.files;
				}
				if ( Array.isArray( node.children ) ) {
					return node.children.filter( function ( c ) {
						return c && c.is_file;
					} );
				}
				return [];
			}
			if ( Array.isArray( node.children ) ) {
				const found = getFolderFiles( node.children, targetRel );
				if ( found.length ) {
					return found;
				}
			}
		}
		return [];
	}

	function normalizeSort( sort ) {
		return sort === 'date' ? 'date' : 'alpha';
	}

	function normalizeOrder( sort, order ) {
		const cleanSort = normalizeSort( sort );
		if ( order === 'asc' || order === 'desc' ) {
			return order;
		}
		return cleanSort === 'date' ? 'desc' : 'asc';
	}

	function formatSortLabel( sort, order ) {
		const cleanSort  = normalizeSort( sort );
		const cleanOrder = normalizeOrder( cleanSort, order );
		const fieldLabel = cleanSort === 'date' ? 'Date modified' : 'Alphabetical';
		const dirLabel   = cleanOrder === 'desc' ? 'Descending' : 'Ascending';
		return fieldLabel + ' (' + dirLabel + ')';
	}

	function sortFiles( files, sortMode, orderMode ) {
		const cleanSort = normalizeSort( sortMode );
		const dir       = normalizeOrder( cleanSort, orderMode ) === 'desc' ? -1 : 1;

		return files.slice().sort( function ( a, b ) {
			if ( cleanSort === 'date' ) {
				const timeA = Number( a.mtime || a.timestamp || 0 );
				const timeB = Number( b.mtime || b.timestamp || 0 );
				if ( timeA !== timeB ) {
					return ( timeA - timeB ) * dir;
				}
			}
			return compareNatural( a.name, b.name ) * dir;
		} );
	}

	function initExplorerRoot( rootEl ) {
		if ( ! rootEl || rootEl.dataset.sfmHydrated === '1' ) {
			return;
		}

		const rawConfig = rootEl.getAttribute( 'data-sfm-config' );
		if ( ! rawConfig ) {
			return;
		}

		let cfg;
		try {
			cfg = JSON.parse( rawConfig );
		} catch ( err ) {
			return;
		}

		rootEl.dataset.sfmHydrated = '1';

		const treeData    = Array.isArray( cfg.tree ) ? cfg.tree : [];
		const rootLabel   = String( cfg.rootLabel || '/' );
		const sortMode    = normalizeSort( cfg.sort || 'alpha' );
		const orderMode   = normalizeOrder( sortMode, cfg.order || '' );
		const i18n        = cfg.i18n || {};
		const treeNavEl   = rootEl.querySelector( '.sfm-exp-tree-nav' );
		const filesContEl = rootEl.querySelector( '.sfm-exp-files-container' );
		const pathLblEl   = rootEl.querySelector( '.sfm-exp-path-label' );
		const activeFldEl = rootEl.querySelector( '.sfm-active-folder-name' );
		const sidebarEl   = rootEl.querySelector( '.sfm-exp-sidebar' );
		const mobileBtn   = rootEl.querySelector( '.sfm-exp-mobile-toggle' );
		const searchInp   = rootEl.querySelector( '.sfm-exp-search-input' );
		const searchClear = rootEl.querySelector( '.sfm-exp-search-clear' );
		const scopeBtn    = rootEl.querySelector( '.sfm-scope-btn' );
		const statusCount = rootEl.querySelector( '.sfm-exp-status-count' );
		const statusSort  = rootEl.querySelector( '.sfm-exp-status-sort' );

		let selectedRel   = '';
		let selectedLabel = rootLabel;
		let searchQuery   = '';
		let searchAllSubs = false;

		function updateStatusBar( count, isAllSubfolders ) {
			if ( statusCount ) {
				const noun = count === 1 ? '1 file' : count + ' files';
				statusCount.textContent = isAllSubfolders ? noun + ' (all subfolders)' : noun;
			}
			if ( statusSort ) {
				statusSort.textContent = 'Sorted: ' + formatSortLabel( sortMode, orderMode );
			}
		}

		function renderFilesList() {
			if ( ! filesContEl ) {
				return;
			}
			filesContEl.textContent = '';

			const q = searchQuery.trim().toLowerCase();
			let items = [];

			if ( q && searchAllSubs ) {
				items = collectAllFiles( treeData, [] ).filter( function ( f ) {
					return String( f.name || '' ).toLowerCase().includes( q );
				} );
			} else {
				items = getFolderFiles( treeData, selectedRel );
				if ( q ) {
					items = items.filter( function ( f ) {
						return String( f.name || '' ).toLowerCase().includes( q );
					} );
				}
			}

			items = sortFiles( items, sortMode, orderMode );
			updateStatusBar( items.length, Boolean( q && searchAllSubs ) );

			if ( ! items.length ) {
				const emptyBox = document.createElement( 'div' );
				emptyBox.className = 'sfm-exp-empty-placeholder';

				const icon = document.createElement( 'span' );
				icon.className = 'dashicons dashicons-media-document sfm-empty-icon';
				icon.setAttribute( 'aria-hidden', 'true' );

				const msg = document.createElement( 'div' );
				msg.textContent = q
					? ( i18n.noMatches || 'No matching files found.' )
					: ( i18n.noFiles || 'No files found in this folder.' );

				emptyBox.appendChild( icon );
				emptyBox.appendChild( msg );
				filesContEl.appendChild( emptyBox );
				return;
			}

			const listWrap = document.createElement( 'div' );
			listWrap.className = 'sfm-card-list';

			items.forEach( function ( file ) {
				const row = document.createElement( 'div' );
				row.className = 'sfm-card-row';

				const badgeMeta = getFileBadgeMeta( file.ext );
				const badge = document.createElement( 'div' );
				badge.className = 'sfm-card-icon-badge ' + badgeMeta.badgeClass;

				const dash = document.createElement( 'span' );
				dash.className = 'dashicons ' + badgeMeta.icon;
				dash.setAttribute( 'aria-hidden', 'true' );
				badge.appendChild( dash );

				const titleWrap = document.createElement( 'div' );
				titleWrap.className = 'sfm-card-title-wrap';

				const titleSpan = document.createElement( 'span' );
				titleSpan.className = 'sfm-card-title';
				titleSpan.textContent = String( file.name || '' );
				titleWrap.appendChild( titleSpan );

				if ( q && searchAllSubs && file.rel_path ) {
					const subSpan = document.createElement( 'span' );
					subSpan.className = 'sfm-card-subfolder';
					subSpan.textContent = '/' + String( file.rel_path );
					titleWrap.appendChild( subSpan );
				}

				const sizeSpan = document.createElement( 'span' );
				sizeSpan.className = 'sfm-card-size';
				sizeSpan.textContent = String( file.size || '' );

				row.appendChild( badge );
				row.appendChild( titleWrap );
				row.appendChild( sizeSpan );

				if ( file.url ) {
					const viewLink = document.createElement( 'a' );
					viewLink.className = 'sfm-card-view-btn';
					viewLink.href = String( file.url );
					viewLink.target = '_blank';
					viewLink.rel = 'noopener noreferrer';
					viewLink.textContent = i18n.viewFile || 'View';
					row.appendChild( viewLink );
				}

				listWrap.appendChild( row );
			} );

			filesContEl.appendChild( listWrap );
		}

		function buildFolderTreeUl( nodes ) {
			const folderNodes = ( Array.isArray( nodes ) ? nodes : [] ).filter( function ( n ) {
				return n && typeof n === 'object' && ! n.is_file;
			} );

			if ( ! folderNodes.length ) {
				return null;
			}

			const ul = document.createElement( 'ul' );
			ul.className = 'sfm-tree-list';

			folderNodes.forEach( function ( folder ) {
				const fName    = String( folder.name || '' );
				const fRel     = String( folder.rel_path || '' );
				const fLabel   = rootLabel === '/' ? '/' + fRel : rootLabel + '/' + fName;
				const fFiles   = Array.isArray( folder.files ) ? folder.files : [];
				const subUl    = buildFolderTreeUl( folder.children );

				const li = document.createElement( 'li' );
				li.className = 'sfm-tree-node';

				const row = document.createElement( 'div' );
				row.className = 'sfm-node-row' + ( selectedRel === fRel ? ' is-active' : '' );

				if ( subUl ) {
					const arrow = document.createElement( 'button' );
					arrow.type = 'button';
					arrow.className = 'sfm-toggle-arrow is-open';
					arrow.setAttribute( 'aria-label', 'Toggle subfolder' );
					arrow.textContent = '▸';
					arrow.addEventListener( 'click', function ( e ) {
						e.stopPropagation();
						const isOpen = subUl.style.display !== 'none';
						subUl.style.display = isOpen ? 'none' : 'block';
						arrow.classList.toggle( 'is-open', ! isOpen );
					} );
					row.appendChild( arrow );
				} else {
					const spacer = document.createElement( 'span' );
					spacer.className = 'sfm-arrow-spacer';
					row.appendChild( spacer );
				}

				const clickWrap = document.createElement( 'div' );
				clickWrap.className = 'sfm-folder-click';

				const fIcon = document.createElement( 'span' );
				fIcon.className = 'dashicons dashicons-category';
				fIcon.setAttribute( 'aria-hidden', 'true' );

				const fNameSpan = document.createElement( 'span' );
				fNameSpan.className = 'sfm-node-name';
				fNameSpan.textContent = fName;

				clickWrap.appendChild( fIcon );
				clickWrap.appendChild( fNameSpan );

				if ( fFiles.length ) {
					const countBadge = document.createElement( 'span' );
					countBadge.className = 'sfm-node-count';
					countBadge.textContent = String( fFiles.length );
					clickWrap.appendChild( countBadge );
				}

				clickWrap.addEventListener( 'click', function () {
					selectedRel   = fRel;
					selectedLabel = fLabel;
					if ( pathLblEl ) {
						pathLblEl.textContent = selectedLabel;
					}
					if ( activeFldEl ) {
						activeFldEl.textContent = fName;
					}
					renderTree();
					renderFilesList();
					if ( sidebarEl ) {
						sidebarEl.classList.remove( 'is-open' );
					}
					if ( treeNavEl && mobileBtn && window.innerWidth <= 768 ) {
						treeNavEl.classList.remove( 'is-open' );
						mobileBtn.classList.remove( 'is-open' );
						mobileBtn.setAttribute( 'aria-expanded', 'false' );
					}
				} );

				row.appendChild( clickWrap );
				li.appendChild( row );
				if ( subUl ) {
					li.appendChild( subUl );
				}
				ul.appendChild( li );
			} );

			return ul;
		}

		function renderTree() {
			if ( ! treeNavEl ) {
				return;
			}
			treeNavEl.textContent = '';

			const rootLi = document.createElement( 'li' );
			rootLi.className = 'sfm-tree-node';

			const rootRow = document.createElement( 'div' );
			rootRow.className = 'sfm-node-row' + ( selectedRel === '' ? ' is-active' : '' );

			const spacer = document.createElement( 'span' );
			spacer.className = 'sfm-arrow-spacer';
			rootRow.appendChild( spacer );

			const rootClick = document.createElement( 'div' );
			rootClick.className = 'sfm-folder-click';

			const homeIcon = document.createElement( 'span' );
			homeIcon.className = 'dashicons dashicons-admin-home';
			homeIcon.setAttribute( 'aria-hidden', 'true' );

			const homeSpan = document.createElement( 'span' );
			homeSpan.className = 'sfm-node-name';
			homeSpan.textContent = rootLabel;

			rootClick.appendChild( homeIcon );
			rootClick.appendChild( homeSpan );

			rootClick.addEventListener( 'click', function () {
				selectedRel   = '';
				selectedLabel = rootLabel;
				if ( pathLblEl ) {
					pathLblEl.textContent = selectedLabel;
				}
				if ( activeFldEl ) {
					activeFldEl.textContent = rootLabel;
				}
				renderTree();
				renderFilesList();
			} );

			rootRow.appendChild( rootClick );
			rootLi.appendChild( rootRow );

			const subFoldersUl = buildFolderTreeUl( treeData );
			if ( subFoldersUl ) {
				rootLi.appendChild( subFoldersUl );
			}

			const outerUl = document.createElement( 'ul' );
			outerUl.className = 'sfm-tree-list';
			outerUl.appendChild( rootLi );

			treeNavEl.appendChild( outerUl );
		}

		if ( mobileBtn && treeNavEl ) {
			mobileBtn.addEventListener( 'click', function () {
				const isOpen = treeNavEl.classList.toggle( 'is-open' );
				mobileBtn.classList.toggle( 'is-open', isOpen );
				mobileBtn.setAttribute( 'aria-expanded', isOpen ? 'true' : 'false' );
			} );
		}

		if ( searchInp ) {
			searchInp.addEventListener( 'input', function () {
				searchQuery = searchInp.value;
				if ( searchClear ) {
					searchClear.style.display = searchQuery ? 'block' : 'none';
				}
				renderFilesList();
			} );
		}

		if ( searchClear && searchInp ) {
			searchClear.addEventListener( 'click', function () {
				searchInp.value = '';
				searchQuery = '';
				searchClear.style.display = 'none';
				renderFilesList();
			} );
		}

		if ( scopeBtn ) {
			scopeBtn.addEventListener( 'click', function () {
				searchAllSubs = ! searchAllSubs;
				scopeBtn.textContent = searchAllSubs
					? 'Searching All Subfolders'
					: 'Search All Subfolders';
				renderFilesList();
			} );
		}

		renderTree();
		renderFilesList();
	}

	function hydrateAll( scope ) {
		const container = scope && scope.querySelectorAll ? scope : document;
		const roots = container.querySelectorAll( '.sfm-explorer-root' );
		roots.forEach( function ( rootEl ) {
			initExplorerRoot( rootEl );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			hydrateAll( document );
		} );
	} else {
		hydrateAll( document );
	}

	window.addEventListener( 'elementor/frontend/init', function () {
		const ef = window.elementorFrontend;
		if ( ef && ef.hooks && typeof ef.hooks.addAction === 'function' ) {
			ef.hooks.addAction( 'frontend/element_ready/sflwa_sfm_folder_explorer', function ( $scope ) {
				const el = $scope && $scope[ 0 ] ? $scope[ 0 ] : document;
				hydrateAll( el );
			} );
		}
	} );

	if ( typeof MutationObserver === 'function' && document.body ) {
		const observer = new MutationObserver( function ( mutations ) {
			for ( let i = 0; i < mutations.length; i++ ) {
				if ( mutations[ i ].addedNodes && mutations[ i ].addedNodes.length > 0 ) {
					hydrateAll( document );
					break;
				}
			}
		} );
		observer.observe( document.body, { childList: true, subtree: true } );
	}
} )();
