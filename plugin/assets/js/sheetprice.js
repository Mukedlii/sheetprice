/**
 * SheetPrice front-end filtering: live search + category filter.
 * Vanilla JavaScript, no dependencies.
 */
( function () {
	'use strict';

	function normalise( text ) {
		return ( text || '' ).toLowerCase();
	}

	function initList( root ) {
		var searchInput = root.querySelector( '.sheetprice__search' );
		var filterSelect = root.querySelector( '.sheetprice__filter' );
		var rows = Array.prototype.slice.call( root.querySelectorAll( '.sheetprice__row' ) );
		var noResults = root.querySelector( '.sheetprice__noresults' );

		if ( ! rows.length ) {
			return;
		}

		function apply() {
			var query = searchInput ? normalise( searchInput.value ).trim() : '';
			var category = filterSelect ? filterSelect.value : '';
			var visible = 0;

			rows.forEach( function ( row ) {
				var haystack = row.getAttribute( 'data-search' ) || '';
				var rowCategory = row.getAttribute( 'data-category' ) || '';
				var matchesQuery = ! query || haystack.indexOf( query ) !== -1;
				var matchesCategory = ! category || rowCategory === category;
				var show = matchesQuery && matchesCategory;
				row.style.display = show ? '' : 'none';
				if ( show ) {
					visible++;
				}
			} );

			if ( noResults ) {
				noResults.hidden = visible !== 0;
			}
		}

		if ( searchInput ) {
			searchInput.addEventListener( 'input', apply );
		}
		if ( filterSelect ) {
			filterSelect.addEventListener( 'change', apply );
		}
	}

	function init() {
		var roots = document.querySelectorAll( '.sheetprice' );
		Array.prototype.forEach.call( roots, initList );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
