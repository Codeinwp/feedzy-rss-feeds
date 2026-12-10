// jshint ignore: start

/**
 * Decode feed markup and entities to plain text.
 *
 * Parsed with DOMParser because its document is inert: markup assigned to an
 * element of the editor document would load images and run their handlers.
 *
 * @param {string|null|undefined} value Feed text that may contain markup or entities.
 * @return {string} The decoded text content.
 */
export const unescapeHTML = (value) =>
	new DOMParser().parseFromString(value ?? '', 'text/html').documentElement
		.textContent;

export const filterData = ( arr, sortType, allowedKeywords, bannedKeywords, maxSize, offset, includeOn, excludeOn, fromDateTime, toDateTime ) => {
	includeOn = 'author' === includeOn ? 'creator' : includeOn;
	excludeOn = 'author' === excludeOn ? 'creator' : excludeOn;
	fromDateTime = '' !== fromDateTime && 'undefined' !== typeof fromDateTime ? moment( fromDateTime ).format( 'X' ) : false ;
	toDateTime = '' !== toDateTime && 'undefined' !== typeof toDateTime ? moment( toDateTime ).format( 'X' ) : false;

	arr = Array.from( arr ).sort( (a, b) => {
		let firstElement, secondElement;
		if ( sortType === 'date_desc' || sortType === 'date_asc' ) {
			firstElement = a.pubDate;
			secondElement = b.pubDate;
		} else if ( sortType === 'title_desc' || sortType === 'title_asc' ) {
			firstElement = a.title.toUpperCase();
			secondElement = b.title.toUpperCase();
		}
		if ( firstElement < secondElement ) {
			if ( sortType === 'date_desc' || sortType === 'title_desc' ) {
				return 1;
			} else {
				return -1;
			}
		}
		if ( firstElement > secondElement ) {
			if ( sortType === 'date_desc' || sortType === 'title_desc' ) {
				return -1;
			} else {
				return 1;
			}
		}
		// names must be equal
		return 0;
	}).filter( item => {
		if ( allowedKeywords ) {
			return allowedKeywords.test( item[ includeOn ] );
		}
		return true;
	}).filter( item => {
		if ( bannedKeywords ) {
			return ! bannedKeywords.test( item[ excludeOn ] );
		}
		return true;
	}).filter( item => {
		let itemDateTime = item.date + ' ' + item.time;
		itemDateTime = moment( new Date( itemDateTime ) ).format( 'X' );
		if ( fromDateTime && toDateTime ) {
			return ( ( fromDateTime <= itemDateTime ) && ( itemDateTime <= toDateTime ) );
		}
		return true;
	}).slice( offset, maxSize + offset );
	return arr;
};

export const inArray = ( value, arr ) => {
	if ( arr === undefined ) {
		return false;
	};
	let exists = false;
	for( let i = 0; i < arr.length; i++ ) {
		let name = arr[i];
		if ( name === value ) {
			exists = true;
			break;
		}
	}
	return exists;
};

export const arrangeMeta = ( values, fields ) => {
    let meta = '';

    if(fields === ''){
        fields = 'author, date, time';
    }

    let arr = fields.replace(/\s/g,'').split( ',' );

    for(let i = 0; i < arr.length; i++){
        if(typeof values[ arr[i] ] !== 'undefined'){
            meta = meta + ' ' + values[ arr[i] ];
        }
    }
    return meta;
};

export const filterCustomPattern = ( keyword = '' ) => {
	let pattern = '';
	let regex = [];
	if ( '' !== keyword && keyword.replace( /[^a-zA-Z]/g, '' ).length <= 500 ) {
		keyword
		.split( ',' )
		.forEach( item => {
			item = item.trim();
			if ( '' !== item ) {
				item = item.split( '+' )
				.map( k => {
					k = k.trim();
					return '(?=.*' + k + ')';
				} );
				regex.push( item.join( '' ) );
			}
		} );
		pattern = regex.join( '|' );
		pattern = '^' + pattern + '.*$';
		pattern = new RegExp( pattern, 'i' );
	}
	return pattern;
};

/**
 * Switch a URL's scheme from http to https, leaving the rest untouched.
 *
 * @param {string} url The URL to upgrade.
 * @return {string} The URL with an https scheme when it started with http.
 */
export const upgradeToHttps = (url) => url.replace(/^http:/, 'https:');
