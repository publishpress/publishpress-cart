(function($) {
    'use strict';

    // Extension points for code that shows the checkout in another context, such as
    // a frame on another website. Define either function before this script runs to
    // replace it.
    //
    // ppcartNavigate(url): the one entry point for checkout navigations.
    if (typeof window.ppcartNavigate !== 'function') {
        window.ppcartNavigate = function(url) {
            window.location.href = url;
        };
    }

    // ppcartReturnUrl(): the address a payment page sends the buyer back to.
    if (typeof window.ppcartReturnUrl !== 'function') {
        window.ppcartReturnUrl = function() {
            return window.location.href;
        };
    }

    /**
     * All of the code for your public-facing JavaScript source
     * should reside in this file.
     *
     * Note: It has been assumed you will write jQuery code here, so the
     * $ function reference has been prepared for usage within the scope
     * of this function.
     *
     * This enables you to define handlers, for when the DOM is ready:
     *
     * $(function() {
     *
     * });
     *
     * When the window is loaded:
     *
     * $( window ).load(function() {
     *
     * });
     *
     * ...and/or other possibilities.
     *
     * Ideally, it is not considered best practise to attach more than a
     * single DOM-ready or window-load handler for a particular page.
     * Although scripts in the WordPress core, Plugins and Themes may be
     * practising this, we should strive to set a better example in our own work.
     */
    /**
     * Announce a status message to screen readers without moving focus.
     *
     * Uses wp.a11y.speak() when the page already loads it; otherwise a shared,
     * visually hidden polite live region.
     */
    function ppcart_announce(message) {
        var text = $.trim(String(message || ''));
        var region;

        if (!text) {
            return;
        }

        if (window.wp && window.wp.a11y && 'function' === typeof window.wp.a11y.speak) {
            window.wp.a11y.speak(text, 'polite');
            return;
        }

        region = document.getElementById('ppcart-a11y-status');

        if (!region) {
            region = document.createElement('div');
            region.id = 'ppcart-a11y-status';
            region.setAttribute('role', 'status');
            region.setAttribute('aria-live', 'polite');
            region.setAttribute('aria-atomic', 'true');
            region.style.cssText = 'position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;';
            document.body.appendChild(region);
        }

        // Clear first so repeating the same message is announced again.
        region.textContent = '';
        window.setTimeout(function() {
            region.textContent = text;
        }, 100);
    }

    /**
     * Show an error message inline after a control, in a live region, instead
     * of a browser alert. Reuses the notice on repeat failures.
     */
    function ppcart_show_inline_notice($anchor, message) {
        var text = $.trim(String(message || ''));
        var $notice;

        if (!text || !$anchor || !$anchor.length) {
            return;
        }

        $notice = $anchor.next('.ppcart-inline-notice');

        if (!$notice.length) {
            $notice = $('<div class="error ppcart-inline-notice" role="alert"></div>');
            $anchor.after($notice);
        }

        $notice.text(text);
    }

    var regExPhone = /^\(?([0-9]{3})\)?[-. ]?([0-9]{3})[-. ]?([0-9]{4})$/,
        regExEmail = /^([a-zA-Z0-9_.+-])+\@(([a-zA-Z0-9-])+\.)+([a-zA-Z0-9]{2,4})+$/;

    function ppcart_parse_json_response(response) {
        var parsed = response;

        if (response && typeof response === 'object') {
            parsed = response;
        } else if (typeof response === 'string') {
            try {
                parsed = JSON.parse(response);
            } catch (e) {
                return { error: response };
            }
        } else {
            return {};
        }

        if (parsed && parsed.success === false && parsed.data && parsed.data.error) {
            return {
                error: parsed.data.error,
                fields: parsed.data.fields,
                code: parsed.data.code,
            };
        }

        return parsed;
    }

    $('.ppcart-open-modal').click(function (e) {
        e.preventDefault();
        var modal = $(this).data('item-id');
        $('#' + modal).addClass('opened');
    });

    $('.closemodal').click(function (e) {
        e.preventDefault();
        var el = $(this).closest('.opened');
        el.removeClass('opened');
    });

    function isValidPhonenumber(value) {
        return (/^\d{7,}$/).test(value.replace(/[\s()+\-\.]|ext/gi, ''));
    }

    var passwordRules = {
        length: function (value) {
            return value.length >= 8;
        },
        lowercase: function (value) {
            return /[a-z]/.test(value);
        },
        number: function (value) {
            return /[0-9]/.test(value);
        }
    };

    function isValidPassword(value) {
        for (var rule in passwordRules) {
            if (!passwordRules[rule](value)) {
                return false;
            }
        }
        return true;
    }

    // Fill the strength bar and name the missing requirements; mark the field valid when none is missing.
    function updatePasswordRules($field) {
        var value = $field.val();
        var strings = ppcart_translate_frontend;
        var missing = [];
        var total = 0;

        for (var rule in passwordRules) {
            total++;
            if (!passwordRules[rule](value)) {
                missing.push(strings['password_rule_' + rule]);
            }
        }

        var valid = !missing.length;
        var text = strings.password_strong;
        if (!value.length) {
            text = strings.password_rules_hint;
        } else if (!valid) {
            text = strings.password_still_needed.replace('%s', missing.join(', '));
        }

        var $rules = $field.closest('.ppcart-form-group').find('.ppcart-password-rules');
        $rules.removeClass('is-invalid').toggleClass('is-strong', valid).attr('data-ppcart-password-level', total - missing.length);
        $rules.find('.ppcart-password-rules-text').text(text);
        $field.toggleClass('valid', valid);

        return valid;
    }

    // The strength text already names the missing requirements, so it turns red in place of a second message.
    function showPasswordError($field) {
        var $group = $field.addClass('invalid').closest('.ppcart-form-group');
        var $rules = $group.find('.ppcart-password-rules');

        if ($rules.length) {
            $rules.addClass('is-invalid');
        } else {
            $group.append($('<div class="error"></div>').text(ppcart_translate_frontend.invalid_pass));
        }
    }

    $(document).ready(function() {

        var originalText;
        var stripeCardComplete = {};
        var checkoutIntentState = {};
        // Payment Element mode keeps a mounted Elements group and its bound intent per form.
        var paymentElement = {};
        var paymentElements = {};

        function getFormWrapperFromElement(element) {
            return '#' + $(element).closest('form').parent().attr('id');
        }

        function getCheckoutIntentState(formId) {
            formId = formId.replace('#', '');

            if ('undefined' === typeof checkoutIntentState[formId]) {
                checkoutIntentState[formId] = {
                    intent: null,
                    fingerprint: '',
                    pending: null,
                    pendingRequest: null,
                    pendingFingerprint: '',
                    preloadTimer: null
                };
            }

            return checkoutIntentState[formId];
        }

        function abortPendingPaymentIntent(formId) {
            var state = getCheckoutIntentState(formId);

            if (state.pendingRequest && state.pendingRequest.readyState !== 4) {
                state.pendingRequest.abort();
            }

            state.pending = null;
            state.pendingRequest = null;
            state.pendingFingerprint = '';
        }

        function clearPreparedPaymentIntent(formId) {
            var state = getCheckoutIntentState(formId);

            state.intent = null;
            state.fingerprint = '';
            abortPendingPaymentIntent(formId);
        }

        function buildPaymentIntentFingerprint(form, ignoredFields) {
            var values = [];
            ignoredFields = ignoredFields || [];

            $.each($('#ppcart-payment-form', form).serializeArray(), function(_, kv) {
                if (kv.name == 'action' || ignoredFields.indexOf(kv.name) !== -1) {
                    return;
                }

                values.push(kv.name + '=' + kv.value);
            });

            return values.sort().join('&');
        }

        function isSubscriptionCheckout(form) {
            return $('.ob-sub:checked', form).length || ($('input[name="ppcart_product_option"]:checked', form).data('installments') && !$('.ob-replace:checked', form).length);
        }


        function ppcartAppendCheckoutCompletionFields(form, orderId, accessToken) {
            if (!form || !orderId) {
                return;
            }

            var hiddenInput = document.createElement('input');
            hiddenInput.setAttribute('type', 'hidden');
            hiddenInput.setAttribute('name', 'ppcart_order_id');
            hiddenInput.setAttribute('value', orderId);
            form.appendChild(hiddenInput);

            if (accessToken) {
                var accessInput = document.createElement('input');
                accessInput.setAttribute('type', 'hidden');
                accessInput.setAttribute('name', 'ppcart-access');
                accessInput.setAttribute('value', accessToken);
                form.appendChild(accessInput);
            }
        }

        function getCheckoutAmount(form) {
            // A coupon can set the total to 0; only an empty total falls back to the plan price.
            var amount = parseFloat($('[name="ppcart_amount"]', form).val());

            if (isNaN(amount)) {
                amount = parseFloat($('input[name="ppcart_product_option"]:checked', form).data('price'));
            }

            return isNaN(amount) ? 0 : amount;
        }

        function stripeExperience(form) {
            var wrapper = typeof form === 'string'
                ? $(form.charAt(0) === '#' ? form : '#' + form)
                : $(form);
            var experience = wrapper.closest('.ppcart-form-wrap').attr('data-stripe-experience');

            if (experience === 'element' || experience === 'classic' || experience === 'hosted') {
                return experience;
            }

            return ppcart.is_hosted_checkout ? 'hosted' : (ppcart.is_payment_element ? 'element' : 'classic');
        }

        function isPreloadEligible(form, formId) {
            var method = $('[name="pay-method"]:checked', form).val();
            var amount = getCheckoutAmount(form);

            // Hosted Checkout redirects to Stripe; no local PaymentIntent to preload.
            if (stripeExperience(form) === 'hosted') {
                return false;
            }

            // Payment Element mounts its own intent; the card preload path is unused here.
            if (stripeExperience(form) === 'element') {
                return false;
            }

            if (method && method != 'stripe') {
                return false;
            }

            if (!hasVisibleStripeCard(form) || !stripeCardComplete[formId]) {
                return false;
            }

            if (isSubscriptionCheckout(form) || isNaN(amount) || amount <= 0) {
                return false;
            }

            if (hasIncompleteRequiredField(form)) {
                return false;
            }

            return true;
        }

        function storePaymentIntentState(formId, response, fingerprint) {
            var state = getCheckoutIntentState(formId);

            state.intent = {
                'clientSecret': response.clientSecret,
                'intent_id': response.intent_id,
                'checkout_ref': response.checkout_ref,
                'amount': response.amount,
                'prod_id': response.prod_id,
                'ppcart_temp_order_id': response.ppcart_temp_order_id,
                'ppcart_temp_order_token': response.ppcart_temp_order_token,
                'formAction': response.formAction,
                'directConfirmation': response.directConfirmation,
                'ppcart_access': response.ppcart_access,
                'preloadedIntent': response.preloadedIntent
            };
            state.fingerprint = fingerprint;

            clientSecret = response.clientSecret;
            intent_id = response.intent_id;
            checkout_ref = response.checkout_ref;
            amount = response.amount;
            ppcart_temp_order_id = response.ppcart_temp_order_id;
            ppcart_temp_order_token = response.ppcart_temp_order_token;
            prod_id = response.prod_id;
            formAction = response.formAction;
            directConfirmation = response.directConfirmation;

            return state.intent;
        }

        function getPreparedPaymentIntent(formId, fingerprint) {
            var state = getCheckoutIntentState(formId);

            if (state.intent && state.fingerprint === fingerprint) {
                return state.intent;
            }

            return false;
        }

        async function preloadPaymentIntent(form) {
            form = form.charAt(0) === '#' ? form : '#' + form;

            var formId = form.replace('#', '');
            var state = getCheckoutIntentState(formId);

            if (!isPreloadEligible(form, formId)) {
                clearPreparedPaymentIntent(formId);
                return false;
            }

            var errors = await ppcart_validate(formId, false);
            if (errors) {
                clearPreparedPaymentIntent(formId);
                return false;
            }

            var fingerprint = buildPaymentIntentFingerprint(form);
            if (state.intent && state.fingerprint === fingerprint) {
                return state.intent;
            }

            if (state.pending && state.pendingFingerprint === fingerprint) {
                return state.pending;
            }

            if (state.pending) {
                abortPendingPaymentIntent(formId);
            }

            var paramObj = $('#ppcart-payment-form', form).serializeArray();
            paramObj.push(
                { name: "action", value: "ppcart_create_payment_intent" },
                { name: "ppcart_preload_intent", value: "1" }
            );

            var request = $.post(ppcart.ajax, paramObj);
            state.pendingFingerprint = fingerprint;
            state.pendingRequest = request;
            state.pending = request.then(function(res) {
                var response = ppcart_parse_json_response(res);

                if ('undefined' !== typeof response.error || 'undefined' !== typeof response.redirect || 'undefined' === typeof response.clientSecret) {
                    return false;
                }

                if (buildPaymentIntentFingerprint(form) !== fingerprint || !isPreloadEligible(form, formId)) {
                    return false;
                }

                return storePaymentIntentState(formId, response, fingerprint);
            }, function() {
                return false;
            });

            state.pending.always(function() {
                if (state.pendingFingerprint === fingerprint) {
                    state.pending = null;
                    state.pendingRequest = null;
                    state.pendingFingerprint = '';
                }
            });

            return state.pending;
        }

        function schedulePaymentIntentPreload(form) {
            form = form.charAt(0) === '#' ? form : '#' + form;

            var formId = form.replace('#', '');
            var state = getCheckoutIntentState(formId);

            clearTimeout(state.preloadTimer);
            state.preloadTimer = setTimeout(function() {
                preloadPaymentIntent(form);
            }, 700);
        }

        function hasVisibleStripeCard(form) {
            var method = $('[name="pay-method"]:checked', form).val();

            if (method && method !== 'stripe') {
                return false;
            }

            return $('.ppcart-stripe #card-element', form).length > 0 && $('.ppcart-stripe', form).is(':visible');
        }

        function hasIncompleteRequiredField(form) {
            var incomplete = false;
            var fields = $(form + ' input.required:visible, ' + form + ' select.required:visible, ' + form + ' select.required.selectized');

            fields.each(function() {
                var $field = $(this);
                var type = $field.attr('type');
                var name = $field.attr('name');

                if (type === 'checkbox') {
                    if (name && name.endsWith('[]')) {
                        if ($(form + ' input[name="' + name + '"]:checked').length < 1) {
                            incomplete = true;
                        }
                    } else if (!$field.is(':checked')) {
                        incomplete = true;
                    }
                } else if (type === 'radio') {
                    if (name && $(form + ' input[name="' + name + '"]:checked').length < 1) {
                        incomplete = true;
                    }
                } else if (!$field.val()) {
                    incomplete = true;
                }
            });

            if ($(form + ' input.invalid:visible, ' + form + ' select.invalid:visible, ' + form + ' .selectize-input.invalid:visible').length > 0) {
                incomplete = true;
            }

            return incomplete;
        }

        function updateSubmitButtonState(form) {
            form = form.charAt(0) === '#' ? form : '#' + form;

            var $button = $('#ppcart_card_button', form);
            if (!$button.length || $button.hasClass('running') || !$button.is(':visible')) {
                return;
            }

            var formId = form.replace('#', '');
            var isReady = !hasIncompleteRequiredField(form);

            if (isReady && hasVisibleStripeCard(form)) {
                isReady = !!stripeCardComplete[formId];
            }

            $button.prop('disabled', !isReady);
        }

        function togglePayMethods(form) {
            var method = $('[name="pay-method"]:checked', form).val();

            if (method !== 'stripe') {
                $('.ppcart-stripe', form).fadeOut();
                $('#paypal-button-container', form).fadeIn();
            } else {
                $('.ppcart-stripe', form).fadeIn();
                $('#paypal-button-container', form).fadeOut();
            }
        }

        $(document).on('change', 'input[name="pay-method"]', function() {
            var form = '#' + $(this).closest('form').parent().attr('id');
            togglePayMethods(form);
            clearPreparedPaymentIntent(form);
            updateSubmitButtonState(form);
            schedulePaymentIntentPreload(form);
            // Payment Element: a stripe method needs a mounted element; mount it if switched to stripe.
            if (stripeExperience(form) === 'element' && $('[name="pay-method"]:checked', form).val() === 'stripe') {
                schedulePaymentElementRefresh(form);
            }
        });

        $(document).on('input change blur', '#ppcart-payment-form input, #ppcart-payment-form select, #ppcart-payment-form textarea', function() {
            var form = getFormWrapperFromElement(this);
            var state = getCheckoutIntentState(form);
            var fingerprint = buildPaymentIntentFingerprint(form);

            updateSubmitButtonState(form);

            // A blur or an event that changes no value keeps the prepared intent. Each new
            // intent creates a pending order, so only a changed form may ask for one.
            if ((state.intent && state.fingerprint === fingerprint) || (state.pending && state.pendingFingerprint === fingerprint)) {
                return;
            }

            clearPreparedPaymentIntent(form);
            schedulePaymentIntentPreload(form);
        });

        $(document).on('change', 'input[name=ppcart_product_option]', function() {
            var form = '#' + $(this).closest('form').parent().attr('id');
            update_pwyw(form);
            // Refresh the order summary and total for the newly selected plan.
            update_form(form);
            // Plan switch can change intent type/amount; refresh the element.
            if (stripeExperience(form) === 'element') {
                schedulePaymentElementRefresh(form);
            }
        });

        function update_pwyw(form) {
            var $selected = $('input[name=ppcart_product_option]:checked', form);
            var dataPrice = $selected.attr('data-price');
            var id = $selected.attr('id');
            var value = $selected.val();

            $('.pwyw-input', form).fadeOut();

            if ($('#' + id, form).siblings('.item-name').find('.pwyw-suggested').length) {
                $('#' + id, form).data('price', dataPrice);
                $('#pwyw-amount-input-' + value, form).val(dataPrice);
                $('#pwyw-input-block-' + value, form).fadeIn().focus();
            } else {
                $('#pwyw-input-block-' + value, form).fadeOut();
            }
        }

        var update_form = async function(wrap_id){

            wrap_id = wrap_id.replace('#', '');

            $(".ppcart-stripe-express",'#'+wrap_id).hide();

            var $item = $('input[name=ppcart_product_option]:checked', '#'+wrap_id);
            if(!$item.closest('.item').hasClass('ppcart-selected')) {
                $('input[name=ppcart_product_option]', '#'+wrap_id).each(function(){
                    $(this).closest('.item').removeClass('ppcart-selected');
                });
                $item.closest('.item').addClass('ppcart-selected');
            }

            let form = document.getElementById(wrap_id);
            form = form.getElementsByTagName('form')[0];

            var paramObj = new FormData(form);
            paramObj.set("action", "ppcart_update_cart_amount");

            if (typeof ppcart_tax_settings !== 'undefined' && $('select[name="country"]', '#'+wrap_id).val() != '') {
                //$('#ppcart_card_button').addClass('running').attr("disabled", true);
                var tax_obj = {},
                    tax_rate_data = {};
                tax_obj.country = $('select[name="country"]', '#'+wrap_id).val() ? $('select[name="country"]', '#'+wrap_id).val() : "";
                tax_obj.city = $('input[name="city"]', '#'+wrap_id).val() ? $('input[name="city"]', '#'+wrap_id).val() : "";
                tax_obj.state = $('select[name="state"]', '#'+wrap_id).val() ? $('select[name="state"]', '#'+wrap_id).val() : "";
                tax_obj.zip = $('input[name="zip"]', '#'+wrap_id).val() ? $('input[name="zip"]', '#'+wrap_id).val() : "";
                tax_obj.vat_number = $('input[name="vat-number"]', '#'+wrap_id).val() ? $('input[name="vat-number"]', '#'+wrap_id).val() : "";
                tax_obj.nonce = ppcart_tax_settings.nonce;
                tax_obj.action = 'get_match_tax_rate';
                $.ajax({
                    type: "post",
                    dataType: "json",
                    url: ppcart.ajax,
                    data: tax_obj,
                    success: function(response) {
                        tax_rate_data = response.rates;
                        $('.vat_container', '#'+wrap_id).hide();
                        let vat_error = "Invalid VAT Number";
                        $('#vat_number', '#'+wrap_id).removeClass('valid invalid').removeAttr('aria-invalid');
                        $('#vat_number', '#'+wrap_id).parent().find('.error').remove();
                        if (!response.is_valid_vat) {
                            $('#vat_number', '#'+wrap_id).addClass('invalid').attr('aria-invalid', 'true');
                            if (response.vat_error != "") {
                                vat_error = response.vat_error;
                            }
                            if ($('#vat_number', '#'+wrap_id).parent().find('.error').length == 0) {
                                $('#vat_number', '#'+wrap_id).parent().append($('<div class="error"></div>').text(vat_error))
                            } else {
                                $('#vat_number', '#'+wrap_id).parent().find('.error').text(vat_error);
                            }
                            // Only speak errors for a number the customer actually entered.
                            if (tax_obj.vat_number != '') {
                                ppcart_announce(vat_error);
                            }
                        } else if(tax_obj.vat_number != '') {
                            $('#vat_number', '#'+wrap_id).addClass('valid');
                        }
                        if (response.is_vat) {
                            $('.vat_container', '#'+wrap_id).show();
                        }

                    }
                });
            }

            try {
				const response = await fetch(ppcart.ajax, {
					method: 'POST',
					body:paramObj
				});
				if (response.ok) {
					const resp = await response.json();
					if (resp.order_summary_items) {

                        var container = $('#'+wrap_id).closest("#ppcart-form-container").find('.summary-items'),
                            totalContainer = $('#'+wrap_id).closest("#ppcart-form-container").find('.total');

                        var previousTotalText = $.trim(totalContainer.text());

                        container.empty();
                        totalContainer.empty();

                        $('input[name="ppcart_amount"]', '#'+wrap_id ).val(resp.total);

                        if (resp.total == 0 && typeof resp.sub_summary == 'undefined') {
                            $('.pay-info', '#'+wrap_id).hide();
                        } else {
                            $('.pay-info', '#'+wrap_id).show();
                        }

                        if(resp.total != 0){
                            $(".ppcart-stripe-express",'#'+wrap_id).show();
                        }

						if(resp.order_summary_items.length === 0) {
                            $('.ppcart-stripe-express', '#'+wrap_id).hide();
                            $('#ppcart_card_button', '#'+wrap_id).hide();
                            container.append(
                                $('<div class="item">').append(
                                    $('<span class="ppcart-label">').text(resp.empty)
                                )
                            );
                        } else {
                            $('#ppcart_card_button', '#'+wrap_id).show();
                            resp.order_summary_items.forEach(item => {
                                const itemType = typeof item.type === 'string' ? item.type : '';
                                const $row = $('<div class="item">');
                                if (/^[a-z0-9_-]+$/.test(itemType)) {
                                    $row.addClass(itemType);
                                }

                                const qty = Number(item.quantity);
                                const $label = $('<span class="ppcart-label">');
                                if (item.coupon_id) {
                                    const code = String(item.coupon_id);
                                    let baseText = String(item.name);
                                    if (baseText.endsWith(code)) {
                                        baseText = baseText.slice(0, -code.length);
                                    }
                                    if (qty > 1) {
                                        baseText += ' x ' + qty;
                                    }
                                    $label.text(baseText);
                                    $label.append($('<span class="ppcart-badge">').text(code));
                                } else {
                                    let labelText = String(item.name);
                                    if (qty > 1) {
                                        labelText += ' x ' + qty;
                                    }
                                    $label.text(labelText);
                                }

                                if (typeof item.description === 'string' && item.description !== '') {
                                    $label.append($('<small>').text(item.description));
                                }

                                $row.append($label);
                                $row.append($('<span class="price">').text(item.subtotal));
                                container.append($row);
                            });

                            const $totalRhs = $('<div class="total-rhs">').append(
                                $('<span class="price">').text(resp.total_price)
                            );
                            totalContainer.append(
                                $('<span class="ppcart-total-label">').text(resp.total_label)
                            );
                            totalContainer.append($totalRhs);

                            if (typeof resp.sub_summary != 'undefined') {
                                const $small = $('<small>');
                                String(resp.sub_summary).split('\n').forEach((line, index) => {
                                    if (index > 0) {
                                        $small.append(document.createElement('br'));
                                    }
                                    $small.append(document.createTextNode(line));
                                });
                                $totalRhs.append($small);
                            }

                            // Announce a recalculated total (not the first render).
                            if (previousTotalText && previousTotalText !== $.trim(totalContainer.text())) {
                                ppcart_announce($.trim(String(resp.total_label || '') + ' ' + String(resp.total_price || '')));
                            }
                        }
					}
                    initialExpressPayment('#'+wrap_id);
                    updateSubmitButtonState('#'+wrap_id);
                    clearPreparedPaymentIntent(wrap_id);
                    schedulePaymentIntentPreload('#'+wrap_id);
                    // Every total change (coupon, order bump, quantity, plan) ends here; keep the Payment Element amount in step.
                    if (stripeExperience(wrap_id) === 'element') {
                        schedulePaymentElementRefresh('#'+wrap_id);
                    }
					return resp.success;
				} else {
					showCheckoutErrorSummary('#'+wrap_id, ppcart_translate_frontend.order_update_failed);
				}
			} catch (error) {
				showCheckoutErrorSummary('#'+wrap_id, ppcart_translate_frontend.order_update_failed);
			}
            return false;

        };

        $(document).on('click', '.qty-dec, .qty-inc', function(e) {
            e.preventDefault();
            var input = $(this).closest('.my-4').find('input'),
                val = input.val(),
                form = $(this).closest('form').parent().attr('id');

            if($(this).hasClass('qty-dec') && parseInt(val) > 0) {
                input.val(parseInt(val)-1);
                update_form(form);
            } else if($(this).hasClass('qty-inc')) {
                input.val(parseInt(val)+1);
                update_form(form);
            }
            return false;
        });

        var pwywTimer;
        $(document).on('input change', 'input[name^="pwyw_amount["]', function(e) {
            var $input = $(this),
                form = $input.closest('form').parent().attr('id');

            clearTimeout(pwywTimer);
            pwywTimer = setTimeout(function() {
                var value = parseFloat($input.val()),
                    min = parseFloat($input.attr('min'));

                $input.closest('.ppcart-form-group').find('.error').remove();
                $input.removeClass('invalid');

                if (isNaN(value)) {
                    return;
                }

                if (!isNaN(min) && value < min) {
                    $input.addClass('invalid');
                    return;
                }

                $('input[name=ppcart_product_option]:checked', '#' + form).attr('data-price', value).data('price', value);
                update_form(form);
            }, 'change' === e.type ? 0 : 500);
        });

        $(document).on('change', 'input[name^="ppcart-orderbump["]', function() {
            var form = $(this).closest('form').parent().attr('id');

            update_form(form);

            if (stripeExperience(form) === 'element') {
                // A bump can change the amount or turn the checkout into a subscription.
                schedulePaymentElementRefresh(form);
            }
        });

        // Quantity: recalculate the order summary when the customer changes the number.
        var qtyTimer;
        $(document).on('input change', 'input[name^="ppcart_qty"]', function(e) {
            var $input = $(this),
                form = $input.closest('form').parent().attr('id');

            clearTimeout(qtyTimer);
            qtyTimer = setTimeout(function() {
                // One product needs at least 1. A collection item can be 0 (not bought).
                var value = parseInt($input.val(), 10),
                    min = ('ppcart_qty' === $input.attr('name')) ? 1 : 0;
                if (isNaN(value)) {
                    return;
                }
                if (value < min) {
                    $input.val(min);
                }

                update_form(form);

                if (stripeExperience(form) === 'element') {
                    schedulePaymentElementRefresh(form);
                }
            }, 'change' === e.type ? 0 : 400);
        });

        /* Change Vat Customer Type */
        $(document).on('change', 'input[name="vat-number-available"]', function() {
            if (this.checked) {
                $('.vat_number_field').fadeIn(0);
            } else {
                $('.vat_number_field').fadeOut(0);
            }
        });

        // Clear a field's error message. Errors stay visible while the field
        // only has focus, so keyboard and screen reader users can read them;
        // they are cleared once the value changes and re-checked on blur.
        function clearFieldError($field) {
            $field.removeClass('invalid valid').siblings('.error').remove();
            $field.closest('.ppcart-form-group').find('input').removeClass('invalid');
            $field.closest('.ppcart-form-group').find('.error').remove();

            if ($field.attr('id') == 'address1') {
                $('.ppcart-address-2 .error').remove();
            }

            if ($field.hasClass('selectized')) {
                $field.next('.selectize-control').find('.selectize-input').removeClass('invalid');
            }
        }

        $(document).on('input change', '#ppcart-payment-form input:not([type="checkbox"]):not([type="radio"]):not([name^="pwyw_amount["]), #ppcart-payment-form select', function() {
            clearFieldError($(this));
        });

        // Link each visible field error to its field (aria-invalid and
        // aria-describedby), and unlink it again once the error is removed.
        var fieldErrorCounter = 0;
        var fieldErrorSyncQueued = false;

        function getErrorFields($error) {
            var $container = $error.closest('.checkbox-wrap, .ppcart-form-group');
            var $fields = $container.find('input, select, textarea').not('[type="hidden"], [type="button"], [type="submit"], .selectize-control input');

            // address1 errors are shown in the address2 group on singular product pages.
            if ($container.find('#address2').length && $container.closest('#ppcart-payment-form').find('#address1.invalid').length) {
                $fields = $container.closest('#ppcart-payment-form').find('#address1');
            }

            return $fields;
        }

        function setDescribedBy($el, errorId, add) {
            $el.each(function() {
                var ids = ($(this).attr('aria-describedby') || '').split(/\s+/).filter(function(id) {
                    return id && id.indexOf('ppcart-field-error-') !== 0;
                });

                if (add) {
                    ids.push(errorId);
                }

                if (ids.length) {
                    $(this).attr('aria-describedby', ids.join(' '));
                } else {
                    $(this).removeAttr('aria-describedby');
                }
            });
        }

        function syncFieldErrors() {
            fieldErrorSyncQueued = false;

            var $forms = $('[id="ppcart-payment-form"]');
            var $linked = $forms.find('[data-ppcart-error-linked]');
            var stillLinked = [];

            $forms.find('.error').not('.ppcart-checkout-error-summary').each(function() {
                var $error = $(this);
                var $fields = getErrorFields($error);

                if (!$fields.length) {
                    return;
                }

                if (!this.id) {
                    fieldErrorCounter++;
                    this.id = 'ppcart-field-error-' + fieldErrorCounter;
                }

                $fields.each(function() {
                    var $targets = $(this);
                    if ($targets.hasClass('selectized')) {
                        $targets = $targets.add($targets.next('.selectize-control').find('.selectize-input input'));
                    }
                    $targets.attr({ 'aria-invalid': 'true', 'data-ppcart-error-linked': '1' });
                    setDescribedBy($targets, $error.attr('id'), true);
                    stillLinked = stillLinked.concat($targets.get());
                });
            });

            $linked.each(function() {
                if (stillLinked.indexOf(this) === -1) {
                    $(this).removeAttr('aria-invalid data-ppcart-error-linked');
                    setDescribedBy($(this), '', false);
                }
            });
        }

        function nodeHasFieldError(node) {
            return node.nodeType === 1 && ($(node).is('.error') || $(node).find('.error').length > 0);
        }

        if (typeof MutationObserver !== 'undefined') {
            new MutationObserver(function(mutations) {
                if (fieldErrorSyncQueued) {
                    return;
                }

                for (var i = 0; i < mutations.length; i++) {
                    var nodes = Array.prototype.slice.call(mutations[i].addedNodes).concat(Array.prototype.slice.call(mutations[i].removedNodes));
                    for (var j = 0; j < nodes.length; j++) {
                        if (nodeHasFieldError(nodes[j])) {
                            fieldErrorSyncQueued = true;
                            setTimeout(syncFieldErrors, 0);
                            return;
                        }
                    }
                }
            }).observe(document.body, { childList: true, subtree: true });
        }

        // Show a checkout-level error message next to the submit button,
        // announced to screen readers, instead of a browser alert.
        function showCheckoutErrorSummary(form, message) {
            var $wrap = $(form);
            var $summary = $wrap.find('.ppcart-checkout-error-summary');

            if (!$summary.length) {
                $summary = $('<div class="error ppcart-checkout-error-summary" role="alert"></div>');
                var $anchor = $wrap.find('.ppcart-submit-button-section').first();

                if (!$anchor.length) {
                    $anchor = $wrap.find('#ppcart_card_button').closest('.ppcart-form-group');
                }

                if ($anchor.length) {
                    $anchor.before($summary);
                } else {
                    $wrap.find('#ppcart-payment-form').prepend($summary);
                }
            }

            // Set the text after insertion so the live region is announced.
            $summary.text('');
            setTimeout(function() {
                $summary.text(message);
            }, 50);
        }

        // Move keyboard focus to the first field that has an error.
        function focusFirstInvalidField(form) {
            var $field = $(form).find('input.invalid, select.invalid, textarea.invalid, .checkbox-wrap.invalid input, .ppcart-form-group.invalid input').filter(function() {
                return $(this).is(':visible') || $(this).hasClass('selectized');
            }).first();

            if (!$field.length) {
                return;
            }

            if ($field.hasClass('selectized') && $field[0].selectize) {
                $field[0].selectize.focus();
            } else {
                $field.trigger('focus');
            }
        }

        function format_price(amt) {
            var currency = (typeof ppcart_currency !== 'undefined') ? ppcart_currency : {symbol: '$', position: '', thousep: ',', decisep: '.', decinum: 2};
            var parts = parseFloat(amt).toFixed(currency.decinum).split('.');
            parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, currency.thousep);
            var number = parts.join(currency.decisep);

            switch (currency.position) {
                case 'right':
                    return number + currency.symbol;
                case 'right-space':
                    return number + ' ' + currency.symbol;
                case 'left-space':
                    return currency.symbol + ' ' + number;
                default:
                    return currency.symbol + number;
            }
        }

        // Public API used by the Pro add-on (coupons, order bumps).
        window.ppcartPublic = {
            updateForm: update_form,
            formatPrice: format_price,
            parseJsonResponse: ppcart_parse_json_response,
        };

        function isProductSingular() {
            var selector = (typeof ppcart !== 'undefined' && ppcart.product_singular_selector)
                ? ppcart.product_singular_selector
                : '.single-ppcart_product';
            return $(selector).length > 0;
        }

        function invalidate_field($field, message) {
            $field.removeClass('invalid').siblings('.error').remove();

            if (($field.attr('type') == 'checkbox' && !$field.is(':checked'))) {
                $field.closest('.checkbox-wrap').addClass('invalid').append($('<div class="error"></div>').text(message));
            } else {
                var $el = $field;
                if ($field.attr('id') == 'address1' && isProductSingular()) {
                    $el = $('#ppcart-payment-form #address2');
                }
                $field.addClass('invalid');
                $el.closest('.ppcart-form-group').append($('<div class="error"></div>').text(message));
                if ($field.hasClass('selectized')) {
                    $field.next('.selectize-control').find('.selectize-input').addClass('invalid');
                }
                if ($field.closest('#customer-details.ppcart-checkout-step').length > 0 && $('.step-two').hasClass('ppcart-current')) {
                    $('.steps.step-one a').click();
                }
            }
        }

        // check required on blur
        $(document).on('blur', '#ppcart-payment-form input.required:not([type="checkbox"]):not([type="radio"]), #ppcart-payment-form select.required', function() {
            clearFieldError($(this));

            if ($(this).val().length < 1) {
                var $el = $(this);
                if ($(this).attr('id') == 'address1' && isProductSingular()) {
                    $el = $('#ppcart-payment-form #address2');
                }
                $(this).addClass('invalid');
                $el.closest('.ppcart-form-group').append('<div class="error">' + ppcart_translate_frontend.field_required + '</div>');
            }
        });

        // Validate checkboxes/radios on change
        $(document).on('change', '#ppcart-payment-form input[type="checkbox"].required, #ppcart-payment-form input[type="radio"].required', function() {
            var name = $(this).attr('name');
            $('#ppcart-payment-form input[name="' + name + '"]').removeClass('invalid').find('.error').remove();
            $('#ppcart-payment-form input[name="' + name + '"]').siblings('.error').remove();

            if ($(this).attr('type') === 'checkbox') {
                if($(this).attr('name').endsWith('[]')) {
                    if ($('#ppcart-payment-form input[name="' + name + '"]:checked').length < 1) {
                        $('#ppcart-payment-form input[name="' + name + '"]').addClass('invalid');
                        $(this).closest('.ppcart-form-group').append('<div class="error">' + ppcart_translate_frontend.field_required + '</div>');
                    } else {
                        $('#ppcart-payment-form input[name="' + name + '"]').closest('.ppcart-form-group').find('.error').remove();
                    }
                } else {
                    if (!$(this).is(':checked')) {
                        $(this).closest('.checkbox-wrap').addClass('invalid').append('<div class="error">' + ppcart_translate_frontend.field_required + '</div>');
                    } else {
                        $(this).closest('.checkbox-wrap').removeClass('invalid').find('.error').remove();
                    }
                }
            } else if ($(this).attr('type') === 'radio') {
                if ($('#ppcart-payment-form input[name="' + name + '"]:checked').length < 1) {
                    $(this).closest('.ppcart-form-group').addClass('invalid').append('<div class="error">' + ppcart_translate_frontend.field_required + '</div>');
                } else {
                    $('#ppcart-payment-form input[name="' + name + '"]').closest('.ppcart-form-group').find('.error').remove();
                }
            }
        });


        // check username on blur
        $(document).on('blur', '#ppcart-wpuserid', function() {
            clearFieldError($(this));

            if (($(this).val().length > 0)) {
                checkUsername($(this));
            }
        });

        $(document).on('click', '.ppcart-checkout-form-steps .steps', async function(event) {
            event.preventDefault();
            var form_wrapper = $(this).closest('.ppcart-form-wrap').attr('id');
            if ($(this).hasClass('step-two')) {
                var errors = await ppcart_validate(form_wrapper);
                if (errors) {
                    return false;
                } else if (!$('[name="ppcart-lead-captured"]', '#'+form_wrapper).length) {
                    ppcart_do_lead_capture(form_wrapper);
                }
            }

            if ($(this).hasClass('ppcart-current')) {
                return false;
            }

            $('#ppcart-payment-form', '#'+form_wrapper).toggleClass('step-1 step-2');
            $('.ppcart-checkout-form-steps .steps', '#'+form_wrapper).toggleClass('ppcart-current');
            $('.ppcart-checkout-form-steps .steps a', '#'+form_wrapper).removeAttr('aria-current');
            $('.ppcart-checkout-form-steps .steps.ppcart-current a', '#'+form_wrapper).attr('aria-current', 'step');
            return false;

        });

        async function checkUsername($el) {
            $el.removeClass('valid');

            var paramObj = new FormData();
            paramObj.append('name', $el.val());
            paramObj.append('ppcart-nonce', $('input[name=ppcart-nonce]').val());
            paramObj.append('action', 'ppcart_check_username');

            try {
				const response = await fetch(ppcart.ajax, {
					method: 'POST',
					body:paramObj
				});
				if (response.ok) {
					const resp = await response.json();
					if (resp.success) {
						$el.addClass('valid');
						$('#ppcart_card_button, .ppcart-next-btn').removeAttr("disabled");
					} else{
						$el.addClass('invalid');
						$el.closest('.ppcart-form-group').append($('<div class="error"></div>').text(resp.data && resp.data.error ? resp.data.error : ''));
						$('#ppcart_card_button, .ppcart-next-btn').attr("disabled", true);
					}
					return resp.success;
				} else {
					$el.addClass('invalid');
					$el.closest('.ppcart-form-group').append($('<div class="error"></div>').text(ppcart_translate_frontend.username_check_failed));
					$('#ppcart_card_button, .ppcart-next-btn').attr("disabled", true);
				}
			} catch (error) {
				$el.addClass('invalid');
				$el.closest('.ppcart-form-group').append($('<div class="error"></div>').text(ppcart_translate_frontend.username_check_failed));
				$('#ppcart_card_button, .ppcart-next-btn').attr("disabled", true);
			}
            return false;
        }

        // check email address
        $(document).on('blur', '#ppcart-payment-form input[type="email"]', function() {
            if ($(this).val().length < 1) return;

            var val = $(this).val();
            var validEmail = regExEmail.test(val);
            clearFieldError($(this));
            if (!validEmail) {
                $(this).addClass('invalid').closest('.ppcart-form-group').append('<div class="error">' + ppcart_translate_frontend.invalid_email + '</div>');
            }
        });

        var existingAccountResults = {};
        var existingAccountTimer = null;

        function existingAccountFieldGroups($form) {
            // Wrappers without the data attribute are matched by their inputs, for Pro versions that predate it.
            return $form.find('[data-ppcart-account-field]')
                .add($form.find('#ppcart-wpuserid, input.ppcart-password').closest('.ppcart-form-group'));
        }

        function setExistingAccount($email, email) {
            var $form = $email.closest('form');
            var $notice = $email.closest('.ppcart-form-group').find('.ppcart-existing-account-notice');
            var $groups = existingAccountFieldGroups($form);
            var exists = '' !== email;

            if (!$notice.length || (!exists && $notice.prop('hidden'))) {
                return;
            }

            $notice.data('email', email).prop('hidden', !exists);
            $notice.find('.ppcart-existing-account-error').prop('hidden', true).text('');

            if (exists) {
                $notice.find('.ppcart-existing-account-reset').attr('href', function(i, href) {
                    var url = new URL(href, window.location.href);
                    url.searchParams.set('user_login', email);
                    return url.toString();
                });
                $notice.find('.ppcart-existing-account-login-page').attr('href', function(i, href) {
                    var url = new URL(href, window.location.href);
                    url.searchParams.set('redirect_to', window.ppcartReturnUrl());
                    return url.toString();
                });
                $groups.hide();
                $groups.find('input, select, textarea').not(':disabled').prop('disabled', true).attr('data-ppcart-account-disabled', '1');
            } else {
                $notice.find('.ppcart-existing-account-login').prop('hidden', true);
                $notice.find('.ppcart-existing-account-login-toggle').attr('aria-expanded', 'false');
                $groups.show();
                $groups.find('[data-ppcart-account-disabled]').prop('disabled', false).removeAttr('data-ppcart-account-disabled');
            }
        }

        function checkExistingAccount($email) {
            var email = $.trim(String($email.val() || '')).toLowerCase();

            clearTimeout(existingAccountTimer);
            if (!regExEmail.test(email)) {
                setExistingAccount($email, '');
                return;
            }
            if (Object.prototype.hasOwnProperty.call(existingAccountResults, email)) {
                setExistingAccount($email, existingAccountResults[email] ? email : '');
                return;
            }

            existingAccountTimer = setTimeout(async function() {
                var $form = $email.closest('form');
                var params = new FormData();
                var exists = false;

                params.append('action', 'ppcart_check_email');
                params.append('email', email);
                params.append('ppcart_product_id', $('input[name=ppcart_product_id]', $form).val() || '');
                params.append('ppcart-nonce', $('input[name=ppcart-nonce]', $form).val() || '');

                try {
                    const response = await fetch(ppcart.ajax, { method: 'POST', body: params });
                    if (response.ok) {
                        const resp = await response.json();
                        exists = !!(resp && resp.success && resp.data && true === resp.data.exists);
                    }
                } catch (error) {
                    exists = false;
                }

                existingAccountResults[email] = exists;
                if ($.trim(String($email.val() || '')).toLowerCase() === email) {
                    setExistingAccount($email, exists ? email : '');
                }
            }, 300);
        }

        async function existingAccountLogin($button) {
            var $notice = $button.closest('.ppcart-existing-account-notice');
            var $form = $button.closest('form');
            var $password = $notice.find('.ppcart-existing-account-password');
            var $error = $notice.find('.ppcart-existing-account-error');
            var message = ppcart_translate_frontend.existing_account_login_failed;
            var params = new FormData();

            $error.prop('hidden', true).text('');
            if (!$password.val()) {
                $password.trigger('focus');
                return;
            }

            params.append('action', 'ppcart_checkout_login');
            params.append('email', $notice.data('email') || '');
            params.append('password', $password.val());
            params.append('ppcart_product_id', $('input[name=ppcart_product_id]', $form).val() || '');
            params.append('ppcart-nonce', $('input[name=ppcart-nonce]', $form).val() || '');
            $button.prop('disabled', true);

            try {
                const response = await fetch(ppcart.ajax, { method: 'POST', body: params });
                const resp = await response.json();
                if (resp && resp.success) {
                    window.location.reload();
                    return;
                }
                if (resp && resp.data && resp.data.error) {
                    message = resp.data.error;
                }
            } catch (error) {
                message = ppcart_translate_frontend.existing_account_login_failed;
            }

            $error.text(message).prop('hidden', false);
            $button.prop('disabled', false);
        }

        $(document).on('blur', '#ppcart-payment-form input[data-ppcart-account-check]', function() {
            checkExistingAccount($(this));
        });

        $(document).on('input', '#ppcart-payment-form input[data-ppcart-account-check]', function() {
            var $notice = $(this).closest('.ppcart-form-group').find('.ppcart-existing-account-notice');
            if (!$notice.prop('hidden') && $.trim(String($(this).val() || '')).toLowerCase() !== $notice.data('email')) {
                setExistingAccount($(this), '');
            }
        });

        $(document).on('click', '.ppcart-existing-account-login-toggle', function() {
            var $login = $(this).closest('.ppcart-existing-account-notice').find('.ppcart-existing-account-login');
            $login.prop('hidden', false);
            $(this).attr('aria-expanded', 'true');
            $login.find('.ppcart-existing-account-password').trigger('focus');
        });

        $(document).on('click', '.ppcart-existing-account-login-submit', function() {
            existingAccountLogin($(this));
        });

        $(document).on('keydown', '.ppcart-existing-account-password', function(event) {
            if ('Enter' === event.key) {
                event.preventDefault();
                event.stopPropagation();
                existingAccountLogin($(this).closest('.ppcart-existing-account-login').find('.ppcart-existing-account-login-submit'));
            }
        });

        // check phone number
        $(document).on('blur', '#ppcart-payment-form input[type="tel"]', function() {
            if ($(this).val().length < 1) return;

            var val = $(this).val();
            var validPhone = isValidPhonenumber(val);
            clearFieldError($(this));
            if (!validPhone) {
                $(this).addClass('invalid').closest('.ppcart-form-group').append('<div class="error">' + ppcart_translate_frontend.invalid_phone + '</div>');
            }
        });

        // check password
        $(document).on('blur', '#ppcart-payment-form input.ppcart-password', function() {
            var val = $(this).val();
            if (val.length) {
                clearFieldError($(this));
                var validPass = updatePasswordRules($(this));
                if (!validPass) {
                    showPasswordError($(this));
                }
            }
        });

        // Registered after the handler that clears field errors, so the valid mark is put back.
        $(document).on('input change', '#ppcart-payment-form input.ppcart-password', function() {
            updatePasswordRules($(this));
        });

        $(document).on('change', '.ppcart-password-toggle', function() {
            $(this).closest('.ppcart-form-group').find('input.ppcart-password').attr('type', this.checked ? 'text' : 'password');
        });

        /* track any change to total amount due
        $(document).on('change', '#ppcart-payment-form input', function() {
            amount = false;
        });*/

        async function ppcart_validate(form_wrapper, showErrors = true) {
            var errors = false;

            if ($('.elementor-editor-active').length > 0) {
                return errors;
            }

            if (showErrors) {
                $(".error").remove();
                $('#' + form_wrapper + ' input').removeClass('invalid');
            }

            var fields = $('#'+form_wrapper+' input.required:visible, #'+form_wrapper+' select.required:visible, #'+form_wrapper+' select.required.selectized');
            fields.each(function () {
                if ($(this).attr('type') == 'checkbox' && !$(this).is(':checked')) {
                    if($(this).attr('name').endsWith('[]')) {
                        if($('#'+form_wrapper+' input[name="'+$(this).attr('name')+'"]:checked').length < 1) {
                            if (showErrors) {
                                $(this).addClass('invalid');
                                if ($(this).closest('.ppcart-form-group').find('.error').length == 0)
                                    $(this).closest('.ppcart-form-group').append('<div class="error">' + ppcart_translate_frontend.field_required + '</div>');
                            }
                            errors = true;
                        }
                    } else {
                        if (showErrors) {
                            $(this).closest('.checkbox-wrap').addClass('invalid').append('<div class="error">' + ppcart_translate_frontend.field_required + '</div>');
                        }
                        errors = true;
                    }
                } else if ($(this).attr('type') == 'radio' && !$(this).is(':checked') && $('#'+form_wrapper+' input[name="'+$(this).attr('name')+'"]:checked').length < 1) {
                    if (showErrors) {
                        $(this).addClass('invalid');
                        if ($(this).closest('.ppcart-form-group').find('.error').length == 0)
                            $(this).closest('.ppcart-form-group').append('<div class="error">' + ppcart_translate_frontend.field_required + '</div>');
                    }
                    errors = true;
                } else if ($(this).attr('name') == 'pwyw_amount') {
                    var value = $(this).val();
                    var minvalue = $(this).attr('min');
                    if (parseFloat(value) < parseFloat(minvalue)) {
                        if (showErrors) {
                            $(this).addClass('invalid');
                            if ($(this).closest('.ppcart-form-group').find('.error').length == 0)
                                $(this).closest('.ppcart-form-group').append('<div class="error">Please enter an amount greater thank or equal to <span class="ppcart-Price-currencySymbol">$</span>' + parseFloat(minvalue).toFixed(2) + '</div>')
                        }
                        errors = true;
                    }
                } else if ($(this).val().length < 1) {
                    var $el = $(this);
                    if ($(this).attr('id') == 'address1' && isProductSingular()) {
                        $el = $('#'+form_wrapper+' #address2');
                    }
                    if (showErrors) {
                        $(this).addClass('invalid');
                        $el.closest('.ppcart-form-group').append('<div class="error">' + ppcart_translate_frontend.field_required + '</div>');
                        if ($(this).hasClass('selectized')) {
                            $(this).next('.selectize-control').find('.selectize-input').addClass('invalid');
                        }
                    }
                    errors = true;
                }
            });

            // check username
            if ($('#'+form_wrapper+' #ppcart-wpuserid:not(:disabled)').length > 0) {
                var $username = $('#'+form_wrapper+' #ppcart-wpuserid');
                if (($username.val().length > 0)) {
                    var check = await checkUsername($username);
                    if (check == false) {
                        errors = true;
                    }
                }
            }

            // check email address
            $('#'+form_wrapper+' input[type="email"]').each(function () {
                if ($(this).val().length) {
                    var validEmail = regExEmail.test($(this).val());
                    if (!validEmail) {
                        if (showErrors) {
                            $(this).addClass('invalid').closest('.ppcart-form-group').append('<div class="error">' + ppcart_translate_frontend.invalid_email + '</div>');
                        }
                        errors = true;
                    }
                }
            });

            // check phone number
            $('#'+form_wrapper+' input[type="phone"]').each(function () {
                if ($(this).val().length) {
                    var validPhone = isValidPhonenumber($(this).val());
                    if (!validPhone) {
                        if (showErrors) {
                            $(this).addClass('invalid').closest('.ppcart-form-group').append('<div class="error">' + ppcart_translate_frontend.invalid_phone + '</div>');
                        }
                        errors = true;
                    }
                }
            });


            // check password
            $('#'+form_wrapper+' input.ppcart-password:not(:disabled)').each(function () {
                if ($(this).val().length) {
                    var validPass = updatePasswordRules($(this));
                    if (!validPass) {
                        if (showErrors) {
                            showPasswordError($(this));
                        }
                        errors = true;
                    }
                }
            });

            if($('#'+form_wrapper+' input').closest('.ppcart-form-group').find('.error').length>0){
                errors = true;
            }

            return errors;
        }

        // 2 step form
        $(document).on('click', '.ppcart-next-btn', async function () {
            var form_wrapper = $(this).data('form-wrapper');
            var errors = await ppcart_validate(form_wrapper);
            if (errors) {
                return;
            } else {
                if (!$('[name="ppcart-lead-captured"]', '#'+form_wrapper).length) {
                    ppcart_do_lead_capture(form_wrapper);
                }
                $('#ppcart-payment-form', '#'+form_wrapper).toggleClass('step-1 step-2');
                $('.ppcart-checkout-form-steps .steps', '#'+form_wrapper).toggleClass('ppcart-current');
                $('.ppcart-checkout-form-steps .steps a', '#'+form_wrapper).removeAttr('aria-current');
                $('.ppcart-checkout-form-steps .steps.ppcart-current a', '#'+form_wrapper).attr('aria-current', 'step');
            }
        });

        function ppcart_do_lead_capture(wrap_id) {
            var form = '#'+wrap_id;
            var paramObj = {};
            $.each($('#ppcart-payment-form', form).serializeArray(), function(_, kv) {
                paramObj[kv.name] = kv.value;
            });

            paramObj['action'] = 'ppcart_capture_lead';

            $.post(ppcart.ajax, paramObj, function(response) {
                //console.log('capturing lead');
                if (response == 'OK') {
                    $('#ppcart-payment-form', form).trigger('ppcart/orderform/lead_captured');
                    var form = document.getElementById(wrap_id);
                    form = form.getElementsByTagName('form')[0];

                    var hiddenInput = document.createElement('input');
                    hiddenInput.setAttribute('type', 'hidden');
                    hiddenInput.setAttribute('name', 'ppcart-lead-captured');
                    hiddenInput.setAttribute('value', 1);
                    form.appendChild(hiddenInput);
                }
            });
            return true;
        }

        // check pay info
        var $btn,
            $form,
            clientSecret,
            intent_id,
            amount,
            checkout_ref,
            ppcart_temp_order_id,
            ppcart_temp_order_token,
            prod_id,
            formAction,
            directConfirmation,
            paymentMethodId;

        if ($('.ppcart-stripe #card-element').length > 0 || $('.ppcart-stripe-express #express-pay-element').length > 0) {
            // Create a Stripe client.
            var stripe = Stripe(ppcart_stripe_key[0], window.ppcart_stripe_options || {});
            var card = {};
        }

        $('.ppcart-form-wrap').each(function(){

            let form_id = $(this).attr('id');
            let form = '#'+form_id;
            stripeCardComplete[form_id] = false;
            updateSubmitButtonState(form);

            // toggle pay methods
            togglePayMethods(form);

            update_pwyw(form);
            update_form(form);
            $('#ppcart-payment-form', form).trigger('ppcart/orderform/ready', [form]);

            // check pay info
            var $btn = $('#ppcart_card_button', form);
                $form = $('#ppcart-payment-form', form);

            if ($('.ppcart-stripe #card-element', form).length > 0 && stripeExperience(form) === 'element') {

                // Mount a Payment Element in deferred-intent mode; the intent is created when the buyer clicks Pay.
                mountPaymentElement(form);

                // Elementor popup re-init: namespace per form and off() first so handlers don't stack.
                jQuery(document).off('elementor/popup/show.ppcart-pe-' + form_id).on('elementor/popup/show.ppcart-pe-' + form_id, () => {
                    mountPaymentElement(form);
                    setTimeout(() => {
                        update_pwyw(form);
                        update_form(form_id);
                        $('#ppcart-payment-form', form).trigger('ppcart/orderform/ready', [form]);
                    }, 100);
                });

            } else if ($('.ppcart-stripe #card-element', form).length > 0) {

                $('.ppcart-stripe #card-element', form).each(function(){

                    let form_wrapper = form_id;
                    // Create an instance of Elements.
                    var elements = stripe.elements();
					let $this = "#"+form_wrapper+" #card-element";

                    // Custom styling can be passed to options when creating an Element.
                    // (Note that this demo uses a wider set of styles than the guide below.)
                    var style = {
                        base: {
                            color: '#32325d',
                            fontFamily: '"Helvetica Neue", Helvetica, sans-serif',
                            fontSmoothing: 'antialiased',
                            fontSize: '16px',
                            '::placeholder': {
                                color: '#64778b'
                            }
                        },
                        invalid: {
                            color: '#e12c07',
                            iconColor: '#e12c07'
                        }
                    };

                    // Create an instance of the card Element.
                    card[form_wrapper] = elements.create('card', { style: style });

                    // Add an instance of the card Element into the `card-element` <div>.

                    card[form_wrapper].mount($this);

                    // Handle real-time validation errors from the card Element.
                    card[form_wrapper].addEventListener('change', function (event) {
                        var displayError = document.querySelector("#"+form_wrapper+" #card-errors");
                        stripeCardComplete[form_wrapper] = !!event.complete;
                        if (event.error) {
                            displayError.textContent = event.error.message;
                        } else {
                            displayError.textContent = '';
                        }
                        updateSubmitButtonState("#"+form_wrapper);
                        if (event.complete) {
                            schedulePaymentIntentPreload("#"+form_wrapper);
                        } else {
                            clearPreparedPaymentIntent(form_wrapper);
                        }
                    });

                    // Reinitialize Stripe elements for forms inside Elementor popups
                    jQuery(document).on('elementor/popup/show', () => {

                        card[form_wrapper].unmount($this);
                        card[form_wrapper].mount($this);

                        // Handle real-time validation errors from the card Element.
                        card[form_wrapper].addEventListener('change', function (event) {
                            var displayError = document.querySelector("#"+form_wrapper+" #card-errors");
                            stripeCardComplete[form_wrapper] = !!event.complete;
                            if (event.error) {
                                displayError.textContent = event.error.message;
                            } else {
                                displayError.textContent = '';
                            }
                            updateSubmitButtonState("#"+form_wrapper);
                            if (event.complete) {
                                schedulePaymentIntentPreload("#"+form_wrapper);
                            } else {
                                clearPreparedPaymentIntent(form_wrapper);
                            }
                        });

                        // 100ms delay for open popup animation
                        setTimeout(() => {
                            update_pwyw("#"+form_wrapper);
                            update_form(form_wrapper);
                            $('#ppcart-payment-form', "#"+form_wrapper).trigger('ppcart/orderform/ready', ["#"+form_wrapper]);
                        }, 100);
                    });
                });
            }

            function onloadCallback() {
                grecaptcha.ready(function() {
                    var gsitekey = $(".ppcart-grtoken").attr("data-sitekey");
                    grecaptcha.execute(gsitekey, { action: 'submit' }).then(function(token) {
                        $(".ppcart-grtoken", form).val(token);
                    });
                });
            }

            // Handle form submission.
            $(document).on('click', form + ' #ppcart_card_button', async function(event) {

                $btn = $(this);

                if ($btn.hasClass('running')) {
                    event.preventDefault();
                    return false;
                }

                originalText = $btn.find('span.text').text();
                $btn.addClass('running').attr("disabled", true);
                $btn.find('span.text').text(ppcart_translate_frontend.loading_processing);

                event.preventDefault();
                var form_wrapper = $btn.data('form-wrapper');
                var errors = await ppcart_validate(form_wrapper);
                var form = '#'+form_wrapper;

                if (errors) {
                    $btn.removeClass('running').removeAttr("disabled");
                    $btn.find('span.text').text(originalText);
                    updateSubmitButtonState(form);
                    showCheckoutErrorSummary(form, ppcart_translate_frontend.missing_required);
                    focusFirstInvalidField(form);
                    return false;
                }

                if(jQuery(".g-recaptcha", form).length>0){
                    var gcaptchasize = jQuery(".g-recaptcha", form).attr("data-size");
                    if (gcaptchasize == "invisible") {
                        grecaptcha.ready(function() {
                            grecaptcha.execute();
                        });
                    }
                }

                if ($(".ppcart-grtoken", form).length > 0) {
                    grecaptcha.ready(function() {
                        var gsitekey = $(".ppcart-grtoken", form).attr("data-sitekey");
                        grecaptcha.execute(gsitekey, { action: 'submit' }).then(function(token) {
                            $(".ppcart-grtoken", form).val(token);
                        });
                    });
                }

                var checkoutDelay = ($(".ppcart-grtoken", form).length > 0 || jQuery(".g-recaptcha", form).length > 0) ? 1000 : 0;

                setTimeout(function() {

                    var is_subscription = $('.ob-sub:checked', form).length || ($('input[name="ppcart_product_option"]:checked', form).data('installments') && !$('.ob-replace:checked', form).length);
                    var checkoutAmount = getCheckoutAmount(form);

                    if (!$('[name="ppcart_amount"]', form).val() && checkoutAmount > 0) {
                        $('[name="ppcart_amount"]', form).val(checkoutAmount);
                    }

                    if ($('#ppcart-payment-form [name="pay-method"]', form).length > 0) {
                        var payMethod = ($('[name="pay-method"]:checked', form).val() || '').toLowerCase();
                        var amountUnset = !$('[name="ppcart_amount"]', form).val();
                        // Do not treat an unwritten amount as $0 COD when a gateway
                        // other than Stripe/COD is selected (PayPal under load).
                        if (payMethod && payMethod !== 'stripe' && payMethod !== 'cod' && (checkoutAmount != 0 || is_subscription || amountUnset)) {
                            $('#ppcart-payment-form', form).trigger('ppcart/orderform/submit');
                            return false;
                        }
                    }

                    var paramObj = $('#ppcart-payment-form', form).serializeArray();

                    // process free payment, manual payment methods
                    var manual = ($('#ppcart-payment-form [name="pay-method"]:checked', form).val() == 'cod'),
                        plan = $('input[name=ppcart_product_option]:checked', form);

                    if (checkoutAmount == 0 && !is_subscription || manual) {
                        paramObj.push(
                            { name: "action", value: "ppcart_save_order_to_db" },
                            { name: "pay-method", value: "cod" } // change method to "COD", otherwise order will get stuck in "pending" status
                        );

                        $.post(ppcart.ajax, paramObj, function(res) {
                            var response = ppcart_parse_json_response(res);
                            if ('undefined' !== typeof response.error) {
                                showCheckoutErrorSummary(form, response.error);

                                if ('undefined' !== typeof response.fields) {
                                    $.each(response.fields, function(i, item) {
                                        invalidate_field($('[name="' + item['field'] + '"]', form), item['message'])
                                    });
                                    focusFirstInvalidField(form);
                                }

                                $btn = $('#ppcart_card_button', form);
                                $btn.removeClass('running').removeAttr("disabled");
                                $btn.find('span.text').text(originalText);
                            } else {
                                if ('undefined' !== typeof response.redirect) {
                                    window.ppcartNavigate(response.redirect);
                                } else {
                                    // var formEl = document.getElementById(form_wrapper).firstChild;

                                    if ('undefined' !== typeof response.formAction) {
                                        $form = $('#ppcart-payment-form', form);
                                        $form.attr('action', response.formAction);
                                    }
                                    ppcartAppendCheckoutCompletionFields($form.get(0), response.order_id, response.ppcart_access);
                                    $form.submit();
                                }
                            }
                        });
                        return false;
                    }

                    // Hosted Checkout: create a Stripe Checkout Session and redirect.
                    if (stripeExperience(form) === 'hosted') {
                        var hostedParams = $('#ppcart-payment-form', form).serializeArray();
                        hostedParams.push({ name: "action", value: "ppcart_create_checkout_session" });

                        $.post(ppcart.ajax, hostedParams, function(res) {
                            var response = ppcart_parse_json_response(res);

                            if (response && response.success && response.data && response.data.url) {
                                window.ppcartNavigate(response.data.url);
                                return;
                            }

                            var message = (response && response.data && response.data.error)
                                ? response.data.error
                                : (response && response.error ? response.error : ppcart_translate_frontend.missing_required);
                            showCheckoutErrorSummary(form, message);

                            $btn = $('#ppcart_card_button', form);
                            $btn.removeClass('running').removeAttr("disabled");
                            $btn.find('span.text').text(originalText);
                            updateSubmitButtonState(form);
                        });
                        return false;
                    }

                    // Payment Element: create the intent now, then confirm inline.
                    if (stripeExperience(form) === 'element') {
                        submitPaymentElement(form, form_wrapper, !!is_subscription);
                        return false;
                    }

                    paramObj.push({name: "action", value: "ppcart_create_payment_intent"});
                    var intentFingerprint = buildPaymentIntentFingerprint(form);

                    // The submit owns the intent from here; a preload that fires later would create a second order.
                    clearTimeout(getCheckoutIntentState(form_wrapper).preloadTimer);

                    var refreshExistingPaymentIntentAmount = function(intent, callback) {
                        if (!$('input[name=order_id]', form).length || intent.amount) {
                            callback();
                            return;
                        }

                        var updateParams = $('#ppcart-payment-form', form).serializeArray();
                        updateParams.push(
                            { name: "action", value: "ppcart_update_payment_intent_amt" },
                            { name: "intent_id", value: intent.intent_id },
                            { name: "ppcart_checkout_ref", value: intent.checkout_ref || '' },
                            { name: "ppcart_temp_order_id", value: intent.ppcart_temp_order_id || '' },
                            { name: "ppcart_temp_order_token", value: intent.ppcart_temp_order_token || '' }
                        );

                        $.post(ppcart.ajax, updateParams, function(amt) {
                            var updatedAmount = $.trim(String(amt));

                            if (updatedAmount !== '' && !isNaN(updatedAmount)) {
                                amount = updatedAmount;
                                intent.amount = updatedAmount;
                                callback();
                                return;
                            }

                            var response = ppcart_parse_json_response(amt);
                            alert(response.error || ppcart_translate_frontend.unexpected_error);
                            $btn.removeClass('running').removeAttr('disabled');
                            $btn.find('span.text').text(originalText);
                        }).fail(function() {
                            alert(ppcart_translate_frontend.unexpected_error);
                            $btn.removeClass('running').removeAttr('disabled');
                            $btn.find('span.text').text(originalText);
                        });
                    };

                    var submitPaymentIntent = function(intent) {
                        if (is_subscription) {
                            // If a previous payment was attempted, get the lastest invoice
                            const paymentRetry = getSubscriptionPaymentRetry(form_wrapper);

                            if (
                                paymentRetry &&
                                (paymentRetry.status === 'requires_payment_method' ||
                                    paymentRetry.status === 'requires_action')
                            ) {
                                const isPaymentRetry = true;
                                // create new payment method & retry payment on invoice with new payment method
                                confirmSubscription(
                                    intent,
                                    isPaymentRetry,
                                    paymentRetry.invoiceId,
                                    form_wrapper
                                );
                            } else {
                                confirmSubscription(intent, false, false, form_wrapper);
                            }
                        } else {
                            refreshExistingPaymentIntentAmount(intent, function() {
                                // create new order in db then send to stripe
                                saveThenConfirm(intent, form_wrapper);
                            });
                        }
                    };

                    var handleCreatePaymentIntentResponse = function(res) {
                        var response = ppcart_parse_json_response(res);
                        if ('undefined' !== typeof response.error) {
                            alert(response.error);
                            if ('undefined' !== typeof response.fields) {
                                $.each(response.fields, function(i, item) {
                                    invalidate_field($('[name="' + item['field'] + '"]', form), item['message'])
                                });
                            }
                            $btn.removeClass('running').removeAttr("disabled");
                            $btn.find('span.text').text(originalText);
                            return false;
                        } else {
                            if ('undefined' !== typeof response.redirect) {
                                window.ppcartNavigate(response.redirect);
                            } else {
                                var intent = storePaymentIntentState(form_wrapper, response, intentFingerprint);
                                submitPaymentIntent(intent);
                            }
                        }
                    };

                    var createPaymentIntentNow = function() {
                        $.post(ppcart.ajax, paramObj, function(res) {
                            handleCreatePaymentIntentResponse(res);
                        });
                    };

                    if (is_subscription) {

                        if (!intent_id) {
                            createPaymentIntentNow();
                        } else {
                            submitPaymentIntent({
                                'clientSecret': clientSecret,
                                'intent_id': intent_id,
                                'checkout_ref': checkout_ref,
                                'amount': amount,
                                'prod_id':prod_id,
                                'ppcart_temp_order_id':ppcart_temp_order_id,
                                'ppcart_temp_order_token':ppcart_temp_order_token,
                                'formAction':formAction,
                                'directConfirmation':directConfirmation
                            });
                        }

                        return;
                    }

                    var preparedIntent = getPreparedPaymentIntent(form_wrapper, intentFingerprint);
                    if (preparedIntent) {
                        submitPaymentIntent(preparedIntent);
                        return;
                    }

                    var state = getCheckoutIntentState(form_wrapper);
                    if (state.pending && state.pendingFingerprint === intentFingerprint) {
                        state.pending.done(function(intent) {
                            var preparedIntent = getPreparedPaymentIntent(form_wrapper, intentFingerprint);

                            if (intent && preparedIntent) {
                                submitPaymentIntent(preparedIntent);
                            } else {
                                createPaymentIntentNow();
                            }
                        }).fail(function() {
                            createPaymentIntentNow();
                        });
                        return;
                    }

                    createPaymentIntentNow();

                }, checkoutDelay);

            });
        });

        $('.ppcart-cancel-sub').click(function(e) {
            e.preventDefault();

            if (confirm(ppcart_translate_frontend.confirm_cancel_sub)) {
                var ajaxurl = ppcart.ajax;
                var _this = $(this);
                var id = _this.data('id');
                var wp_nonce = jQuery("#ppcart_nonce").val();
                var subscriber_id = (_this.data('item-id')) ? _this.data('item-id') : $("#ppcart_payment_intent").val();
                var payment_method = jQuery("#ppcart_payment_method").val();
                var prod_id = jQuery("#ppcart_product_id").val();

                var data = {
                    'action': 'ppcart_unsubscribe_customer',
                    'prod_id': prod_id,
                    'subscription_id': subscriber_id,
                    'nonce': wp_nonce,
                    'id': id,
                    'payment_method': payment_method,
                };

                // We can also pass the url value separately from ajaxurl for front end AJAX implementations
                jQuery.post(ajaxurl, data, function(response) {
                    if (response == 'OK') {
                        alert(ppcart_translate_frontend.sub_cancel); //custom message
                        location.reload();
                    } else {
                        ppcart_show_inline_notice(_this, response);
                    }
                }).fail(function() {
                    ppcart_show_inline_notice(_this, ppcart_translate_frontend.try_again);
                });
            } else {
                return false;
            }
        });

        /**
         * Pause Start Subscription
         */
        $('.ppcart-pause-restart-sub').click(function(e){
            e.preventDefault();

            var confirmMessage = ppcart_translate_frontend.confirm_pause_sub;
            var successMessage = ppcart_translate_frontend.sub_paused;
            var type = $(this).data('action');

            if(type == 'started'){
                confirmMessage = ppcart_translate_frontend.confirm_activate_sub;
                successMessage = ppcart_translate_frontend.sub_started;
            }

            if (confirm(confirmMessage)) {
                var ajaxurl = ppcart.ajax;
                var _this = $(this);
                var id = _this.data('id');
                var wp_nonce	= jQuery("#ppcart_nonce").val();
                var payment_method	= jQuery("#ppcart_payment_method").val();
                var prod_id = jQuery("#ppcart_product_id").val();

                var data = {
                    'action': 'ppcart_pause_restart_subscription',
                    'prod_id': prod_id,
                    'nonce': wp_nonce,
                    'id': id,
                    'payment_method': payment_method,
                    'type':type,
                };

                // We can also pass the url value separately from ajaxurl for front end AJAX implementations
                jQuery.post(ajaxurl, data, function(response) {
                    if( response == 'OK' ){
                        alert(successMessage); //custom message
                        location.reload();
                    }else{
                        ppcart_show_inline_notice(_this, response);
                    }
                }).fail(function() {
                    ppcart_show_inline_notice(_this, ppcart_translate_frontend.try_again);
                });
            } else {
                return false;
            }
        });

        $('input.required, select.required, input[type="checkbox"].required, input[type="radio"].required').on('keyup change', async function () {
            var form = $(this).closest('form').parent().attr('id');
            let $this = "#"+form+" #express-pay-element";
            var errors = await ppcart_validate(form, false);

            if (errors) {
                $($this).css({
                    'pointer-events': 'none',
                    'opacity': '0.5'
                });
            }else{
                $($this).css({
                    'pointer-events': '',
                    'opacity': '1'
                });
            }
        });

        // Express Payment Onload
        function initialExpressPayment(form_wrapper) {
            if ($('.ppcart-stripe-express #express-pay-element', form_wrapper).length > 0) {
                $('.ppcart-stripe-express #express-pay-element', form_wrapper).each(function(){
                    $(this).hide();
                    let $this = form_wrapper+" #express-pay-element";
                    const elements = stripe.elements();
                    const form = form_wrapper.replace('#', '');
                    var product_name = $(form_wrapper + ' [name="ppcart_product_name"]').val();
                    var amount = Math.round(parseFloat($('input[name=ppcart_amount]', form_wrapper).val()) * 100);
                    var country = $('input[name=ppcart_currency_country_code]', form_wrapper).val().toUpperCase(),
                    currency = $('input[name=ppcart_currency_code]', form_wrapper).val().toLowerCase();

                    $($this).css({
                        'pointer-events': 'none',
                        'opacity': '0.5'
                    });

                    if(currency && country){
                        const paymentRequest = stripe.paymentRequest({
                            country: country,
                            currency: currency,
                            total: {
                                label: product_name,
                                amount: amount,
                            },
                            requestPayerName: true,
                            requestPayerEmail: true
                        });

                        ppcart_validate(form, false).then(errors => {
                            if (!errors) {
                                $($this).css({
                                    'pointer-events': '',
                                    'opacity': '1'
                                });
                            }
                        });

                        card[form_wrapper] = elements.create('paymentRequestButton', {
                            paymentRequest: paymentRequest,
                            style: {
                                paymentRequestButton: {
                                type: 'default',
                                theme: 'dark',
                                height: '45px',
                                },
                            },
                        });
                        paymentRequest.canMakePayment().then(result => {
                            console.log('Can make payment result ::', result);
                            if (result && result.link) {
                                // Link is supported
                                card[form_wrapper].mount($this);
                                $($this).show();
                            } else {
                                // Link is not supported (country issue)
                                $($this).hide();

                                // Show custom message or disable the button
                                var message = "Sorry, Express Payment is not supported in your region.";
                                // You can append this message to a specific element in your form or show it in a modal
                                $('#payment-method-message', form_wrapper).text(message).show();

                                // Optionally disable or hide other parts of the UI
                                // $('#ppcart_card_button', form_wrapper).prop('disabled', true);
                            }
                        }).catch(error => {
                            console.error('Error checking payment capability:', error);
                            $($this).hide();

                            // Optional: Show a different message for error scenarios
                            $('#payment-method-message', form_wrapper).text("An error occurred while processing your payment options. Please try again.").show();
                        });
                        paymentRequest.on('paymentmethod', async (ev) => {
                            try {
                                $($this).css({
                                    'pointer-events': 'none',
                                    'opacity': '0.5'
                                });
                                $('#ppcart_card_button', form_wrapper).addClass('running').attr('disabled', 'disabled');
                                // Validation
                                var errors = await ppcart_validate(form);
                                if (errors) {
                                   $($this).css({
                                        'pointer-events': '',
                                        'opacity': '1'
                                    });
                                    $('#ppcart_card_button', form_wrapper).removeClass('running').removeAttr("disabled");
                                    showCheckoutErrorSummary('#'+form, ppcart_translate_frontend.missing_required);
                                    focusFirstInvalidField('#'+form);
                                    return ev.complete('fail');
                                }
                                if(jQuery(".g-recaptcha", form_wrapper).length>0){
                                    var gcaptchasize = jQuery(".g-recaptcha", form_wrapper).attr("data-size");
                                    if (gcaptchasize == "invisible") {
                                        grecaptcha.ready(function() {
                                            grecaptcha.execute();
                                        });
                                    }
                                }
                                if ($(".ppcart-grtoken", form_wrapper).length > 0) {
                                    grecaptcha.ready(function() {
                                        var gsitekey = $(".ppcart-grtoken", form_wrapper).attr("data-sitekey");
                                        grecaptcha.execute(gsitekey, { action: 'submit' }).then(function(token) {
                                            $(".ppcart-grtoken", form_wrapper).val(token);
                                        });
                                    });
                                }
                                setTimeout(function() {
                                    var is_subscription = $('.ob-sub:checked', form_wrapper).length || ($('input[name="ppcart_product_option"]:checked', form_wrapper).data('installments') && !$('.ob-replace:checked', form_wrapper).length);
                                    var paramObj = $('#ppcart-payment-form', form_wrapper).serializeArray();
                                    var paymentMethod = ev.paymentMethod;
                                    paymentMethodId = paymentMethod['id'];
                                    paramObj.push({name: "action", value: "ppcart_create_payment_intent"});
                                    paramObj.push({name: "ppcart_payment_method_id", value: paymentMethodId});
                                    paramObj.find(input => input.name == 'pay-method').value = "stripe";

                                    if (!intent_id) {
                                        // create new intent if none found
                                        $.post(ppcart.ajax, paramObj, function(res) {
                                            var response = ppcart_parse_json_response(res);
                                            if ('undefined' !== typeof response.error) {
                                                alert(response.error);

                                                if ('undefined' !== typeof response.fields) {
                                                    $.each(response.fields, function(i, item) {
                                                        invalidate_field($('[name="' + item['field'] + '"]', form_wrapper), item['message'])
                                                    });
                                                }

                                                ev.complete('fail');
                                                $($this).css({
                                                    'pointer-events': '',
                                                    'opacity': '1'
                                                });
                                                $('#ppcart_card_button', form_wrapper).removeClass('running').removeAttr("disabled");
                                                return false;
                                            }

                                            response.paymentMethodId = paymentMethodId;
                                            if ('undefined' !== typeof response.redirect) {
                                                window.ppcartNavigate(response.redirect);
                                            } else {
                                                clientSecret = response.clientSecret;
                                                intent_id = response.intent_id;
                                                checkout_ref = response.checkout_ref;
                                                amount = response.amount;
                                                ppcart_temp_order_id = response.ppcart_temp_order_id;
                                                ppcart_temp_order_token = response.ppcart_temp_order_token;
                                                prod_id = response.prod_id;
                                                formAction = response.formAction;
                                                directConfirmation = response.directConfirmation;
                                                if (is_subscription) {
                                                    // Create the subscription
                                                    createSubscription(
                                                        checkout_ref,
                                                        paymentMethodId,
                                                        false,
                                                        form,
                                                        ev
                                                    );
                                                } else {
                                                    // create new order in db then send to stripe
                                                    $btn = $(form_wrapper + ' #ppcart_card_button').data('form-wrapper');
                                                    saveThenConfirm(response, $btn, true, ev);
                                                }
                                            }
                                        }).fail(function(jqXHR, textStatus, errorThrown) {
                                            ev.complete('fail');
                                            $($this).css('pointer-events', '');
                                            $('#ppcart_card_button', form_wrapper).removeClass('running').removeAttr("disabled");
                                            console.error('Error confirming the payment method:', textStatus, errorThrown);
                                            alert(ppcart_translate_frontend.unexpected_error);
                                        });
                                    } else {
                                        var intent = {
                                            'clientSecret': clientSecret,
                                            'intent_id': intent_id,
                                            'checkout_ref': checkout_ref,
                                            'amount': amount,
                                            'prod_id':prod_id,
                                            'ppcart_temp_order_id':ppcart_temp_order_id,
                                            'ppcart_temp_order_token':ppcart_temp_order_token,
                                            'formAction':formAction,
                                            'directConfirmation':directConfirmation,
                                            'paymentMethodId' : paymentMethodId
                                        };
                                        if (is_subscription) {
                                            // If a previous payment was attempted, get the lastest invoice
                                            const paymentRetry = getSubscriptionPaymentRetry(form);
                                            if (
                                                paymentRetry &&
                                                (paymentRetry.status === 'requires_payment_method' ||
                                                    paymentRetry.status === 'requires_action')
                                            ) {
                                                const isPaymentRetry = true;
                                                // create new payment method & retry payment on invoice with new payment method
                                                confirmSubscription(
                                                    intent,
                                                    isPaymentRetry,
                                                    paymentRetry.invoiceId,
                                                    form,
                                                    ev
                                                );
                                            } else {
                                                confirmSubscription(intent, false, false, form, ev);
                                            }
                                        } else {
                                            if ($('input[name=order_id]').length == 0) {
                                                // create new order in db then send to stripe
                                                $btn = $(form_wrapper + ' #ppcart_card_button').data('form-wrapper');
                                                saveThenConfirm(intent, $btn, true, ev);
                                            } else {
                                                if (!amount) {
                                                    paramObj['action'] = 'ppcart_update_payment_intent_amt';
                                                    paramObj['intent_id'] = intent.intent_id;
                                                    paramObj['ppcart_checkout_ref'] = intent.checkout_ref || '';
                                                    paramObj['ppcart_temp_order_id'] = intent.ppcart_temp_order_id || '';
                                                    paramObj['ppcart_temp_order_token'] = intent.ppcart_temp_order_token || '';
                                                    var failAmountUpdate = function(message) {
                                                        ev.complete('fail');
                                                        $('#ppcart_card_button', form_wrapper).removeClass('running').removeAttr('disabled');
                                                        alert(message || ppcart_translate_frontend.unexpected_error);
                                                    };
                                                    $.post(ppcart.ajax, paramObj, function(amt) {
                                                        var updatedAmount = $.trim(String(amt));
                                                        if (!updatedAmount || isNaN(updatedAmount)) {
                                                            failAmountUpdate(ppcart_parse_json_response(amt).error);
                                                            return;
                                                        }

                                                        amount = updatedAmount;
                                                        intent.amount = updatedAmount;
                                                        confirmCardPayment(intent, form, true, ev);
                                                    }).fail(function() {
                                                        failAmountUpdate();
                                                    });
                                                    return;
                                                }
                                                // create new order in db then send to stripe
                                                confirmCardPayment(intent, form, true, ev);
                                            }
                                        }
                                    }
                                }, 1000);
                            } catch (error) {
                                console.error('Error confirming the payment method:', error);
                                ev.complete('fail');
                                $($this).css('pointer-events', '');
                                $('#ppcart_card_button', form_wrapper).removeClass('running').removeAttr("disabled");
                                alert(ppcart_translate_frontend.unexpected_error);
                            }
                        });
                    }
                });
            }
        }

        function saveThenConfirm(intent, form_wrapper, isExpresspayment, ev) {
            confirmCardPayment(intent, form_wrapper, isExpresspayment, ev);
        }

        var subscriptionPaymentRetryStorageKey = 'ppcartSubscriptionPaymentRetry';

        function getSubscriptionCheckoutFingerprint(wrap_id) {
            var wrapperId = String(wrap_id || '').replace('#', '');
            var wrapper = document.getElementById(wrapperId);

            if (!wrapper) {
                return '';
            }

            return buildPaymentIntentFingerprint(
                '#' + wrapperId,
                [
                    'g-recaptcha-response',
                    'ppcart-access',
                    'ppcart-lead-captured',
                    'ppcart-nonce',
                    'ppcart_order_id'
                ]
            );
        }

        function getSubscriptionPaymentRetry(wrap_id) {
            var checkoutFingerprint = getSubscriptionCheckoutFingerprint(wrap_id);
            var retry = null;

            try {
                retry = JSON.parse(localStorage.getItem(subscriptionPaymentRetryStorageKey) || 'null');
            } catch (error) {
                retry = null;
            }

            if (
                !checkoutFingerprint ||
                !retry ||
                retry.checkoutFingerprint !== checkoutFingerprint ||
                !retry.invoiceId
            ) {
                clearSubscriptionPaymentRetry();
                return null;
            }

            return retry;
        }

        function createSubscription(checkoutRef, paymentMethodId, invoiceId, wrap_id, ev) {
            var f = document.getElementById(wrap_id);
            f = f.getElementsByTagName('form')[0];
            const checkoutFingerprint = getSubscriptionCheckoutFingerprint(wrap_id);
            const form = new FormData(f);
            form.set('action', 'ppcart_create_subscription');
            form.set('checkoutRef', checkoutRef);
            form.set('paymentMethodId', paymentMethodId);
            if (invoiceId) {
                form.set('invoiceId', invoiceId);
            }
            const params = new URLSearchParams(form);
            return (
                fetch(ppcart.ajax, {
                    method: 'post',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=utf-8',
                    },
                    body: params
                })
                .then((response) => {
                    return response.json();
                })
                // If the card is declined, display an error to the user.
                .then((result) => {
                    if (result && result.success === false && result.data) {
                        throw result.data.error || result.data.message || result.data;
                    }
                    if (result.error) {
                        // The card had an error when trying to attach it to a customer
                        throw result.error;
                    }
                    return result;
                })
                // Normalize the result to contain the object returned
                // by Stripe. Add the addional details we need.
                .then((result) => {
                    // Insert the token ID into the form so it gets submitted to the server
                    if ('undefined' !== typeof result.formAction) {
                        f.setAttribute('action', result.formAction);
                    }
                    ppcartAppendCheckoutCompletionFields(f, result.ppcart_order_id, result.ppcart_access);
                    return {
                        // Use the Stripe 'object' property on the
                        // returned result to understand what object is returned.
                        subscription: result,
                        paymentMethodId: paymentMethodId,
                        checkoutFingerprint: checkoutFingerprint,
                    };
                })
                // Some payment methods require a customer to do additional
                // authentication with their financial institution.
                // Eg: 2FA for cards.
                .then(handlePaymentThatRequiresCustomerAction)
                // If attaching this card to a Customer object succeeds,
                // but attempts to charge the customer fail. You will
                // get a requires_payment_method error.
                .then(handleRequiresPaymentMethod)
                // No more actions required. Provision your service for the user.
                .then(function() {
                    if(ev){
                        ev.complete('success');
                    }
                    f.submit();
                })
                .catch((error) => {
                    if(ev){
                        ev.complete('fail');
                    }
                    // An error has happened. Display the failure to the user here.
                    // We utilize the HTML element we created.
                    displayError(error, wrap_id);
                })
            );
        }

        function retryInvoiceWithNewPaymentMethod(
            checkoutRef,
            paymentMethodId,
            invoiceId,
            wrap_id,
            ev
        ) {
            var f = document.getElementById(wrap_id);
            f = f.getElementsByTagName('form')[0];
            const checkoutFingerprint = getSubscriptionCheckoutFingerprint(wrap_id);
            const form = new FormData(f);
            form.set('action', 'ppcart_create_subscription');
            form.set('checkoutRef', checkoutRef);
            form.set('paymentMethodId', paymentMethodId);
            if (invoiceId) {
                form.set('invoiceId', invoiceId);
            }
            const params = new URLSearchParams(form);
            return (
                fetch(ppcart.ajax, {
                    method: 'post',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=utf-8',
                    },
                    body: params
                })
                .then((response) => {
                    return response.json();
                })
                // If the card is declined, display an error to the user.
                .then((result) => {
                    if (result && result.success === false && result.data) {
                        throw result.data.error || result.data.message || result.data;
                    }
                    if (result.error) {
                        // The card had an error when trying to attach it to a customer
                        throw result;
                    }
                    return result;
                })
                // Normalize the result to contain the object returned
                // by Stripe. Add the addional details we need.
                .then((result) => {
                    return {
                        // Use the Stripe 'object' property on the
                        // returned result to understand what object is returned.
                        invoice: result,
                        paymentMethodId: paymentMethodId,
                        checkoutFingerprint: checkoutFingerprint,
                        isRetry: true,
                    };
                })
                // Some payment methods require a customer to be on session
                // to complete the payment process. Check the status of the
                // payment intent to handle these actions.
                .then(handlePaymentThatRequiresCustomerAction)
                // No more actions required. Provision your service for the user.
                .then(function() {
                    if(ev){
                        ev.complete('success');
                    }
                    //console.log('result: ' + $('input[name=order_id]').val());
                    f.submit();
                })
                .catch((error) => {
                    if(ev){
                        ev.complete('fail');
                    }
                    // An error has happened. Display the failure to the user here.
                    // We utilize the HTML element we created.
                    displayError(error, wrap_id);
                })
            );
        }

        function getSubscriptionPaymentConfirmation(subscription, invoice) {
            var latestInvoice = invoice || (subscription && subscription.latest_invoice) || null;
            var confirmationSecret = latestInvoice && latestInvoice.confirmation_secret;

            if (confirmationSecret && typeof confirmationSecret === 'object' && confirmationSecret.client_secret) {
                return {
                    clientSecret: confirmationSecret.client_secret,
                    status: confirmationSecret.status || ''
                };
            }

            var paymentIntent = latestInvoice && latestInvoice.payment_intent;

            if (paymentIntent && typeof paymentIntent === 'object') {
                return {
                    clientSecret: paymentIntent.client_secret || '',
                    status: paymentIntent.status || ''
                };
            }

            return null;
        }

        function paymentConfirmationNeedsCustomerAction(paymentConfirmation, subscription, isRetry) {
            if (!paymentConfirmation || !paymentConfirmation.clientSecret) {
                return false;
            }

            var status = paymentConfirmation.status;
            if (status === 'succeeded' || status === 'requires_capture') {
                return false;
            }

            // Invoice.confirmation_secret is { client_secret, type } — no PaymentIntent status.
            if (!status) {
                return true;
            }

            if (
                status === 'requires_action' ||
                status === 'requires_source_action' ||
                status === 'requires_confirmation' ||
                (isRetry === true && status === 'requires_payment_method')
            ) {
                return true;
            }

            return isRetry === true || !!(subscription && subscription.status === 'incomplete');
        }

        function storeSubscriptionPaymentRetry(checkoutFingerprint, subscription, status) {
            var latestInvoice = subscription && subscription.latest_invoice;

            if (!checkoutFingerprint || !latestInvoice || !latestInvoice.id) {
                return;
            }

            localStorage.setItem(subscriptionPaymentRetryStorageKey, JSON.stringify({
                checkoutFingerprint: checkoutFingerprint,
                invoiceId: latestInvoice.id,
                status: status || 'requires_action'
            }));
        }

        function clearSubscriptionPaymentRetry() {
            localStorage.removeItem(subscriptionPaymentRetryStorageKey);
            localStorage.removeItem('latestInvoiceId');
            localStorage.removeItem('latestInvoicePaymentIntentStatus');
        }

        function handlePaymentThatRequiresCustomerAction({
            subscription,
            invoice,
            priceId,
            paymentMethodId,
            checkoutFingerprint,
            isRetry,
        }) {
            let paymentConfirmation = getSubscriptionPaymentConfirmation(subscription, invoice);

            if (!paymentConfirmation) {
                if (isRetry === true || (subscription && subscription.status === 'incomplete')) {
                    throw { error: { message: 'Stripe did not return a client secret for this incomplete subscription.' } };
                }

                return { subscription, priceId, paymentMethodId };
            }

            if (paymentConfirmationNeedsCustomerAction(paymentConfirmation, subscription, isRetry)) {
                storeSubscriptionPaymentRetry(checkoutFingerprint, subscription, paymentConfirmation.status);

                // confirmPayment accepts any saved payment method type. The
                // Payment Element can save a Link method, which
                // confirmCardPayment rejects, leaving the invoice open.
                return stripe
                    .confirmPayment({
                        clientSecret: paymentConfirmation.clientSecret,
                        confirmParams: {
                            payment_method: paymentMethodId,
                            return_url: paymentElementReturnUrl(),
                        },
                        redirect: 'if_required',
                    })
                    .then((result) => {
                        if (result.error) {
                            throw result;
                        } else {
                            if (result.paymentIntent.status === 'succeeded') {
                                clearSubscriptionPaymentRetry();

                                // There's a risk of the customer closing the window before callback
                                // execution. To handle this case, set up a webhook endpoint and
                                // listen to invoice.paid. This webhook endpoint returns an Invoice.
                                return {
                                    priceId: priceId,
                                    subscription: subscription,
                                    invoice: invoice,
                                    paymentMethodId: paymentMethodId,
                                    checkoutFingerprint: checkoutFingerprint,
                                };
                            }
                        }
                    });
            } else {
                return { subscription, priceId, paymentMethodId };
            }
        }

        function handleRequiresPaymentMethod({
            subscription,
            invoice,
            paymentMethodId,
            priceId,
            checkoutFingerprint,
        }) {
            const paymentConfirmation = getSubscriptionPaymentConfirmation(subscription, invoice);

            if (subscription.status === 'active' || subscription.status === 'trialing') {
                clearSubscriptionPaymentRetry();
                return { subscription, priceId, paymentMethodId };
            }

            if (subscription.status === 'incomplete' && !paymentConfirmation) {
                throw { error: { message: 'Stripe did not return a client secret for the incomplete subscription.' } };
            }

            if (
                paymentConfirmation &&
                paymentConfirmation.status === 'requires_payment_method'
            ) {
                storeSubscriptionPaymentRetry(checkoutFingerprint, subscription, paymentConfirmation.status);
                throw { error: { message: 'Your card was declined.' } };
            } else {
                return { subscription, priceId, paymentMethodId };
            }
        }

        function confirmSubscription(intent, isPaymentRetry = false, invoiceId = false, form_wrapper=false, ev) {
            var customer_name = $('#first_name', '#'.form_wrapper).val() + ' ' + $('#last_name', '#'.form_wrapper).val(),
                customer_email = $('#email', '#'.form_wrapper).val();
            stripe.createPaymentMethod({
                type: 'card',
                card: card[form_wrapper],
                billing_details: {
                    name: customer_name,
                    email: customer_email,
                },
            })
                .then((result) => {
                    if (result.error) {
                        displayError(result, form_wrapper);
                    } else {
                        if (isPaymentRetry) {
                            // Update the payment method and retry invoice payment
                            retryInvoiceWithNewPaymentMethod(
                                intent.checkout_ref,
                                result.paymentMethod.id,
                                invoiceId,
                                form_wrapper,
                                ev
                            );
                        } else {
                            // Create the subscription
                            createSubscription(
                                intent.checkout_ref,
                                result.paymentMethod.id,
                                false,
                                form_wrapper,
                                ev
                            );
                        }
                    }
                });
        }

        function displayError(event, form_wrapper) {
            if (event.error) {
                alert(event.error.message);
            } else if (event) {
                alert(event);
            }
            var $errBtn = $('#ppcart_card_button', '#'+form_wrapper);
            $errBtn.removeClass('running').removeAttr("disabled");
            // Restore the button label a failed confirm left on "processing".
            if ('undefined' !== typeof originalText && originalText) {
                $errBtn.find('span.text').text(originalText);
            }
            $('#express-pay-element', '#'+form_wrapper).css('pointer-events', '');
        }

        // Payment Element helpers. The element mounts in Stripe's deferred-intent mode: the page only
        // asks the server for the amount, and the PaymentIntent (one-time) or SetupIntent (subscription)
        // is created when the buyer clicks Pay. A visit that ends without a click leaves nothing in Stripe.
        function getPaymentElementAppearance() {
            return {
                theme: 'stripe',
                variables: {
                    fontFamily: '"Helvetica Neue", Helvetica, sans-serif',
                    colorText: '#32325d',
                    colorDanger: '#e12c07'
                }
            };
        }

        function paymentElementReturnUrl() {
            return window.location.href;
        }

        // The reCAPTCHA token changes on every click; it is not part of the checkout.
        function buildPaymentElementFingerprint(form) {
            return buildPaymentIntentFingerprint(form, ['g-recaptcha-response']);
        }

        function hasMountedPaymentElement(formId) {
            return !!paymentElements[formId] && !!paymentElement[formId] &&
                $('#' + formId + ' #card-element').find('iframe').length > 0;
        }

        function schedulePaymentElementRefresh(form) {
            form = form.charAt(0) === '#' ? form : '#' + form;
            var state = getCheckoutIntentState(form);

            // The submit path reconciles the amount itself before confirming.
            if (state.confirmInFlight) {
                return;
            }

            clearTimeout(state.peRefreshTimer);
            state.peRefreshTimer = setTimeout(function() {
                mountPaymentElement(form);
            }, 300);
        }

        // Mount the element, or update the amount of the mounted one. Creates nothing in Stripe.
        function mountPaymentElement(form) {
            form = form.charAt(0) === '#' ? form : '#' + form;
            var formId = form.replace('#', '');
            var state = getCheckoutIntentState(formId);

            // Don't touch the element under an in-flight confirm.
            if (state.confirmInFlight) {
                return;
            }

            var method = $('[name="pay-method"]:checked', form).val();
            if (method && method !== 'stripe') {
                return;
            }

            if ($('.ppcart-stripe #card-element', form).length === 0) {
                return;
            }

            var mountSelector = '#' + formId + ' #card-element';
            var mode = isSubscriptionCheckout(form) ? 'setup' : 'payment';
            var fingerprint = buildPaymentElementFingerprint(form);

            // Nothing relevant changed (e.g. popup reopen), or the same request is already on its way.
            if (state.peFingerprint === fingerprint && state.peDeferred && state.peDeferred.mode === mode && hasMountedPaymentElement(formId)) {
                return;
            }
            if (state.pePendingFingerprint === fingerprint) {
                return;
            }

            var paramObj = $('#ppcart-payment-form', form).serializeArray();
            paramObj.push(
                { name: "action", value: "ppcart_create_payment_intent" },
                // Ask only for the amount and currency to mount with.
                { name: "ppcart_pe_deferred", value: "1" }
            );

            // Track this request so a stale response does not overwrite a newer one.
            var mountToken = (state.peMountToken || 0) + 1;
            state.peMountToken = mountToken;
            state.pePendingFingerprint = fingerprint;

            $.post(ppcart.ajax, paramObj, function(res) {
                var response = ppcart_parse_json_response(res);

                if (state.peMountToken !== mountToken || state.confirmInFlight) {
                    return;
                }

                if (!response || 'undefined' !== typeof response.error || response.deferred !== '1') {
                    return;
                }

                var amountCents = parseInt(response.amount_cents, 10);
                var currency = String(response.currency || '').toLowerCase();

                if (!currency) {
                    return;
                }

                state.peFingerprint = fingerprint;

                // A free total has nothing to charge; the submit handler saves that order without Stripe.
                if (mode === 'payment' && !(amountCents > 0)) {
                    return;
                }

                var deferred = state.peDeferred;

                // Same kind of checkout: keep the card details the buyer typed and update only the amount.
                if (deferred && deferred.mode === mode && deferred.currency === currency && hasMountedPaymentElement(formId)) {
                    if (mode === 'payment' && deferred.amountCents !== amountCents) {
                        paymentElements[formId].update({ amount: amountCents });
                        deferred.amountCents = amountCents;
                    }
                    return;
                }

                if (paymentElement[formId]) {
                    try { paymentElement[formId].unmount(); } catch (e) {}
                }

                var options = {
                    mode: mode,
                    currency: currency,
                    // Reuse-capable methods only; the server puts the same list on the intent.
                    paymentMethodTypes: ['card', 'link'],
                    appearance: getPaymentElementAppearance()
                };

                if (mode === 'payment') {
                    options.amount = amountCents;
                    // Off-session upsells charge this payment method later.
                    options.setupFutureUsage = 'off_session';
                }

                paymentElements[formId] = stripe.elements(options);
                state.peDeferred = {
                    mode: mode,
                    amountCents: amountCents,
                    currency: currency
                };

                // Name/email come from the checkout form; hide them here but keep other fields 'auto' for Link.
                paymentElement[formId] = paymentElements[formId].create('payment', {
                    fields: {
                        billingDetails: {
                            name: 'never',
                            email: 'never'
                        }
                    }
                });

                // Tag the container so PE-specific CSS can neutralize fixed Card Element heights.
                $(mountSelector).addClass('ppcart-payment-element');

                paymentElement[formId].mount(mountSelector);

                // A new element starts empty.
                stripeCardComplete[formId] = false;
                updateSubmitButtonState(form);

                paymentElement[formId].on('change', function(event) {
                    stripeCardComplete[formId] = !!event.complete;
                    updateSubmitButtonState(form);
                });
            }).always(function() {
                if (state.peMountToken === mountToken) {
                    state.pePendingFingerprint = '';
                }
            });
        }

        function paymentElementBillingDetails() {
            var name = $('#first_name').val() + ' ' + $('#last_name').val();
            var email = $('#email').val();
            var details = {};
            if ($.trim(name)) {
                details.name = $.trim(name);
            }
            if (email) {
                details.email = email;
            }
            return details;
        }

        function failPaymentElementSubmit(wrap_id, error) {
            getCheckoutIntentState(wrap_id).confirmInFlight = false;
            displayError(error, wrap_id);
        }

        // The buyer clicked Pay: validate the element, create the intent, then confirm.
        function submitPaymentElement(form, wrap_id, isSubscription) {
            var state = getCheckoutIntentState(wrap_id);
            var elements = paymentElements[wrap_id];
            var deferred = state.peDeferred;
            var mode = isSubscription ? 'setup' : 'payment';

            if (!elements || !deferred || deferred.mode !== mode || !hasMountedPaymentElement(wrap_id)) {
                // The element is not ready for this checkout yet; (re)mount and ask to retry.
                var $payBtn = $('#ppcart_card_button', form);
                mountPaymentElement(form);
                $payBtn.removeClass('running').removeAttr("disabled");
                $payBtn.find('span.text').text(originalText);
                updateSubmitButtonState(form);
                showCheckoutErrorSummary(form, ppcart_translate_frontend.payment_not_ready);
                return;
            }

            // Hold the element steady while the confirm is in flight.
            state.confirmInFlight = true;

            // Stripe requires submit() before the intent is created. It validates the element.
            elements.submit().then(function(result) {
                if (result.error) {
                    failPaymentElementSubmit(wrap_id, result);
                    return;
                }

                createPaymentElementIntent(form, wrap_id, mode, function(intent) {
                    alignPaymentElementAmount(elements, deferred, intent, wrap_id, function() {
                        confirmPaymentElement(intent, wrap_id, elements);
                    });
                });
            }, function() {
                failPaymentElementSubmit(wrap_id, ppcart_translate_frontend.try_again);
            });
        }

        // Create the PaymentIntent (one-time) or SetupIntent (subscription) for this click.
        function createPaymentElementIntent(form, wrap_id, mode, done) {
            var state = getCheckoutIntentState(wrap_id);
            var fingerprint = buildPaymentElementFingerprint(form);
            var existing = state.peIntent;

            // A retry of the same checkout (e.g. after a declined card) reuses its intent.
            if (existing && existing.clientSecret && existing.mode === mode && state.peIntentFingerprint === fingerprint) {
                done(existing);
                return;
            }

            var paramObj = $('#ppcart-payment-form', form).serializeArray();
            if (mode === 'setup') {
                paramObj.push({ name: "action", value: "ppcart_create_setup_intent" });
            } else {
                paramObj.push(
                    { name: "action", value: "ppcart_create_payment_intent" },
                    { name: "ppcart_pe_confirm", value: "1" }
                );
            }

            $.post(ppcart.ajax, paramObj, function(res) {
                var response = ppcart_parse_json_response(res);

                if (!response || 'undefined' !== typeof response.error) {
                    if (response && 'undefined' !== typeof response.fields) {
                        $.each(response.fields, function(i, item) {
                            invalidate_field($('[name="' + item['field'] + '"]', form), item['message']);
                        });
                    }
                    failPaymentElementSubmit(wrap_id, (response && response.error) || ppcart_translate_frontend.try_again);
                    return;
                }

                if ('undefined' !== typeof response.redirect) {
                    window.ppcartNavigate(response.redirect);
                    return;
                }

                if (!response.clientSecret) {
                    failPaymentElementSubmit(wrap_id, ppcart_translate_frontend.try_again);
                    return;
                }

                state.peIntentFingerprint = fingerprint;
                state.peIntent = {
                    'mode': mode,
                    'clientSecret': response.clientSecret,
                    'intent_id': response.intent_id,
                    'checkout_ref': response.checkout_ref,
                    'amount': response.amount,
                    'amountCents': parseInt(response.amount_cents, 10),
                    'prod_id': response.prod_id,
                    'ppcart_temp_order_id': response.ppcart_temp_order_id,
                    'ppcart_temp_order_token': response.ppcart_temp_order_token,
                    'formAction': response.formAction,
                    'directConfirmation': response.directConfirmation,
                    'is_setup_intent': response.is_setup_intent
                };

                clientSecret = response.clientSecret;
                intent_id = response.intent_id;
                checkout_ref = response.checkout_ref;
                amount = response.amount;
                ppcart_temp_order_id = response.ppcart_temp_order_id;
                ppcart_temp_order_token = response.ppcart_temp_order_token;
                prod_id = response.prod_id;
                formAction = response.formAction;
                directConfirmation = response.directConfirmation;

                done(state.peIntent);
            }).fail(function() {
                failPaymentElementSubmit(wrap_id, ppcart_translate_frontend.try_again);
            });
        }

        // The server amount is the charge. If the total changed since the last refresh,
        // give the element the same amount and validate it again before confirming.
        function alignPaymentElementAmount(elements, deferred, intent, wrap_id, done) {
            if (intent.mode !== 'payment' || !(intent.amountCents > 0) || intent.amountCents === deferred.amountCents) {
                done();
                return;
            }

            // Stripe finishes an update with a promise or an "update-end" event, depending on its version.
            var resubmitted = false;
            var resubmit = function() {
                if (resubmitted) {
                    return;
                }
                resubmitted = true;

                elements.submit().then(function(result) {
                    if (result.error) {
                        failPaymentElementSubmit(wrap_id, result);
                        return;
                    }
                    done();
                }, function() {
                    failPaymentElementSubmit(wrap_id, ppcart_translate_frontend.try_again);
                });
            };

            if (typeof elements.on === 'function') {
                elements.on('update-end', resubmit);
            }

            var updating = elements.update({ amount: intent.amountCents });
            deferred.amountCents = intent.amountCents;

            if (updating && typeof updating.then === 'function') {
                updating.then(resubmit, resubmit);
            }
            setTimeout(resubmit, 3000);
        }

        function confirmPaymentElement(intent, wrap_id, elements) {
            var state = getCheckoutIntentState(wrap_id);
            // Use the submit-captured element group; fall back to the live one.
            elements = elements || paymentElements[wrap_id];

            if (!elements || !intent || !intent.clientSecret) {
                failPaymentElementSubmit(wrap_id, ppcart_translate_frontend.missing_required);
                return;
            }

            var confirmParams = {
                return_url: paymentElementReturnUrl(),
                payment_method_data: {
                    billing_details: paymentElementBillingDetails()
                }
            };

            if (intent.mode === 'setup' || intent.is_setup_intent === '1') {
                stripe.confirmSetup({
                    elements: elements,
                    clientSecret: intent.clientSecret,
                    confirmParams: confirmParams,
                    redirect: 'if_required'
                }).then(function(result) {
                    state.confirmInFlight = false;
                    if (result.error) {
                        displayError(result, wrap_id);
                        return;
                    }
                    // Bridge to the existing subscription flow using the confirmed method.
                    createSubscription(
                        intent.checkout_ref,
                        result.setupIntent.payment_method,
                        false,
                        wrap_id
                    );
                });
                return;
            }

            stripe.confirmPayment({
                elements: elements,
                clientSecret: intent.clientSecret,
                confirmParams: confirmParams,
                redirect: 'if_required'
            }).then(function(result) {
                state.confirmInFlight = false;
                if (result.error) {
                    displayError(result, wrap_id);
                    return;
                }
                completePaymentElementPayment(result.paymentIntent, intent, wrap_id);
            });
        }

        // Mirrors confirmCardPayment's success continuation for the Payment Element.
        function completePaymentElementPayment(paymentIntent, intent, wrap_id) {
            var paramObj = {};
            $.each($('#ppcart-payment-form').serializeArray(), function(_, kv) {
                if (kv.name != 'ppcart-orderbump[]') {
                    paramObj[kv.name] = kv.value;
                }
            });
            $('input[name="ppcart-orderbump[]"]').each(function(key, value) {
                if (this.checked) {
                    paramObj['ppcart-orderbump[' + key + ']'] = $(this).val();
                }
            });
            if (intent.ppcart_temp_order_id) {
                paramObj['ppcart_temp_order_id'] = intent.ppcart_temp_order_id;
            }
            if (intent.ppcart_temp_order_token) {
                paramObj['ppcart_temp_order_token'] = intent.ppcart_temp_order_token;
            }
            // The server maps this opaque reference to the Stripe customer; the browser never sends a customer ID.
            paramObj['ppcart_checkout_ref'] = intent.checkout_ref;
            paramObj['intent_id'] = intent.intent_id;
            paramObj['amount'] = intent.amount;

            var completeConfirmedPayment = function(response, verifyTempOrder) {
                if (!paymentIntent) {
                    return;
                }
                var data = {
                    'paymentIntent': paymentIntent,
                    'action': 'ppcart_update_stripe_order_status',
                    'response': response,
                    'token': response.ppcart_access || intent.ppcart_access || '',
                    'intent_id': intent.intent_id,
                    'ppcart-nonce': $('input[name=ppcart-nonce]').val()
                };
                if (verifyTempOrder && intent.ppcart_temp_order_id) {
                    data['ppcart_temp_order_id'] = intent.ppcart_temp_order_id;
                }
                if (verifyTempOrder && intent.ppcart_temp_order_token) {
                    data['ppcart_temp_order_token'] = intent.ppcart_temp_order_token;
                }
                if (jQuery('input[name="ppcart-auto-login"]').length == 1) {
                    data['ppcart-auto-login'] = 1;
                }
                $.post(ppcart.ajax, data, function(res) {
                    var response = ppcart_parse_json_response(res);
                    if (response.error) {
                        alert(response.error);
                        $('#ppcart_card_button', '#' + wrap_id).find('span.text').text(originalText);
                        $('#ppcart_card_button', '#' + wrap_id).removeClass('running').removeAttr('disabled');
                        return;
                    }
                    var form = document.getElementById(wrap_id);
                    form = form.getElementsByTagName('form')[0];
                    if ('undefined' !== typeof response.formAction) {
                        form.setAttribute('action', response.formAction);
                    }
                    var orderId = response.order_id || response.ppcart_order_id || response.ppcart_temp_order_id;
                    ppcartAppendCheckoutCompletionFields(form, orderId, data.token);
                    var hiddenInput2 = document.createElement('input');
                    hiddenInput2.setAttribute('type', 'hidden');
                    hiddenInput2.setAttribute('name', 'intent_id');
                    hiddenInput2.setAttribute('value', intent.intent_id);
                    form.appendChild(hiddenInput2);
                    if (intent.amount == false) {
                        intent.amount = response.amount;
                    }
                    form.submit();
                });
            };

            if (intent.ppcart_temp_order_id && intent.formAction) {
                completeConfirmedPayment({
                    'order_id': intent.ppcart_temp_order_id,
                    'amount': intent.amount,
                    'formAction': intent.formAction,
                    'directConfirmation': intent.directConfirmation
                }, true);
                return;
            }

            $.post(ppcart.ajax, paramObj, function(res) {
                var response = ppcart_parse_json_response(res);
                if ('error' in response) {
                    alert(response.error);
                    if ('undefined' !== typeof response.fields) {
                        $.each(response.fields, function(i, item) {
                            invalidate_field($('[name="' + item['field'] + '"]'), item['message']);
                        });
                    }
                    $('#ppcart_card_button', '#'+wrap_id).find('span.text').text(originalText);
                    $('#ppcart_card_button', '#'+wrap_id).removeClass('running').removeAttr("disabled");
                    return false;
                } else {
                    completeConfirmedPayment(response, false);
                }
            });
        }

        function confirmCardPayment(intent, wrap_id, isExpresspayment, ev) {
            var customer_name = $('#first_name').val() + ' ' + $('#last_name').val(),
                customer_email = $('#email').val();
            var confirmCardPaymentCall;
            if(isExpresspayment){
                confirmCardPaymentCall = stripe.confirmCardPayment(
                    intent.clientSecret,
                    {payment_method: intent.paymentMethodId},
                    {handleActions: false}
                );
            }else{
                confirmCardPaymentCall = stripe.confirmCardPayment(intent.clientSecret, {
                    payment_method: {
                        card: card[wrap_id],
                        billing_details: {
                            name: customer_name,
                            email: customer_email,
                        },
                    },
                    setup_future_usage: 'off_session'
                })
            }
            confirmCardPaymentCall.then(function(result) {
                if (result.error) {
                    // Display error.message in your UI.
                    if(isExpresspayment){
                        ev.complete('fail');
                        $('#express-pay-element', '#'+wrap_id).css('pointer-events', '');
                        $('#ppcart_card_button', '#'+wrap_id).removeClass('running').removeAttr("disabled");
                    }else{
                        displayError(result, wrap_id);
                    }
                } else {
                    var paramObj = {};
                    $.each($('#ppcart-payment-form').serializeArray(), function(_, kv) {
                        if (kv.name != 'ppcart-orderbump[]') {
                            paramObj[kv.name] = kv.value;
                            if (kv.name == 'pay-method') {
                                if(isExpresspayment){
                                    paramObj[kv.name] = "stripe";
                                }
                            }
                        }
                    });
                    $('input[name="ppcart-orderbump[]"]').each(function(key, value) {
                        if (this.checked) {
                            paramObj['ppcart-orderbump[' + key + ']'] = $(this).val();
                        }
                    });
                    if (intent.ppcart_temp_order_id) {
                        paramObj['ppcart_temp_order_id'] = intent.ppcart_temp_order_id;
                    }
                    if (intent.ppcart_temp_order_token) {
                        paramObj['ppcart_temp_order_token'] = intent.ppcart_temp_order_token;
                    }
                    paramObj['ppcart_checkout_ref'] = intent.checkout_ref;
                    paramObj['intent_id'] = intent.intent_id;
                    paramObj['amount'] = intent.amount;
                    var completeConfirmedPayment = function(response, verifyTempOrder) {
                        if (result.paymentIntent) {
                            var data = {
                                'paymentIntent': result.paymentIntent,
                                'action': 'ppcart_update_stripe_order_status',
                                'response': response,
                                'token': response.ppcart_access || intent.ppcart_access || '',
                                'intent_id': intent.intent_id,
                                'ppcart-nonce': $('input[name=ppcart-nonce]').val(),
                            };
                            if (verifyTempOrder && intent.ppcart_temp_order_id) {
                                data['ppcart_temp_order_id'] = intent.ppcart_temp_order_id;
                            }
                            if (verifyTempOrder && intent.ppcart_temp_order_token) {
                                data['ppcart_temp_order_token'] = intent.ppcart_temp_order_token;
                            }
                            if (jQuery('input[name="ppcart-auto-login"]').length == 1) {
                                data['ppcart-auto-login'] = 1;
                            }
                            $.post(ppcart.ajax, data, function(res) {
                                var response = ppcart_parse_json_response(res);
                                if (response.error) {
                                    if (isExpresspayment) {
                                        ev.complete('fail');
                                    }
                                    alert(response.error);
                                    $('#ppcart_card_button', '#' + wrap_id).find('span.text').text(originalText);
                                    $('#ppcart_card_button', '#' + wrap_id).removeClass('running').removeAttr('disabled');
                                    return;
                                }
                                if (isExpresspayment) {
                                    ev.complete('success');
                                }
                                var form = document.getElementById(wrap_id);
                                form = form.getElementsByTagName('form')[0];
                                if ('undefined' !== typeof response.formAction) {
                                    form.setAttribute('action', response.formAction);
                                }
                                var orderId = response.order_id || response.ppcart_order_id || response.ppcart_temp_order_id;
                                ppcartAppendCheckoutCompletionFields(form, orderId, data.token);
                                var hiddenInput2 = document.createElement('input');
                                hiddenInput2.setAttribute('type', 'hidden');
                                hiddenInput2.setAttribute('name', 'intent_id');
                                hiddenInput2.setAttribute('value', intent.intent_id);
                                form.appendChild(hiddenInput2);
                                if (intent.amount == false) {
                                    intent.amount = response.amount
                                }
                                form.submit();
                                //}
                            });
                        }
                    };

                    if (intent.ppcart_temp_order_id && intent.formAction) {
                        completeConfirmedPayment({
                            'order_id': intent.ppcart_temp_order_id,
                            'amount': intent.amount,
                            'formAction': intent.formAction,
                            'directConfirmation': intent.directConfirmation
                        }, true);
                        return;
                    }

                    $.post(ppcart.ajax, paramObj, function(res) {
                        var response = ppcart_parse_json_response(res);
                        if ('error' in response) {
                            alert(response.error);
                            if ('undefined' !== typeof response.fields) {
                                $.each(response.fields, function(i, item) {
                                    invalidate_field($('[name="' + item['field'] + '"]'), item['message'])
                                });
                            }
                            if(isExpresspayment){
                                ev.complete('fail');
                            }
                            $('#ppcart_card_button', '#'+wrap_id).find('span.text').text(originalText);
                            $('#ppcart_card_button', '#'+wrap_id).removeClass('running').removeAttr("disabled");
                            return false;
                        } else {
                            completeConfirmedPayment(response, false);
                        }
                    });
                }
            });
        }

        // Handle paypal form submission.
        $(document).on('ppcart/orderform/submit', '#ppcart-payment-form', function(event) {
            if (window.ppcartPaypalOnpageReady) { return; }

            var form = '#' + $(this).parent().attr('id');
            if ($('.pay-methods', form).length > 0 && $('[name="pay-method"]:checked', form).val() != 'paypal') {
                return false;
            }
            var paramObj = $('#ppcart-payment-form', form).serializeArray();

            paramObj.push(
                { name: "ppcart_page_id", value: ppcart.page_id },
                { name: "action", value: "ppcart_paypal_request" },
                { name: "cancel_url", value: window.ppcartReturnUrl() }
            );

            //var is_subscription = $('input[name="ppcart_product_option"]:checked').data('installments');
            $.post(ppcart.ajax, paramObj, function(res) {
                var response = ppcart_parse_json_response(res);
                if ('undefined' !== typeof response.error) {
                    alert(response.error);
                    $('#ppcart_card_button', form).removeClass('running').removeAttr("disabled");
                } else {
                    window.ppcartNavigate(response.url);
                }
            });
        });
    });

    /**
     * My Account page tabs nested
     *
     * The navigation uses the ARIA tabs pattern: the selected tab carries
     * aria-selected="true" and is the only tab in the Tab order (roving
     * tabindex); arrow keys, Home and End move between tabs.
     */
    function ppcart_account_tab_scope(tab) {
        var account = jQuery(tab).closest('.ppcart-account-list, .ppcart-my-account');

        return account.length ? account : jQuery(document);
    }

    function ppcart_account_tab_panel_id(tab) {
        var tab_id = jQuery(tab).attr('href') || '';

        return tab_id.charAt(0) === '#' ? tab_id.substring(1) : tab_id;
    }

    function ppcart_select_account_tab(tab, focus) {
        var $tab = jQuery(tab);
        var tab_id = ppcart_account_tab_panel_id($tab);
        var account = ppcart_account_tab_scope($tab);

        if (!tab_id) {
            return;
        }

        account.find('.ppcart-nav-tabs li a')
            .removeClass('active')
            .attr('aria-selected', 'false')
            .attr('tabindex', '-1');
        account.find('.tabcontent').removeClass('active');

        $tab.addClass('active').attr('aria-selected', 'true').attr('tabindex', '0');
        account.find('#' + tab_id).addClass('active');

        if (focus) {
            $tab.trigger('focus');
        }
    }

    jQuery('.ppcart-nav-tabs').each(function() {
        var $tabs = jQuery(this).find('li a');
        var $selected = $tabs.filter('.active').first();

        if (!$selected.length) {
            $selected = $tabs.first();
        }

        $tabs.each(function() {
            var $tab = jQuery(this);
            var panel_id = ppcart_account_tab_panel_id($tab);
            var $panel = panel_id ? ppcart_account_tab_scope($tab).find('#' + panel_id) : jQuery();

            $tab.attr('tabindex', this === $selected.get(0) ? '0' : '-1');

            if (!$panel.length) {
                $tab.removeAttr('aria-controls');
            }
        });
    });

    // A panel block rendered without a matching tab is not a tab panel.
    jQuery('.tabcontent[role="tabpanel"]').each(function() {
        var labelled_by = jQuery(this).attr('aria-labelledby');

        if (labelled_by && !document.getElementById(labelled_by)) {
            jQuery(this).removeAttr('role').removeAttr('aria-labelledby');
        }
    });

     jQuery('.ppcart-nav-tabs li a').click(function(event) {
        event.preventDefault();

        ppcart_select_account_tab(this, false);

        return false;
    })

    jQuery('.ppcart-nav-tabs li a').on('keydown', function(event) {
        var $tabs = jQuery(this).closest('.ppcart-nav-tabs').find('li a');
        var index = $tabs.index(this);
        var target = -1;

        switch (event.key) {
            case 'ArrowRight':
            case 'ArrowDown':
                target = (index + 1) % $tabs.length;
                break;
            case 'ArrowLeft':
            case 'ArrowUp':
                target = (index - 1 + $tabs.length) % $tabs.length;
                break;
            case 'Home':
                target = 0;
                break;
            case 'End':
                target = $tabs.length - 1;
                break;
            case ' ':
            case 'Spacebar':
                event.preventDefault();
                ppcart_select_account_tab(this, false);
                return;
            default:
                return;
        }

        event.preventDefault();
        ppcart_select_account_tab($tabs.get(target), true);
    });

    /**
     * Tabs left aligned on my account page
     */
    jQuery('ul.tabs-left li.tablinks').click(function() {
        var tab_id = jQuery(this).attr('data-tab');

        jQuery('ul.tabs-left li.tablinks').removeClass('active');
        jQuery('.tabcontent').removeClass('active');

        jQuery(this).addClass('active');
        jQuery("#" + tab_id).addClass('active');
    })

    /** Edit profile in my account */

    jQuery("#ppcart-edit-profile").click(function(){
        jQuery(".ep_disabled").prop('disabled',false);
        jQuery(".ep_disabled").addClass('enable-input');
        jQuery("#ppcart-edit-profile-cancel, #ppcart-all-subscription-address-wrap").show();
        jQuery("#ppcart-new-password, #ppcart-confirm-new-password").show();
        jQuery(this).hide();
        jQuery("#ppcart-update-profile").show();
    });

    jQuery("#ppcart-edit-profile-cancel").click(function(){
        cancelEditProfile();
    });

    jQuery("#ppcart-update-profile").click(function(){
        jQuery("#ppcart-loader").show();
        jQuery(this).prop('disabled',true);
        var formData = jQuery('#ppcart-update-profile-form').serialize();

        let paramObj = {
            'action': 'ppcart_update_user_profile',
            'form_data':formData,
            'nonce': jQuery('#ppcart_profile_nonce').val()
        };

        $.post(ppcart.ajax, paramObj, function (res) {
            if ('undefined' !== typeof res.error) {
                jQuery("#ppcart-profile-alert").text(res.error).addClass('alert-error');
            } else {
                jQuery("#ppcart-profile-alert").removeClass('alert-error');
                jQuery("#ppcart-profile-alert").text(res.message).addClass('alert-success');
                cancelEditProfile();
            }
            jQuery("#ppcart-update-profile").prop('disabled',false);
            jQuery("#ppcart-loader").hide();
        });

    });

    function cancelEditProfile(){
        jQuery(".ep_disabled").removeClass('enable-input');
        jQuery(".ep_disabled").prop('disabled',true);
        jQuery("#ppcart-edit-profile-cancel, #ppcart-all-subscription-address-wrap").hide();
        jQuery("#ppcart-edit-profile").show();
        jQuery("#ppcart-new-password, #ppcart-confirm-new-password").hide();
        jQuery("#ppcart-update-profile").hide();
        jQuery("#ppcart-profile-alert").remove();
    }

})(jQuery);
