<?php 

#[AllowDynamicProperties]
class Dynamic_Aviation_Estimate_Page
{

	static $cache = [];

	public function __construct($id, $version, $utilities)
	{
		$this->id = $id;
		$this->version = $version;
		$this->utilities = $utilities;

		$this->plugin_dir_path = plugin_dir_path(dirname(__FILE__));
		$this->plugin_dir_url = plugin_dir_url(__DIR__);

		$this->pathname = 'instant_quote';

		// Filters custom WordPress outputs.
		add_filter('pre_get_document_title', [$this, 'modify_wp_title'], 100);
		add_filter('the_title', [$this, 'modify_title'], 100);
		add_filter('the_content', [$this, 'modify_content'], 100);

		// Changes the template to page.php in the theme.
		add_filter('template_include', [$this, 'locate_template'], 100);

		// Sets custom params to the post before WP_Query.
		add_action('pre_get_posts', [$this, 'main_wp_query'], 100);

		// Adds the query var and rewrite rules.
		add_filter('query_vars', [$this, 'registering_custom_query_var']);
		add_action('init', [$this, 'add_rewrite_rule'], 100);
		add_action('init', [$this, 'add_rewrite_tag'], 100);

		add_action('template_redirect', [$this, 'disable_quote_cache'], 0);

		// Enqueue scripts.
		add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
		add_action('parse_query', [$this, 'load_recaptcha_scripts']);
	}

	public function add_rewrite_rule()
	{
		$pathname = preg_quote($this->pathname, '#');
		$route_pattern = '([a-z0-9]{1,12}-[a-z0-9]{1,12})';

		// /instant_quote/{value}
		add_rewrite_rule(
			'^' . $pathname . '/' . $route_pattern . '/?$',
			'index.php?' . $this->pathname . '=$matches[1]',
			'top'
		);

		$languages = array_values(
			array_unique(
				array_filter(
					get_languages(),
					fn($language) =>
						is_string($language)
						&& $language !== ''
						&& $language !== default_language()
				)
			)
		);

		if (!$languages) {
			return;
		}

		$languages = array_map(
			fn($language) => preg_quote($language, '#'),
			$languages
		);

		$language_pattern = implode('|', $languages);

		// /{language}/instant_quote/{value}
		add_rewrite_rule(
			'^(?:' . $language_pattern . ')/' . $pathname . '/' . $route_pattern . '/?$',
			'index.php?' . $this->pathname . '=$matches[1]',
			'top'
		);
	}

	public function add_rewrite_tag()
	{
		add_rewrite_tag(
			'%' . $this->pathname . '%',
			'([a-z0-9]{1,12}-[a-z0-9]{1,12})'
		);
	}

	public function registering_custom_query_var($query_vars)
	{
		$query_vars[] = $this->pathname;
		return $query_vars;
	}

	public function disable_quote_cache(): void
	{
		if (get_query_var($this->pathname)) {
			nocache_headers();
		}
	}

    public function main_wp_query($query)
    {
        if($query->is_main_query() && isset($query->query_vars[$this->pathname]))
        {
            $query->set('post_type', 'page');
            $query->set( 'posts_per_page', 1 );            
        }
    }

    public function locate_template($template)
    {
        return get_query_var($this->pathname) 
			? locate_template(['page.php']) 
			: $template;
    }

    public function modify_content($content)
    {
        return $this->validate_form_search() 
			? (string) apply_filters('dy_aviation_aircrafts_table', '') 
			: $content;
    }

    public function modify_title($title)
    {
        return in_the_loop() && $this->validate_form_search() 
			? esc_html(__('Find an Aircraft', 'dynamicaviation')) 
			: $title;
    }

	public function modify_wp_title($title)
	{
		if(!$this->validate_form_search()) {
			return $title;
		}

		$route = Dynamic_Aviation_Utilities::resolve_route();

		return $route
			? sprintf(
				__('Find an Aircraft %s - %s | %s', 'dynamicaviation'),
				$route->aircraft_origin,
				$route->aircraft_destination,
				get_bloginfo('name')
			)
			: $title;
    }

	public function enqueue_scripts()
	{
		if($this->validate_form_search())
		{
			$handle = $this->id . '_' . $this->pathname;
			wp_enqueue_script($handle, $this->plugin_dir_url . 'public/js/estimate-page.js', ['jquery', 'cloudflare-turnstile-widgets', 'dy-core-utilities', 'dy-core-request-form-utilities'], $this->version, true);
			wp_localize_script($handle, 'dyAviationEstimateArgs', [
				'submitError' => __('Unable to send your request. Please try again.', 'dynamicaviation'),
				'turnstileUnavailable' => __('Verification is still loading. Please try again in a moment.', 'dynamicaviation'),
				'alertButton' => __('OK', 'dynamicaviation'),
			]);
		}
	}

	public function validate_form_search(): bool
	{
		return self::$cache[__FUNCTION__] ??= secure_server('REQUEST_METHOD') === 'GET'
			&& Dynamic_Aviation_Params::get('routes', 'instant_quote') !== ''
			&& Dynamic_Aviation_Params::validate_search();
	}

	public function load_recaptcha_scripts($query)
	{
		if (!empty($query->query_vars[$this->pathname])) {
			$GLOBALS['dy_load_turnstile_scripts'] = true;
			$GLOBALS['dy_load_request_form_utilities_scripts'] = true;
		}
	}
}
