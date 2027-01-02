<?php 

#[AllowDynamicProperties]
class Dynamic_Aviation_Utilities {


	static $cache = [];

	public function __construct(){	
		$this->plugin_dir_url = plugin_dir_url( __DIR__ );
		$this->ip = get_ip_address();
		add_action('init', [$this, 'init'], 1);
	}

	public function init() : void {
		$this->algolia_token = get_option('algolia_token');
		$this->algolia_index = get_option('algolia_index');
		$this->algolia_id = get_option('algolia_id');
	}

	/**
	 * Resolve the instant quote route into its airport codes.
	 */
	public static function resolve_route() : ?object {
		$route = Dynamic_Aviation_Params::get('routes', 'instant_quote');

		if(
			!is_string($route)
			|| preg_match(
				'/^([a-z0-9]{1,12})-([a-z0-9]{1,12})$/D',
				$route,
				$matches
			) !== 1
		) {
			return null;
		}

		return (object) [
			'aircraft_origin' => strtoupper($matches[1]),
			'aircraft_destination' => strtoupper($matches[2]),
		];
	}

	public function airport_img_url($airport_data) : string {

		return is_array($airport_data) && array_key_exists('airport', $airport_data) 
			?  normalize_url(home_url(DY_AVIATION_IMAGE_PATHNAME . '/' .$this->sanitize_pathname($airport_data['airport']).'.png'))
			: '';

	}

	public function plugin_public_args() : string {
		return 'const jsonsrc = () => { return "'.esc_url($this->plugin_dir_url.'public/').'";}';
	}
    
	public function algoliasearch_after(): string
	{
		if(!$this->algolia_token || !$this->algolia_index || !$this->algolia_id)
		{
			return '';
		}

		return sprintf(
			'const algoliaClient = algoliasearch("%s", "%s"); const algoliaIndex = algoliaClient.initIndex("%s");',
			esc_js($this->algolia_id),
			esc_js($this->algolia_token),
			esc_js($this->algolia_index)
		);
	}
  
	public function convertNumberToTime(float|int|null $dec): string
	{
		if($dec === null || $dec < 0)
		{
			return '';
		}

		$hours = (int) floor($dec);
		$minutes = (int) round(($dec - $hours) * 60);

		if($minutes === 60)
		{
			$hours++;
			$minutes = 0;
		}

		return sprintf('%02d:%02d', $hours, $minutes);
	}

	public function aircraft_type(int|string|null $type): string
	{
		if(!is_numeric($type))
		{
			return '';
		}

		return match((int) $type)
		{
			0 => __('Turbo Prop', 'dynamicaviation'),
			1 => __('Light Jet', 'dynamicaviation'),
			2 => __('Mid-size Jet', 'dynamicaviation'),
			3 => __('Heavy Jet', 'dynamicaviation'),
			4 => __('Airliner', 'dynamicaviation'),
			5 => __('Helicopter', 'dynamicaviation'),
			6 => __('Light Aircraft', 'dynamicaviation'),
			default => '',
		};
	}

	public function all_airports_data() : array {
		
		$cache_key = 'dynamicaviation_all_airports_data_v2';

		if(array_key_exists($cache_key, self::$cache)){
			return self::$cache[$cache_key];
		}

		// Try from cache first
		$cached = get_transient($cache_key);

		if (is_array($cached)) {

			return self::$cache[$cache_key] = $cached;
		}

		$url = sprintf(
			'https://%s-dsn.algolia.net/1/indexes/%s/browse?cursor=',
			$this->algolia_id,
			$this->algolia_index
		);

		$headers = [
			'X-Algolia-API-Key' => $this->algolia_token,
			'X-Algolia-Application-Id' => $this->algolia_id,
			'Content-Type' => 'application/json'
		];

		$output = [];

		$resp = wp_remote_get($url, ['headers' => $headers]);

		if (is_wp_error($resp)) {
			return self::$cache[$cache_key] = [];
		}

		if (wp_remote_retrieve_response_code($resp) !== 200) {
			return self::$cache[$cache_key] = [];
		}
		
		$body = json_decode(wp_remote_retrieve_body($resp), true);

		if (is_array($body) && array_key_exists('hits', $body) && is_array($body['hits'])) {

			$output = $body['hits'];

			set_transient($cache_key, $output, 21600);
		}

		return self::$cache[$cache_key] = $output;
	}

	public function airport_data_by_iata ($iata = '') : array {


		$iata = strtoupper(trim($iata));

		if ($iata === '') return [];

		$cache_key = 'dy_airport_data_by_iata_v2_' . $iata;

		if(array_key_exists($cache_key, self::$cache)){
			return self::$cache[$cache_key];
		}

		$all_airports_data = $this->all_airports_data();

		if (empty($all_airports_data)) {
			return [];
		}

		$output = [];

		foreach ($all_airports_data as $row) {
			// Be defensive about missing keys
			if (!isset($row['iata'])) {
				continue;
			}
			if ($iata === strtoupper($row['iata'])) {
				$output = $row;
				break; // stop on first match
			}
		}

		return self::$cache[$cache_key] = $output;
	}

	public function airport_data_by_slug(string $slug = '') : array {

		if ($slug === '') {
			$slug = Dynamic_Aviation_Params::fly();
		}

		if ($slug === '') {
			return [];
		}

		$slug = $this->sanitize_pathname($slug);

		if ($slug === '') {
			return [];
		}

		$cache_key = 'dy_airport_data_by_slug_v2_' . $slug;

		if(array_key_exists($cache_key, self::$cache)){
			return self::$cache[$cache_key];
		}

		
		$all_airports_data = $this->all_airports_data();

		if (empty($all_airports_data)) {
			return [];
		}

		$output = [];

		foreach ($all_airports_data as $row) {
			// Be defensive about missing keys
			if (!isset($row['airport'])) {
				continue;
			}
			if ($slug === $this->sanitize_pathname($row['airport'])) {
				$output = $row;
				break; // stop on first match
			}
		}

		return self::$cache[$cache_key] = $output;
	}

    private static function rate_row(array $row): ?array
    {
        if (count($row) !== 8) return null;
        foreach ([0, 1] as $i) {
            if (!is_string($row[$i]) || !preg_match('/^[a-zA-Z0-9]{1,12}$/D', $row[$i])) return null;
            $row[$i] = strtoupper($row[$i]);
        }
        if ($row[0] === $row[1]) return null;
        foreach ([2, 3, 4, 5, 6, 7] as $i) {
            if (($row[$i] === null || $row[$i] === '') && in_array($i, [4, 5, 7], true)) $row[$i] = 0;
            if (!is_numeric($row[$i]) || !is_finite((float) $row[$i]) || $row[$i] < 0) return null;
        }
        if ((float) $row[6] !== (float) (int) $row[6]) return null;
        return $row;
    }

    /** Validate every fare on save, or only the requested legs when reading a route. */
    public static function rate_rows(string $value, ?array $required_airports = null): ?array
    {
        return self::rate_table($value, $required_airports)['rows'] ?? null;
    }

    private static function rate_table(string $value, ?array $required_airports): ?array
    {
        $table = json_decode(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $rows = $table->aircraft_rates_table ?? null;
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > 100) return null;

        $rates = $index = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !array_is_list($row)) return null;
            if (!array_filter($row, static fn(mixed $v): bool => $v !== '' && $v !== null)) continue;
            $rate = self::rate_row($row);
            if ($rate !== null) {
                $rates[] = $rate;
                [$from, $to] = $rate;
                // Only the duplicated leg is ambiguous.
                $index[$from][$to] = $index[$to][$from] = isset($index[$from][$to]) ? false : $rate;
                continue;
            }

            // An invalid direct fare must not be mistaken for a missing leg and trigger fallback pricing.
            if ($required_airports === null) return null;
            $from = is_string($row[0] ?? null) ? strtoupper(trim($row[0])) : '';
            $to = is_string($row[1] ?? null) ? strtoupper(trim($row[1])) : '';
            if ($from !== $to && in_array($from, $required_airports, true) && in_array($to, $required_airports, true)) {
                return null;
            }
            $index[$from][$to] = $index[$to][$from] = false;
        }
        return ['rows' => $rates, 'index' => $index];
    }

    /** Only advertise explicit one-way fares that can be quoted for at least one passenger. */
    public static function listed_rates(int $id): array
    {
        $base = strtoupper(aviation_field('aircraft_base_iata', $id));
        if ($base === '' || (int) aviation_field('aircraft_passengers', $id) < 1) return [];

        $table = self::rate_table(aviation_field('aircraft_rates', $id), []);
        $offers = [];
        foreach ($table['rows'] ?? [] as [$origin, $destination]) {
            $fare = self::route_fare($table['index'], $base, $origin, $destination);
            if ($fare) $offers[] = $fare;
        }
        return $offers;
    }

    /** Keep the service row's seats, weight and base fees, including positioning in the one-way charges. */
    private static function route_fare(array $rates, string $base, string $origin, string $destination): ?array
    {
        $direct = $rates[$origin][$destination] ?? null;
        if ($direct === false) return null;
        if ($origin === $base || $destination === $base) {
            if (!$direct) return null;
            $legs = [$direct];
        } else {
            $out = $rates[$base][$origin] ?? null;
            $back = $rates[$destination][$base] ?? null;
            if (!$out || !$back) return null;
            // Halve positioning fares only when a separate passenger leg exists.
            if ($direct) {
                $out[3] /= 2;
                $back[3] /= 2;
                $legs = [$out, $direct, $back];
            } else {
                $legs = [$out, $back];
            }
        }

        $service = $direct ?? $legs[0];
        $service[3] = array_sum(array_column($legs, 3));
        $service[4] = array_sum(array_column($legs, 4));
        if ($service[2] <= 0 || $service[3] <= 0 || $service[6] < 1
            || !is_finite($service[3] + $service[4] + $service[5])) return null;
        return $service;
    }

    /** The search table and the email use exactly the same aircraft, legs and fees. */
    public static function quote(WP_Post $post, array $trip): ?array
    {
        $origin = $trip['aircraft_origin'];
        $destination = $trip['aircraft_destination'];
        $pax = $trip['pax_num'];
        $base = strtoupper(aviation_field('aircraft_base_iata', $post->ID));
        $capacity = (int) aviation_field('aircraft_passengers', $post->ID);
        if ($post->post_type !== 'aircrafts' || $base === '' || $origin === $destination
            || $pax < 1 || $pax > 20 || $pax > $capacity) return null;

        $table = self::rate_table(aviation_field('aircraft_rates', $post->ID), [$base, $origin, $destination]);
        if (!$table) return null;
        $service = self::route_fare($table['index'], $base, $origin, $destination);
        if (!$service) return null;

        $seats = (int) $service[6];
        $trips = $trip['aircraft_flight'] === 1 ? 2 : 1;
        $price = $trips * $service[3];
        $fees = $trips * $service[4];
        $base_fees = (float) $service[5];
        $total = $price + $base_fees + $fees * $pax;
        if ($pax > $seats || !is_finite($total)) return null;

        $pounds = (float) $service[7];
        $title = sanitize_text_field(html_entity_decode($post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        // Match the browser's trim, including nonbreaking spaces.
        $title = preg_replace('/^[\s\x{FEFF}]+|[\s\x{FEFF}]+$/u', '', $title) ?? '';
        $fallback = __('Aircraft', 'dynamicaviation') . ' #' . $post->ID;
        if ($title === '' || $title === '--') $title = $fallback;
        $oversized = !Dy_WAF::allows(Dynamic_Aviation_Params::scope('aircraft_details'), 'title', $title);

        $quote = [
            'form_title' => $oversized ? $fallback : $title,
            'price' => $price,
            'fees_per_person' => $fees,
            'base_fees' => $base_fees,
            'duration' => (float) $service[2],
            'aircraft' => [
                'aircraft_id' => $post->ID,
                'title' => $title,
                // Distinguish renamed aircraft that share the same short form label.
                ...($oversized ? ['aircraft_title_hash' => hash('sha256', $title)] : []),
                'aircraft_seats' => $seats,
                'aircraft_weight' => sprintf(__('%1$s pounds or %2$s kg', 'dynamicaviation'), $pounds, round($pounds * 0.453592)),
                'aircraft_url' => esc_url_raw(get_permalink($post->ID)),
                'charter_price' => round($total, 2),
            ],
        ];
        $offer = ['title' => $quote['form_title']] + $quote['aircraft'];
        return Dynamic_Aviation_Params::valid_offer($offer) ? $quote : null;
    }

    public static function itinerary(array $trip, bool $return = false): string
    {
        if ($return && $trip['aircraft_flight'] !== 1) return '';
        $prefix = $return ? 'end' : 'start';
        $from = $trip[$return ? 'aircraft_destination' : 'aircraft_origin'];
        $to = $trip[$return ? 'aircraft_origin' : 'aircraft_destination'];
        $date = date_i18n(dy_get_option('date_format'), strtotime($trip[$prefix . '_date']));
        return esc_html($from) . ' &rsaquo;&rsaquo;&rsaquo; ' . esc_html($to)
            . ' ' . __('on', 'dynamicaviation') . ' ' . esc_html($date)
            . ' ' . __('at', 'dynamicaviation') . ' ' . esc_html($trip[$prefix . '_time']);
    }

	public function sanitize_pathname(string $url): string
	{
		$url = strtr(mb_strtolower($url, 'UTF-8'), [
			'š' => 's',
			'ž' => 'z',
			'à' => 'a',
			'á' => 'a',
			'â' => 'a',
			'ã' => 'a',
			'ä' => 'a',
			'å' => 'a',
			'æ' => 'ae',
			'ç' => 'c',
			'è' => 'e',
			'é' => 'e',
			'ê' => 'e',
			'ë' => 'e',
			'ì' => 'i',
			'í' => 'i',
			'î' => 'i',
			'ï' => 'i',
			'ð' => 'o',
			'ñ' => 'n',
			'ò' => 'o',
			'ó' => 'o',
			'ô' => 'o',
			'õ' => 'o',
			'ö' => 'o',
			'ø' => 'o',
			'ù' => 'u',
			'ú' => 'u',
			'û' => 'u',
			'ü' => 'u',
			'ý' => 'y',
			'þ' => 'b',
			'ÿ' => 'y',
			'ß' => 'ss',
		]);

		return trim(
			preg_replace('/[^a-z0-9]+/', '-', $url),
			'-'
		);
	}

}


?>
