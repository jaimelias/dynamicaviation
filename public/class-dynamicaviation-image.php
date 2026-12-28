<?php

#[AllowDynamicProperties]
class Dynamic_Aviation_Image {

    static $cache = [];

    public function __construct( $id, $version, $utilities ) 
    {
        $this->id = $id;
        $this->version = $version;
        $this->utilities = $utilities;
        add_action('init', [$this, 'add_rewrite_rule']);
        add_action('init', [$this, 'add_rewrite_tag'], 10, 0);
        add_filter('query_vars', [$this, 'registering_custom_query_var']);
        add_action('init', [$this, 'render_image'], 1000);
    }


    public function add_rewrite_rule()
    {
        $pathname = preg_quote( DY_AVIATION_IMAGE_PATHNAME, '#' );
        add_rewrite_rule(
            '^' . $pathname . '/([a-z0-9-]+)(?:\.png)?$',
            'index.php?' . DY_AVIATION_IMAGE_PATHNAME . '=$matches[1]',
            'top'
        );
    }

    public function add_rewrite_tag()
    {
        add_rewrite_tag( '%' . DY_AVIATION_IMAGE_PATHNAME . '%', '([a-z0-9-]+)' );
    }

	public function registering_custom_query_var($query_vars)
	{
		$query_vars[] = DY_AVIATION_IMAGE_PATHNAME;
		return $query_vars;
	}

    public function get_image_pathname()
    {
        $request_uri = parse_url(secure_server('REQUEST_URI'), PHP_URL_PATH);
        $cache_key = 'get_image_pathname_' . $request_uri;

        if(array_key_exists($cache_key, self::$cache))
        {
            return self::$cache[$cache_key];
        }

        $path = pathinfo($request_uri);

        if(!array_key_exists('dirname', $path) || !array_key_exists('basename', $path) || !array_key_exists('filename', $path))
        {
            return self::$cache[$cache_key] = '';
        }

        $output = '';
        $dirname = $path['dirname'];
        $basename = $path['basename'];
        $dirname_arr = array_values(
            array_filter(
                explode('/', $dirname), 
                static fn($value) => $value !== ''
            )
        );

        $filename = $path['filename'];

        if(in_array(DY_AVIATION_IMAGE_PATHNAME, $dirname_arr, true) && str_ends_with($basename, '.png'))
        {
            $output = $filename;
        }

		return self::$cache[$cache_key] = $output;       
    }

	public function render_image()
	{
        $filename = $this->get_image_pathname();

        if(!$filename || !function_exists('imagecreatefrompng'))
        {
            return;
        }

        $airport_data = $this->utilities->airport_data_by_slug($filename);

        if( !is_array($airport_data))
        {
            return;
        }

        $url = $this->airport_url_string($airport_data);

        if(filter_var($url, FILTER_VALIDATE_URL) === false)
        {
            return;
        }

        $resp = wp_remote_get($url, [
            'timeout' => 10
        ]);

        if(is_wp_error( $resp ) || wp_remote_retrieve_response_code($resp) !== 200)
        {
            return;
        }

        $map = @imagecreatefromstring(wp_remote_retrieve_body($resp));
        unset($resp);
        if(!$map || !imagepalettetotruecolor($map))
        {
            return;
        }

        // The static map is centered on the airport. Use the interactive disc at 1x.
        $disc = imagecreatefrompng(__DIR__ . '/img/airport-disc.png');
        if(!$disc)
        {
            return;
        }

        $width = imagesx($disc);
        $height = imagesy($disc);
        $x = intdiv(imagesx($map) - $width, 2);
        $y = intdiv(imagesy($map) - $height, 2);
        imagealphablending($map, true);
        imagecopy($map, $disc, $x, $y, 0, 0, $width, $height);

        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=86400');

        imagepng($map, null, 3);
        exit;
	}

    public function airport_url_string($json)
    {
        if(!is_array($json) || !isset($json['_geoloc']['lng'], $json['_geoloc']['lat']))
        {
            return '';
        }

        $_geoloc = $json['_geoloc'];
        $mapbox_token = dy_get_option('mapbox_token');

        return sprintf(
            'https://api.mapbox.com/styles/v1/mapbox/streets-v11/static/%s,%s,8/660x440?access_token=%s',
            rawurlencode((string) $_geoloc['lng']),
            rawurlencode((string) $_geoloc['lat']),
            rawurlencode((string) $mapbox_token)
        );
    }

}

?>