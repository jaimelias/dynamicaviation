jQuery(() => {
	validate_instant_quote();
	const form = jQuery('#aircraft_booking_request');
	form.on('input.aviationErrors change.aviationErrors', '[name][data-error]', event => {
		const field = event.currentTarget;
		if (field.name === 'phone') field.value = field.value.replace(/[\s().-]/g, '');
		if (field.name === 'country_calling_code' && !isValidValue({name: field.name, value: field.value, thisForm: form})) return;
		jQuery(field).removeClass('invalid_field');
		syncAviationEstimateErrors(form);
	});
	form.on('submit.aviationEstimate', event => {
		event.preventDefault();
		validateAviationEstimateRequest();
	});
});

const syncAviationEstimateErrors = form => {
	form.find('[name][data-error]').each((_, field) => {
		const error = document.getElementById(field.dataset.error);
		if (!error) return;

		const invalid = field.classList.contains('invalid_field');
		const descriptions = (field.getAttribute('aria-describedby') || '')
			.split(/\s+/).filter(id => id && id !== error.id);
		if (invalid) descriptions.push(error.id);
		field.setAttribute('aria-invalid', String(invalid));
		if (descriptions.length) field.setAttribute('aria-describedby', descriptions.join(' '));
		else field.removeAttribute('aria-describedby');
		error.hidden = !invalid;
	});
};

const validateAviationEstimateRequest = async () => {
	const thisForm = jQuery('#aircraft_booking_request');

	if (thisForm.length === 0 || thisForm.data('submitting')) {
		return false;
	}

	const invalids = new Set();
	const lastInvalidByName = new Map();
	const isOneWay = Number.parseInt(thisForm.find('[name="aircraft_flight"]').val(), 10) === 0;
	const returnFields = ['end_date', 'end_time', 'end_itinerary'];
	const generatedFields = ['cf-turnstile-response', 'tx_id', 'lang'];
	const formFields = formToArray(thisForm).filter(({name}) => name && !generatedFields.includes(name));

	formFields.forEach(({name, value}) => {
		const optional = isOneWay && returnFields.includes(name);
		const limit = thisForm.find(`input[name="${name}"]`)[0]?.maxLength;
		const invalid = !optional && (!value || value === '--'
			|| (limit > 0 && value.length > limit)
			|| (name === 'phone' && thisForm.find('#aviation-phone').is(':invalid'))
			|| !isValidValue({name, value, thisForm}));

		// Any invalid value blocks submission. The last value controls the group's styling.
		if (invalid) invalids.add(name);
		lastInvalidByName.set(name, invalid);
	});

	// A quote still requires a calling code if the field was omitted from serialization.
	if (!lastInvalidByName.has('country_calling_code')) {
		thisForm.find('[name="country_calling_code"]').addClass('invalid_field');
		invalids.add('country_calling_code');
	}

	thisForm.find('[name]').each((_, field) => {
		const {name} = field;
		if (!lastInvalidByName.has(name)) return;

		const input = jQuery(field).removeClass('invalid_field');
		if (lastInvalidByName.get(name)) {
			input.addClass('invalid_field');
		} else if (invalids.has(name) && !field.hasAttribute('class')) {
			// Clearing an earlier invalid value for the same name used to leave class="".
			field.setAttribute('class', '');
		}
	});

	syncAviationEstimateErrors(thisForm);
	if (invalids.size > 0) {
		if (invalids.has('country_calling_code')) countryDropdown();
		thisForm.find('.invalid_field:visible').first().trigger('focus');
		return false;
	}

	if (!hasTurnstileWidgets()) {
		dyAlert(
			dyAviationEstimateArgs.turnstileUnavailable,
			dyAviationEstimateArgs.alertButton
		);
		return false;
	}

	thisForm.data('submitting', true);
	thisForm.attr('aria-busy', 'true');
	jQuery('#aviation-submit-status').text(thisForm.attr('data-pending-message'));
	handleSubmitButton(thisForm);

	try {
		// Use one snapshot for signing and submission, even if fields change while waiting.
		const values = Object.fromEntries(formFields.map(({name, value}) => [name, value]));
		const {turnstileWidget1, turnstileWidget2} = window.dyTurnstileWidgets;
		const {wpJsonUrl, txSignSlug} = dyCoreArgs;
		const signUrl = new URL(`${wpJsonUrl}/${txSignSlug}/${values.dy_id}`);

		const tx_id = await signDyTransaction({
			signUrl,
			signRequest: {
				dy_request: 'estimate_request',
				email: values.email,
				action: 'sign-transaction'
			},
			widgetId: turnstileWidget1
		});
		const token = await executeTurnstileWithRetry(turnstileWidget2);

		// Keep the base action unchanged so a failed attempt can be retried.
		const action = new URL(atob(thisForm.attr('data-action')), window.location.origin);
		action.pathname = `${action.pathname.replace(/\/$/, '')}/${tx_id}`;

		formFields.push(
			{name: 'lang', value: dyCoreArgs.lang},
			{name: 'cf-turnstile-response', value: token}
		);

		formFields.forEach(({name, value}) => {
			// The picker caches the prefix and ISO together, even if the choice changes while signing.
			if (name === 'country_calling_code') return;
			if (storeFieldNames.includes(name)) dyFormSession.set(name, value);
		});

		if (typeof fbq !== 'undefined') {
			fbq('track', 'Lead');
		}

		const amount = Number.parseFloat(values.charter_price);
		if (typeof gtag !== 'undefined' && amount) {
			gtag('event', 'generate_lead', {value: amount, currency: 'USD'});
		}

		formSubmit({
			method: String(thisForm.attr('data-method')).toLowerCase(),
			action: action.href,
			formFields
		});
		return true;
	} catch (error) {
		console.error('Aviation estimate submission failed:', error);
		thisForm.data('submitting', false);
		thisForm.attr('aria-busy', 'false');
		jQuery('#aviation-submit-status').text('');
		thisForm.find('button').prop('disabled', false);
		dyAlert(
			dyAviationEstimateArgs.submitError,
			dyAviationEstimateArgs.alertButton
		);
		return false;
	}
};

const formArrayToParams = () => {

	const form = jQuery('#aircraft_booking_request');
	const inputs = formToArray(form);
	const params = {};

	inputs.forEach(o => {
		const {name, value} = o;

		params[name] = value;
	});

	return params;

};

const getCheckoutEventArgs2 = formParams => {

	const {charter_price, title, aircraft_flight, aircraft_origin, aircraft_destination} = formParams;
	const amount = parseFloat(charter_price);	
	const legs = parseFloat(aircraft_flight) + 1;

	return {
		value: amount,
		currency: 'USD',
		items: [{
			item_name: title,
			affiliation: 'Dynamic Aviation',
			price: (amount / legs),
			quantity: legs,
			item_category: `Charter Flights`,
			item_variant: `${aircraft_origin}_${aircraft_destination}`
		}]
	};
};

const validate_instant_quote = () =>
{
	let selectedAircraftButton = null;
	jQuery('button[data-aircraft]').click(function(){
		selectedAircraftButton = this;

		const aircraft_fields = jQuery('#aircraft_booking_request').find('#aircraft_fields');
		let inputs = jQuery(this).attr('data-aircraft');

		inputs = JSON.parse(inputs);
		jQuery('#aircraft_booking_request').find('[name="dy_id"]').val(inputs.aircraft_id);

		jQuery(aircraft_fields).text('');
		
		for(let k in inputs)
		{
			jQuery(aircraft_fields).append(jQuery('<input>').attr({'type': 'text', 'name': k, 'value': inputs[k]}));
		}

		const formParams = formArrayToParams();
		const {charter_price} = formParams;
		const amount = parseFloat(charter_price);

		if(typeof gtag !== 'undefined' && amount)
		{
			let addToCartArgs = getCheckoutEventArgs2(formParams);
			//send to call
			gtag('event', 'add_to_cart', addToCartArgs);
		}

		if(typeof fbq !== 'undefined')
		{
			fbq('track', 'AddToCart');
		}
		
		jQuery('#aircraft_booking_container').removeClass('hidden');
		jQuery('.instant_quote_table').addClass('hidden');			
		jQuery('#aircraft_booking_request').find('input[name="first_name"]').focus();
	});
	
	jQuery('#aircraft_booking_container').find('.close').click(function(){
		if (jQuery('#aircraft_booking_request').data('submitting')) {
			return;
		}
		jQuery('#aircraft_booking_container').addClass('hidden');
		jQuery('.instant_quote_table').removeClass('hidden');
		if (selectedAircraftButton?.isConnected) selectedAircraftButton.focus();
	});	
}
