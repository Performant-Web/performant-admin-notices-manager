<?php
/**
 * Who gets a collected view (SPEC F11).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * Decides whether collection is on for a user, from the ticked roles.
 */
final class RoleRules {

	/**
	 * Whether notices are collected for this user.
	 *
	 * @param int $user_id User.
	 */
	public static function collects_for( int $user_id ): bool {
		$on = self::rule( $user_id );

		/**
		 * Filters whether notices are collected for a user. Applied after the rule; a non-bool return is ignored. Cannot override "Show everything".
		 *
		 * @param bool $on      The rule's answer.
		 * @param int  $user_id User.
		 */
		$filtered = apply_filters( 'perfnotices_capture_for_user', $on, $user_id );
		// @phpstan-ignore function.alreadyNarrowedType
		return is_bool( $filtered ) ? $filtered : $on;
	}

	/**
	 * The rule without the filter: any ticked role wins; administrators and users with no role here are always on.
	 *
	 * @param int $user_id User.
	 */
	private static function rule( int $user_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return true;
		}
		if ( is_multisite() && is_super_admin( $user_id ) ) {
			return true;
		}
		$roles = array_values( (array) $user->roles );
		if ( ! $roles || in_array( 'administrator', $roles, true ) ) {
			return true;
		}
		$ticked = (array) Settings::v02()['capture_roles'];
		return (bool) array_intersect( $roles, $ticked );
	}
}
