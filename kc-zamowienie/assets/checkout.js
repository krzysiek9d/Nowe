/**
 * KC Zamówienie – rozbicie netto / VAT / brutto pod podsumowaniem zamówienia,
 * gdy klient wpisze prawidłowy NIP. Bez kroku budowania (czysty JS, wp.element).
 */
( function ( wp, wc ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wc || ! wc.blocksCheckout || ! wc.blocksCheckout.ExperimentalOrderMeta ) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useSelect = wp.data.useSelect;
	var FIELD = 'kc/nip';
	var FIELD_COMPANY = 'kc/is_company';

	function normalize( v ) {
		return String( v || '' ).toUpperCase().replace( /^PL/, '' ).replace( /\D/g, '' );
	}

	function validNip( nip ) {
		if ( ! /^\d{10}$/.test( nip ) ) {
			return false;
		}
		var w = [ 6, 5, 7, 2, 3, 4, 5, 6, 7 ];
		var sum = 0;
		for ( var i = 0; i < 9; i++ ) {
			sum += w[ i ] * parseInt( nip.charAt( i ), 10 );
		}
		var c = sum % 11;
		return c !== 10 && c === parseInt( nip.charAt( 9 ), 10 );
	}

	/** Wartość pola NIP ze store'a bloków (różne wersje WC zwracają różny kształt). */
	function fieldFromStore( select, id ) {
		try {
			var store = select( 'wc/store/checkout' );
			var fields = store && store.getAdditionalFields ? store.getAdditionalFields() : null;
			if ( fields ) {
				if ( fields[ id ] !== undefined ) {
					return fields[ id ];
				}
				var groups = [ 'contact', 'order', 'other' ];
				for ( var i = 0; i < groups.length; i++ ) {
					if ( fields[ groups[ i ] ] && fields[ groups[ i ] ][ id ] !== undefined ) {
						return fields[ groups[ i ] ][ id ];
					}
				}
			}
		} catch ( e ) {}
		return '';
	}

	function money( minor, totals ) {
		var unit = totals.currency_minor_unit !== undefined ? totals.currency_minor_unit : 2;
		var n = parseInt( minor, 10 ) / Math.pow( 10, unit );
		var s = n.toLocaleString( 'pl-PL', { minimumFractionDigits: unit, maximumFractionDigits: unit } );
		return ( totals.currency_prefix || '' ) + s + ( totals.currency_suffix || ' zł' );
	}

	function Breakdown() {
		var fromStore = useSelect( function ( select ) {
			return fieldFromStore( select, FIELD );
		}, [] );
		var companyStore = useSelect( function ( select ) {
			return fieldFromStore( select, FIELD_COMPANY );
		}, [] );
		var totals = useSelect( function ( select ) {
			var cart = select( 'wc/store/cart' );
			return cart && cart.getCartTotals ? cart.getCartTotals() : null;
		}, [] );

		// Zapasowo czytamy też pole z DOM (gdyby store zwracał inną strukturę).
		var domState = useState( { nip: '', company: false } );
		var fromDom = domState[ 0 ];
		useEffect( function () {
			var t = setInterval( function () {
				var input = document.querySelector( 'input[id$="kc-nip"]' );
				var box = document.querySelector( 'input[id$="kc-is_company"]' );
				domState[ 1 ]( { nip: input ? input.value : '', company: !! ( box && box.checked ) } );
			}, 600 );
			return function () {
				clearInterval( t );
			};
		}, [] );

		var isCompany = !! ( companyStore || fromDom.company );
		var nip = normalize( fromStore || fromDom.nip );
		if ( ! totals || ! isCompany || nip.length === 0 ) {
			return null;
		}

		if ( ! validNip( nip ) ) {
			if ( nip.length < 10 ) {
				return null;
			}
			return el( 'div', { className: 'kcz-invoice' }, el( 'p', { className: 'kcz-invoice__hint' }, 'Sprawdź numer NIP – wygląda na nieprawidłowy.' ) );
		}

		var gross = parseInt( totals.total_price, 10 );
		var vat = parseInt( totals.total_tax, 10 ) || 0;
		var net = gross - vat;
		var rate = '';
		if ( totals.tax_lines && totals.tax_lines.length === 1 && totals.tax_lines[ 0 ].rate ) {
			rate = ' (' + totals.tax_lines[ 0 ].rate + ')';
		}

		function row( label, value, cls ) {
			return el( 'div', { className: 'kcz-invoice__row' + ( cls ? ' ' + cls : '' ) }, el( 'span', null, label ), el( 'span', null, value ) );
		}

		return el(
			'div',
			{ className: 'kcz-invoice', role: 'region', 'aria-label': 'Rozbicie kwot do faktury' },
			el( 'p', { className: 'kcz-invoice__title' }, 'Faktura na firmę – NIP ' + nip ),
			row( 'Razem netto', money( net, totals ) ),
			row( 'VAT' + rate, money( vat, totals ) ),
			row( 'Razem brutto', money( gross, totals ), 'kcz-invoice__row--gross' )
		);
	}

	/**
	 * Zabezpieczenie: gdy reguły warunkowe WooCommerce nie zadziałają, ukrywamy pola firmy
	 * dla klienta prywatnego (i pokazujemy po zaznaczeniu "Kupuję na firmę").
	 */
	function toggleCompanyFields() {
		var box = document.querySelector( 'input[id$="kc-is_company"]' );
		if ( ! box ) {
			return;
		}
		[ 'input[id$="kc-company_name"]', 'input[id$="kc-nip"]' ].forEach( function ( sel ) {
			var input = document.querySelector( sel );
			var wrap = input && input.closest( '.wc-block-components-text-input, .wc-block-components-address-form__field' );
			if ( wrap ) {
				wrap.style.display = box.checked ? '' : 'none';
			}
		} );
	}
	setInterval( toggleCompanyFields, 400 );

	wp.plugins.registerPlugin( 'kc-zamowienie-invoice', {
		scope: 'woocommerce-checkout',
		render: function () {
			return el( wc.blocksCheckout.ExperimentalOrderMeta, null, el( Breakdown ) );
		},
	} );
} )( window.wp, window.wc );
