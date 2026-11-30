<?php

#[AllowDynamicProperties]
class Dynamic_Aviation_Admin {

	private $id;
	private $version;

	public function __construct( $id, $version, $utilities ) 
	{
		$this->id = $id;
		$this->version = $version;
		$this->utilities = $utilities;
		$this->plugin_dir_url = plugin_dir_url( __FILE__ );

		add_action( 'admin_enqueue_scripts', array($this, 'enqueue_styles'));
		add_action( 'admin_enqueue_scripts',  array($this, 'enqueue_scripts'), 10);
	}

	public function enqueue_styles()
	 {
		global $dy_aviation_load_admin_scripts;

		if(!is_customize_preview() && isset($dy_aviation_load_admin_scripts))
		{
			wp_enqueue_style( $this->id, $this->plugin_dir_url . 'css/dynamicaviation-admin.css', array(), time(), 'all' );
		}
	}

	public function enqueue_scripts(string $hook_suffix = '') {

		global $dy_aviation_load_admin_scripts;

		if(!is_customize_preview() && isset($dy_aviation_load_admin_scripts))
		{
			wp_enqueue_script('algolia', '//cdn.jsdelivr.net/algoliasearch/3/algoliasearch.min.js', array( 'jquery' ), $this->version, true);			
			wp_enqueue_script('algolia_autocomplete', '//cdn.jsdelivr.net/autocomplete.js/0/autocomplete.min.js', array( 'jquery' ), $this->version, true );			
			$dependencies = ['jquery', 'algolia', 'algolia_autocomplete'];

			if (in_array($hook_suffix, ['post.php', 'post-new.php'], true)) {
				dy_enqueue_table_assets();
				$dependencies[] = 'dy-table-adapter';
			}

			wp_enqueue_script( $this->id, $this->plugin_dir_url . 'js/dynamicaviation-admin.js', $dependencies, time(), true );
			wp_add_inline_script($this->id, $this->utilities->plugin_public_args(), 'before');
			wp_add_inline_script($this->id, $this->utilities->algoliasearch_after(), 'before');
		}
	}
	
}
