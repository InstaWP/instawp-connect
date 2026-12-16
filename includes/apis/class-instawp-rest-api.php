<?php

use InstaWP\Connect\Helpers;
use InstaWP\Connect\Helpers\Helper;
use InstaWP\Connect\Helpers\Option;

defined( 'ABSPATH' ) || die;

class InstaWP_Rest_Api {

	protected $namespace;
	protected $version;
	protected $version_2;
	protected $version_3;

	/**
	 * Whether the request-wide hooks have been added, see __construct().
	 *
	 * @var bool
	 */
	private static $request_hooks_added = false;

	public function __construct() {
		$this->version   = 'v1';
		$this->version_2 = 'v2';
		$this->version_3 = 'v3';
		$this->namespace = 'instawp-connect';

		add_action( 'rest_api_init', array( $this, 'add_api_routes' ) );

		// Every API class extends this one; the request-wide hooks are added by the first only.
		if ( ! self::$request_hooks_added ) {
			self::$request_hooks_added = true;

			add_filter( 'rest_authentication_errors', array( $this, 'rest_access' ), 999 );
			add_filter( 'bb_exclude_endpoints_from_restriction', array( $this, 'endpoints_from_restriction_callback' ), 99, 2 );
			add_action( 'init', array( $this, 'perform_actions' ), 0 );
		}
	}

	public function add_api_routes() {
		register_rest_route(
			$this->namespace . '/' . $this->version,
			'/config',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'set_config' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace . '/' . $this->version,
			'/mark-parent',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'mark_parent' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace . '/' . $this->version,
			'/mark-staging',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'mark_staging' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace . '/' . $this->version_2,
			'/refresh-staging-sites-list',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'refresh_staging_sites_list' ),
				'permission_callback' => '__return_true',
			)
		);

		/*
		 * client-app tells the SOURCE that its migration reached a terminal state, so the agent
		 * plugin it installed for that run can be removed.
		 *
		 * A route of its own rather than more work inside refresh-staging-sites-list: that endpoint
		 * fires only on the SUCCESS path and means "rebuild your staging list", client-app treats
		 * its failure as cosmetic, and it is called in contexts that have nothing to do with a
		 * migration ending.
		 */
		register_rest_route(
			$this->namespace . '/' . $this->version,
			'/migration-finished',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'migration_finished' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace . '/' . $this->version_2,
			'/disconnect',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'disconnect' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace . '/' . $this->version_2,
			'/auto-login',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'auto_login' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace . '/' . $this->version_2,
			'/activity-logs',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'activity_logs' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace . '/' . $this->version_2,
			'/temporary-login',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'temporary_login' ),
					'args'                => array(
						'i' => array(
							'required'          => true,
							'validate_callback' => function ( $param, $request, $key ) {
								return is_numeric( $param );
							},
						),
						'e' => array(
							'required'          => true,
							'validate_callback' => function ( $param, $request, $key ) {
								return strtotime( $param ) !== false;
							},
						),
						'r' => array(
							'default'           => 1,
							'validate_callback' => function ( $param, $request, $key ) {
								return is_numeric( $param );
							},
						),
					),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_temporary_login' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			$this->namespace . '/' . $this->version_2,
			'/heartbeat',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle_heartbeat' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace . '/' . $this->version_3,
			'/site-usage',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'site_usage' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace . '/' . $this->version_3,
			'/create-update-task',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_update_task' ),
				'args'                => array(
					'items' => array(
						'required'          => true,
						'validate_callback' => function ( $param, $request, $key ) {
							return is_array( $param );
						},
					),
				),
				'permission_callback' => '__return_true',
			)
		);
	}


	/**
	 * Handle website config set.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function set_config( WP_REST_Request $request ) {

		try {
			$parameters           = $this->filter_params( $request );
			$wp_username          = isset( $parameters['wp_username'] ) ? sanitize_text_field( $parameters['wp_username'] ) : '';
			$application_password = isset( $parameters['application_password'] ) ? sanitize_text_field( $parameters['application_password'] ) : '';
			$jwt                  = isset( $parameters['token'] ) ? sanitize_text_field( $parameters['token'] ) : '';
			$api_key              = isset( $parameters['api_key'] ) ? sanitize_text_field( $parameters['api_key'] ) : '';
			$api_domain           = isset( $parameters['api_domain'] ) ? sanitize_text_field( $parameters['api_domain'] ) : '';
			$plan_id              = isset( $parameters['advance_connect_plan_id'] ) ? intval( $parameters['advance_connect_plan_id'] ) : 0; // before ppu
			$plan_id              = isset( $parameters['plan_id'] ) ? intval( $parameters['plan_id'] ) : $plan_id;
			$managed              = isset( $parameters['managed'] ) ? boolval( $parameters['managed'] ) : true;

			if ( empty( $wp_username ) || empty( $application_password ) ) {
				return $this->send_response(
					array(
						'status'  => false,
						'success' => false,
						'message' => esc_html__( 'Invalid username or application password, or the user is not an administrator.', 'instawp-connect' ),
					)
				);
			}

			if ( empty( $api_key ) ) {
				return $this->send_response(
					array(
						'status'  => false,
						'success' => false,
						'message' => esc_html__( 'API key and JWT token is required.', 'instawp-connect' ),
					)
				);
			}

			$credentials = $this->validate_config_credentials( $parameters );

			if ( is_wp_error( $credentials ) ) {
				return $this->send_response(
					array(
						'status'  => false,
						'success' => false,
						'message' => $credentials->get_error_message(),
					)
				);
			}

			if ( isset( $parameters['override_from_main'] ) && $parameters['override_from_main'] ) {
				$plugin_zip_url = esc_url_raw( 'https://github.com/InstaWP/instawp-connect/archive/refs/heads/develop.zip' );
				$this->override_plugin_zip_while_doing_config( $plugin_zip_url );

				if ( ! function_exists( 'is_plugin_active' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}

				$plugin_slug = INSTAWP_PLUGIN_SLUG . '/' . INSTAWP_PLUGIN_SLUG . '.php';
				if ( ! is_plugin_active( $plugin_slug ) ) {
					activate_plugin( $plugin_slug );
				}
			}

			$config = array(
				'managed'             => $managed,
				'plan_id'             => $plan_id,
				'e2e_mig_wo_connects' => ! empty( $parameters['e2e_mig_wo_connects'] ),
				'group_uuid'          => ( empty( $parameters['group_uuid'] ) || ! is_string( $parameters['group_uuid'] ) ) ? '' : sanitize_key( $parameters['group_uuid'] ),
			);

			// Is migration only config
			$migration_only_config = ( $config['e2e_mig_wo_connects'] && ! empty( $config['group_uuid'] ) );

			// If already connected then ignore
			if ( ! $migration_only_config && ! empty( instawp_get_connect_id() ) ) {
				return $this->send_response(
					array(
						'status'  => true,
						'success' => true,
						'message' => esc_html__( 'This website is already connected!', 'instawp-connect' ),
					)
				);
			}

			// If api_domain is passed then, set it
			if ( ! empty( $api_domain ) ) {
				$api_domain    = rtrim( $api_domain, '/' );
				$domain_to_set = defined( 'INSTAWP_API_DOMAIN' )
					? INSTAWP_API_DOMAIN
					: ( instawp_is_allowed_api_domain( $api_domain ) ? $api_domain : '' );

				if ( empty( $domain_to_set ) ) {
					return $this->send_response(
						array(
							'status'  => false,
							'success' => false,
							'message' => esc_html__( 'Invalid API domain parameter passed.', 'instawp-connect' ) . $api_domain,
						)
					);
				}

				Helper::set_api_domain( $domain_to_set );
			}

			// Generate API Key
			$response = instawp_create_api_connect( $api_key, $jwt, $config );
			if ( false === $response ) {
				return $this->send_response(
					array(
						'status'  => false,
						'success' => false,
						'message' => esc_html__( 'API Key is not valid.', 'instawp-connect' ),
					)
				);
			}

			if ( $migration_only_config ) {
				if ( Helper::has_mig_gid( $config['group_uuid'] ) ) {
					return $this->send_response(
						array(
							'status'  => true,
							'success' => true,
							'data'    => $response,
							'message' => esc_html__( 'Connected.', 'instawp-connect' ),
						)
					);
				} else {
					return $this->send_response(
						array(
							'status'     => false,
							'success'    => false,
							'group_uuid' => $config['group_uuid'],
							'message'    => esc_html__( 'Something went wrong during connecting to InstaWP.', 'instawp-connect' ),
						)
					);
				}
			}

			$connect_id = instawp_get_connect_id();
			if ( empty( $connect_id ) ) {
				return $this->send_response(
					array(
						'status'  => false,
						'success' => false,
						'message' => esc_html__( 'Something went wrong during connecting to InstaWP.', 'instawp-connect' ),
					)
				);
			}

			return $this->send_response(
				array(
					'status'     => true,
					'success'    => true,
					'connect_id' => $connect_id,
					'message'    => esc_html__( 'Connected.', 'instawp-connect' ),
				)
			);
		} catch ( \Throwable $th ) {
			// The request carries credentials, so it is never echoed back.
			Helper::add_error_log( array( 'message' => 'v1/config failed: ' . $th->getMessage() ) );

			return $this->send_response(
				array(
					'status'  => false,
					'success' => false,
					'message' => esc_html__( 'Could not configure the site. Please try again.', 'instawp-connect' ),
				)
			);
		}
	}

	/**
	 * Mark website as parent.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_Error|WP_HTTP_Response|WP_REST_Response
	 */
	public function mark_parent( WP_REST_Request $request ) {
		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		if ( ! instawp()->is_staging ) {
			return $this->send_response(
				array(
					'status'  => false,
					'message' => __( 'This site is not currently marked as staging', 'instawp-connect' ),
				)
			);
		}

		$parent_connect_id = (int) $request->get_param( 'parent_connect_id' );
		if ( empty( $parent_connect_id ) ) {
			return $this->send_response(
				array(
					'status'  => false,
					'message' => esc_html__( 'Invalid parent connect ID', 'instawp-connect' ),
				)
			);
		}

		$sync_connect_id = (int) get_option( 'instawp_sync_connect_id', 0 );
		if ( $sync_connect_id !== $parent_connect_id ) {
			return $this->send_response(
				array(
					'status'  => false,
					'message' => esc_html__( 'Parent connect ID does not match', 'instawp-connect' ),
				)
			);
		}

		delete_option( 'instawp_is_staging' );
		delete_option( 'instawp_sync_connect_id' );
		delete_option( 'instawp_sync_parent_connect_data' );

		instawp_set_staging_sites_list( true );

		return $this->send_response(
			array(
				'status'  => true,
				'message' => __( 'Site has been marked as parent', 'instawp-connect' ),
			)
		);
	}

	/**
	 * Mark website as staging.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_Error|WP_HTTP_Response|WP_REST_Response
	 */
	public function mark_staging( WP_REST_Request $request ) {
		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		$parent_connect_id = (int) $request->get_param( 'parent_connect_id' );
		if ( empty( $parent_connect_id ) ) {
			return $this->send_response(
				array(
					'status'  => false,
					'message' => esc_html__( 'Invalid connect ID', 'instawp-connect' ),
				)
			);
		}

		delete_option( 'instawp_sync_parent_connect_data' );
		Option::update_option( 'instawp_sync_connect_id', $parent_connect_id );
		Option::update_option( 'instawp_is_staging', true );

		// Look the parent up on the next admin page load, not here: the platform records the link only after
		// this request answers, so a lookup now finds no parent. Clear any wait so it is not delayed.
		instawp_retry_later( 'source_site_detail', 0 );

		return $this->send_response(
			array(
				'status'  => true,
				'message' => __( 'Site has been marked as staging', 'instawp-connect' ),
			)
		);
	}

	/**
	 * The run this site installed instamigrate for has finished; take the agent back off.
	 *
	 * Answers 200 even when the delete fails. client-app calls this to report a migration OUTCOME --
	 * the outcome is true whatever happened to our files, and a non-2xx would invite it to retry a
	 * terminal event. The failure is logged where it belongs instead, and admin_init retries it.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function migration_finished( WP_REST_Request $request ) {
		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		/*
		 * WHICH run finished matters.
		 *
		 * NotifySourceMigrationFinished retries (tries=2, 60s backoff), and a staging run can start
		 * within that window -- a user whose first attempt failed retries immediately. A late
		 * delivery for run #1 would then delete run #2's instamigrate mid-migration, breaking a
		 * migration that was going fine.
		 *
		 * Ignored rather than refused: a notification for a run we no longer hold is not an error
		 * client-app can act on, and answering non-2xx would only make it retry a delivery that will
		 * never match.
		 */
		$uuid = sanitize_text_field( (string) $request->get_param( 'uuid' ) );

		/*
		 * FAILS CLOSED. An earlier revision skipped this check when `uuid` was absent, so any caller
		 * that omitted the field deleted whatever instamigrate the site held -- including one serving a
		 * migration in progress, which is the exact race the guard exists to stop.
		 */
		if ( ! InstaWP_Staging_V4::is_current_run( $uuid ) ) {
			return $this->send_response(
				array(
					'status'  => true,
					'message' => __( 'Notification is for a different migration; ignored.', 'instawp-connect' ),
				)
			);
		}

		// Record the ending client-app is reporting; the record's update hook removes instamigrate.
		// Only a terminal status is written -- this endpoint announces endings and nothing else.
		// The docblock above promises 200 even when that fails, and a throw would break that
		// promise -- client-app would retry a terminal notification that can never succeed.
		try {
			$status = sanitize_text_field( (string) $request->get_param( 'status' ) );

			$details = (array) Option::get_option( InstaWP_Staging_V4::DETAILS_OPTION );

			// Only a terminal status is written, and never over one: the record's first ending stands.
			// `aborted` is accepted alongside completed/failed -- it is what client-app sends for a
			// cancel, and dropping it here left the run "in progress" on the source forever.
			if ( in_array( $status, InstaWP_Staging_V4::TERMINAL_STATUSES, true )
				&& ! in_array( Helper::get_args_option( 'status', $details, '' ), InstaWP_Staging_V4::TERMINAL_STATUSES, true )
			) {
				$details['status'] = $status;

				if ( empty( $details['finished_at'] ) ) {
					$details['finished_at'] = time();
				}

				Option::update_option( InstaWP_Staging_V4::DETAILS_OPTION, $details, false );
			}
		} catch ( \Throwable $e ) {
			Helper::add_error_log( 'Recording migration-finished failed: ' . $e->getMessage() );
		}

		return $this->send_response(
			array(
				'status'  => true,
				'message' => __( 'Migration agent removed.', 'instawp-connect' ),
			)
		);
	}

	/**
	 * Refresh staging site list.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_Error|WP_HTTP_Response|WP_REST_Response
	 */
	public function refresh_staging_sites_list( WP_REST_Request $request ) {
		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		instawp_set_staging_sites_list();

		return $this->send_response(
			array(
				'status'  => true,
				'message' => __( 'Staging Site List Refreshed.', 'instawp-connect' ),
			)
		);
	}

	/**
	 * Handle response for disconnect api
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function disconnect( WP_REST_Request $request ) {

		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		instawp_reset_running_migration( 'hard' );

		return $this->send_response(
			array(
				'success' => true,
				'message' => __( 'Plugin reset Successful.', 'instawp-connect' ),
			)
		);
	}

	/**
	 * Auto login url generate
	 * */
	public function auto_login( WP_REST_Request $request ) {

		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		$param_user = $request->get_param( 's' );
		$redirect   = $request->get_param( 'redir' );

		$login_userinfo = instawp_get_user_to_login( base64_decode( $param_user ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		if ( is_wp_error( $login_userinfo ) ) {
			return $this->throw_error( $login_userinfo );
		}

		$username_to_login = Helper::get_args_option( 'username', $login_userinfo );
		$response_message  = Helper::get_args_option( 'message', $login_userinfo );
		$user_to_login     = get_user_by( 'login', $username_to_login );

		if ( ! $user_to_login instanceof WP_User ) {
			return $this->throw_error( new WP_Error( 'login_user_not_found', esc_html__( 'No login information found.', 'instawp-connect' ) ) );
		}

		$uuid_code         = wp_generate_uuid4();
		$login_code        = str_shuffle( $uuid_code . $uuid_code );
		$args              = array(
			'r' => true,
			'c' => $login_code,
			's' => base64_encode( $username_to_login ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		);
		if ( ! empty( $redirect ) ) {
			$args['redir'] = rawurlencode( $redirect );
		}
		$auto_login_url = add_query_arg( $args, Helper::wp_site_url( '', true ) );

		// The code is bound to the user it was issued for, and only its hash is stored.
		Option::update_option(
			'instawp_login_code',
			array(
				'code_hash'  => hash( 'sha256', $login_code ),
				'user_id'    => $user_to_login->ID,
				'updated_at' => time(),
			)
		);

		return $this->send_response(
			array(
				'error'     => false,
				'message'   => $response_message,
				'login_url' => $auto_login_url,
			)
		);
	}

	/**
	 * Toggle activity log
	 * */
	public function activity_logs( WP_REST_Request $request ) {

		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		$setting = (bool) $request->get_param( 'activity_logs' );

		if ( $setting ) {
			Option::update_option( 'instawp_activity_log', 'on' );
		} else {
			Option::update_option( 'instawp_activity_log', 'off' );
		}

		return $this->send_response(
			array(
				'success' => true,
				'message' => $setting ? __( 'Activity log is enabled.', 'instawp-connect' ) : __( 'Activity log is disabled.', 'instawp-connect' ),
			)
		);
	}

	/**
	 * Temporary Auto login url generate
	 * */
	public function temporary_login( WP_REST_Request $request ) {

		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		$param_user_id = $request->get_param( 'i' );
		$param_expiry  = $request->get_param( 'e' );
		$param_reuse   = $request->get_param( 'r' );

		$user_to_login = get_userdata( $param_user_id );
		if ( ! $user_to_login instanceof \WP_User ) {
			return $this->send_response(
				array(
					'success' => false,
					'message' => esc_html__( 'No login information found.', 'instawp-connect' ),
				)
			);
		}

		$token       = Helper::get_random_string( 120 );
		$expiry_time = get_date_from_gmt( $param_expiry, 'U' );

		$user_metas = array(
			'_instawp_temporary_login'            => 'yes',
			'_instawp_temporary_login_token'      => hash( 'sha256', $token ), // The link carries the token; only its hash is stored.
			'_instawp_temporary_login_expiration' => $expiry_time,
			'_instawp_temporary_login_attempt'    => $param_reuse,
		);

		foreach ( $user_metas as $meta_key => $meta_value ) {
			update_user_meta( $user_to_login->ID, $meta_key, $meta_value );
		}

		$login_url = add_query_arg(
			array(
				'iwp-temp-login' => $token,
			),
			Helper::wp_site_url( '', true )
		);

		return $this->send_response(
			array(
				'success'   => true,
				'login_url' => $login_url,
			)
		);
	}

	/**
	 * Temporary Auto login url delete all
	 * */
	public function delete_temporary_login( WP_REST_Request $request ) {

		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		$param_user_id = $request->get_param( 'i' );
		if ( ! empty( $param_user_id ) ) {
			$user_ids = array( $param_user_id );
		} else {
			$user_ids = get_users(
				array(
					'meta_key'   => '_instawp_temporary_login',
					'meta_value' => 'yes',
					'fields'     => 'ID',
				)
			);
		}

		if ( ! empty( $user_ids ) ) {
			foreach ( $user_ids as $user_id ) {
				delete_user_meta( $user_id, '_instawp_temporary_login' );
				delete_user_meta( $user_id, '_instawp_temporary_login_token' );
				delete_user_meta( $user_id, '_instawp_temporary_login_expiration' );
				delete_user_meta( $user_id, '_instawp_temporary_login_attempt' );
			}
		}

		return $this->send_response(
			array(
				'success' => true,
				'message' => __( 'All Temporary logins are removed.', 'instawp-connect' ),
			)
		);
	}

	/**
	 * Handle response for heartbeat endpoint
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function handle_heartbeat( WP_REST_Request $request ) {

		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		$response = InstaWP_Heartbeat::prepare_data();

		return $this->send_response( $response );
	}

	/**
	 * Handle website total size info
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function site_usage( WP_REST_Request $request ) {

		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		$info = instawp()->get_directory_info( ABSPATH );

		return $this->send_response( $info );
	}

	/**
	 * Handle create update task api
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function create_update_task( WP_REST_Request $request ) {
		$response = $this->validate_api_request( $request );
		if ( is_wp_error( $response ) ) {
			return $this->throw_error( $response );
		}

		$parameters = $this->filter_params( $request );
		$items      = ! empty( $parameters['items'] ) ? array_map( 'sanitize_text_field', $parameters['items'] ) : array();

		if ( empty( $items ) ) {
			return $this->send_response(
				array(
					'success' => false,
					'message' => __( 'No items found', 'instawp-connect' ),
				)
			);
		}

		as_unschedule_all_actions( 'instawp_create_update_task', array( $items ), 'instawp-connect' );
		as_enqueue_async_action( 'instawp_create_update_task', array( $items ), 'instawp-connect' );

		return $this->send_response(
			array(
				'success' => true,
				'message' => __( 'Update task create successfully', 'instawp-connect' ),
			)
		);
	}

	/**
	 * Checks for a current route being requested, and processes the allowlist
	 *
	 * @param $access
	 *
	 * @return WP_Error|null|boolean
	 */
	public function rest_access( $access ) {
		$route = $this->get_current_route();

		if ( ! $this->is_instawp_namespace( $route ) ) {
			return $access;
		}

		$disabled = $this->get_disabled_route_error( $route );
		if ( is_wp_error( $disabled ) ) {
			return $disabled;
		}

		return $this->is_trusted_instawp_request() ? true : $access;
	}

	/**
	 * Bypass BuddyBoss endpoints blocking
	 */
	public function endpoints_from_restriction_callback( $default_exclude_endpoint, $current_endpoint ) {
		if ( $this->is_trusted_instawp_request() ) {
			$default_exclude_endpoint[] = $current_endpoint;
		}

		return $default_exclude_endpoint;
	}

	/**
	 * Check if Current REST route contains instawp or not
	 */
	public function perform_actions() {
		if ( $this->is_enabled_instawp_route( $this->get_current_route() ) ) {
			remove_action( 'init', 'csmm_plugin_init' ); // minimal-coming-soon-maintenance-mode support
		}
	}

	/**
	 * Get bearer token from header
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return string|WP_Error
	 */
	public function get_bearer_token( WP_REST_Request $request ) {
		// get authorization header value.
		$bearer_token = sanitize_text_field( $request->get_header( 'authorization' ) );
		if ( ! empty( $bearer_token ) ) {
			$bearer_token = str_ireplace( 'bearer', '', $bearer_token );
		} else {
			$bearer_token = sanitize_text_field( $request->get_header( 'x_iwp_auth' ) );
		}
		$bearer_token = trim( $bearer_token );

		// check if the bearer token is empty
		if ( empty( $bearer_token ) ) {
			return new WP_Error( 401, esc_html__( 'Empty bearer token.', 'instawp-connect' ) );
		}

		return $bearer_token;
	}

	/**
	 * Build an authorization WP_Error suitable for a permission callback.
	 *
	 * A permission callback must return true, false, null or a WP_Error. Any other
	 * return value (a WP_REST_Response included) is treated as "authorized" by
	 * WP_REST_Server, so every denial path has to hand back a real WP_Error with an
	 * explicit HTTP status attached.
	 *
	 * @param string $message Error message to expose to the caller.
	 * @param int    $status  Optional HTTP status code. Defaults to 401/403 based on login state.
	 *
	 * @return WP_Error
	 */
	private function sync_api_error( $message, $status = 0 ) {
		$status = empty( $status ) ? rest_authorization_required_code() : intval( $status );

		return new WP_Error( 'instawp_sync_rest_forbidden', $message, array( 'status' => $status ) );
	}

	/**
	 * Valid api request and if invalid api key then stop executing.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_Error|bool
	 */
	public function validate_sync_api_request( WP_REST_Request $request ) {
		// Get bearer token from the request
		$bearer_token = $this->get_bearer_token( $request );
		// A missing or empty token must deny the request. The WP_Error has to be returned
		// as is, wrapping it in a WP_REST_Response would authorize the request instead.
		if ( is_wp_error( $bearer_token ) ) {
			return $this->sync_api_error( $bearer_token->get_error_message() );
		}

		$instawp_api_options = get_option( 'instawp_api_options' );

		// Without connect details there is no shared secret to compare the token against.
		if ( empty( $instawp_api_options ) || empty( $instawp_api_options['connect_id'] ) || empty( $instawp_api_options['connect_uuid'] ) ) {
			return $this->sync_api_error( esc_html__( 'Empty API options.', 'instawp-connect' ) );
		}

		// Prepare hash
		$hash = hash( 'sha256', $instawp_api_options['connect_id'] . '_' . $instawp_api_options['connect_uuid'] );

		// Known value first, user supplied value second, as hash_equals() expects.
		if ( ! hash_equals( $hash, $bearer_token ) ) {
			return $this->sync_api_error( esc_html__( 'Incorrect token.', 'instawp-connect' ) );
		}

		// Note: the instawp_is_event_syncing toggle is intentionally NOT checked here. Media is
		// requested by the peer site while it processes events, which can happen after the toggle
		// has been switched off on this side, so gating on it would break legitimate syncs.

		return true;
	}

	/**
	 * Valid api request and if invalid api key then stop executing.
	 *
	 * @param WP_REST_Request $request
	 * @param string          $option
	 * @param boolean         $match_key
	 *
	 * @return WP_Error|bool
	 */
	public function validate_api_request( WP_REST_Request $request, $option = '', $match_key = false ) {

		// get bearer token.
		$bearer_token = $this->get_bearer_token( $request );

		// check if the bearer token is a wp error
		if ( is_wp_error( $bearer_token ) ) {
			return $bearer_token;
		}

		// in some cases Laravel stores api key with ID attached in front of it.
		// so we need to remove it and then hash the key
		$api_key          = Helper::get_api_key();
		$api_key_exploded = explode( '|', $api_key );

		if ( count( $api_key_exploded ) > 1 ) {
			$api_key = $api_key_exploded[1];
		}

		if ( empty( $api_key ) ) {
			return new WP_Error( 403, esc_html__( 'Empty api key.', 'instawp-connect' ) );
		}

		$is_matched = false;

		// match the api key with bearer token
		if ( $match_key && hash_equals( $api_key, $bearer_token ) ) {
			$is_matched = true;
		}

		if ( ! $is_matched ) {
			$api_key_hash = hash( 'sha256', $api_key );

			// match the api key hash with bearer token
			if ( ! hash_equals( $api_key_hash, $bearer_token ) ) {
				return new WP_Error( 403, esc_html__( 'Invalid bearer token.', 'instawp-connect' ) );
			}
		}

		if ( ! empty( $option ) && ! $this->is_enabled( $option ) ) {
			$message = sprintf(
				'Setting is disabled! Please enable %s Option from InstaWP Connect <a href="%s" target="_blank">Remote Management settings</a> page.',
				$this->get_management_options( $option ),
				admin_url( 'admin.php?page=instawp&tab=manage' )
			);

			return new WP_Error( 400, $message );
		}

		return true;
	}

	/**
	 * Move files and folder from one place to another
	 *
	 * @param $src
	 * @param $dst
	 *
	 * @return void
	 */
	public function move_files_folders( $src, $dst ) {

		$dir = opendir( $src );
		mkdir( $dst ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir

		while ( $file = readdir( $dir ) ) {
			if ( ( $file !== '.' ) && ( $file !== '..' ) ) {
				if ( is_dir( $src . '/' . $file ) ) {
					$this->move_files_folders( $src . '/' . $file, $dst . '/' . $file );
				} else {
					copy( $src . '/' . $file, $dst . '/' . $file );
					wp_delete_file( $src . '/' . $file );
				}
			}
		}

		closedir( $dir );
		rmdir( $src ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	public function override_plugin_zip_while_doing_config( $plugin_zip_url ) {

		if ( empty( $plugin_zip_url ) ) {
			return;
		}

		$plugins_path = WP_CONTENT_DIR . '/plugins/';
		$plugin_zip   = $plugins_path . INSTAWP_PLUGIN_SLUG . '.zip';

		// Download the file from remote location
		file_put_contents( $plugin_zip, fopen( $plugin_zip_url, 'r' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		// Setting permission
		chmod( $plugin_zip, 0777 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

		if ( ! function_exists( 'request_filesystem_credentials' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! function_exists( 'show_message' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! class_exists( 'WP_Upgrader_Skin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader-skin.php';
		}

		if ( ! class_exists( 'Automatic_Upgrader_Skin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-automatic-upgrader-skin.php';
		}

		if ( ! class_exists( 'Plugin_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}

		if ( ! defined( 'FS_METHOD' ) ) {
			define( 'FS_METHOD', 'direct' );
		}

		wp_cache_flush();

		$plugin_upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		$installed       = $plugin_upgrader->install( $plugin_zip, array( 'overwrite_package' => true ) );

		if ( $installed ) {

			$installed_plugin_info = $plugin_upgrader->plugin_info();
			$installed_plugin_info = explode( '/', $installed_plugin_info );
			$installed_plugin_slug = isset( $installed_plugin_info[0] ) ? $installed_plugin_info[0] : '';

			if ( ! empty( $installed_plugin_slug ) ) {

				$source      = $plugins_path . $installed_plugin_slug;
				$destination = $plugins_path . INSTAWP_PLUGIN_SLUG;

				$this->move_files_folders( $source, $destination );

				if ( file_exists( $destination ) ) {
					rmdir( $destination ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
				}
			}
		}

		wp_delete_file( $plugin_zip );
	}

	/**
	 * The plugin's routes that are NOT authenticated with the hashed API key, and what they use.
	 *
	 * Every other route in the instawp-connect namespace is authenticated with the hashed InstaWP
	 * API key, so adding or removing a route needs no change here unless its handler checks a
	 * different credential.
	 *
	 * - config:         WordPress username + application password; used before the site has a key.
	 * - sync_token:     the 2-way sync peer token, see validate_sync_api_request().
	 * - api_key_or_raw: the API key raw or hashed; for handlers that accept the raw key.
	 *
	 * @var array<string, string>
	 */
	protected static $route_auth_exceptions = array(
		'/instawp-connect/v1/config'              => 'config',
		'/instawp-connect/v1/sync/download-media' => 'sync_token',
		'/instawp-connect/v1/sync/events'         => 'api_key_or_raw',
		'/instawp-connect/v1/sync/summary'        => 'api_key_or_raw',
	);

	/**
	 * Results of is_authenticated_instawp_request(), per route, for the current request.
	 *
	 * @var array<string, bool>
	 */
	private $auth_results = array();

	/**
	 * Whether the current request is a genuine InstaWP call to one of the plugin's enabled routes:
	 * the only case in which other plugins' REST and maintenance blocks are lifted.
	 *
	 * @return bool
	 */
	protected function is_trusted_instawp_request() {
		$route = $this->get_current_route();

		return $this->is_enabled_instawp_route( $route ) && $this->is_authenticated_instawp_request( $route );
	}

	/**
	 * Whether a route is one of the plugin's own routes and its feature is not turned off.
	 *
	 * @param string $route REST route.
	 *
	 * @return bool
	 */
	protected function is_enabled_instawp_route( $route ) {
		return $this->is_instawp_namespace( $route ) && ! is_wp_error( $this->get_disabled_route_error( $route ) );
	}

	/**
	 * Whether a route is in the plugin's own namespace.
	 *
	 * Anchored to the start of the route and case-insensitive, matching WP_REST_Server routing.
	 *
	 * @param string $route REST route, as returned by get_current_route().
	 *
	 * @return bool
	 */
	protected function is_instawp_namespace( $route ) {
		return is_string( $route ) && 1 === preg_match( '@^/instawp-connect/@i', $route );
	}

	/**
	 * Credential type that authenticates one of the plugin's routes, see $route_auth_exceptions.
	 *
	 * @param string $route REST route in the instawp-connect namespace.
	 *
	 * @return string
	 */
	protected function get_route_auth_type( $route ) {
		$route = strtolower( $route ); // WP_REST_Server matches routes case-insensitively.

		return isset( self::$route_auth_exceptions[ $route ] ) ? self::$route_auth_exceptions[ $route ] : 'api_key';
	}

	/**
	 * Whether the current request carries a valid credential for the route it targets.
	 *
	 * @param string $route REST route.
	 *
	 * @return bool
	 */
	protected function is_authenticated_instawp_request( $route ) {
		// Before rest_api_init there is no REST server to read the request with, and starting one
		// early would run rest_api_init ahead of core.
		if ( $this->has_login_cookie() || ! did_action( 'rest_api_init' ) ) {
			return false;
		}

		if ( isset( $this->auth_results[ $route ] ) ) {
			return $this->auth_results[ $route ];
		}

		$auth_type = $this->get_route_auth_type( $route );
		$result    = false;

		if ( 'api_key' === $auth_type || 'api_key_or_raw' === $auth_type ) {
			$result = true === $this->validate_api_request( $this->get_request_from_globals( $route ), '', 'api_key_or_raw' === $auth_type );
		} elseif ( 'sync_token' === $auth_type ) {
			$result = true === $this->validate_sync_api_request( $this->get_request_from_globals( $route ) );
		} elseif ( 'config' === $auth_type ) {
			$request = $this->get_request_from_globals( $route, true );
			$result  = true === $this->validate_config_credentials( $this->filter_params( $request ) );
		}

		$this->auth_results[ $route ] = $result;

		return $result;
	}

	/**
	 * Whether the request carries a WordPress login cookie.
	 *
	 * InstaWP's own calls to these routes never do, so such a request is never exempted.
	 *
	 * @return bool
	 */
	protected function has_login_cookie() {
		foreach ( array( 'AUTH_COOKIE', 'SECURE_AUTH_COOKIE', 'LOGGED_IN_COOKIE' ) as $cookie ) {
			if ( defined( $cookie ) && ! empty( $_COOKIE[ constant( $cookie ) ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build a WP_REST_Request from the current HTTP request, the same way WP_REST_Server does.
	 *
	 * Needed because `rest_authentication_errors` runs before the server hands its own request
	 * object to anyone.
	 *
	 * @param string $route     REST route.
	 * @param bool   $with_body Whether to read the raw request body.
	 *
	 * @return WP_REST_Request
	 */
	protected function get_request_from_globals( $route, $with_body = false ) {
		$method  = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$request = new WP_REST_Request( $method, $route );
		$request->set_headers( rest_get_server()->get_headers( wp_unslash( $_SERVER ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$request->set_query_params( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$request->set_body_params( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( $with_body ) {
			$request->set_body( WP_REST_Server::get_raw_data() );
		}

		return $request;
	}

	/**
	 * Validate the WordPress username + application password sent to the config route.
	 *
	 * Used by set_config(), which checks first that both fields are present, and by the REST
	 * authentication gate, where an empty field fails as "no user found".
	 *
	 * @param array $parameters Request parameters.
	 *
	 * @return true|WP_Error
	 */
	protected function validate_config_credentials( $parameters ) {
		// The REST access gate and set_config() both check the same request: check it once, so a
		// failed attempt is reported to security plugins only once. The cache lives for the PHP
		// process, i.e. one HTTP request; a long-running process (tests, WP-CLI) would keep the
		// first result for the same username and password.
		static $results = array();

		$cache_key = md5( wp_json_encode( array( isset( $parameters['wp_username'] ) ? $parameters['wp_username'] : '', isset( $parameters['application_password'] ) ? $parameters['application_password'] : '' ) ) );
		if ( ! isset( $results[ $cache_key ] ) ) {
			$results[ $cache_key ] = $this->check_config_credentials( $parameters );
		}

		return $results[ $cache_key ];
	}

	/**
	 * @param array $parameters Request parameters.
	 *
	 * @return true|WP_Error
	 */
	private function check_config_credentials( $parameters ) {
		$wp_username          = isset( $parameters['wp_username'] ) ? sanitize_text_field( $parameters['wp_username'] ) : '';
		$application_password = isset( $parameters['application_password'] ) ? sanitize_text_field( $parameters['application_password'] ) : '';

		$application_password = base64_decode( $application_password ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$wp_username          = base64_decode( $wp_username ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		// One message for every failure, so the response does not tell which usernames exist or
		// which of them are administrators.
		$error = new WP_Error( 403, esc_html__( 'Invalid username or application password, or the user is not an administrator.', 'instawp-connect' ) );

		if ( ! is_string( $wp_username ) || '' === $wp_username || ! is_string( $application_password ) || '' === $application_password ) {
			return $error;
		}

		// Core's own check: it supports every application password hash format, honours sites
		// where application passwords are switched off, and reports failures to security plugins.
		$wp_user = wp_authenticate_application_password( null, $wp_username, $application_password );

		if ( ! $wp_user instanceof WP_User || ! user_can( $wp_user, 'manage_options' ) ) {
			// Keep the real reason for support; the caller only ever sees the generic message.
			// Anyone can trigger most reasons without valid credentials, so each one is logged at
			// most once an hour and cannot crowd other entries out of the short error log.
			$reason   = is_wp_error( $wp_user ) ? $wp_user->get_error_code() : ( $wp_user instanceof WP_User ? 'not_administrator' : 'not_authenticated' );
			$throttle = 'instawp_config_refused_' . substr( sanitize_key( $reason ), 0, 64 );

			if ( false === get_transient( $throttle ) ) {
				set_transient( $throttle, 1, HOUR_IN_SECONDS );
				Helper::add_error_log( array(
					'message' => 'v1/config credentials refused',
					'reason'  => $reason,
				) );
			}

			return $error;
		}

		// The dashboard's access list covers connecting too: an admin it refuses cannot use an
		// application password to (re)connect the site or replace its keys. Logged like the refusals
		// above, because the caller is only told the credentials were refused.
		if ( ! InstaWP_Access_Control::user_can_access( $wp_user->ID ) ) {
			if ( false === get_transient( 'instawp_config_refused_access_list' ) ) {
				set_transient( 'instawp_config_refused_access_list', 1, HOUR_IN_SECONDS );
				Helper::add_error_log( array(
					'message' => 'v1/config credentials refused',
					'reason'  => 'access_list_refused',
				) );
			}

			return $error;
		}

		return true;
	}

	/**
	 * Error for a route whose feature is turned off with IWP_PLUGIN_DISABLE_FEATURES.
	 *
	 * @param string $route REST route.
	 *
	 * @return WP_Error|false
	 */
	protected function get_disabled_route_error( $route ) {
		$endpoints = array(
			'create' => array( 'pull', 'push', 'post-cleanup' ),
			'manage' => array( 'manage', 'content', 'woocommerce' ),
			'sync'   => array( 'sync' ),
		);

		if ( defined( 'IWP_PLUGIN_DISABLE_FEATURES' ) && is_array( IWP_PLUGIN_DISABLE_FEATURES ) ) {
			foreach ( IWP_PLUGIN_DISABLE_FEATURES as $key ) {
				if ( ! isset( $endpoints[ $key ] ) ) {
					continue;
				}

				foreach ( $endpoints[ $key ] as $endpoint ) {
					if ( strpos( $route, $endpoint ) !== false ) {
						return new WP_Error( 400, esc_html__( 'Route not allowed', 'instawp-connect' ) );
					}
				}
			}
		}

		return false;
	}

	/**
	 * REST route of the current request, or '' when it is not a REST request.
	 *
	 * Once WordPress has parsed the request this is exactly the route rest_api_loaded() passes to
	 * the REST server. Before that (on `init`) it is derived from the URL the same way: a
	 * `rest_route` query var wins over the pretty-permalink path.
	 *
	 * @return string
	 */
	protected function get_current_route() {
		if ( isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && isset( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
			$route = $GLOBALS['wp']->query_vars['rest_route'];
		} elseif ( did_action( 'parse_request' ) ) {
			return '';
		} else {
			$route = $this->get_route_from_url();
		}

		return ( is_string( $route ) && '' !== $route ) ? untrailingslashit( $route ) : '';
	}

	/**
	 * REST route from the request URL, for use before WordPress parses the request.
	 *
	 * @return string
	 */
	protected function get_route_from_url() {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_POST['rest_route'] ) && is_string( $_POST['rest_route'] ) ) {
			return wp_unslash( $_POST['rest_route'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		if ( isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ) {
			return wp_unslash( $_GET['rest_route'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		// phpcs:enable WordPress.Security.NonceVerification

		if ( empty( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}

		// Split off the query string the way WP::parse_request() does; wp_parse_url() would read a
		// leading `//host` as an authority and disagree with core about the path.
		list( $path ) = explode( '?', (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );

		// WP::parse_request() strips the home path case-insensitively.
		if ( '' !== $home ) {
			if ( 0 !== stripos( $path, $home . '/' ) ) {
				return '';
			}
			$path = substr( $path, strlen( $home ) );
		}

		// Core's REST rewrite rules: `<prefix>/...` and, on PATHINFO permalinks, `index.php/<prefix>/...`.
		$pattern = '@^/(?:index\.php/)?' . preg_quote( rest_get_url_prefix(), '@' ) . '(/.*)?$@';

		if ( ! preg_match( $pattern, $path, $matches ) ) {
			return '';
		}

		return empty( $matches[1] ) ? '/' : $matches[1];
	}

	/**
	 * Returns WP_REST_Response.
	 *
	 * @param array $results
	 *
	 * @return WP_REST_Response|WP_Error|WP_HTTP_Response
	 */
	protected function send_response( array $results ) {
		$response = new WP_REST_Response( $results );
		if ( isset( $results['success'] ) && $results['success'] === false ) {
			$response->set_status( 400 );
		}

		return rest_ensure_response( $response );
	}

	/**
	 * Returns error data with WP_REST_Response.
	 *
	 * @param WP_Error $error
	 *
	 * @return WP_REST_Response|WP_Error|WP_HTTP_Response
	 */
	public function throw_error( WP_Error $error ) {
		$response = new WP_REST_Response(
			array(
				'success' => false,
				'message' => $error->get_error_message(),
			)
		);
		$response->set_status( $error->get_error_code() );

		return rest_ensure_response( $response );
	}

	/**
	 * Verify the remote management feature is enable or not.
	 *
	 * @param string $key
	 *
	 * @return bool
	 */
	protected function is_enabled( $key ) {
		$default = in_array( $key, array( 'inventory', 'update_core_plugin_theme', 'activate_deactivate' ) ) ? 'on' : 'off';
		$value   = Option::get_option( 'instawp_rm_' . $key, $default );
		$value   = empty( $value ) ? $default : $value;

		return 'on' === $value;
	}

	/**
	 * Filter params.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return array
	 */
	protected function filter_params( WP_REST_Request $request ) {
		$params = $request->get_params();
		$params = ! is_array( $params ) ? array() : $params;
		if ( array_key_exists( 'rest_route', $params ) ) {
			unset( $params['rest_route'] );
		}

		return $params;
	}

	/**
	 * Prepare remote management settings list.
	 *
	 * @param string $name
	 *
	 * @return array|string
	 */
	protected function get_management_options( $name = '' ) {
		$options = array(
			'heartbeat'                => __( 'Heartbeat', 'instawp-connect' ),
			'database_manager'         => __( 'Database Manager', 'instawp-connect' ),
			'install_plugin_theme'     => __( 'Install Plugin / Themes', 'instawp-connect' ),
			'update_core_plugin_theme' => __( 'Update Core / Plugin / Themes', 'instawp-connect' ),
			'activate_deactivate'      => __( 'Activate / Deactivate', 'instawp-connect' ),
			'config_management'        => __( 'Config Management', 'instawp-connect' ),
			'inventory'                => __( 'Site Inventory', 'instawp-connect' ),
			'debug_log'                => __( 'Debug Log', 'instawp-connect' ),
		);

		if ( ! empty( $name ) ) {
			return isset( $options[ $name ] ) ? $options[ $name ] : '';
		}

		return $options;
	}
}

new InstaWP_Rest_Api();
