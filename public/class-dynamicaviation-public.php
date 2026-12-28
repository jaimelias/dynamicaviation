<?php

#[AllowDynamicProperties]
class Dynamic_Aviation_Public {

	private const MAPBOX_GL_URL = 'https://api.mapbox.com/mapbox-gl-js/v3.37.0/mapbox-gl';

	private $id;
	private $version;

	public function __construct( $id, $version, $utilities ) {

		$this->id = $id;
		$this->version = $version;
		$this->utilities =  $utilities;
		$this->plugin_dir_url = plugin_dir_url( __FILE__ );
		add_filter('dy_sitemap', [$this, 'sitemap'], 10);
		add_action('wp_enqueue_scripts', [$this, 'enqueue_styles']);
		add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
		add_action('wp_head', [$this, 'plugin_public_args']);
	}

	public function plugin_public_args()
	{
		echo '<script>'.$this->utilities->plugin_public_args().'</script>';
	}

	public function mapbox_vars(): string
	{
		$token = (string) dy_get_option('mapbox_token');
		$mapbox_vars = [
			'mapbox_token' => str_starts_with($token, 'sk.') ? '' : $token,
			'mapbox_map_id' => dy_get_option('mapbox_map_id'),
			'mapbox_map_zoom' => (int) dy_get_option('mapbox_map_zoom'),
			'mapbox_base_lat' => (float) dy_get_option('mapbox_base_lat'),
			'mapbox_base_lon' => (float) dy_get_option('mapbox_base_lon'),
			'home_url' => home_lang(),
		];

		return 'function mapbox_vars(){return ' . wp_json_encode($mapbox_vars, JSON_HEX_TAG) . ';}';
	}

	public function sitemap($sitemap)
	{
		if(!empty($sitemap))
		{
			return $sitemap;
		}

		global $polylang;

		$language_list = [];

		if(isset($polylang))
		{
			$default_language = default_language();

			$language_list = array_values(
				array_filter(
					get_languages(),
					fn($language) => $language !== $default_language
				)
			);
		}

		$urllist = '';
		$all_airports = $this->utilities->all_airports_data();

		foreach($all_airports as $airport)
		{
			$airport_pathname = $this->utilities->sanitize_pathname($airport['airport']);

			$image_url = sprintf(
				'%s.png',
				esc_url(
					normalize_url(
						home_url(
							sprintf(
								'%s/%s',
								DY_AVIATION_IMAGE_PATHNAME,
								$airport_pathname
							)
						)
					)
				)
			);

			$urls = [
				home_url(sprintf('fly/%s', $airport_pathname))
			];

			foreach($language_list as $language)
			{
				$urls[] = home_url(
					sprintf(
						'%s/fly/%s',
						$language,
						$airport_pathname
					)
				);
			}

			foreach($urls as $url)
			{
				$urllist .= sprintf(
					'<url><loc>%s</loc><image:image><image:loc>%s</image:loc></image:image><mobile:mobile/><changefreq>weekly</changefreq></url>',
					esc_url(normalize_url($url)),
					$image_url
				);
			}
		}

		return sprintf(
			'<?xml version="1.0" encoding="UTF-8"?>%1$s<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:mobile="http://www.google.com/schemas/sitemap-mobile/1.0" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">%1$s%2$s</urlset>',
			"\n",
			$urllist
		);
	}


	
	
	public function enqueue_styles() {

		global $post, $dy_aviation_load_algolia, $dy_aviation_load_mapbox;

		if (
			isset($dy_aviation_load_algolia)
			|| is_singular('aircrafts')
			|| get_query_var('instant_quote')
			|| ($post instanceof WP_Post && has_shortcode($post->post_content, 'aviation_table'))
		) {
			wp_enqueue_style($this->id, $this->plugin_dir_url . 'css/dynamicaviation-public.css', array(), $this->version, 'all');
		}

		if(!empty($dy_aviation_load_mapbox))
		{
			wp_register_style('dynamicaviation-mapbox-gl', self::MAPBOX_GL_URL . '.css', [], null);
		}
	}


	public function enqueue_scripts() {

		global $dy_aviation_load_algolia;
		global $dy_aviation_load_mapbox;

		$dep = array('jquery', 'dy-core-utilities');
		
		if(isset($dy_aviation_load_algolia) && empty(secure_get('fl_builder')))
		{
			array_push($dep, 'algolia', 'picker-date-js', 'picker-time-js');
			wp_enqueue_script('algolia', $this->plugin_dir_url.'js/algoliasearch.min.js', array( 'jquery' ), '3.32.0', true );
			wp_add_inline_script('algolia', $this->utilities->algoliasearch_after(), 'after');
			wp_enqueue_script('algolia_autocomplete', $this->plugin_dir_url.'js/autocomplete.jquery.min.js', array( 'jquery' ), '0.36.0', true );
			wp_enqueue_script($this->id, $this->plugin_dir_url . 'js/dynamicaviation-public.js', $dep, $this->version, true );

			if(!empty($dy_aviation_load_mapbox))
			{
				// Only the full search form enqueues the map and its dependencies.
				$deferred = ['in_footer' => true, 'strategy' => 'defer'];
				wp_register_script('dynamicaviation-mapbox-gl', self::MAPBOX_GL_URL . '.js', [], null, $deferred);
				wp_register_script('dynamicaviation-arc', $this->plugin_dir_url . 'js/dynamicaviation-arc.js', [], $this->version, $deferred);
				wp_register_script(
					'dynamicaviation-mapbox',
					$this->plugin_dir_url . 'js/dynamicaviation-mapbox.js',
					[$this->id, 'dynamicaviation-mapbox-gl', 'dynamicaviation-arc'],
					$this->version,
					$deferred
				);
				wp_add_inline_script('dynamicaviation-mapbox', $this->mapbox_vars(), 'before');
			}
		}

	}
}
