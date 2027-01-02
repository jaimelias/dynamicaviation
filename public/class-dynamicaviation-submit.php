<?php

#[AllowDynamicProperties]
class Dynamic_Aviation_Submit
{
    static $cache = [];
    private ?array $aircraft = null;
    private array $trip = [];

    public function __construct($id, $version, $utilities)
    {
        $this->id = $id;
        $this->utilities = $utilities;
        $this->plugin_dir_path = plugin_dir_path(dirname(__FILE__));
        $this->pathname = 'tx-submit';
        $this->default_language = default_language();
        $this->site_name = get_bloginfo('name');

        // Adds the query var
        add_filter('query_vars', [$this, 'registering_custom_query_var']);
        add_action('init', [$this, 'add_rewrite_rule'], 100);
        add_action('init', [$this, 'add_rewrite_tag'], 100);

        // Process the submit of the quote form
        add_action('parse_query', [$this, 'form_submit'], 100);

        // Notes
        add_filter('dy_aviation_estimate_notes', [$this, 'estimate_notes']);
        add_filter('dy_aviation_estimate_subject', [$this, 'subject']);
    }

    public function add_rewrite_rule()
    {
        $pathname = preg_quote($this->pathname, '/');

        add_rewrite_rule(
            '^' . $pathname . '/([^/]+)/?$',
            'index.php?' . $this->pathname . '=$matches[1]',
            'top'
        );

        $languages = array_values(array_filter(
            get_languages(),
            fn($language) => $language !== $this->default_language
        ));


        if (!empty($languages))
        {
            $languages = array_map(
                fn($language) => preg_quote($language, '/'),
                $languages
            );

            $languages = implode('|', $languages);

            add_rewrite_rule(
                '^(?:' . $languages . ')/' . $pathname . '/([^/]+)/?$',
                'index.php?' . $this->pathname . '=$matches[1]',
                'top'
            );
        }
    }

    public function add_rewrite_tag()
    {
        add_rewrite_tag('%' . $this->pathname . '%', '([^&]+)');
    }

    public function registering_custom_query_var($query_vars)
    {
        $query_vars[] = $this->pathname;

        return $query_vars;
    }

    public function subject($output)
    {
        $price = $this->aircraft['charter_price'] ?? 0;

        if ($this->aircraft !== null)
        {
            $output = sprintf(
                __('%s, %s has sent you an estimate for $%s', 'dynamicaviation'),
                Dynamic_Aviation_Params::get('contact_details', 'first_name'),
                $this->site_name,
                money($price)
            );
        }
        else
        {
            $output = sprintf(
                __('%s, Your request has been sent to our specialists at %s!', 'dynamicaviation'),
                Dynamic_Aviation_Params::get('contact_details', 'first_name'),
                $this->site_name
            );
        }

        return $output;
    }

    public function form_submit($query)
    {
        if (!isset($query->query_vars[$this->pathname]) || !$query->is_main_query())
        {
            return false;
        }

        $cache_key = 'form_submit';

        if (array_key_exists($cache_key, self::$cache))
        {
            return self::$cache[$cache_key];
        }

        nocache_headers();

        if (!$this->validate_form_submit())
        {
            return self::$cache[$cache_key] = false;
        }

        $start_itinerary = Dynamic_Aviation_Utilities::itinerary($this->trip);
        $end_itinerary = Dynamic_Aviation_Utilities::itinerary($this->trip, true);
        $email_template = '';

        if ($this->aircraft !== null)
        {
            require($this->plugin_dir_path . 'public/email_templates/quote.php');
        }
        else
        {
            require($this->plugin_dir_path . 'public/email_templates/general.php');
        }

        $email = Dynamic_Aviation_Params::get('contact_details', 'email');

        $headers = [
            'Content-Type: text/html; charset=UTF-8'
        ];

        $subject = (string) apply_filters('dy_aviation_estimate_subject', '');

        $sent = wp_mail(
            $email,
            $subject,
            $email_template,
            $headers
        );

        if (!$sent) {
            dy_errors::add(__('Unable to send your request. Please try again.', 'dynamicaviation'), 502);
            self::$cache['validate_form_submit'] = false;
            return self::$cache[$cache_key] = false;
        }

        $tx_id = (string) Dynamic_Aviation_Params::get('routes', 'tx-submit');
        $tx = (object) [
            'tx_id' => $tx_id,
            'email' => Dynamic_Aviation_Params::get('contact_details', 'email'),
            'dy_request' => Dynamic_Aviation_Params::get('transaction_details', 'dy_request'),
            'dy_id' => Dynamic_Aviation_Params::get('transaction_details', 'dy_id'),
            'status' => 'success',
            'confirmation' => [
                'title' => __('Request Submitted', 'dynamicaviation'),
                'content' => '<p class="minimal_success">' . esc_html(__('Request received. Our sales team will be in touch with you soon.', 'dynamicaviation')) . '</p>',
                'excerpt' => '',
                'events' => [],
            ],
        ];

        if (!dy_tx::update($tx)) {
            dy_errors::add(__('Unable to send your request. Please try again.', 'dynamicaviation'), 502);
            self::$cache['validate_form_submit'] = false;
            return self::$cache[$cache_key] = false;
        }

        wp_safe_redirect(home_url(DY_CORE_CONFIRMATION_PAGE_SLUG . '/' . $tx_id));
        exit;
    }

    public function validate_form_submit()
    {
        $cache_key = 'validate_form_submit';

        if (array_key_exists($cache_key, self::$cache))
        {
            return self::$cache[$cache_key];
        }

        if (secure_server('REQUEST_METHOD') !== 'POST')
        {
            return self::$cache[$cache_key] = false;
        }

        if (!Dynamic_Aviation_Params::get('routes', 'tx-submit'))
        {
            return self::$cache[$cache_key] = false;
        }

        if (!validate_turnstile(Dynamic_Aviation_Params::get('transaction_details', 'cf-turnstile-response'), 'submit-transaction')) {
            return self::$cache[$cache_key] = false;
        }

        if (!$this->validate_tx_id()) {
            dy_errors::add(__('Invalid or expired transaction. Please submit a new request.', 'dynamicaviation'), 400);
            return self::$cache[$cache_key] = false;
        }


        $valid = true;
        foreach (['itinerary', 'flight_details', 'contact_details', 'aircraft_details'] as $group) {
            if (!Dynamic_Aviation_Params::validate($group)) $valid = false;
        }
        $this->aircraft = null;
        if (!$valid) return self::$cache[$cache_key] = false;

        $this->trip = Dynamic_Aviation_Params::group('flight_details') + Dynamic_Aviation_Params::group('itinerary');
        $submitted = Dynamic_Aviation_Params::group('aircraft_details');
        if (!$submitted['aircraft_id']) return self::$cache[$cache_key] = true;

        $post = get_post($submitted['aircraft_id']);
        $quote = $post instanceof WP_Post ? Dynamic_Aviation_Utilities::quote($post, $this->trip) : null;
        $aircraft = $quote['aircraft'] ?? null;
        if (!$aircraft || $aircraft['aircraft_seats'] !== $submitted['aircraft_seats']
            || $aircraft['charter_price'] !== round($submitted['charter_price'], 2)
            || $quote['form_title'] !== $submitted['title']
            || ($aircraft['aircraft_title_hash'] ?? '') !== $submitted['aircraft_title_hash']
            || $aircraft['aircraft_url'] !== $submitted['aircraft_url']
            || $aircraft['aircraft_weight'] !== $submitted['aircraft_weight']) {
            dy_errors::add(__('This flight quote has changed or is unavailable. Please search again.', 'dynamicaviation'), 409);
            return self::$cache[$cache_key] = false;
        }
        $this->aircraft = $aircraft;
        return self::$cache[$cache_key] = true;
    }

    public function validate_tx_id(): bool
    {
        $tx_id = Dynamic_Aviation_Params::get('routes', 'tx-submit');
        $email = Dynamic_Aviation_Params::get('contact_details', 'email');
        $dy_request = Dynamic_Aviation_Params::get('transaction_details', 'dy_request');
        $dy_id = Dynamic_Aviation_Params::get('transaction_details', 'dy_id');

        if (!is_string($tx_id) || !wp_is_uuid($tx_id, 4) || !is_email($email) || $dy_id <= 0 || $dy_request !== 'estimate_request') {
            return false;
        }

        $post = get_post($dy_id);
        $has_aircraft = Dynamic_Aviation_Params::present('aircraft_details', 'aircraft_id');
        $post_type = $has_aircraft ? 'aircrafts' : 'page';

        if (
            !$post instanceof WP_Post
            || $post->post_type !== $post_type
            || !(is_post_publicly_viewable($post) || current_user_can('read_post', $dy_id))
            || ($has_aircraft && Dynamic_Aviation_Params::get('aircraft_details', 'aircraft_id') !== $dy_id)
        ) {
            return false;
        }

        if (!dy_tx::validate($tx_id, compact('tx_id', 'email', 'dy_request', 'dy_id'))) {
            return false;
        }

        return dy_tx::get_stored_tx($tx_id)?->status === 'started';
    }

    public function estimate_notes()
    {
        return get_option(
            'dy_aviation_estimate_note_' . current_language()
        );
    }
}
