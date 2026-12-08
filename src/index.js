import { addFilter } from '@wordpress/hooks'

/**
 * Turns stored text into plain text. Titles are stored with entities such as
 * `&amp;`, so decode them first, or escaping would show them literally.
 */
const decode = ( value ) =>
	new DOMParser().parseFromString( String( value ?? '' ), 'text/html' ).documentElement.textContent;

/**
 * Escapes a string for use in HTML, inside an element or a quoted attribute.
 * Does not decode, so it is safe for raw values such as links.
 */
const escapeRaw = ( value ) =>
	String( value ?? '' ).replace( /[&<>"']/g, ( char ) => ( {
		'&': '&amp;',
		'<': '&lt;',
		'>': '&gt;',
		'"': '&quot;',
		"'": '&#39;',
	}[ char ] ) );

/**
 * Escapes stored text, such as a title or alt text, for HTML.
 */
const escapeHTML = ( value ) => escapeRaw( decode( value ) );

/**
 * Escapes a link for an attribute, allowing only http and https. Anything
 * else, such as `javascript:`, becomes an empty string. ElasticPress indexes
 * links raw, so they are never decoded: the value checked is the value written.
 */
const escapeURL = ( value ) => {
	const url = String( value ?? '' ).trim();

	try {
		const parsed = new URL( url, window.location.href );

		if ( 'http:' === parsed.protocol || 'https:' === parsed.protocol ) {
			return escapeRaw( url );
		}
	} catch ( error ) {}

	return '';
};

const autosuggestItemHTML = ( itemHTML, option, index ) => {
	const source = option._source ?? {};
	const text   = escapeHTML( source.post_title );
	const url    = escapeURL( source.permalink );
	const src    = source.thumbnail ? escapeURL( source.thumbnail.src ) : '';
	const image  = src
		? `<img class="autosuggest-image" src="${ src }" alt="${ escapeHTML( source.thumbnail.alt ) }">`
		: `<span class="autosuggest-image" style="aspect-ratio:var(--autosuggest-image-aspect-ratio,1/1);"></span>`;

	return `<li class="autosuggest-item" role="option" aria-selected="false" id="autosuggest-option-${ Number( index ) }">
		<a href="${ url }" class="autosuggest-link autosuggest-link-has-image" data-url="${ url }" tabindex="-1">
			${ image }
			<span class="autosuggest-title">${ text }</span>
		</a>
	</li>`;
};

addFilter( 'ep.Autosuggest.itemHTML', 'mai-elasticpress/autosuggestItemHTML', autosuggestItemHTML );
