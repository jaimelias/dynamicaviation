<?php

#[AllowDynamicProperties]
class Dynamic_Aviation_Estimate_Table {

    public function __construct($utilities) {
        $this->utilities = $utilities;
        $this->get = (object) [];
        add_action('init', array($this, 'init'));
	}

    public function init()
    {
        $this->current_language = current_language();
        $this->home_lang = home_lang();
        add_filter('dy_aviation_aircrafts_table', array($this, 'template'));
    }

    public function set_params(): void
    {
        $this->get = (object) Dynamic_Aviation_Params::group('flight_details');
        $route = Dynamic_Aviation_Utilities::resolve_route();
        if ($route !== null) {
            $this->get->aircraft_origin = $route->aircraft_origin;
            $this->get->aircraft_destination = $route->aircraft_destination;
        }
    }

    public function obj_to_inputs()
    {
        $output = '';
        $obj = clone $this->get;
        $obj->start_itinerary = Dynamic_Aviation_Utilities::itinerary((array) $this->get);
        $obj->end_itinerary = Dynamic_Aviation_Utilities::itinerary((array) $this->get, true);
        $output .= "\r\n";

        foreach($obj as $key => $value)
        {
            $output .= '<input value="'.esc_attr($value).'" name="'.esc_attr($key).'" class="'.esc_attr($key).'" />';
            $output .= "\r\n";
        }


        return $output;
    }




    public function not_found()
    {
        return '<p>'.esc_html(__('The requested quote is not available in our website yet. Please contact our sales team for an immediate answer.', 'dynamicaviation')).'</p>';

    }

    public function pax_template()
    {
        return '<p class="large"><strong>'.esc_html(__('Passengers', 'dynamicaviation')).':</strong> <span class="linkcolor">'.esc_html($this->get->pax_num).'</span></p>';
    }

    public function table_container($rows)
    {
        $content = null;

        if ($rows) {
            $tripLabel = ($this->get->aircraft_flight === 0)
                ? sprintf(__('One-way (%s)', 'dynamicaviation'), currency_name())
                : sprintf(__('Round Trip (%s)', 'dynamicaviation'), currency_name());

            $content = sprintf(
                '<hr/>' .
                '<table class="bottom-40 pure-table pure-table-bordered pure-table-striped text-center instant_quote_table small width-100">' .
                    '<thead>' .
                        '<tr>' .
                            '<th class="aviation-desktop-only" scope="col" colspan="2">%1$s</th>' .
                            '<th class="aviation-mobile-only" scope="col">%1$s</th>' .
                            '<th class="aviation-desktop-only" scope="col">%2$s</th>' .
                            '<th scope="col" colspan="2">%3$s</th>' .
                        '</tr>' .
                    '</thead>' .
                    '<tbody>%4$s</tbody>' .
                '</table>',
                esc_html(__('Flights', 'dynamicaviation')),
                esc_html(__('Duration', 'dynamicaviation')),
                esc_html($tripLabel),
                $rows
            );
        }

        return $content;
    }

    public function iterate_rows(WP_Post $post): string
    {
        $quote = Dynamic_Aviation_Utilities::quote($post, (array) $this->get);
        if (!$quote) return '';

        $flight_array = $quote['aircraft'];
        $aircraft_url = esc_url($flight_array['aircraft_url']);
        $seats = $flight_array['aircraft_seats'];
        $weight_allowed = esc_html($flight_array['aircraft_weight']);
        $price = $quote['price'];
        $fees_per_person = $quote['fees_per_person'];
        $base_fees = $quote['base_fees'];
        $duration_in_hours = $this->utilities->convertNumberToTime($quote['duration']);
        $thumbnail   = get_the_post_thumbnail(
            $post->ID,
            [100, 100],
            ['class' => 'img-responsive', 'alt' => esc_attr($flight_array['title'])]
        );

        // Aircraft column
        $thumbnail_link = sprintf('<a href="%s">%s</a>', $aircraft_url, $thumbnail);
        $aircraft_col = sprintf('<span class="aviation-mobile-only">%s<br/></span>', $thumbnail_link);

        $aircraft_type = $this->utilities->aircraft_type(aviation_field('aircraft_type', $post->ID));
        $aircraft_col .= sprintf(
            '<a class="strong" href="%1$s">%2$s</a> - <small>%3$s</small><br/>' .
            '<strong>%4$s %5$s</strong><br/>' .
            '<small>%6$s %7$s</small>',
            esc_html($aircraft_url),
            esc_html($flight_array['title']),
            esc_html($aircraft_type),
            esc_html($seats),
            esc_html(__('passengers', 'dynamicaviation')),
            esc_html(__('Max', 'dynamicaviation')),
            $weight_allowed
        );

        // Price column
        $price_col = sprintf(
            '<strong>%s</strong>',
            esc_html(wrap_money($price))
        );

        if ($fees_per_person > 0 || $base_fees > 0) {

            $price_col .= sprintf(
                '<br/><span class="text-muted">%s $%s</span>',
                esc_html(__('Fees / pers.', 'dynamicaviation')),
                esc_html(money($fees_per_person))
            );
        }

        if ($base_fees > 0) {
            $price_col .= sprintf(
                '<br/><span class="text-muted">%s $%s</span>',
                esc_html(__('Airport fees', 'dynamicaviation')),
                esc_html(money($base_fees))
            );
        }

        $price_col .= sprintf(
            '<div class="aviation-mobile-only">' .
                '<hr/>' .
                '<small class="text-muted"><span class="dashicons dashicons-clock text-muted"></span></small><br/>' .
                '<strong>%s</strong>' .
            '</div>',
            esc_html($duration_in_hours)
        );

        // Row assembly
        $cells = [];
        $cells[] = sprintf('<td class="aviation-desktop-only">%s</td>', $thumbnail_link);
        $cells[] = sprintf('<td class="aviation-aircraft">%s</td>', $aircraft_col);
        $cells[] = sprintf(
            '<td class="aviation-desktop-only"><span class="dashicons dashicons-clock"></span> %s</td>',
            esc_html($duration_in_hours)
        );
        $cells[] = sprintf('<td>%s</td>', $price_col);

        // Keep the full name in the table and email, and send only the validated form label.
        $flight_array['title'] = $quote['form_title'];
        $data_aircraft = esc_attr(wp_json_encode($flight_array, JSON_HEX_AMP));

        $cells[] = sprintf(
            '<td><button class="strong small button-success pure-button" data-aircraft="%1$s">' .
            '<span class="dashicons dashicons-email"></span> %2$s</button></td>',
            $data_aircraft,
            esc_html(__('Quote', 'dynamicaviation'))
        );

        return sprintf("<tr>%s</tr>", implode('', $cells));
    }


    public function request_form($hide_contact_form)
    {
        $calling_code_picker = wp_unique_id('aviation-calling-code-');
        $contact_fields = Dynamic_Aviation_Params::fields('contact_details');
        ob_start();
        ?>

            <div id="aircraft_booking_container" class="<?php echo ($hide_contact_form) ? 'hidden' : ''; ?> animate-fade">

                <form method="post" data-method="post" id="aircraft_booking_request" novalidate aria-busy="false" data-pending-message="<?php echo esc_attr__('Sending your request…', 'dynamicaviation'); ?>" data-action="<?php echo esc_attr(base64_encode(normalize_url($this->home_lang.'/tx-submit')));?>">

                    <div class="modal-header clearfix">
                        <h3 class="pull-left inline-block text-center uppercase linkcolor"><?php echo esc_html(__('Request a Quote', 'dynamicaviation')); ?></h3>
                        <button type="button" class="close pure-button pull-right" aria-label="<?php echo esc_attr__('Close quote request', 'dynamicaviation'); ?>"><span class="dashicons dashicons-no" aria-hidden="true"></span></button>
                    </div>				

                    <p class="small"><?php echo esc_html__('All contact fields are required.', 'dynamicaviation'); ?></p>

                    <div class="pure-g gutters">
                        <div class="pure-u-1 pure-u-md-1-2">
                            <div class="bottom-20">
                                <label for="aviation-first_name"><?php echo esc_html(__('Name', 'dynamicaviation')); ?></label>
                                <input type="text" name="first_name" id="aviation-first_name" required
                                    maxlength="<?php echo (int) $contact_fields['first_name']['waf']['max_length']; ?>" autocomplete="section-aviation given-name" data-error="aviation-first_name-error" aria-invalid="false" />
                                <p id="aviation-first_name-error" class="small" hidden><?php echo esc_html__('Enter your name.', 'dynamicaviation'); ?></p>								
                            </div>
                        </div>
                        <div class="pure-u-1 pure-u-md-1-2">
                            <div class="bottom-20">
                                <label for="aviation-lastname"><?php echo esc_html(__('Last Name', 'dynamicaviation')); ?></label>
                                <input type="text" name="lastname" id="aviation-lastname" required
                                    maxlength="<?php echo (int) $contact_fields['lastname']['waf']['max_length']; ?>" autocomplete="section-aviation family-name" data-error="aviation-lastname-error" aria-invalid="false" />
                                <p id="aviation-lastname-error" class="small" hidden><?php echo esc_html__('Enter your last name.', 'dynamicaviation'); ?></p>			
                            </div>
                        </div>
                    </div>
                    <div class="pure-g gutters">
                        <div class="pure-u-1 pure-u-md-1-2">
                            <div class="bottom-20">
                                <label for="aviation-email"><?php echo esc_html(__('Email', 'dynamicaviation')); ?></label>
                                <input type="email" name="email" id="aviation-email" required autocomplete="section-aviation email" data-error="aviation-email-error" aria-invalid="false" />
                                <p id="aviation-email-error" class="small" hidden><?php echo esc_html__('Enter a valid email address.', 'dynamicaviation'); ?></p>								
                            </div>
                        </div>
                        <div class="pure-u-1 pure-u-md-1-2">
                            <div class="bottom-20">
                                <label for="aviation-repeat_email"><?php echo esc_html(__('Repeat Email', 'dynamicaviation')); ?></label>
                                <input type="email" name="repeat_email" id="aviation-repeat_email" required autocomplete="off" data-error="aviation-repeat_email-error" aria-invalid="false" />
                                <p id="aviation-repeat_email-error" class="small" hidden><?php echo esc_html__('Enter the same email address again.', 'dynamicaviation'); ?></p>								
                            </div>                           
                        </div>
                    </div>

                    <div class="pure-g gutters">
                        <div class="pure-u-1 pure-u-md-1-2">
                            <div class="bottom-20">
                                <label for="aviation-phone"><?php echo esc_html(__('Phone', 'dynamicaviation')); ?></label>
                                <div class="dy-phone">
                                    <div class="dy-calling-code">
                                        <input
                                            type="text"
                                            name="country_calling_code"
                                            id="aviation-country-calling-code"
                                            class="countryCallingCode required"
                                            role="combobox"
                                            aria-haspopup="dialog"
                                            aria-expanded="false"
                                            aria-controls="<?php echo esc_attr($calling_code_picker); ?>"
                                            aria-describedby="<?php echo esc_attr($calling_code_picker . '-choice'); ?>"
                                            aria-label="<?php echo esc_attr__('Country calling code', 'dynamicaviation'); ?>"
                                            autocomplete="section-aviation tel-country-code"
                                            data-error="aviation-country-calling-code-error"
                                            aria-invalid="false"
                                            inputmode="none"
                                            placeholder="--"
                                            required
                                        >
                                        <span class="dy-calling-label" aria-hidden="true"></span>
                                        <span class="dy-calling-choice" id="<?php echo esc_attr($calling_code_picker . '-choice'); ?>"></span>
                                        <div class="dy-calling-picker" id="<?php echo esc_attr($calling_code_picker); ?>" role="dialog"
                                            aria-label="<?php echo esc_attr__('Choose a country calling code', 'dynamicaviation'); ?>" hidden>
                                            <div class="dy-calling-search">
                                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <circle cx="10" cy="10" r="7"/><path d="M15 15l6 6"/>
                                                </svg>
                                                <input type="text" role="combobox" aria-autocomplete="list" aria-expanded="false"
                                                    aria-controls="<?php echo esc_attr($calling_code_picker . '-list'); ?>"
                                                    aria-label="<?php echo esc_attr__('Search by country, ISO code or calling number', 'dynamicaviation'); ?>"
                                                    placeholder="<?php echo esc_attr__('Country, code or number', 'dynamicaviation'); ?>"
                                                    autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" enterkeyhint="done">
                                                <button type="button" aria-label="<?php echo esc_attr__('Clear search', 'dynamicaviation'); ?>" hidden>&times;</button>
                                            </div>
                                            <ul class="list-style-none" id="<?php echo esc_attr($calling_code_picker . '-list'); ?>" role="listbox"
                                                aria-label="<?php echo esc_attr__('Countries and calling codes', 'dynamicaviation'); ?>"></ul>
                                            <div role="status"
                                                data-loading="<?php echo esc_attr__('Loading countries…', 'dynamicaviation'); ?>"
                                                data-empty="<?php echo esc_attr__('No matching countries.', 'dynamicaviation'); ?>"
                                                data-error="<?php echo esc_attr__('Could not load country codes.', 'dynamicaviation'); ?>"></div>
                                            <button class="dy-calling-retry" type="button" hidden><?php echo esc_html__('Try again', 'dynamicaviation'); ?></button>
                                        </div>
                                        <p id="aviation-country-calling-code-error" class="small" hidden><?php echo esc_html__('Choose your country calling code.', 'dynamicaviation'); ?></p>
                                    </div>
                                    <div>
                                        <input type="tel" name="phone" id="aviation-phone" required inputmode="numeric"
                                            pattern="<?php echo esc_attr(Dynamic_Aviation_Params::PHONE_PATTERN); ?>"
                                            maxlength="<?php echo (int) $contact_fields['phone']['waf']['max_length']; ?>"
                                            autocomplete="section-aviation tel-national" data-error="aviation-phone-error" aria-invalid="false" />
                                        <p id="aviation-phone-error" class="small" hidden><?php echo esc_html__('Enter your phone number.', 'dynamicaviation'); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>							
                    </div>

                                    
                    <div class="hidden">
                        <input type="text" name="dy_request" value="estimate_request" />
                        <input type="hidden" name="dy_id" value="<?php echo esc_attr(get_the_ID()); ?>" />
                        <div id="aircraft_fields"></div>                    
                        <?php echo $this->obj_to_inputs(); ?>
                    </div>
                    
                    <?php if(get_turnstile_site_key()): ?>

                            <div class="bottom-20">
                                <div id="turnstile-container-1"></div>
                                <div id="turnstile-container-2"></div>
                            </div>


                            <button 
                                type="submit"
                                class="pure-button pure-button-primary" >
                                <span class="dashicons dashicons-airplane"></span> <?php echo esc_html(__('Send Request', 'dynamicaviation'));?>
                            </button>	
                    <?php endif; ?>

                </form>
                <span id="aviation-submit-status" class="block small" role="status"></span>
            </div>

        <?php
        
        $content = ob_get_contents();
        ob_end_clean();			
		return $content;
    }

    public function template()
    {
        $this->set_params();

        $output = '';
        $rows = '';

        $capacity_args = array(
            'key' => 'aircraft_passengers',
            'value' => $this->get->pax_num,
            'type' => 'numeric',
            'compare' => '>='
        );

        $query_args = array(
            'post_type' => 'aircrafts',
            'posts_per_page' => 200,
            'meta_query' => array($capacity_args),
			'meta_key' => 'aircraft_price_per_hour',
			'orderby' => 'meta_value_num',
			'order' => 'ASC'
        );

        $wp_query = new WP_Query($query_args);
        
        if ($wp_query->have_posts())
        {
            $output .= $this->pax_template();
            $output .= sprintf(
                '<p class="large"><strong>%s:</strong> %s</p>',
                esc_html(__('Departure', 'dynamicaviation')),
                Dynamic_Aviation_Utilities::itinerary((array) $this->get)
            );

            if ((int) ($this->get->aircraft_flight ?? 0) === 1) {
                $output .= sprintf(
                    '<p class="large"><strong>%s:</strong> %s</p>',
                    esc_html(__('Return', 'dynamicaviation')),
                    Dynamic_Aviation_Utilities::itinerary((array) $this->get, true)
                );
            }

            while($wp_query->have_posts())
            {
                $wp_query->the_post();
                global $post;

                $rows .= $this->iterate_rows($post);
            }

            wp_reset_postdata();

            if($rows)
            {
                $output .= $this->table_container($rows);
                $output .= $this->request_form(true);
            }
            else
            {
                $output = $this->not_found();
                $output .= $this->request_form(false);
            }            
        }
        else
        {
            $output = $this->not_found();
            $output .= $this->request_form(false);
        }

        return $output;
    }

}

?>
