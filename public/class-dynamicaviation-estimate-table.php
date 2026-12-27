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

    public function set_params()
    {

        $intval_params = array('pax_num', 'aircraft_flight');

        $this->param_names = array(
            'pax_num', 
            'aircraft_flight', 
            'start_date',
            'start_time',
            'end_date',
            'end_time',
            'aircraft_origin',
            'aircraft_destination',
        );

        $this->get = (object) array();

        for($x = 0; $x < count($this->param_names); $x++)
        {
            $k = $this->param_names[$x];

            if(
                in_array($k, ['aircraft_origin', 'aircraft_destination'], true)
            ) {
                continue;
            }

            if(get_has($k))
            {
                $this->get->$k = in_array($k, $intval_params, true)
                ? secure_get($k, 0, 'absint') 
                : secure_get($k);
            }
        }


        $route = Dynamic_Aviation_Utilities::resolve_route();

        if($route !== null) {
            $this->get->aircraft_origin = $route->aircraft_origin;
            $this->get->aircraft_destination = $route->aircraft_destination;
        }
    }
    
    public function obj_to_inputs()
    {
        $output = '';
        $obj = $this->get;
        $obj->start_itinerary = $this->start_itinerary();
        $obj->end_itinerary = $this->end_itinerary();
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

    public function start_itinerary()
    {
        $output = '';
        $output .= $this->get->aircraft_origin;
        $output .= ' &rsaquo;&rsaquo;&rsaquo; ';
        $output .= $this->get->aircraft_destination;
        $output .= ' '.__('on', 'dynamicaviation').' ';
        $output .= date_i18n(get_option( 'date_format' ), strtotime($this->get->start_date));
        $output .= ' '.__('at', 'dynamicaviation').' ';
        $output .= $this->get->start_time;
        return $output;
    }

    public function end_itinerary()
    {
        $output = '';

        if($this->get->aircraft_flight === 1)
        {
            $output = '';            
            $output .= $this->get->aircraft_destination;
            $output .= ' &rsaquo;&rsaquo;&rsaquo; ';
            $output .= $this->get->aircraft_origin;
            $output .= ' '.__('on', 'dynamicaviation').' ';
            $output .= date_i18n(get_option('date_format'), strtotime($this->get->end_date));
            $output .= ' '.__('at', 'dynamicaviation').' ';
            $output .= $this->get->end_time;
        }

        return $output;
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

    public function get_routes($aicraft_id, $origin, $destination, $table_price)
    {
        $default = array(
            'price' => 0,
            'fees_per_person' => 0
        );

        $output = $default;
        $itinerary = array();
        $chart = array();
        $base = aviation_field( 'aircraft_base_iata', $aicraft_id);
        $request_routes = array($origin, $destination);
        sort($request_routes);

        $diff = array_diff($request_routes, array($base, $base));
        $count_diff = count($diff);

        if($count_diff === 1)
        {
            $itinerary = array(
                array($origin, $destination)
            );

            //option #1
            $chart = $this->utilities->get_rates_from_itinerary($itinerary, $table_price);
        }
        elseif($count_diff === 2)
        {
            $itinerary = array(
                array($base, $origin),
                array($origin, $destination),
                array($destination, $base)
            );

            //option #2
            $chart = $this->utilities->get_rates_from_itinerary($itinerary, $table_price);

            if(count($chart) === 0)
            {
                $itinerary = array(
                    array($base, $origin),
                    array($destination, $base)
                );

                //option #3
                $chart = $this->utilities->get_rates_from_itinerary($itinerary, $table_price);
            }
        }
        else
        {
            return $default;
        }

        $found_request_in_index = 0;

        for($f = 0; $f < count($chart); $f++)
        {
            $chart_routes = array($chart[$f][0], $chart[$f][1]);
            sort($chart_routes);
            $diff_chart_request = array_diff($request_routes, $chart_routes);

            $output['price'] += ($this->get->aircraft_flight === 1) 
                ? (2 * floatval($chart[$f][3]))
                : floatval($chart[$f][3]);

            $output['fees_per_person'] += ($this->get->aircraft_flight === 1)  ? 
                (2 * floatval($chart[$f][4]))
                : floatval($chart[$f][4]);

            
            if(count($diff_chart_request) === 0)
            {
                $found_request_in_index = $f;
            }
        }

        for($i = 0; $i < count($chart); $i++)
        {
            if($i === $found_request_in_index)
            {
                $output['duration'] = (float) $chart[$i][2];
                $output['base_fees'] = (float) $chart[$i][5];
                $output['seats'] = (float) $chart[$i][6];
                $output['weight_pounds'] = (float) $chart[$i][7];
            }
        }

        return $output;
    }

    public function iterate_rows($post, $table_price)
    {
        $aircraft_url   = esc_url(normalize_url($this->home_lang .'/'. $post->post_type . '/' . $post->post_name));
        $thumbnail   = get_the_post_thumbnail(
            $post->ID,
            [100, 100],
            ['class' => 'img-responsive', 'alt' => esc_attr($post->post_title)]
        );

        $origin   = $this->get->aircraft_origin;
        $destination = $this->get->aircraft_destination;
        $itinerary   = $this->get_routes($post->ID, $origin, $destination, $table_price);


        // Early exits for invalid itineraries
        if (!$itinerary || !isset($itinerary['price'], $itinerary['duration']) || $itinerary['price'] === 0 || $itinerary['duration'] === 0) {
            return '';
        }

        $price = (float) $itinerary['price'];
        $fees_per_person  = (float) $itinerary['fees_per_person'];
        $base_fees = (float)  $itinerary['base_fees'];
        $duration_float = (float)   $itinerary['duration'];
        $seats = (int)   $itinerary['seats'];
        $weight_pounds  = (float) $itinerary['weight_pounds'];
        $weight_kg   = round($weight_pounds * 0.453592);
        $duration_in_hours  = $this->utilities->convertNumberToTime($duration_float);
        $charter_price = $price + $base_fees + ($fees_per_person * (int) $this->get->pax_num);

        // Translators: 1: weight in pounds, 2: weight in kilograms.
        $weight_allowed = sprintf(
            /* translators: %1$s: pounds, %2$s: kilograms */
            __('%1$s pounds or %2$s kg', 'dynamicaviation'),
            esc_html($weight_pounds),
            esc_html($weight_kg)
        );

        $flight_array = [
            'charter_price'  => $charter_price,
            'title'  => $post->post_title,
            'aircraft_id'   => $post->ID,
            'aircraft_seats'  => $seats,
            'aircraft_weight' => $weight_allowed,
            'aircraft_url' => $aircraft_url,
        ];

        // Aircraft column
        $thumbnail_link = sprintf('<a href="%s">%s</a>', $aircraft_url, $thumbnail);
        $aircraft_col = sprintf('<span class="aviation-mobile-only">%s<br/></span>', $thumbnail_link);

        $aircraft_type = $this->utilities->aircraft_type(aviation_field('aircraft_type', $post->ID));
        $aircraft_col .= sprintf(
            '<a class="strong" href="%1$s">%2$s</a> - <small>%3$s</small><br/>' .
            '<strong>%4$s %5$s</strong><br/>' .
            '<small>%6$s %7$s</small>',
            esc_html($aircraft_url),
            esc_html($post->post_title),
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

        // Use wp_json_encode for safe JSON, then escape for attribute context.
        $data_aircraft = esc_attr(wp_json_encode($flight_array));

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
                                <input type="text" name="first_name" id="aviation-first_name" required autocomplete="section-aviation given-name" data-error="aviation-first_name-error" aria-invalid="false" />
                                <p id="aviation-first_name-error" class="small" hidden><?php echo esc_html__('Enter your name.', 'dynamicaviation'); ?></p>								
                            </div>
                        </div>
                        <div class="pure-u-1 pure-u-md-1-2">
                            <div class="bottom-20">
                                <label for="aviation-lastname"><?php echo esc_html(__('Last Name', 'dynamicaviation')); ?></label>
                                <input type="text" name="lastname" id="aviation-lastname" required autocomplete="section-aviation family-name" data-error="aviation-lastname-error" aria-invalid="false" />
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
                                        <input type="number" name="phone" id="aviation-phone" required autocomplete="section-aviation tel-national" data-error="aviation-phone-error" aria-invalid="false" />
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
                $this->start_itinerary()
            );

            if ((int) ($this->get->aircraft_flight ?? 0) === 1) {
                $output .= sprintf(
                    '<p class="large"><strong>%s:</strong> %s</p>',
                    esc_html(__('Return', 'dynamicaviation')),
                    $this->end_itinerary()
                );
            }

            while($wp_query->have_posts())
            {
                $wp_query->the_post();
                global $post;

                $raw_table_price = (string) aviation_field('aircraft_rates', $post->ID);

                if(empty($raw_table_price)) continue;
               
                $table_price = json_decode(html_entity_decode($raw_table_price), true);

                if(!is_array($table_price) || count($table_price) === 0) continue;
                if(!array_key_exists('aircraft_rates_table', $table_price)) continue;

                $aircraft_rates_table = $table_price['aircraft_rates_table'];

                if(!is_array($aircraft_rates_table) || count($aircraft_rates_table) === 0) continue;
                

                $rows .= $this->iterate_rows($post, $aircraft_rates_table);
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
