/* global jQuery */
jQuery( document ).ready( function ( $ ) {
	$( "button[id^='edit-button-'], button[id^='cancel-button-']" ).click(
		function () {
			const methodNumber = $( this )
				.attr( 'id' )
				.charAt( $( this ).attr( 'id' ).length - 1 );

			// Toggle input fields
			$( "[id='cc-number-" + methodNumber + "']" ).toggle();
			$( "[id='edit-cc-number-" + methodNumber + "']" ).toggle();
			$( "[id='cc-exp-" + methodNumber + "']" ).toggle();
			$( "[id='edit-cc-exp-" + methodNumber + "']" ).toggle();
			$( "[id='cvv-label-" + methodNumber + "']" ).toggle();
			$( "[id='edit-cvv-" + methodNumber + "']" ).toggle();

			// Toggle buttons
			$( "button[id='edit-button-" + methodNumber + "']" ).toggle();
			$( "button[id='cancel-button-" + methodNumber + "']" ).toggle();
			$( "input[id='save-button-" + methodNumber + "']" ).toggle();
			$(
				"button[id='unlock-delete-button-" + methodNumber + "']"
			).toggle();
		}
	);

	$(
		"button[id^='unlock-delete-button-'], button[id^='cancel-delete-button-']"
	).click( function () {
		const methodNumber = $( this )
			.attr( 'id' )
			.charAt( $( this ).attr( 'id' ).length - 1 );

		// Toggle confirmation message
		$( "[id='delete-confirm-msg-" + methodNumber + "']" ).toggle();

		// Toggle buttons
		$( "button[id='unlock-delete-button-" + methodNumber + "']" ).toggle();
		$( "button[id='edit-button-" + methodNumber + "']" ).toggle();
		$( "input[id='delete-button-" + methodNumber + "']" ).toggle();
		$( "button[id='cancel-delete-button-" + methodNumber + "']" ).toggle();
	} );
} );
