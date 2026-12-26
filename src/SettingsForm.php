<?php
/**
 * The v0.2 settings sections and their save handler (SPEC F10).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * SPEC §9 component 12 (v0.2 sections). Today: "Plugins and themes". The other sections post to the same handler.
 */
final class SettingsForm {

	private const ACTION = 'perfnotices_save_rules';
	private const MAX    = 200;

	/**
	 * Hook the save action. Logged-in only: there is no nopriv handler.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
	}

	/**
	 * Save what was posted; on any failure nothing is written.
	 */
	public function save(): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! is_string( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::ACTION ) ) {
			$this->done( 'nonce' );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			$this->done( 'capability' );
		}
		$stored = get_option( Settings::OPTION );
		$stored = is_array( $stored ) ? $stored : array();
		$code   = null;
		// Nonce checked above; every key and value is checked against an allowed list.
		if ( isset( $_POST['rules'] ) ) {
			$code = $this->apply_rules( $stored, wp_unslash( $_POST['rules'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( ! $code && isset( $_POST['capture_roles'] ) ) {
			$code = $this->apply_roles( $stored, wp_unslash( $_POST['capture_roles'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( ! $code ) {
			$code = $this->apply_appearance( $stored, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( $code ) {
			$this->done( $code );
		}
		// One write, after everything validated.
		if ( get_option( Settings::OPTION ) !== $stored ) {
			update_option( Settings::OPTION, $stored );
		}
		SourceRules::reset();
		$this->done( 'saved', isset( $_POST['menu_parent'] ) ? admin_url( $stored['menu_parent'] . '?page=' . Panel::SLUG ) : null ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Print the "Plugins and themes" section (administrators only, not in network or user admin).
	 */
	public static function render(): void {
		if ( is_network_admin() || is_user_admin() ) {
			return;
		}
		// A user without manage_options who posted the form is told why nothing changed (F10 criterion 5).
		self::result_line();
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$rules = (array) Settings::v02()['source_rules'];
		$rows  = self::rows( $rules );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<h2>' . esc_html__( 'Plugins and themes', 'performant-admin-notices-manager' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html( SourceResolver::label( array( 'kind' => 'core' ) ) ) . '</th><td>' . esc_html__( 'Always where it is', 'performant-admin-notices-manager' ) . '</td></tr>';
		foreach ( $rows as $key => $label ) {
			self::row( $key, $label, isset( $rules[ $key ] ) );
		}
		echo '</tbody></table>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No plugin or theme has printed a notice yet.', 'performant-admin-notices-manager' ) . '</p>';
		}
		self::roles_section();
		self::appearance_section();
		submit_button( __( 'Save rules', 'performant-admin-notices-manager' ) );
		echo '</form>';
	}

	/**
	 * "Who gets a collected view": one checkbox per registered role (F11).
	 */
	private static function roles_section(): void {
		$ticked = (array) Settings::v02()['capture_roles'];
		echo '<h2>' . esc_html__( 'Who gets a collected view', 'performant-admin-notices-manager' ) . '</h2><fieldset>';
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$label = translate_user_role( $name );
			if ( 'administrator' === $slug ) {
				// A disabled box posts nothing, so the hidden field keeps the field present.
				echo '<input type="hidden" name="capture_roles[]" value="administrator"><label><input type="checkbox" checked disabled> ' . esc_html( $label ) . '</label> <span class="description">' . esc_html__( 'Always on, so someone can always see the held list', 'performant-admin-notices-manager' ) . '</span><br>';
				continue;
			}
			printf( '<label><input type="checkbox" name="capture_roles[]" value="%1$s"%2$s> %3$s</label><br>', esc_attr( $slug ), checked( in_array( $slug, $ticked, true ), true, false ), esc_html( $label ) );
		}
		echo '</fieldset>';
	}

	/**
	 * "Appearance": placement, count on the parent, list order (F12).
	 */
	private static function appearance_section(): void {
		$v = Settings::v02();
		echo '<h2>' . esc_html__( 'Appearance', 'performant-admin-notices-manager' ) . '</h2>';
		$parents = array(
			'index.php' => __( 'Dashboard', 'performant-admin-notices-manager' ),
			'tools.php' => __( 'Tools', 'performant-admin-notices-manager' ),
		);
		self::radios( 'menu_parent', __( 'Show the Notices screen under', 'performant-admin-notices-manager' ), (string) $v['menu_parent'], $parents );
		echo '<p><input type="hidden" name="bubble_parent" value="0"><label><input type="checkbox" name="bubble_parent" value="1"' . checked( (bool) $v['bubble_parent'], true, false ) . '> ' . esc_html__( 'Show the count on the Dashboard or Tools menu item too', 'performant-admin-notices-manager' ) . '</label></p>';
		$orders = array(
			'source' => __( 'By plugin or theme', 'performant-admin-notices-manager' ),
			'newest' => __( 'Newest first', 'performant-admin-notices-manager' ),
		);
		self::radios( 'order', __( 'List held notices', 'performant-admin-notices-manager' ), (string) $v['order'], $orders );
	}

	/**
	 * A labelled radio group.
	 *
	 * @param string                $name    Field name.
	 * @param string                $legend  Group label.
	 * @param string                $current Selected value.
	 * @param array<string, string> $options Value => label.
	 */
	private static function radios( string $name, string $legend, string $current, array $options ): void {
		echo '<fieldset><legend>' . esc_html( $legend ) . '</legend>';
		foreach ( $options as $value => $label ) {
			printf( '<label><input type="radio" name="%1$s" value="%2$s"%3$s> %4$s</label><br>', esc_attr( $name ), esc_attr( $value ), checked( $current === $value, true, false ), esc_html( $label ) );
		}
		echo '</fieldset>';
	}

	/**
	 * One source: Collect or Keep where it is.
	 *
	 * @param string $key   Source key.
	 * @param string $label Source label.
	 * @param bool   $keep  Whether the rule is "keep".
	 */
	private static function row( string $key, string $label, bool $keep ): void {
		$name = 'rules[' . $key . ']';
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html( $label ) . '</legend>';
		printf(
			'<label><input type="radio" name="%1$s" value="collect"%2$s> %3$s</label><br><label><input type="radio" name="%1$s" value="keep"%4$s> %5$s</label>',
			esc_attr( $name ),
			checked( $keep, false, false ),
			esc_html__( 'Collect', 'performant-admin-notices-manager' ),
			checked( $keep, true, false ),
			esc_html__( 'Keep where it is', 'performant-admin-notices-manager' )
		);
		echo '</fieldset></td></tr>';
	}

	/**
	 * The rows: key => label, sorted by label. Never core, never unknown.
	 *
	 * @param array<string, mixed> $rules Stored rules.
	 * @return array<string, string>
	 */
	private static function rows( array $rules ): array {
		$user_id = get_current_user_id();
		$store   = new Store();
		$keys    = array_keys( $rules );
		foreach ( $store->seen( $user_id ) as $entry ) {
			$keys[] = (string) ( $entry['key'] ?? '' );
		}
		foreach ( $store->held( $user_id ) as $notice ) {
			$source = (array) ( $notice['source'] ?? array() );
			$keys[] = ( $source['kind'] ?? '' ) . ':' . ( $source['slug'] ?? '' );
		}
		$rows = array();
		foreach ( array_unique( $keys ) as $key ) {
			if ( preg_match( '/^(plugin|theme):[a-z0-9._-]+$/i', $key ) ) {
				$rows[ $key ] = self::label_of( $key );
			}
		}
		asort( $rows, SORT_NATURAL | SORT_FLAG_CASE );
		return $rows;
	}

	/**
	 * Label of a "kind:slug" key.
	 *
	 * @param string $key Source key.
	 */
	private static function label_of( string $key ): string {
		list( $kind, $slug ) = explode( ':', $key, 2 );
		return SourceResolver::label(
			array(
				'kind' => $kind,
				'slug' => $slug,
			)
		);
	}

	/**
	 * Validate the posted rules into $stored. Returns a failure code, or null.
	 *
	 * @param array<string, mixed> $stored Option value being built.
	 * @param mixed                $posted Raw `rules` field.
	 */
	private function apply_rules( array &$stored, $posted ): ?string {
		if ( ! is_array( $posted ) ) {
			return 'invalid';
		}
		$rules = (array) Settings::v02()['source_rules'];
		$rows  = self::rows( $rules );
		foreach ( $posted as $key => $value ) {
			if ( ! is_string( $key ) || ! isset( $rows[ $key ] ) || ! in_array( $value, array( 'collect', 'keep' ), true ) ) {
				return 'invalid';
			}
			if ( 'keep' === $value ) {
				$rules[ $key ] = array(
					'rule'  => 'keep',
					'label' => $rows[ $key ],
				);
			} else {
				unset( $rules[ $key ] );
			}
		}
		if ( count( $rules ) > self::MAX ) {
			return 'too_many';
		}
		$stored['source_rules'] = $rules;
		return null;
	}

	/**
	 * Validate the posted roles into $stored; administrator is always kept (F11).
	 *
	 * @param array<string, mixed> $stored Option value being built.
	 * @param mixed                $posted Raw `capture_roles` field.
	 */
	private function apply_roles( array &$stored, $posted ): ?string {
		$known = array_keys( wp_roles()->get_names() );
		if ( ! is_array( $posted ) ) {
			return 'invalid';
		}
		foreach ( $posted as $slug ) {
			if ( ! is_string( $slug ) || ! in_array( $slug, $known, true ) ) {
				return 'invalid';
			}
		}
		$stored['capture_roles'] = array_values( array_unique( array_merge( array( 'administrator' ), $posted ) ) );
		return null;
	}

	/**
	 * Validate the posted Appearance values into $stored (F12). Absent fields stay as they are.
	 *
	 * @param array<string, mixed> $stored Option value being built.
	 * @param array<string, mixed> $post   Unslashed POST.
	 */
	private function apply_appearance( array &$stored, array $post ): ?string {
		$allowed = array(
			'menu_parent' => array( 'index.php', 'tools.php' ),
			'order'       => array( 'source', 'newest' ),
		);
		foreach ( $allowed as $field => $values ) {
			if ( ! isset( $post[ $field ] ) ) {
				continue;
			}
			if ( ! is_string( $post[ $field ] ) || ! in_array( $post[ $field ], $values, true ) ) {
				return 'invalid';
			}
			$stored[ $field ] = $post[ $field ];
		}
		if ( isset( $post['bubble_parent'] ) ) {
			if ( ! in_array( $post['bubble_parent'], array( '1', '0', 1, 0 ), true ) ) {
				return 'invalid';
			}
			$stored['bubble_parent'] = (bool) (int) $post['bubble_parent'];
		}
		return null;
	}

	/**
	 * Redirect back to the screen with the result (303), then stop.
	 *
	 * @param string      $code saved, nonce, capability, invalid or too_many.
	 * @param string|null $to   Where to go instead of back (the screen under its new parent).
	 */
	private function done( string $code, ?string $to = null ): void {
		$back = $to ? $to : wp_get_referer();
		$back = $back ? $back : admin_url( Placement::parent() . '?page=' . Panel::SLUG );
		wp_safe_redirect( add_query_arg( 'perfnotices_rules', $code, $back ), 303 );
		exit;
	}

	/**
	 * "Rules saved." or why they were not, on our own screen only.
	 */
	private static function result_line(): void {
		$code = isset( $_GET['perfnotices_rules'] ) ? sanitize_key( wp_unslash( $_GET['perfnotices_rules'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a message.
		if ( 'saved' === $code ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Rules saved.', 'performant-admin-notices-manager' ) . '</p></div>';
			return;
		}
		$causes = array(
			'nonce'      => __( 'the form expired, reload the page and try again', 'performant-admin-notices-manager' ),
			'capability' => __( 'you are not allowed to change these settings', 'performant-admin-notices-manager' ),
			'invalid'    => __( 'a value was not allowed', 'performant-admin-notices-manager' ),
			'too_many'   => __( 'more than 200 rules', 'performant-admin-notices-manager' ),
		);
		if ( isset( $causes[ $code ] ) ) {
			/* translators: %s: why the rules were not saved. */
			$text = sprintf( __( 'Rules were not saved: %s. Nothing was changed.', 'performant-admin-notices-manager' ), $causes[ $code ] );
			echo '<div class="notice notice-error inline"><p>' . esc_html( $text ) . '</p></div>';
		}
	}
}
