<?php
/**
 * Role Service - Create and manage roles
 * 
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Application\Services;

class RoleService {

    const CAP_ACCESS           = 'persian_oa_access';
    const CAP_VIEW_LETTER      = 'persian_oa_view_letter';
    const CAP_TASKS            = 'persian_oa_access_tasks';
    const CAP_CREATE_TASKS     = 'persian_oa_create_tasks';
    const CAP_MANAGE_TASKS     = 'persian_oa_manage_tasks';
    const CAP_MEETINGS         = 'persian_oa_access_meetings';
    const CAP_CREATE_MEETINGS  = 'persian_oa_create_meetings';
    const CAP_MANAGE_MEETINGS  = 'persian_oa_manage_meetings';
    const CAP_VIEW_REPORTS     = 'persian_oa_view_reports';
    const CAP_CREATE_REQUEST   = 'persian_oa_create_request';
    const CAP_MANAGE_WORKFLOWS = 'persian_oa_manage_workflows';
    const CAP_SETTINGS         = 'persian_oa_manage_settings';
    const CAP_USERS            = 'persian_oa_manage_users';
    const CAP_MANAGE_LETTERS   = 'persian_oa_manage_all_letters';

    /**
     * Administrators inherit every plugin capability without a separate role edit.
     */
    public static function register(): void {
        add_filter( 'user_has_cap', [ self::class, 'grantAdministratorCaps' ] );
    }

    /**
     * @param array<string, bool> $allcaps
     * @return array<string, bool>
     */
    public static function grantAdministratorCaps( array $allcaps ): array {
        if ( empty( $allcaps['manage_options'] ) ) {
            return $allcaps;
        }
        foreach ( self::capabilitySlugs() as $cap ) {
            $allcaps[ $cap ] = true;
        }
        return $allcaps;
    }

    /**
     * @return string[]
     */
    public static function capabilitySlugs(): array {
        return [
            self::CAP_ACCESS,
            self::CAP_MANAGE_LETTERS,
            'persian_oa_create_letter',
            'persian_oa_edit_letter',
            'persian_oa_delete_letter',
            self::CAP_VIEW_LETTER,
            'persian_oa_create_referral',
            self::CAP_SETTINGS,
            self::CAP_USERS,
            self::CAP_TASKS,
            self::CAP_CREATE_TASKS,
            self::CAP_MANAGE_TASKS,
            self::CAP_MEETINGS,
            self::CAP_CREATE_MEETINGS,
            self::CAP_MANAGE_MEETINGS,
            self::CAP_VIEW_REPORTS,
            self::CAP_CREATE_REQUEST,
            self::CAP_MANAGE_WORKFLOWS,
        ];
    }

    /**
     * Create default roles and capabilities
     */
    public static function createDefaultRoles() {
        $manager_caps = [
            'persian_oa_access',
            'persian_oa_manage_all_letters',
            'persian_oa_create_letter',
            'persian_oa_edit_letter',
            'persian_oa_delete_letter',
            'persian_oa_view_letter',
            'persian_oa_create_referral',
            'persian_oa_manage_settings',
            'persian_oa_manage_users',
            'persian_oa_access_tasks',
            'persian_oa_create_tasks',
            'persian_oa_manage_tasks',
            'persian_oa_access_meetings',
            'persian_oa_create_meetings',
            'persian_oa_manage_meetings',
            'persian_oa_view_reports',
            'persian_oa_create_request',
            'persian_oa_manage_workflows',
        ];

        $staff_caps = [
            'persian_oa_access',
            'persian_oa_create_letter',
            'persian_oa_edit_letter',
            'persian_oa_view_letter',
            'persian_oa_create_referral',
            'persian_oa_access_tasks',
            'persian_oa_create_tasks',
            'persian_oa_access_meetings',
            'persian_oa_create_meetings',
            'persian_oa_create_request',
        ];

        $user_caps = [
            'persian_oa_access',
            'persian_oa_view_letter',
            'persian_oa_access_tasks',
            'persian_oa_access_meetings',
        ];

        $base_caps = [
            'read'         => true,
            'edit_posts'   => false,
            'delete_posts' => false,
        ];

        // Office Manager Role
        $manager = add_role( 'persian_oa_manager', 'مدیر دبیرخانه', array_merge( $base_caps, array_fill_keys( $manager_caps, true ) ) );
        if ( ! $manager ) {
            $manager = get_role( 'persian_oa_manager' );
            if ( $manager ) {
                foreach ( $manager_caps as $cap ) {
                    $manager->add_cap( $cap );
                }
            }
        }

        // Office Staff Role
        $staff = add_role( 'persian_oa_staff', 'کارشناس دبیرخانه', array_merge( $base_caps, array_fill_keys( $staff_caps, true ) ) );
        if ( ! $staff ) {
            $staff = get_role( 'persian_oa_staff' );
            if ( $staff ) {
                foreach ( $staff_caps as $cap ) {
                    $staff->add_cap( $cap );
                }
            }
        }

        // Office User Role (Read Only)
        $user = add_role( 'persian_oa_user', 'کاربر دبیرخانه', array_merge( $base_caps, array_fill_keys( $user_caps, true ) ) );
        if ( ! $user ) {
            $user = get_role( 'persian_oa_user' );
            if ( $user ) {
                foreach ( $user_caps as $cap ) {
                    $user->add_cap( $cap );
                }
            }
        }

        // Add capabilities to administrator (ALWAYS update, even if exists)
        $admin = get_role( 'administrator' );
        if ( $admin ) {
            foreach ( self::capabilitySlugs() as $cap ) {
                $admin->add_cap( $cap );
            }
        }
    }
    
    /**
     * Remove custom roles
     */
    public static function removeRoles() {
        remove_role('persian_oa_manager');
        remove_role('persian_oa_staff');
        remove_role('persian_oa_user');
    }
}





