/* global wc */
( function () {
	const { createElement: el, useState, useEffect } = wp.element;
	const { registerPaymentMethod } = wc.wcBlocksRegistry;
	const { getSetting } = wc.wcSettings;
	const { decodeEntities } = wp.htmlEntities;
	const { __ } = wp.i18n;

	const settings = getSetting( 'inspire_data', {} );
	const title =
		decodeEntities( settings.title || '' ) ||
		__( 'Credit Card (Inspire Commerce)', 'woocommerce-payment-gateway' );
	const icon = settings.icon || '';
	const cardTypes = settings.cardTypes || [];
	const storedCards = settings.storedCards || [];
	const firstYear = new Date().getUTCFullYear();

	/**
	 * Render a WooCommerce block text input with its floating label.
	 *
	 * @param {Object}  props       Input attributes, label text and width flag.
	 * @param {string}  props.label Field label.
	 * @param {boolean} props.small Half-width field.
	 * @return {Object} Text input element.
	 */
	const TextInput = ( { label, small, ...input } ) =>
		el(
			'div',
			{
				className:
					'wc-block-components-text-input is-active' +
					( small ? ' is-small' : '' ),
			},
			el( 'input', { type: 'text', ...input } ),
			el( 'label', { htmlFor: input.id }, label )
		);

	/**
	 * Render a WooCommerce block select with its label and chevron.
	 *
	 * @param {Object}  props          Select attributes, label text, options and width flag.
	 * @param {string}  props.label    Field label.
	 * @param {boolean} props.small    Half-width field.
	 * @param {Array}   props.children Option elements.
	 * @return {Object} Select element.
	 */
	const Select = ( { label, small, children, ...select } ) =>
		el(
			'div',
			{
				className:
					'wc-blocks-components-select' +
					( small ? ' is-small' : '' ),
			},
			el(
				'div',
				{ className: 'wc-blocks-components-select__container' },
				el(
					'label',
					{
						htmlFor: select.id,
						className: 'wc-blocks-components-select__label',
					},
					label
				),
				el(
					'select',
					{
						size: 1,
						className: 'wc-blocks-components-select__select',
						...select,
					},
					children
				),
				el(
					'svg',
					{
						viewBox: '0 0 24 24',
						width: 24,
						height: 24,
						className: 'wc-blocks-components-select__expand',
						'aria-hidden': true,
						focusable: false,
					},
					el( 'path', {
						d: 'M17.5 11.6L12 16l-5.5-4.4.9-1.2L12 14l4.5-3.6 1 1.2z',
					} )
				)
			)
		);

	/**
	 * Render a WooCommerce block radio control option.
	 *
	 * @param {Object} props      Radio attributes and label text.
	 * @param {string} props.text Option label.
	 * @return {Object} Radio option element.
	 */
	const Radio = ( { text, ...input } ) =>
		el(
			'label',
			{
				htmlFor: input.id,
				className:
					'wc-block-components-radio-control__option' +
					( input.checked
						? ' wc-block-components-radio-control__option-checked'
						: '' ),
			},
			el( 'input', {
				type: 'radio',
				className: 'wc-block-components-radio-control__input',
				...input,
			} ),
			el(
				'div',
				{
					className:
						'wc-block-components-radio-control__option-layout',
				},
				el(
					'div',
					{
						className:
							'wc-block-components-radio-control__label-group',
					},
					el(
						'span',
						{
							className:
								'wc-block-components-radio-control__label',
						},
						text
					)
				)
			)
		);

	/**
	 * Render the Inspire card form and hand its values to the checkout.
	 *
	 * @param {Object} props                   Checkout block props.
	 * @param {Object} props.eventRegistration Checkout event registration.
	 * @param {Object} props.emitResponse      Checkout response helpers.
	 * @return {Object} Card form element.
	 */
	const Content = ( { eventRegistration, emitResponse } ) => {
		const { onPaymentSetup } = eventRegistration;
		const success = emitResponse.responseTypes.SUCCESS;
		const [ useStored, setUseStored ] = useState( storedCards.length > 0 );
		const [ storedCard, setStoredCard ] = useState( '0' );
		const [ card, setCard ] = useState( {
			ccnum: '',
			cardtype: cardTypes[ 0 ] || '',
			expmonth: '',
			expyear: '',
			cvv: '',
		} );
		const [ saveInfo, setSaveInfo ] = useState( false );

		/**
		 * Build a change handler that stores one card field.
		 *
		 * @param {string} key Card field name.
		 * @return {Function} Change event handler.
		 */
		const onField = ( key ) => ( event ) => {
			const { value } = event.target;
			setCard( ( prev ) => ( { ...prev, [ key ]: value } ) );
		};

		useEffect(
			() =>
				onPaymentSetup( () => {
					const data = {
						'inspire-use-stored-payment-info': useStored
							? 'yes'
							: 'no',
					};

					if ( useStored ) {
						data[ 'inspire-payment-method' ] = storedCard;
					} else {
						Object.assign( data, {
							ccnum: card.ccnum,
							cardtype: card.cardtype,
							expmonth: card.expmonth,
							expyear: card.expyear,
						} );
						if ( settings.cvv ) {
							data.cvv = card.cvv;
						}
						if ( settings.saveInfo && saveInfo ) {
							data.saveinfo = 'on';
						}
					}

					return { type: success, meta: { paymentMethodData: data } };
				} ),
			[ onPaymentSetup, success, useStored, storedCard, card, saveInfo ]
		);

		const months = [ el( 'option', { key: '', value: '' } ) ];
		for ( let m = 1; m <= 12; m++ ) {
			const name = new Date( Date.UTC( 2000, m - 1, 1 ) ).toLocaleString(
				'en',
				{ month: 'long', timeZone: 'UTC' }
			);
			months.push( el( 'option', { key: m, value: String( m ) }, name ) );
		}

		const years = [ el( 'option', { key: '', value: '' } ) ];
		for ( let y = firstYear; y <= firstYear + 15; y++ ) {
			years.push(
				el( 'option', { key: y, value: String( y ) }, String( y ) )
			);
		}

		return el(
			'div',
			{
				id: 'wc-inspire-cc-form',
				className: 'wc-credit-card-form wc-payment-form',
			},
			settings.description
				? el( 'div', null, decodeEntities( settings.description ) )
				: null,
			storedCards.length > 0 &&
				el(
					'div',
					{ className: 'wc-block-components-radio-control' },
					el( Radio, {
						name: 'inspire-use-stored-payment-info',
						id: 'inspire-use-stored-payment-info-yes',
						value: 'yes',
						checked: useStored,
						onChange: () => setUseStored( true ),
						text: __(
							'Use a stored credit card',
							'woocommerce-payment-gateway'
						),
					} ),
					el(
						'div',
						{
							id: 'inspire-stored-info',
							className:
								'wc-block-components-radio-control wc-block-components-radio-control-accordion-content',
							style: { display: useStored ? 'block' : 'none' },
						},
						storedCards.map( ( stored ) =>
							el( Radio, {
								key: stored.id,
								name: 'inspire-payment-method',
								id: 'inspire-payment-method-' + stored.id,
								value: String( stored.id ),
								checked: storedCard === String( stored.id ),
								onChange: () =>
									setStoredCard( String( stored.id ) ),
								text: stored.label,
							} )
						)
					),
					el( Radio, {
						name: 'inspire-use-stored-payment-info',
						id: 'inspire-use-stored-payment-info-no',
						value: 'no',
						checked: ! useStored,
						onChange: () => setUseStored( false ),
						text: __(
							'Use a new payment method',
							'woocommerce-payment-gateway'
						),
					} )
				),
			el(
				'div',
				{
					id: 'inspire-new-info',
					style: useStored ? { display: 'none' } : undefined,
				},
				el( TextInput, {
					id: 'ccnum',
					name: 'ccnum',
					label: __(
						'Credit Card number',
						'woocommerce-payment-gateway'
					),
					maxLength: 16,
					inputMode: 'numeric',
					autoComplete: 'cc-number',
					placeholder: '•••• •••• •••• ••••',
					value: card.ccnum,
					onChange: onField( 'ccnum' ),
				} ),
				el(
					Select,
					{
						id: 'cardtype',
						name: 'cardtype',
						label: __( 'Card type', 'woocommerce-payment-gateway' ),
						value: card.cardtype,
						onChange: onField( 'cardtype' ),
					},
					cardTypes.map( ( type ) =>
						el( 'option', { key: type, value: type }, type )
					)
				),
				el(
					Select,
					{
						id: 'expmonth',
						name: 'expmonth',
						label: __(
							'Expiry month',
							'woocommerce-payment-gateway'
						),
						small: true,
						autoComplete: 'cc-exp-month',
						value: card.expmonth,
						onChange: onField( 'expmonth' ),
					},
					months
				),
				el(
					Select,
					{
						id: 'expyear',
						name: 'expyear',
						label: __(
							'Expiry year',
							'woocommerce-payment-gateway'
						),
						small: true,
						autoComplete: 'cc-exp-year',
						value: card.expyear,
						onChange: onField( 'expyear' ),
					},
					years
				),
				settings.cvv &&
					el( TextInput, {
						id: 'cvv',
						name: 'cvv',
						label: __(
							'Card security code',
							'woocommerce-payment-gateway'
						),
						maxLength: 4,
						inputMode: 'numeric',
						autoComplete: 'cc-csc',
						placeholder: __( 'CVC', 'woocommerce-payment-gateway' ),
						value: card.cvv,
						onChange: onField( 'cvv' ),
					} ),
				settings.saveInfo &&
					el(
						'div',
						{ className: 'wc-block-components-checkbox' },
						el(
							'label',
							{ htmlFor: 'saveinfo' },
							el( 'input', {
								type: 'checkbox',
								className:
									'wc-block-components-checkbox__input',
								id: 'saveinfo',
								name: 'saveinfo',
								checked: saveInfo,
								onChange: ( event ) =>
									setSaveInfo( event.target.checked ),
							} ),
							el(
								'svg',
								{
									className:
										'wc-block-components-checkbox__mark',
									'aria-hidden': true,
									viewBox: '0 0 24 20',
								},
								el( 'path', {
									d: 'M9 16.2L4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2z',
								} )
							),
							el(
								'span',
								{
									className:
										'wc-block-components-checkbox__label',
								},
								__(
									'Save this billing method?',
									'woocommerce-payment-gateway'
								)
							)
						)
					)
			)
		);
	};

	registerPaymentMethod( {
		name: 'inspire',
		label: el(
			'span',
			{ className: 'inspire-label' },
			title,
			icon
				? el( 'img', {
						src: icon,
						alt: title,
						className: 'inspire-icon',
					} )
				: null
		),
		ariaLabel: title,
		content: el( Content ),
		edit: el( Content ),
		canMakePayment: () => true,
		supports: { features: settings.supports || [] },
	} );
} )();
