<?php
/**
 *
 * This file is used for change event traking
 *
 * @link       https://instawp.com/
 * @since      1.0
 * @package    instaWP
 * @subpackage instaWP/admin
 */
/**
 * This file is used for change event tracking
 *
 * @since      1.0
 * @package    instawp
 * @subpackage instawp/admin
 * @author     instawp team
 */

use InstaWP\Connect\Helpers\Helper;
use InstaWP\Connect\Helpers\Option;

defined( 'ABSPATH' ) || die;

class InstaWP_Sync_Helpers {

	/**
	 * Sync parser log option name
	 */
	public static $iwp_sync_parser_log = 'iwp_sync_parser_log';

	/**
	 * get post type singular name
	 *
	 * @param $post_type
	 *
	 * @return string
	 */
	public static function get_post_type_name( $post_type ) {
		$post_type_object = get_post_type_object( $post_type );
		if ( ! empty( $post_type_object ) ) {
			return $post_type_object->labels->singular_name;
		}

		return '';
	}

	/**
	 * Get or set failed direct download attachment events
	 * 
	 * @param array $event_ids
	 * 
	 * @return array
	 */
	public static function failed_direct_process_media_events( $event_ids = array() ) {
		// Get failed direct download attachment events
		$failed_events = get_option( 'iwp_failed_direct_process_media_events' );
		$failed_events = empty( $failed_events ) ? array() : $failed_events;

		if ( ! empty( $event_ids['add'] ) || ( ! empty( $failed_events ) && ! empty( $event_ids['remove'] ) ) ) {
			// Add event ids in failed direct download attachment events
			if ( ! empty( $event_ids['add'] ) && is_array( $event_ids['add'] ) ) {
				$event_ids['add'] = array_map( 'intval', $event_ids['add'] );
				$failed_events = array_merge( $failed_events, $event_ids['add'] );
			}

			// Remove event ids from failed direct download attachment events
			if ( ! empty( $event_ids['remove'] ) && is_array( $event_ids['remove'] ) ) {
				$event_ids['remove'] = array_map( 'intval', $event_ids['remove'] );
				$failed_events = array_diff( $failed_events, $event_ids['remove'] );
			}
			$failed_events = array_unique( $failed_events );
			update_option( 'iwp_failed_direct_process_media_events', $failed_events );
		}
		
		return $failed_events;
	}

	/**
	 * Get or set current sync parser log
	 *
	 * @param string $message current sync parser message
	 * @param boolean $error has error
	 *
	 * @return array sync parser log
	 */
	public static function get_set_sync_parser_log( $message = '', $error = false ) {
		// Current event ID
		global $iwp_sync_process_event_id;
		if ( empty( $iwp_sync_process_event_id ) ) {
			return array();
		}

		// Get sync parser log
		$log = get_option( self::$iwp_sync_parser_log );
		$log = empty( $log ) ? array() : $log;

		if ( empty( $log[ $iwp_sync_process_event_id ] ) ) {
			$log[ $iwp_sync_process_event_id ] = array(
				'message' => array(),
			);
		}

		if ( ! empty( $message ) ) {
			$log[ $iwp_sync_process_event_id ]['message'][] = $message;
			if ( true === $error ) {
				$log[ $iwp_sync_process_event_id ]['error'] = true;
				$log[ $iwp_sync_process_event_id ]['error_message'] = $message;
				error_log( $message );
			}

			update_option( self::$iwp_sync_parser_log, $log );
		}

		return $log;
	} 

	/*
     * Update post metas
     */
	public static function get_post_reference_id( $post_id ) {
		$reference_id = get_post_meta( $post_id, 'instawp_event_sync_reference_id', true );

		return ! empty( $reference_id ) ? $reference_id : self::set_post_reference_id( $post_id );
	}

	/**
	 * Retrieve the post type name, post name and its associated reference ID.
	 *
	 * @param int $post_id The ID of the post to retrieve.
	 *
	 * @return array An associative array containing the post type name, post name and its reference ID.
	 */
	public static function get_post_type_name_reference_id( $post_id ) {
		if ( empty( $post_id ) || ! is_numeric( $post_id ) || 0 >= intval( $post_id ) ) {
			return false;
		}

		$post = get_post( $post_id );

		if ( empty( $post ) ) {
			return false;
		}

		return array(
			'post_type'    => $post->post_type,
			'post_name'    => $post->post_name,
			'reference_id' => self::get_post_reference_id( $post->ID ),
		);
	}

	/**
	 * Retrieve the post data, post meta and its associated reference ID.
	 *
	 * @param int $post_id The ID of the post to retrieve.
	 *
	 * @return array An associative array containing the post object and its reference ID.
	 */
	public static function get_post_meta_reference_id( $post_id ) {
		if ( empty( $post_id ) || ! is_numeric( $post_id ) || 0 >= intval( $post_id ) ) {
			return false;
		}

		$post = get_post( $post_id );

		if ( empty( $post ) ) {
			return false;
		}

		return array(
			'post_id'      => $post->ID,
			'post_data'    => $post,
			'meta_data'    => get_post_meta( $post->ID ),
			'reference_id' => self::get_post_reference_id( $post->ID ),
		);
	}

	/*
	 * Update post metas
	 */
	public static function set_post_reference_id( $post_id, $reference_id = '' ) {
		$reference_id = ! empty( $reference_id ) ? $reference_id : Helper::get_random_string( 8 );
		update_post_meta( $post_id, 'instawp_event_sync_reference_id', $reference_id );

		return $reference_id;
	}

	/*
	 * Get user metas
	 */
	public static function get_term_reference_id( $term_id ) {
		$reference_id = get_term_meta( $term_id, 'instawp_event_term_sync_reference_id', true );

		return ! empty( $reference_id ) ? $reference_id : self::set_term_reference_id( $term_id );
	}

	/**
	 * Retrieve the term taxonomy, slug and its associated reference ID.
	 *
	 * @param int $term_id The ID of the term to retrieve.
	 *
	 * @return array An associative array containing the term taxonomy, slug and its reference ID.
	 */
	public static function get_term_taxonomy_slug_reference_id( $term_id, $taxonomy = '' ) {
		if ( empty( $term_id ) || ! is_numeric( $term_id ) || 0 >= intval( $term_id ) ) {
			return false;
		}

		$term = get_term( $term_id, $taxonomy );

		if ( empty( $term ) || is_wp_error( $term ) ) {
			return false;
		}

		return array(
			'taxonomy'     => $term->taxonomy,
			'slug'         => $term->slug,
			'reference_id' => self::get_term_reference_id( $term->term_id ),
		);
	}

	/*
	 * Update user metas
	 */
	public static function set_term_reference_id( $term_id, $reference_id = '' ) {
		$reference_id = ! empty( $reference_id ) ? $reference_id : Helper::get_random_string( 8 );
		update_term_meta( $term_id, 'instawp_event_term_sync_reference_id', $reference_id );

		return $reference_id;
	}

	/*
     * Get user metas
     */
	public static function get_user_reference_id( $user_id ) {
		$reference_id = get_user_meta( $user_id, 'instawp_event_user_sync_reference_id', true );

		return ! empty( $reference_id ) ? $reference_id : self::set_user_reference_id( $user_id );
	}

	/*
	 * Update user metas
	 */
	public static function set_user_reference_id( $user_id, $reference_id = '' ) {
		$reference_id = ! empty( $reference_id ) ? $reference_id : Helper::get_random_string( 8 );
		update_user_meta( $user_id, 'instawp_event_user_sync_reference_id', $reference_id );

		return $reference_id;
	}

	public static function can_sync( $module ) {
		$syncing_status = get_option( 'instawp_is_event_syncing', 0 );
		$can_sync       = ( intval( $syncing_status ) === 1 ) && self::is_enabled( $module );

		return (bool) apply_filters( 'instawp/filters/can_two_way_sync', $can_sync, $module );
	}

	public static function sync_response( $data, $log_data = array(), $args = array() ) {
		// Get global log
		$log  = self::get_set_sync_parser_log();
		$log = empty( $log[ $data->id ] ) ? array() : $log[ $data->id ];
		// Check error
		$error = ( isset( $log['error'] ) && true === $log['error'] ) ? true : false;
		// Check message
		if ( ! empty( $log['message'] ) ) {
			// Flush log data
			update_option( self::$iwp_sync_parser_log, array() );
			// Encode message
			$log['message'] = json_encode( $log['message'] );
			if ( ! empty( $log_data[ $data->id ] ) ) {
				if ( is_string( $log_data[ $data->id ] ) ) {
					$log_data[ $data->id ] .= "\n" . $log['message'];
				} elseif ( is_array( $log_data[ $data->id ] ) ) {
					$log_data[ $data->id ][] = $log['message'];
				}
			} else {
				$log_data[ $data->id ] = $log['message'];
			} 
		}

		$data = array(
			'data' => wp_parse_args( $args, array(
				'id'      => $data->id,
				'hash'    => $data->event_hash,
				'status'  => $error ? 'pending' : 'completed',
				'message' => $error ? $log['error_message'] : 'Sync successfully.',
			) ),
		);

		if ( ! empty( $log_data ) ) {
			$data['log_data'] = $log_data;
		}

		return $data;
	}

	/**
	 * Verify the sync feature is enabled or not.
	 *
	 * @param string $key
	 *
	 * @return bool
	 */
	public static function is_enabled( $key ) {
        $field         = 'instawp_sync_' . $key;
        $fields        = InstaWP_Setting::get_plugin_settings();
        $sync_settings = wp_list_pluck( $fields['sync_events']['fields'], 'default', 'id' );
		$default       = isset( $sync_settings[ $field ] ) ? $sync_settings[ $field ] : 'off';
		$value         = Option::get_option( $field, $default );
		$value         = empty( $value ) ? $default : $value;

		return 'on' === $value;
	}

	/**
	 * Unserialize a value received from another site without building arbitrary PHP objects.
	 *
	 * Arrays, scalars and stdClass objects (used by some page builders) come through as before. A
	 * value that holds any other class is refused rather than written back half-built.
	 *
	 * @param mixed $value Possibly serialized value.
	 *
	 * @return mixed|WP_Error The value, or WP_Error when it contains a disallowed object.
	 */
	public static function safe_unserialize( $value ) {
		if ( ! is_serialized( $value ) ) {
			return $value;
		}

		$result = @unserialize( trim( $value ), array( 'allowed_classes' => array( 'stdClass' ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize

		if ( self::has_incomplete_class( $result ) ) {
			return new WP_Error( 'iwp_sync_object_value', esc_html__( 'Value could not be safely unserialized, not synced.', 'instawp-connect' ) );
		}

		return $result;
	}

	/**
	 * Whether an unserialized value contains an object whose class was not allowed.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Recursion guard.
	 *
	 * @return bool
	 */
	private static function has_incomplete_class( $value, $depth = 0 ) {
		if ( $depth > 64 ) {
			return true;
		}

		if ( $value instanceof __PHP_Incomplete_Class ) {
			return true;
		}

		if ( is_array( $value ) || $value instanceof stdClass ) {
			foreach ( (array) $value as $item ) {
				if ( self::has_incomplete_class( $item, $depth + 1 ) ) {
					return true;
				}
			}
		}

		return false;
	}

	public static function object_to_array( $object_or_array ) {
		if ( is_object( $object_or_array ) || is_array( $object_or_array ) ) {
			$result = array();
			foreach ( $object_or_array as $key => $value ) {
				$result[ $key ] = self::object_to_array( $value );
			}

			return $result;
		}

		return $object_or_array;
	}

	/**
	 * get post type singular name
	 *
	 * @param $post_name
	 * @param $post_type
	 */
	public static function get_post_by_name( $post_name, $post_type ) {
		global $wpdb;

		$post = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_name = %s AND post_type= %s ", $post_name, $post_type ) );
		if ( $post ) {
			return get_post( $post );
		}

		return null;
	}

	/**
	 * Flattens the post meta array by replacing single-element arrays with their sole element.
	 *
	 * Iterates through the provided meta array and for each key, if the value is an array with
	 * exactly one element, it replaces the array with that single element.
	 *
	 * @param array $meta The meta data array where keys are meta keys and values are meta values,
	 *                    which can be single-element arrays.
	 *                    
	 * @return array The flattened meta array with single-element arrays replaced by their element.
	 */
	public static function flat_post_meta( $meta = array() ) {
		if ( empty( $meta ) || ! is_array( $meta ) ) {
			return array();
		}
		foreach ( $meta as $key => $value ) {
			if ( is_array( $value ) && 1 === count( $value ) && isset( $value[0] ) ) {
				$meta[ $key ] = $value[0];
			}
		}
		return $meta;
	}

	public static function get_post_by_reference( $post_type, $reference_id, $post_name ) {
		$post = get_posts( array(
			'post_type'   => $post_type,
			'meta_key'    => 'instawp_event_sync_reference_id',
			'meta_value'  => $reference_id,
			'post_status' => 'any',
			'nopaging'    => true,
		) );

		return ! empty( $post ) ? reset( $post ) : self::get_post_by_name( $post_name, $post_type );
	}

	public static function get_term_by_reference( $taxonomy, $reference_id, $slug ) {
		$terms = get_terms( array(
			'hide_empty' => false,
			'meta_key'   => 'instawp_event_term_sync_reference_id',
			'meta_value' => $reference_id,
			'taxonomy'   => $taxonomy,
		) );

		return ! empty( $terms ) ? reset( $terms ) : get_term_by( 'slug', $slug, $taxonomy );
	}

	/**
	 * Get taxonomies items
	 */
	public static function get_taxonomies_items( $post_id ) {
		$taxonomies = get_post_taxonomies( $post_id );
		$items      = array();

		if ( ! empty ( $taxonomies ) && is_array( $taxonomies ) ) {
			foreach ( $taxonomies as $taxonomy ) {
				$taxonomy_items = get_the_terms( $post_id, $taxonomy );

				if ( ! empty( $taxonomy_items ) && is_array( $taxonomy_items ) ) {
					foreach ( $taxonomy_items as $k => $item ) {
						$items[ $item->taxonomy ][ $k ] = ( array ) $item;

						if ( $item->parent > 0 ) {
							$items[ $item->taxonomy ][ $k ]['cat_parent'] = ( array ) get_term( $item->parent, $taxonomy );
						}
					}
				}
			}
		}

		return $items;
	}

	public static function reset_post_terms( $post_id ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}term_relationships WHERE object_id = %d",
				$post_id
			)
		);
	}

	public static function is_built_with_elementor( $post_id ) {
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return false;
		}

        $document = \Elementor\Plugin::$instance->documents->get( $post_id );
        if ( ! $document || ! method_exists( $document, 'is_built_with_elementor' ) || ! $document->is_built_with_elementor() ) {
            return false;
        }

		return true;
	}

	/**
	 * Prepare post, term and user ids
	 *
	 * @param array $data
	 * @return array
	 */
	public static function prepare_post_term_user_ids( $data = array() ) {
		foreach ( $data as $item_type => $item_ids ) {
			if ( ! in_array( $item_type, array( 'post_ids', 'term_ids', 'user_ids' ) ) ) {
				continue;
			}
			foreach ( $item_ids as $item_id => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				if ( empty( $item['reference_id'] ) ) {
					unset( $data[ $item_type ][ $item_id ] );
					continue;
				}
				$is_set_id = false; // flag to check if id is set
				if ( $item_type === 'post_ids' ) {
					if ( is_array( $item ) ) {
						if ( ! empty( $item['post_type'] ) && isset( $item['post_name'] ) ) {
							$post = self::get_post_by_reference( $item['post_type'], $item['reference_id'], $item['post_name'] );
							if ( ! empty( $post ) ) {
								$data[ $item_type ][ $item_id ] = $post->ID;
								$is_set_id = true;
							}
						} 
					}
				} elseif ( $item_type === 'term_ids' ) {
					if ( ! empty( $item['taxonomy'] ) && isset( $item['slug'] ) ) {
						$term = self::get_term_by_reference( $item['taxonomy'], $item['reference_id'], $item['slug'] );
						if ( ! empty( $term ) ) {
							$data[ $item_type ][ $item_id ] = $term->term_id;
							$is_set_id = true;
						}
					}
				} elseif ( $item_type === 'user_ids' ) {
					if ( ! empty( $item['user_email'] ) ) {
						$user = get_user_by( 'email', $item['user_email'] );
						if ( ! empty( $user ) ) {
							$data[ $item_type ][ $item_id ] = $user->ID;
							$is_set_id = true;
						}
					}
				}

				if ( ! $is_set_id ) {
					// unset if id is not set
					unset( $data[ $item_type ][ $item_id ] );
				}
			}
		}

		return $data;
	}

	/**
	 * Depth counter for the write window below -- it governs both the `unfiltered_html` grant
	 * and the kses pair.
	 *
	 * parse_post_events() recurses for a post parent, so the windows nest; without a
	 * counter the inner window's restore would revoke the grant while the outer one is
	 * still writing.
	 *
	 * @var int
	 */
	private static $unfiltered_html_depth = 0;

	/**
	 * Is a sync WRITE window currently open?
	 *
	 * Exists so the READ window in parse_post_data() can tell the difference between "I removed
	 * core's kses filters" and "a write window removed them and is still writing", and refrain
	 * from putting them back underneath it.
	 *
	 * @return bool
	 */
	public static function content_filters_disabled() {
		return self::$unfiltered_html_depth > 0;
	}

	/**
	 * Open a sync WRITE window: drop core's kses content filters AND grant `unfiltered_html`.
	 *
	 * Plugins register `register_meta()` sanitize callbacks that strip HTML unless the acting
	 * user can `unfiltered_html`. Elementor does exactly this for `_elementor_data` and
	 * `_elementor_page_settings` (modules/wp-rest/classes/elementor-post-meta.php), running
	 * `wp_kses_post()` over every string in the document when the check fails.
	 *
	 * A sync request authenticates with this plugin's own API key, so there is no logged-in
	 * WordPress user and the check is always false. `kses_remove_filters()` does NOT cover
	 * this: it only removes core's *content* filters (`content_save_pre` and friends), never a
	 * `register_meta()` sanitize callback -- and that callback runs on every `update_metadata()`
	 * call, not just on REST writes.
	 *
	 * The result was silent, unrecoverable content loss on the destination: inline `<svg>` and
	 * `<style>` blocks removed from Elementor widgets, and every `style="..."` attribute
	 * rewritten by `safecss_filter_attr()`.
	 *
	 * The kses pair is folded in here rather than left at the call sites so that both halves of one
	 * write agree about whether the payload is trusted, and so both are governed by the same
	 * counter. That second part matters: parse_post_events() recurses for a post parent, and an
	 * un-counted kses_init_filters() in the inner frame re-enabled core's filters while the OUTER
	 * window was still open -- after which the outer frame's wp_update_post() call re-sanitised
	 * the post's existing post_content through wp_filter_post_kses. That is the very damage class
	 * this window exists to prevent.
	 *
	 * parse_post_data() keeps its own bare kses pair rather than using this one: it is a READ
	 * window, so it needs no capability grant and widening one during a read would be gratuitous.
	 * Its restore is gated on {@see self::content_filters_disabled()} so it cannot re-enable
	 * core's filters underneath an open write window.
	 *
	 * Always pair with {@see self::restore_content_filters()}, from a `finally`.
	 *
	 * @return void
	 */
	public static function disable_content_filters() {
		// Deliberately OUTSIDE the depth guard, and idempotent. A nested frame must re-assert this
		// even when the counter is already above zero, because anything running inside the window
		// may have put core's filters back -- any plugin hooked on save_post can call
		// kses_init_filters(). Our own read window (parse_post_data) no longer does; it asks
		// content_filters_disabled() first. This line is what covers the ones we do not control.
		kses_remove_filters();

		// Same defect class, two more of core's own: both are registered ONCE from an `init` hook
		// based on a capability decision taken then, and NEITHER re-checks the capability when it
		// runs -- so granting the capability inside the window does not reach them and the filter
		// has to be removed outright. wp_strip_custom_css_from_blocks() (content_save_pre @8, WP
		// 7.0+) would still strip block custom CSS out of a synced post_content, and
		// _wp_filter_post_meta_footnotes() (sanitize_post_meta_footnotes, WP 6.3.2+) would still
		// kses the `footnotes` meta. Both are private core functions, hence function_exists().
		if ( function_exists( 'wp_custom_css_remove_filters' ) ) {
			wp_custom_css_remove_filters();
		}

		if ( function_exists( '_wp_footnotes_remove_filters' ) ) {
			_wp_footnotes_remove_filters();
		}

		if ( 0 === self::$unfiltered_html_depth ) {
			add_filter( 'map_meta_cap', array( __CLASS__, 'grant_unfiltered_html_cap' ), 10, 2 );
		}

		++ self::$unfiltered_html_depth;
	}

	/**
	 * Close the window opened by {@see self::disable_content_filters()}.
	 *
	 * Safe to call when no window is open, and safe to call more times than it was opened.
	 *
	 * @return void
	 */
	public static function restore_content_filters() {
		if ( self::$unfiltered_html_depth <= 0 ) {
			self::$unfiltered_html_depth = 0;

			return;
		}

		-- self::$unfiltered_html_depth;

		if ( 0 === self::$unfiltered_html_depth ) {
			remove_filter( 'map_meta_cap', array( __CLASS__, 'grant_unfiltered_html_cap' ), 10 );

			// kses_init(), not kses_init_filters(): core's own state-restoring wrapper only installs
			// the filters when the acting user cannot `unfiltered_html`, so a site that legitimately
			// had them off does not get them switched on by us. Correct only BECAUSE the grant is
			// dropped on the line above -- reversed, it would see our own grant and install nothing.
			kses_init();

			// Same three-way symmetry on the way out, and the same reason for the ordering: each of
			// these wrappers re-reads the capability, so all three must run AFTER the grant is dropped.
			if ( function_exists( 'wp_custom_css_kses_init' ) ) {
				wp_custom_css_kses_init();
			}

			if ( function_exists( '_wp_footnotes_kses_init' ) ) {
				_wp_footnotes_kses_init();
			}
		}
	}

	/**
	 * Map `unfiltered_html` to `exist`, which WP_User::has_cap() grants unconditionally
	 * ("Everyone is allowed to exist"), so the grant also works for the anonymous user a
	 * key-authenticated sync request runs as.
	 *
	 * `map_meta_cap` is used rather than `user_has_cap` because it is the only one of the two
	 * that also covers multisite: there core maps `unfiltered_html` to `do_not_allow` for any
	 * user failing `is_super_admin()`, and has_cap() unsets `do_not_allow` from the granted set,
	 * so a `user_has_cap` grant could never satisfy it.
	 *
	 * DISALLOW_UNFILTERED_HTML is respected. Core documents that constant as denying the
	 * capability to everyone "even admins and super admins", so a site owner who sets it has made
	 * an explicit decision this plugin does not override. The consequence is deliberate and worth
	 * knowing: on such a site Elementor still kses-sanitises synced documents, so inline SVG and
	 * <style> blocks will not survive a sync. That is a stated limit, not an oversight.
	 *
	 * @param string[] $caps Primitive capabilities required of the user.
	 * @param string   $cap  Capability being checked.
	 *
	 * @return string[]
	 */
	public static function grant_unfiltered_html_cap( $caps, $cap ) {
		if ( 'unfiltered_html' !== $cap && 'edit_css' !== $cap ) {
			return $caps;
		}

		if ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) {
			return $caps;
		}

		return array( 'exist' );
	}
}
