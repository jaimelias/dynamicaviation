<?php

#[AllowDynamicProperties]
class Dynamic_Aviation_Meta_Box
{

	public function __construct()
	{
		add_action( 'save_post', [$this, 'save'] );
		add_action( 'add_meta_boxes', [$this, 'add_meta_box'] );
	}

	public function add_meta_box() {
		
		add_meta_box(
			'aircraft_settings',
			__( 'Flights', 'dynamicaviation' ),
			array($this, 'aircraft_fields'),
			'aircrafts',
			'normal',
			'default'
		);

	}

	public function base_field(int $post_id): void
	{
		$language = function_exists('pll_get_post_language') ? pll_get_post_language($post_id) : '';
		?>
			<p>
				<label for="aircraft_base_iata"><?php _e( 'Base IATA', 'dynamicaviation' ); ?></label><br>
				<input class="aircraft_list" type="text" name="aircraft_base_iata" id="aircraft_base_iata" data-language="<?php echo esc_attr($language); ?>" aria-invalid="false" aria-describedby="aircraft_base_iata-help" value="<?php echo aviation_field('aircraft_base_iata', $post_id); ?>">
                <span id="aircraft_base_iata-help" class="description"><?php esc_html_e('Select the aircraft base from the airport suggestions.', 'dynamicaviation'); ?></span>
                <span id="aircraft_base_iata-error" class="description" hidden><?php esc_html_e('Enter at least three characters and select an airport.', 'dynamicaviation'); ?></span>
			</p>
		<?php
	}

	public function echo_nonce()
	{
		wp_nonce_field( '_aviation_nonce', 'aviation_nonce' );
	}

    public function select_number(string $name, int $post_id, int $min = 1, int $max = 50): void
    {
		$max = $max + $min;
        $options = '';
        $value = aviation_field($name, $post_id);

        for ($x = $min; $x < $max; $x++)
        {
            $selected = '';

            if ($value == $x)
            {
                $selected = 'selected';
            }

            $options .= '<option ' . esc_attr($selected) . '>' . $x . '</option>';
        }

        echo '<select id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" >' . $options . '</select>';

    }

	public function aircraft_fields(WP_Post $post): void {
		$post_id = $post->ID;
		$this->echo_nonce();
		
		$aircraft_type = aviation_field('aircraft_type', $post_id);
		
		?>


		<?php $this->base_field($post_id); ?>

		<p>
			<label for="aircraft_base_name"><?php _e( 'Base Name', 'dynamicaviation' ); ?></label><br>
			<input class="aircraft_base_name" type="text" name="aircraft_base_name" id="aircraft_base_name" value="<?php echo aviation_field('aircraft_base_name', $post_id); ?>" readonly>
		</p>
		<p>
			<label for="aircraft_base_city"><?php _e( 'Base City', 'dynamicaviation' ); ?></label><br>
			<input class="aircraft_base_city" type="text" name="aircraft_base_city" id="aircraft_base_city" value="<?php echo aviation_field('aircraft_base_city', $post_id); ?>" readonly>
		</p>		
		<p>
			<label for="aircraft_base_lat"><?php _e( 'Base Latitude', 'dynamicaviation' ); ?></label><br>
			<input class="aircraft_lat" type="text" name="aircraft_base_lat" id="aircraft_base_lat" value="<?php echo aviation_field('aircraft_base_lat', $post_id); ?>" readonly>
		</p>
		<p>
			<label for="aircraft_base_lon"><?php _e( 'Base Longitude', 'dynamicaviation' ); ?></label><br>
			<input class="aircraft_lon" type="text" name="aircraft_base_lon" id="aircraft_base_lon" value="<?php echo aviation_field('aircraft_base_lon', $post_id); ?>" readonly>
		</p>			
	
		<p>
			<label for="aircraft_flights"><?php _e( 'Number of Flights', 'dynamicaviation' ); ?></label><br>
			<?php $this->select_number('aircraft_flights', $post_id, 1, 100); ?>
		</p>	

		<div>
			<p><?php esc_html_e('Prices Per Flight', 'dynamicaviation'); ?></p>
			<?php
			echo dy_table([
				'container' => 'aircraft_rates_table',
				'textarea' => 'aircraft_rates',
				'max' => 'aircraft_flights',
				'headers' => ['origin', 'destination', 'duration', 'price', 'fee per person', 'base fees', 'seats', 'max weight'],
				'type' => ['text', 'text', 'currency', 'currency', 'currency', 'numeric', 'numeric', 'numeric'],
				'value' => aviation_field('aircraft_rates', $post_id),
			]);
			?>
		</div>

		<p><label for="aircraft_type"><?php _e( 'Type', 'dynamicaviation' ); ?></label><br>
			<select name="aircraft_type" id="aircraft_type">
				<option value="0" <?php echo ($aircraft_type == 0 ) ? 'selected' : '' ?>>Turbo Prop</option>
				<option value="1" <?php echo ($aircraft_type == 1 ) ? 'selected' : '' ?>>Light Jet</option>
				<option value="2" <?php echo ($aircraft_type == 2 ) ? 'selected' : '' ?>>Mid-size Jet</option>
				<option value="3" <?php echo ($aircraft_type == 3 ) ? 'selected' : '' ?>>Heavy Jet</option>
				<option value="4" <?php echo ($aircraft_type == 4 ) ? 'selected' : '' ?>>Airliner</option>
				<option value="5" <?php echo ($aircraft_type == 5 ) ? 'selected' : '' ?>>Helicopter</option>			
				<option value="6" <?php echo ($aircraft_type == 6 ) ? 'selected' : '' ?>>Light Aircraft</option>	
			</select>
		</p>
		
		<p>
			<label for="aircraft_passengers"><?php _e( 'Passengers', 'dynamicaviation' ); ?></label><br>
			<input type="text" name="aircraft_passengers" id="aircraft_passengers" value="<?php echo aviation_field('aircraft_passengers', $post_id); ?>">
		</p>	<p>
			<label for="aircraft_range"><?php _e( 'Range (nautical miles)', 'dynamicaviation' ); ?></label><br>
			<input type="text" name="aircraft_range" id="aircraft_range" value="<?php echo aviation_field('aircraft_range', $post_id); ?>">
		</p>	<p>
			<label for="aircraft_cruise_speed"><?php _e( 'Cruise Speed (knots)', 'dynamicaviation' ); ?></label><br>
			<input type="text" name="aircraft_cruise_speed" id="aircraft_cruise_speed" value="<?php echo aviation_field('aircraft_cruise_speed', $post_id); ?>">
		</p>	<p>
			<label for="aircraft_max_altitude"><?php _e( 'Max. Altitude (feet)', 'dynamicaviation' ); ?></label><br>
			<input type="text" name="aircraft_max_altitude" id="aircraft_max_altitude" value="<?php echo aviation_field('aircraft_max_altitude', $post_id); ?>">
		</p>	<p>
			<label for="aircraft_takeoff_field"><?php _e( 'Takeoff Field Lenght (feet)', 'dynamicaviation' ); ?></label><br>
			<input type="text" name="aircraft_takeoff_field" id="aircraft_takeoff_field" value="<?php echo aviation_field('aircraft_takeoff_field', $post_id); ?>">
		</p>	<p>
			<label for="aircraft_manufacturer"><?php _e( 'Manufacturer', 'dynamicaviation' ); ?></label><br>
			<input type="text" name="aircraft_manufacturer" id="aircraft_manufacturer" value="<?php echo aviation_field('aircraft_manufacturer', $post_id); ?>">
		</p>	<p>
			<label for="aircraft_model"><?php _e( 'Model', 'dynamicaviation' ); ?></label><br>
			<input type="text" name="aircraft_model" id="aircraft_model" value="<?php echo aviation_field('aircraft_model', $post_id); ?>">
		</p>	<p>
			<label for="aircraft_year_of_construction"><?php _e( 'Year of Construction', 'dynamicaviation' ); ?></label><br>
			<input type="text" name="aircraft_year_of_construction" id="aircraft_year_of_construction" value="<?php echo aviation_field('aircraft_year_of_construction', $post_id); ?>">
		</p>
		<p>
			<label for="aircraft_price_per_hour"><?php _e( 'Price Per Hour', 'dynamicaviation' ); ?></label><br>
			<input type="text" name="aircraft_price_per_hour" id="aircraft_price_per_hour" value="<?php echo aviation_field('aircraft_price_per_hour', $post_id); ?>">
		</p>

	<?php
	}

	public function save( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
		if ( ! isset( $_POST['aviation_nonce'] ) || ! wp_verify_nonce( $_POST['aviation_nonce'], '_aviation_nonce' ) ) return;
		if ( ! current_user_can( 'edit_post', $post_id ) ) return;	
		
		if ( isset( $_POST['aircraft_rates'] ) )
			update_post_meta( $post_id, 'aircraft_rates', esc_attr( $_POST['aircraft_rates'] ) );
		
		if (post_has('aircraft_flights')) {
			$flights = filter_var(secure_post('aircraft_flights'), FILTER_VALIDATE_INT, [
				'options' => ['min_range' => 1, 'max_range' => 100],
			]);

			if ($flights !== false) {
				update_post_meta($post_id, 'aircraft_flights', $flights);
			}
		}


		if ( isset( $_POST['aircraft_type'] ) )
			update_post_meta( $post_id, 'aircraft_type', esc_attr( $_POST['aircraft_type'] ) );
		if ( isset( $_POST['aircraft_base_iata'] ) )
			update_post_meta( $post_id, 'aircraft_base_iata', esc_attr( $_POST['aircraft_base_iata'] ) );
		if ( isset( $_POST['aircraft_base_name'] ) )
			update_post_meta( $post_id, 'aircraft_base_name', esc_attr( $_POST['aircraft_base_name'] ) );	
		if ( isset( $_POST['aircraft_base_city'] ) )
			update_post_meta( $post_id, 'aircraft_base_city', esc_attr( $_POST['aircraft_base_city'] ) );			
		if ( isset( $_POST['aircraft_base_lat'] ) )
			update_post_meta( $post_id, 'aircraft_base_lat', esc_attr( $_POST['aircraft_base_lat'] ) );
		if ( isset( $_POST['aircraft_base_lon'] ) )
			update_post_meta( $post_id, 'aircraft_base_lon', esc_attr( $_POST['aircraft_base_lon'] ) );
		if ( isset( $_POST['aircraft_passengers'] ) )
			update_post_meta( $post_id, 'aircraft_passengers', esc_attr( $_POST['aircraft_passengers'] ) );
		if ( isset( $_POST['aircraft_range'] ) )
			update_post_meta( $post_id, 'aircraft_range', esc_attr( $_POST['aircraft_range'] ) );
		if ( isset( $_POST['aircraft_cruise_speed'] ) )
			update_post_meta( $post_id, 'aircraft_cruise_speed', esc_attr( $_POST['aircraft_cruise_speed'] ) );
		if ( isset( $_POST['aircraft_max_altitude'] ) )
			update_post_meta( $post_id, 'aircraft_max_altitude', esc_attr( $_POST['aircraft_max_altitude'] ) );
		if ( isset( $_POST['aircraft_takeoff_field'] ) )
			update_post_meta( $post_id, 'aircraft_takeoff_field', esc_attr( $_POST['aircraft_takeoff_field'] ) );
		if ( isset( $_POST['aircraft_manufacturer'] ) )
			update_post_meta( $post_id, 'aircraft_manufacturer', esc_attr( $_POST['aircraft_manufacturer'] ) );
		if ( isset( $_POST['aircraft_model'] ) )
			update_post_meta( $post_id, 'aircraft_model', esc_attr( $_POST['aircraft_model'] ) );
		if ( isset( $_POST['aircraft_year_of_construction'] ) )
			update_post_meta( $post_id, 'aircraft_year_of_construction', esc_attr( $_POST['aircraft_year_of_construction'] ) );
		if ( isset( $_POST['aircraft_price_per_hour'] ) )
			update_post_meta( $post_id, 'aircraft_price_per_hour', esc_attr( $_POST['aircraft_price_per_hour'] ) );

	}
}



?>