<?php
/**
 * Role Service - Create and manage roles
 * 
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Application\Services;

class RoleService {

    const CAP_VIEW_LETTER    = 'persian_oa_view_letter';
    const CAP_TASKS          = 'persian_oa_access_tasks';
    const CAP_MEETINGS       = 'persian_oa_access_meetings';
    const CAP_SETTINGS       = 'persian_oa_manage_settings';
    const CAP_USERS          = 'persian_oa_manage_users';
    const CAP_MANAGE_LETTERS = 'persian_oa_manage_all_letters';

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
            self::CAP_MANAGE_LETTERS,
            'persian_oa_create_letter',
            'persian_oa_edit_letter',
            'persian_oa_delete_letter',
            self::CAP_VIEW_LETTER,
            'persian_oa_create_referral',
            self::CAP_SETTINGS,
            self::CAP_USERS,
            self::CAP_TASKS,
            self::CAP_MEETINGS,
        ];
    }

    /**
     * Create default roles and capabilities
     */
    public static function createDefaultRoles() {
        // Remove default subscriber capabilities from all users
        $subscriber = get_role('subscriber');
        
        // Office Manager Role
        $manager = add_role('persian_oa_manager', 'مدیر دبیرخانه', [
            'read' => true,
            'edit_posts' => false,
            'delete_posts' => false,
            'persian_oa_manage_all_letters' => true,
            'persian_oa_create_letter' => true,
            'persian_oa_edit_letter' => true,
            'persian_oa_delete_letter' => true,
            'persian_oa_view_letter' => true,
            'persian_oa_create_referral' => true,
            'persian_oa_manage_settings' => true,
            'persian_oa_manage_users' => true,
            'persian_oa_access_tasks' => true,
            'persian_oa_access_meetings' => true,
        ]);
        
        // If role already exists, update capabilities
        if (!$manager) {
            $manager = get_role('persian_oa_manager');
            if ($manager) {
                $manager->add_cap('persian_oa_manage_all_letters');
                $manager->add_cap('persian_oa_create_letter');
                $manager->add_cap('persian_oa_edit_letter');
                $manager->add_cap('persian_oa_delete_letter');
                $manager->add_cap('persian_oa_view_letter');
                $manager->add_cap('persian_oa_create_referral');
                $manager->add_cap('persian_oa_manage_settings');
                $manager->add_cap('persian_oa_manage_users');
                $manager->add_cap('persian_oa_access_tasks');
                $manager->add_cap('persian_oa_access_meetings');
            }
        }
        
        // Office Staff Role
        $staff = add_role('persian_oa_staff', 'کارشناس دبیرخانه', [
            'read' => true,
            'edit_posts' => false,
            'delete_posts' => false,
            'persian_oa_create_letter' => true,
            'persian_oa_edit_letter' => true,
            'persian_oa_view_letter' => true,
            'persian_oa_create_referral' => true,
            'persian_oa_access_tasks' => true,
            'persian_oa_access_meetings' => true,
        ]);
        
        // If role already exists, update capabilities
        if (!$staff) {
            $staff = get_role('persian_oa_staff');
            if ($staff) {
                $staff->add_cap('persian_oa_create_letter');
                $staff->add_cap('persian_oa_edit_letter');
                $staff->add_cap('persian_oa_view_letter');
                $staff->add_cap('persian_oa_create_referral');
                $staff->add_cap('persian_oa_access_tasks');
                $staff->add_cap('persian_oa_access_meetings');
            }
        }
        
        // Office User Role (Read Only)
        $user = add_role('persian_oa_user', 'کاربر دبیرخانه', [
            'read' => true,
            'edit_posts' => false,
            'delete_posts' => false,
            'persian_oa_view_letter' => true,
            'persian_oa_access_tasks' => true,
            'persian_oa_access_meetings' => true,
        ]);
        
        // If role already exists, update capabilities
        if (!$user) {
            $user = get_role('persian_oa_user');
            if ($user) {
                $user->add_cap('persian_oa_view_letter');
                $user->add_cap('persian_oa_access_tasks');
                $user->add_cap('persian_oa_access_meetings');
            }
        }
        
        // Add capabilities to administrator (ALWAYS update, even if exists)
        $admin = get_role('administrator');
        if ($admin) {
            $admin->add_cap('persian_oa_manage_all_letters');
            $admin->add_cap('persian_oa_create_letter');
            $admin->add_cap('persian_oa_edit_letter');
            $admin->add_cap('persian_oa_delete_letter');
            $admin->add_cap('persian_oa_view_letter');
            $admin->add_cap('persian_oa_create_referral');
            $admin->add_cap('persian_oa_manage_settings');
            $admin->add_cap('persian_oa_manage_users');
            $admin->add_cap('persian_oa_access_tasks');
            $admin->add_cap('persian_oa_access_meetings');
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





