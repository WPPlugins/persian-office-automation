<?php
/**
 * Main Plugin Class - Singleton Pattern
 * 
 * @package PersianOfficeAutomation\Core
 */

namespace PersianOfficeAutomation\Core;

use PersianOfficeAutomation\Application\Services\CronService;
use PersianOfficeAutomation\Application\Services\NotificationService;
use PersianOfficeAutomation\Application\Services\ProtectedUploadService;
use PersianOfficeAutomation\Application\Services\RoleService;
use PersianOfficeAutomation\Presentation\Admin\AdminMenu;
use PersianOfficeAutomation\Presentation\Admin\AdminBarNotifications;
use PersianOfficeAutomation\Presentation\Admin\DashboardWidgets;
use PersianOfficeAutomation\Presentation\Assets\AssetManager;
use PersianOfficeAutomation\Presentation\Controllers\FileDownloadController;

class Plugin {
    private static $instance = null;

    /**
     * Private constructor to prevent direct instantiation
     * Use getInstance() method instead
     */
    private function __construct() {
        // Constructor intentionally left empty
        // Initialization happens when run() is called
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Run the plugin
     * This method initializes all plugin components
     * 
     * @return void
     */
    public function run() {
        $this->initHooks();
    }

    /**
     * Initialize WordPress hooks and plugin components
     * 
     * @return void
     */
    private function initHooks() {
        RoleService::register();
        ProtectedUploadService::register_hooks();
        CronService::register();
        add_filter( 'admin_body_class', [ $this, 'themeBodyClass' ] );
        add_filter( 'body_class', [ $this, 'themeBodyClass' ] );
        new FileDownloadController();
        new AdminBarNotifications();

        if (is_admin()) {
            new AdminMenu();
            new AssetManager();
            new DashboardWidgets();
        }
        
        // Initialize Shortcode Manager (Frontend)
        new \PersianOfficeAutomation\Presentation\Frontend\ShortcodeManager();
    }

    /**
     * @param string|string[] $classes Existing body classes.
     * @return string|string[]
     */
    public function themeBodyClass( $classes ) {
        $theme = is_user_logged_in() ? NotificationService::userTheme( get_current_user_id() ) : 'light';
        if ( $theme !== 'dark' ) {
            return $classes;
        }
        if ( is_array( $classes ) ) {
            $classes[] = 'persian-oa-theme-dark';
            return $classes;
        }
        return trim( (string) $classes . ' persian-oa-theme-dark' );
    }

    private function __clone() {}
    
    /**
     * Prevent unserializing of the instance.
     *
     * @param array<string, mixed> $data Serialized state.
     * @throws \Exception Always thrown to prevent unserialization.
     * @return void
     */
    public function __unserialize( array $data ): void {
        throw new \Exception( 'Cannot unserialize singleton' );
    }
}

