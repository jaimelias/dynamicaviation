<?php 

#[AllowDynamicProperties]
class Dynamic_Aviation_Search_Form {
    
    
    public function __construct($utilities)
    {
        $this->utilities = $utilities;
        add_filter('dy_aviation_full_search_form', array($this, 'full_search_form'));
        add_filter('dy_aviation_search_form', array($this, 'search_form'));        
    }

	public function full_search_form($is_two_cols = true)
	{
        wp_enqueue_style('dynamicaviation-mapbox-gl');
        wp_enqueue_script('dynamicaviation-mapbox');

        ob_start(); 
        ?>

        <div class="pure-g">
            <div class="aviation_search_form_container pure-u-1 pure-u-sm-1-1 pure-u-md-2-5">
                <?php echo $this->search_form($is_two_cols); ?>
            </div>
                <div class="pure-u-1 pure-u-sm-1-1 pure-u-md-3-5">
                    <div id="aviation_map"></div>
                </div>
        </div>
        <?php
        
        $content = ob_get_contents();
        ob_end_clean();	
		
		return $content;
	}

    public function search_form($is_two_cols = true)
    {

		ob_start(); 
        ?>
            <form id="aircraft_search_form" data-method="get" data-action="<?php echo esc_attr(base64_encode(home_lang().'instant_quote')); ?>" autocomplete="off">

            <div class="bottom-20"><label for="aircraft_origin"><span class="dashicons linkcolor dashicons-location"></span> <?php echo esc_html(__('Origin', 'dynamicaviation')); ?></label>
                <input type="text" id="aircraft_origin" data-error="aircraft_origin-error" aria-invalid="false" class="aircraft_list" spellcheck="false" placeholder="<?php echo esc_html(__('country / city / airport', 'dynamicaviation')); ?>" />
                <p id="aircraft_origin-error" class="small" hidden><?php echo esc_html__('Select an origin from the airport suggestions.', 'dynamicaviation'); ?></p>
            </div>


            <div class="bottom-20">
                <label for="aircraft_destination"><span class="dashicons linkcolor dashicons-location"></span> <?php echo esc_html(__('Destination', 'dynamicaviation')); ?></label>	
                <input type="text" id="aircraft_destination" data-error="aircraft_destination-error" aria-invalid="false" class="aircraft_list" spellcheck="false" placeholder="<?php echo esc_html(__('country / city / airport', 'dynamicaviation')); ?>"  />
                <p id="aircraft_destination-error" class="small" hidden><?php echo esc_html__('Select a different destination from the airport suggestions.', 'dynamicaviation'); ?></p>
            </div>


            <div <?php echo ($is_two_cols) ? 'class="pure-g gutters"' : ''; ?>>
                <div <?php echo ($is_two_cols) ? 'class="pure-u-1 pure-u-sm-1-2 pure-u-md-1-2"' : ''; ?>>
                    <div class="bottom-20">
                        <label for="pax_num"><span class="dashicons linkcolor dashicons-admin-users"></span> <?php echo esc_html(__('Passengers', 'dynamicaviation')); ?></label>
                        <select name="pax_num" id="pax_num" data-error="pax_num-error" aria-invalid="false">
                            <?php

                                for($x = 1; $x <= 20; $x++){
                                    echo sprintf(
                                        '<option value="%s">%s</option>',
                                        $x,
                                        sprintf(
                                            _n('%s passenger', '%s passengers', $x, 'dynamicaviation'),
                                            $x
                                        )
                                    );
                                }

                                ?>
                        </select>
                        <p id="pax_num-error" class="small" hidden><?php echo esc_html__('Choose the number of passengers.', 'dynamicaviation'); ?></p>
                    </div>
                </div>
                <div <?php echo ($is_two_cols) ? 'class="pure-u-1 pure-u-sm-1-2 pure-u-md-1-2"' : ''; ?>>
                    <div class="bottom-20">
                        <label for="aircraft_flight"><span class="dashicons linkcolor dashicons-airplane"></span> <?php echo esc_html(__('Flight', 'dynamicaviation')); ?></label>
                        <select name="aircraft_flight" id="aircraft_flight" data-error="aircraft_flight-error" aria-invalid="false" >
                            <option value="0"><?php echo esc_html(__('One way', 'dynamicaviation')); ?></option>
                            <option value="1"><?php echo esc_html(__('Round trip', 'dynamicaviation')); ?></option>
                        </select>
                        <p id="aircraft_flight-error" class="small" hidden><?php echo esc_html__('Choose a one-way or round-trip flight.', 'dynamicaviation'); ?></p>
                    </div>
                </div>
            </div>	

            <div <?php echo ($is_two_cols) ? 'class="pure-g gutters"' : ''; ?>>
                <div <?php echo ($is_two_cols) ? 'class="pure-u-1 pure-u-sm-1-2 pure-u-md-1-2"' : ''; ?>>
                    <div class="bottom-20">
                        <label for="start_date"><span class="dashicons linkcolor dashicons-calendar"></span> <?php echo esc_html(__('Departure', 'dynamicaviation')); ?></label><input type="text" class="datepicker" name="start_date" id="start_date" data-error="start_date-error" aria-invalid="false" placeholder="<?php echo esc_html(__('YYYY-MM-DD', 'dynamicaviation')); ?>" />
                        <p id="start_date-error" class="small" hidden><?php echo esc_html__('Enter the departure date.', 'dynamicaviation'); ?></p>
                    </div>
                </div>
                <div <?php echo ($is_two_cols) ? 'class="pure-u-1 pure-u-sm-1-2 pure-u-md-1-2"' : ''; ?>>
                    <div class="bottom-20">
                        <label for="start_time"><span class="dashicons linkcolor dashicons-clock"></span> <?php echo esc_html(__('Departure', 'dynamicaviation')); ?></label><input placeholder="<?php echo esc_html(__('Local Time', 'dynamicaviation')); ?>" type="text" class="timepicker" name="start_time" id="start_time" data-error="start_time-error" aria-invalid="false" />
                        <p id="start_time-error" class="small" hidden><?php echo esc_html__('Enter the departure time.', 'dynamicaviation'); ?></p>
                    </div>
                </div>
            </div>

            <div class="aircraft_return hidden animate-fade">
                <div <?php echo ($is_two_cols) ? 'class="pure-g gutters"' : ''; ?>>
                    <div <?php echo ($is_two_cols) ? 'class="pure-u-1 pure-u-sm-1-2 pure-u-md-1-2"' : ''; ?>>
                        <div class="bottom-20">
                            <label for="end_date"><span class="dashicons linkcolor dashicons-calendar"></span> <?php echo esc_html(__('Return', 'dynamicaviation')); ?></label><input type="text" class="datepicker" name="end_date" id="end_date" data-error="end_date-error" aria-invalid="false" placeholder="<?php echo esc_html(__('YYYY-MM-DD', 'dynamicaviation')); ?>"  />
                            <p id="end_date-error" class="small" hidden><?php echo esc_html__('Enter the return date.', 'dynamicaviation'); ?></p>
                        </div>
                    </div>
                    <div <?php echo ($is_two_cols) ? 'class="pure-u-1 pure-u-sm-1-2 pure-u-md-1-2"' : ''; ?>>
                        <div class="bottom-20">
                            <label for="end_time"><span class="dashicons linkcolor dashicons-clock"></span> <?php echo esc_html(__('Return', 'dynamicaviation')); ?></label><input placeholder="<?php echo esc_html(__('Local Time', 'dynamicaviation')); ?>" type="text" class="timepicker" name="end_time" id="end_time" data-error="end_time-error" aria-invalid="false" />
                            <p id="end_time-error" class="small" hidden><?php echo esc_html__('Enter the return time.', 'dynamicaviation'); ?></p>
                        </div>
                    </div>
                </div>	
            </div>

            <div class="text-center bottom-20">
                <button type="submit" id="aircraft_search_button" class="pure-button strong pure-button-primary"><span class="dashicons dashicons-airplane"></span> <?php echo esc_html(__('Find Aircrafts', 'dynamicaviation')); ?></button>
            </div>
            <div class="text-center"><small class="text-muted">Powered by</small> <img style="vertical-align: middle;" width="57" height="18" alt="algolia" src="<?php echo esc_url(plugin_dir_url(__DIR__) . 'public/img/algolia.svg'); ?>"/></div>
                
            </form>
        <?php 
            $content = ob_get_contents();
            ob_end_clean();
            return $content;
    }


}


?>
