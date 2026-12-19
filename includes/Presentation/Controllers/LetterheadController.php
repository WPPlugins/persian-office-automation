<?php
/**
 * Letterhead Controller
 *
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\Services\ProtectedUploadService;
use PersianOfficeAutomation\Application\Services\SecretariatService;
use PersianOfficeAutomation\Domain\Entity\Letterhead;
use PersianOfficeAutomation\Infrastructure\Repository\LetterheadRepository;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LetterheadController {

    private $repo;

    public function __construct() {
        $this->repo = new LetterheadRepository();
    }

    public function render() {
        if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
            wp_die( 'شما مجوز دسترسی به این بخش را ندارید.' );
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : 'list';
        $id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $message = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['msg'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $msg_key = sanitize_text_field( wp_unslash( $_GET['msg'] ) );
            $messages = [
                'saved'   => '✅ سربرگ با موفقیت ذخیره شد.',
                'updated' => '✅ سربرگ با موفقیت بروز شد.',
                'deleted' => '🗑️ سربرگ حذف شد.',
            ];
            $message = $messages[ $msg_key ] ?? '';
        }

        $error_key     = 'persian_oa_letterhead_error_' . get_current_user_id();
        $error_message = (string) get_transient( $error_key );
        if ( $error_message !== '' ) {
            delete_transient( $error_key );
        }

        if ( $action === 'new' || ( $action === 'edit' && $id ) ) {
            $letterhead = ( $action === 'edit' && $id ) ? $this->repo->findById( $id ) : null;
            require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/letterhead-form.php';
        } else {
            $letterheads = $this->repo->findAll();
            require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/letterhead-list.php';
        }
    }

    private function redirectWithError( int $id, string $error ): void {
        set_transient( 'persian_oa_letterhead_error_' . get_current_user_id(), $error, 60 );
        $args = [
            'page'   => 'persian-oa-letterheads',
            'action' => $id ? 'edit' : 'new',
            'err'    => '1',
        ];
        if ( $id ) {
            $args['id'] = $id;
        }
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handleSave() {
        if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
            wp_die( 'دسترسی غیرمجاز.' );
        }

        check_admin_referer( 'persian_oa_save_letterhead', 'persian_oa_letterhead_nonce' );

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above via check_admin_referer
        $id          = isset( $_POST['letterhead_id'] ) ? absint( $_POST['letterhead_id'] ) : 0;
        $name        = isset( $_POST['lh_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['lh_name'] ) ) ) : '';
        $org_name    = isset( $_POST['lh_org_name'] ) ? sanitize_text_field( wp_unslash( $_POST['lh_org_name'] ) ) : '';
        $org_sub     = isset( $_POST['lh_org_subtitle'] ) ? sanitize_text_field( wp_unslash( $_POST['lh_org_subtitle'] ) ) : '';
        $basmala     = isset( $_POST['lh_basmala'] ) ? sanitize_text_field( wp_unslash( $_POST['lh_basmala'] ) ) : 'بسمه تعالی';
        $footer      = isset( $_POST['lh_footer_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lh_footer_text'] ) ) : '';
        $color       = isset( $_POST['lh_header_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['lh_header_color'] ) ) : '#000000';
        $is_default  = ! empty( $_POST['lh_is_default'] ) ? 1 : 0;
        $show_logo   = ! empty( $_POST['lh_show_logo'] ) ? 1 : 0;
        $show_bas    = ! empty( $_POST['lh_show_basmala'] ) ? 1 : 0;
        $show_foot   = ! empty( $_POST['lh_show_footer'] ) ? 1 : 0;
        $apply_to    = isset( $_POST['lh_apply_to'] ) ? sanitize_key( wp_unslash( $_POST['lh_apply_to'] ) ) : 'all';
        $remove_logo = ! empty( $_POST['lh_logo_remove'] );
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ( $name === '' ) {
            $this->redirectWithError( $id, 'نام قالب سربرگ الزامی است.' );
        }

        if ( ! in_array( $apply_to, [ 'all', 'incoming', 'outgoing', 'internal' ], true ) ) {
            $apply_to = 'all';
        }

        $existing         = $id ? $this->repo->findById( $id ) : null;
        $existing_logo_id = $existing ? (int) $existing->getLogoAttachmentId() : 0;
        $logo_id          = $existing_logo_id;

        // Handle logo upload
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified via check_admin_referer above.
        if ( ! empty( $_FILES['lh_logo']['name'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $file_error = isset( $_FILES['lh_logo']['error'] ) ? (int) $_FILES['lh_logo']['error'] : UPLOAD_ERR_OK;
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $file_size  = isset( $_FILES['lh_logo']['size'] ) ? (int) $_FILES['lh_logo']['size'] : 0;

            if ( $file_error !== UPLOAD_ERR_OK ) {
                $this->redirectWithError( $id, 'بارگذاری تصویر لوگو ناموفق بود. لطفاً دوباره تلاش کنید.' );
            }
            if ( $file_size > 2 * 1024 * 1024 ) {
                $this->redirectWithError( $id, 'حجم فایل لوگو نباید بیشتر از ۲ مگابایت باشد.' );
            }

            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';

            $allowed_mimes = [
                'jpg|jpeg|jpe' => 'image/jpeg',
                'png'          => 'image/png',
                'gif'          => 'image/gif',
                'webp'         => 'image/webp',
            ];

            $upload_service = new ProtectedUploadService();
            $uploaded = $upload_service->with_protected_dir(
                ProtectedUploadService::CONTEXT_LETTERHEADS,
                static function () use ( $allowed_mimes ) {
                    return media_handle_upload( 'lh_logo', 0, [], [ 'mimes' => $allowed_mimes ] );
                }
            );
            if ( is_wp_error( $uploaded ) ) {
                $this->redirectWithError( $id, 'خطا در بارگذاری لوگو: ' . $uploaded->get_error_message() );
            }
            if ( $existing_logo_id ) {
                wp_delete_attachment( $existing_logo_id, true );
            }
            $logo_id = (int) $uploaded;
        } elseif ( $remove_logo && $existing_logo_id ) {
            wp_delete_attachment( $existing_logo_id, true );
            $logo_id = 0;
        }

        if ( $is_default ) {
            $this->repo->clearDefault( $apply_to );
        }

        $data = [
            'name'               => $name,
            'org_name'           => $org_name,
            'org_subtitle'       => $org_sub,
            'basmala'            => $basmala,
            'footer_text'        => $footer,
            'header_color'       => $color ?: '#000000',
            'is_default'         => $is_default,
            'show_logo'          => $show_logo,
            'show_basmala'       => $show_bas,
            'show_footer'        => $show_foot,
            'apply_to'           => $apply_to,
            'logo_attachment_id' => $logo_id ?: null,
            'created_by'         => $existing ? $existing->getCreatedBy() : get_current_user_id(),
        ];

        if ( $id && $existing ) {
            $data['id'] = $id;
            $lh = new Letterhead( $data );
            $this->repo->update( $lh );
            $msg = 'updated';
        } else {
            $lh = new Letterhead( $data );
            $this->repo->save( $lh );
            $msg = 'saved';
        }

        wp_safe_redirect( admin_url( 'admin.php?page=persian-oa-letterheads&msg=' . $msg ) );
        exit;
    }

    public function handleDelete() {
        if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
            wp_die( 'دسترسی غیرمجاز.' );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

        if ( ! wp_verify_nonce( $nonce, 'persian_oa_delete_letterhead_' . $id ) ) {
            wp_die( 'درخواست نامعتبر.' );
        }

        if ( $id ) {
            $lh = $this->repo->findById( $id );
            if ( $lh && $lh->getLogoAttachmentId() ) {
                wp_delete_attachment( $lh->getLogoAttachmentId(), true );
            }
            $this->repo->delete( $id );
            // Clear any secretariat referencing this deleted letterhead.
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update(
                $wpdb->prefix . 'persian_oa_secretariats',
                [ 'letterhead_id' => null ],
                [ 'letterhead_id' => $id ]
            );
            SecretariatService::clearCache();
        }

        wp_safe_redirect( admin_url( 'admin.php?page=persian-oa-letterheads&msg=deleted' ) );
        exit;
    }
}
